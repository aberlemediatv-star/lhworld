<?php
/**
 * LH Streaming App API Class
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Streaming_App_API {

	public static function api_favorites_list($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$favorites = get_user_meta($user->ID, '_lh_favorites', true);
		if (!is_array($favorites)) {
			$favorites = [];
		}

		$videos = [];
		if (!empty($favorites)) {
			$query = new WP_Query([
				'post_type' => 'lh_video',
				'post__in' => $favorites,
				'orderby' => 'post__in',
				'posts_per_page' => -1,
				'post_status' => 'publish',
			]);

			foreach ($query->posts as $post) {
				$videos[] = LH_Streaming_Plugin::format_video_for_api($post);
			}
		}

		return new WP_REST_Response([
			'favorites' => $videos,
			'total' => count($videos),
		]);
	}

	public static function api_favorites_add($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$video_id = intval($request->get_param('video_id'));
		$post = get_post($video_id);

		if (!$post || $post->post_type !== 'lh_video') {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}

		$favorites = get_user_meta($user->ID, '_lh_favorites', true);
		if (!is_array($favorites)) {
			$favorites = [];
		}

		if (!in_array($video_id, $favorites)) {
			$favorites[] = $video_id;
			update_user_meta($user->ID, '_lh_favorites', $favorites);
		}

		return new WP_REST_Response([
			'success' => true,
			'message' => 'Added to favorites',
			'video_id' => $video_id,
		]);
	}

	public static function api_favorites_remove($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$video_id = intval($request->get_param('video_id'));

		$favorites = get_user_meta($user->ID, '_lh_favorites', true);
		if (!is_array($favorites)) {
			$favorites = [];
		}

		$favorites = array_values(array_diff($favorites, [$video_id]));
		update_user_meta($user->ID, '_lh_favorites', $favorites);

		return new WP_REST_Response([
			'success' => true,
			'message' => 'Removed from favorites',
			'video_id' => $video_id,
		]);
	}

	public static function api_history_list($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$history = get_user_meta($user->ID, '_lh_watch_history', true);
		if (!is_array($history)) {
			$history = [];
		}

		usort($history, function($a, $b) {
			return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
		});

		$video_ids = array_unique(array_column($history, 'video_id'));
		$videos = [];

		if (!empty($video_ids)) {
			$query = new WP_Query([
				'post_type' => 'lh_video',
				'post__in' => $video_ids,
				'orderby' => 'post__in',
				'posts_per_page' => -1,
				'post_status' => 'publish',
			]);

			$history_map = [];
			foreach ($history as $item) {
				if (!isset($history_map[$item['video_id']])) {
					$history_map[$item['video_id']] = $item;
				}
			}

			foreach ($query->posts as $post) {
				$video = LH_Streaming_Plugin::format_video_for_api($post);
				$video['watch_progress'] = $history_map[$post->ID]['progress'] ?? 0;
				$video['last_watched'] = $history_map[$post->ID]['timestamp'] ?? 0;
				$videos[] = $video;
			}
		}

		return new WP_REST_Response([
			'history' => $videos,
			'total' => count($videos),
		]);
	}

	public static function api_history_update($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$video_id = intval($request->get_param('video_id'));
		$progress = intval($request->get_param('progress'));

		$post = get_post($video_id);
		if (!$post || $post->post_type !== 'lh_video') {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}

		$history = get_user_meta($user->ID, '_lh_watch_history', true);
		if (!is_array($history)) {
			$history = [];
		}

		$found = false;
		foreach ($history as &$item) {
			if ($item['video_id'] == $video_id) {
				$item['progress'] = $progress;
				$item['timestamp'] = time();
				$found = true;
				break;
			}
		}

		if (!$found) {
			$history[] = [
				'video_id' => $video_id,
				'progress' => $progress,
				'timestamp' => time(),
			];
		}

		update_user_meta($user->ID, '_lh_watch_history', $history);

		return new WP_REST_Response([
			'success' => true,
			'video_id' => $video_id,
			'progress' => $progress,
		]);
	}

	public static function api_history_remove($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$video_id = intval($request->get_param('video_id'));

		$history = get_user_meta($user->ID, '_lh_watch_history', true);
		if (!is_array($history)) {
			$history = [];
		}

		$history = array_values(array_filter($history, function($item) use ($video_id) {
			return $item['video_id'] != $video_id;
		}));

		update_user_meta($user->ID, '_lh_watch_history', $history);

		return new WP_REST_Response([
			'success' => true,
			'message' => 'Removed from history',
			'video_id' => $video_id,
		]);
	}

	public static function api_search($request) {
		$query = sanitize_text_field($request->get_param('q'));
		$page = max(1, intval($request->get_param('page') ?: 1));
		$per_page = min(50, max(1, intval($request->get_param('per_page') ?: 20)));

		if (empty($query) || strlen($query) < 2) {
			return new WP_REST_Response([
				'results' => [],
				'total' => 0,
				'query' => $query,
			]);
		}

		$args = [
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			's' => $query,
			'posts_per_page' => $per_page,
			'paged' => $page,
		];

		$wp_query = new WP_Query($args);
		$results = [];

		foreach ($wp_query->posts as $post) {
			$results[] = LH_Streaming_Plugin::format_video_for_api($post);
		}

		return new WP_REST_Response([
			'results' => $results,
			'total' => $wp_query->found_posts,
			'pages' => $wp_query->max_num_pages,
			'page' => $page,
			'query' => $query,
		]);
	}

	public static function api_home($request) {
		$lang = sanitize_text_field($request->get_param('lang') ?: 'en');

		$featured = self::get_featured_videos(1);

		$continue_watching = [];
		$user = self::get_user_from_request($request);
		if ($user) {
			$continue_watching = self::get_continue_watching_videos($user->ID, 10);
		}

		$new_releases = self::get_videos_by_criteria('date', 10);
		$popular = self::get_videos_by_criteria('popular', 10);

		$genres = get_terms([
			'taxonomy' => 'lh_genre',
			'hide_empty' => true,
			'number' => 5,
		]);

		$genre_rows = [];
		if (!is_wp_error($genres)) {
			foreach ($genres as $genre) {
				$genre_videos = self::get_videos_by_genre($genre->slug, 10);
				if (!empty($genre_videos)) {
					$genre_rows[] = [
						'title' => $genre->name,
						'slug' => $genre->slug,
						'videos' => $genre_videos,
					];
				}
			}
		}

		return new WP_REST_Response([
			'featured' => $featured,
			'continue_watching' => $continue_watching,
			'new_releases' => $new_releases,
			'popular' => $popular,
			'genres' => $genre_rows,
		]);
	}

	public static function api_featured($request) {
		$count = min(10, max(1, intval($request->get_param('count') ?: 5)));
		$featured = self::get_featured_videos($count);

		return new WP_REST_Response([
			'featured' => $featured,
		]);
	}

	public static function api_continue_watching($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$limit = min(20, max(1, intval($request->get_param('limit') ?: 10)));
		$videos = self::get_continue_watching_videos($user->ID, $limit);

		return new WP_REST_Response([
			'videos' => $videos,
			'total' => count($videos),
		]);
	}

	public static function api_translations($request) {
		$lang = sanitize_text_field($request->get_param('lang') ?: 'en');

		$translations = LH_Streaming_Plugin::get_translations();
		$supported = LH_Streaming_Plugin::SUPPORTED_LANGUAGES;

		if (!in_array($lang, $supported)) {
			$lang = 'en';
		}

		return new WP_REST_Response([
			'language' => $lang,
			'translations' => $translations[$lang] ?? $translations['en'],
			'supported_languages' => array_map(function($code) use ($translations) {
				return [
					'code' => $code,
					'name' => $translations[$code]['name'] ?? $code,
					'flag' => $translations[$code]['flag'] ?? '',
				];
			}, $supported),
		]);
	}

	public static function api_config($request) {
		$stripe_key = get_option('lh_stripe_publishable_key', '');

		return new WP_REST_Response([
			'app_name' => get_bloginfo('name'),
			'app_description' => get_bloginfo('description'),
			'api_version' => '1.0',
			'supported_languages' => LH_Streaming_Plugin::SUPPORTED_LANGUAGES,
			'default_language' => 'en',
			'stripe_publishable_key' => $stripe_key,
			'features' => [
				'subscriptions' => !empty($stripe_key),
				'favorites' => true,
				'watch_history' => true,
				'search' => true,
				'multi_language' => true,
			],
			'subscription_plans' => self::get_subscription_plans(),
		]);
	}

	private static function get_featured_videos($count = 5) {
		$query = new WP_Query([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $count,
			'meta_query' => [
				[
					'key' => '_lh_featured',
					'value' => '1',
				],
			],
		]);

		if ($query->post_count === 0) {
			$query = new WP_Query([
				'post_type' => 'lh_video',
				'post_status' => 'publish',
				'posts_per_page' => $count,
				'orderby' => 'date',
				'order' => 'DESC',
			]);
		}

		$videos = [];
		foreach ($query->posts as $post) {
			$videos[] = LH_Streaming_Plugin::format_video_for_api($post, true);
		}

		return $videos;
	}

	private static function get_videos_by_criteria($criteria, $count = 10) {
		$args = [
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $count,
		];

		switch ($criteria) {
			case 'date':
				$args['orderby'] = 'date';
				$args['order'] = 'DESC';
				break;
			case 'popular':
				$args['meta_key'] = '_lh_view_count';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
				break;
			case 'random':
				$args['orderby'] = 'rand';
				break;
		}

		$query = new WP_Query($args);
		$videos = [];

		foreach ($query->posts as $post) {
			$videos[] = LH_Streaming_Plugin::format_video_for_api($post);
		}

		return $videos;
	}

	private static function get_videos_by_genre($slug, $count = 10) {
		$query = new WP_Query([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $count,
			'tax_query' => [[
				'taxonomy' => 'lh_genre',
				'field' => 'slug',
				'terms' => $slug,
			]],
		]);

		$videos = [];
		foreach ($query->posts as $post) {
			$videos[] = LH_Streaming_Plugin::format_video_for_api($post);
		}

		return $videos;
	}

	private static function get_continue_watching_videos($user_id, $limit = 10) {
		$history = get_user_meta($user_id, '_lh_watch_history', true);
		if (!is_array($history) || empty($history)) {
			return [];
		}

		usort($history, function($a, $b) {
			return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
		});

		$continue = [];
		$seen_ids = [];

		foreach ($history as $item) {
			if (isset($seen_ids[$item['video_id']])) continue;
			$seen_ids[$item['video_id']] = true;

			$duration = get_post_meta($item['video_id'], '_lh_duration', true);
			if (!$duration) $duration = 7200;

			$percent = ($duration > 0) ? ($item['progress'] / $duration) * 100 : 0;

			if ($percent > 5 && $percent < 95) {
				$continue[] = $item;
			}

			if (count($continue) >= $limit) break;
		}

		$video_ids = array_column($continue, 'video_id');
		if (empty($video_ids)) {
			return [];
		}

		$query = new WP_Query([
			'post_type' => 'lh_video',
			'post__in' => $video_ids,
			'orderby' => 'post__in',
			'posts_per_page' => -1,
			'post_status' => 'publish',
		]);

		$progress_map = [];
		foreach ($continue as $item) {
			$progress_map[$item['video_id']] = $item;
		}

		$videos = [];
		foreach ($query->posts as $post) {
			$video = LH_Streaming_Plugin::format_video_for_api($post);
			$video['watch_progress'] = $progress_map[$post->ID]['progress'] ?? 0;
			$video['last_watched'] = $progress_map[$post->ID]['timestamp'] ?? 0;

			$duration = get_post_meta($post->ID, '_lh_duration', true) ?: 7200;
			$video['progress_percent'] = round(($video['watch_progress'] / $duration) * 100);

			$videos[] = $video;
		}

		return $videos;
	}

	private static function get_subscription_plans() {
		$plans = [];
		$prices = get_option('lh_subscription_prices', []);

		if (!empty($prices)) {
			foreach ($prices as $key => $price) {
				$plans[] = [
					'id' => $key,
					'name' => $price['name'] ?? $key,
					'price' => $price['amount'] ?? 0,
					'currency' => $price['currency'] ?? 'USD',
					'interval' => $price['interval'] ?? 'month',
					'stripe_price_id' => $price['stripe_price_id'] ?? '',
				];
			}
		}

		return $plans;
	}
	
	public static function get_user_from_request($request) {
		if (class_exists('LH_API')) {
			return LH_API::get_user_from_request($request);
		}
		return null;
	}
}
