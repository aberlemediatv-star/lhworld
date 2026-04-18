<?php
/**
 * LH Bulk Import
 * 
 * Handles bulk video import functionality.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Bulk_Import {
	
	/**
	 * Post type for videos
	 */
	const CPT = 'lh_video';
	
	/**
	 * Initialize hooks
	 */
	public static function init() {
		add_action('wp_ajax_lh_bulk_import', [__CLASS__, 'ajax_import']);
	}
	
	/**
	 * Check if video with TMDB ID already exists
	 */
	public static function video_exists($tmdb_id) {
		$existing = get_posts([
			'post_type' => self::CPT,
			'meta_key' => '_lh_tmdb_id',
			'meta_value' => $tmdb_id,
			'posts_per_page' => 1,
		]);
		return !empty($existing);
	}
	
	/**
	 * Create video post from TMDB data
	 */
	public static function create_video($tmdb_data, $source_url = '') {
		// Create post
		$post_id = wp_insert_post([
			'post_type' => self::CPT,
			'post_title' => $tmdb_data['title'],
			'post_content' => $tmdb_data['overview'] ?? '',
			'post_status' => 'draft',
		]);
		
		if (is_wp_error($post_id)) {
			return $post_id;
		}
		
		// Save TMDB metadata
		update_post_meta($post_id, '_lh_tmdb_id', $tmdb_data['id']);
		
		// Save TMDB data as JSON
		if (method_exists('LH_Streaming_Plugin', 'save_json_meta')) {
			LH_Streaming_Plugin::save_json_meta($post_id, '_lh_tmdb_data', $tmdb_data);
			if (isset($tmdb_data['translations'])) {
				LH_Streaming_Plugin::save_json_meta($post_id, '_lh_translations', $tmdb_data['translations']);
			}
		} else {
			update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($tmdb_data));
			if (isset($tmdb_data['translations'])) {
				update_post_meta($post_id, '_lh_translations', wp_json_encode($tmdb_data['translations']));
			}
		}
		
		// Set video source if provided
		if (!empty($source_url)) {
			$source_type = self::detect_source_type($source_url);
			$sources = [[
				'language' => 'en',
				'label' => 'English',
				'provider' => $source_type,
				'value' => $source_url,
				'brand' => '',
			]];
			
			if (method_exists('LH_Streaming_Plugin', 'save_json_meta')) {
				LH_Streaming_Plugin::save_json_meta($post_id, '_lh_streaming_sources', $sources);
			} else {
				update_post_meta($post_id, '_lh_streaming_sources', wp_json_encode($sources));
			}
		}
		
		// Set poster from TMDB
		if (!empty($tmdb_data['poster_path'])) {
			$poster_url = 'https://image.tmdb.org/t/p/w500' . $tmdb_data['poster_path'];
			self::set_featured_image($post_id, $poster_url, $tmdb_data['title']);
		}
		
		// Set genres
		if (!empty($tmdb_data['genres'])) {
			wp_set_object_terms($post_id, $tmdb_data['genres'], 'lh_genre');
		}
		
		return $post_id;
	}
	
	/**
	 * Detect source type from URL
	 */
	public static function detect_source_type($url) {
		if (strpos($url, '.m3u8') !== false) {
			return 'bunny_hls';
		}
		if (strpos($url, 'vimeo.com') !== false || strpos($url, 'player.vimeo.com') !== false) {
			return 'vimeo_token';
		}
		if (strpos($url, 'youtube.com') !== false || strpos($url, 'youtu.be') !== false) {
			return 'youtube';
		}
		return 'bunny_hls';
	}
	
	/**
	 * Set featured image from URL
	 */
	public static function set_featured_image($post_id, $image_url, $title) {
		require_once(ABSPATH . 'wp-admin/includes/media.php');
		require_once(ABSPATH . 'wp-admin/includes/file.php');
		require_once(ABSPATH . 'wp-admin/includes/image.php');
		
		$tmp = download_url($image_url);
		if (is_wp_error($tmp)) {
			return false;
		}
		
		$file_array = [
			'name' => sanitize_file_name($title) . '.jpg',
			'tmp_name' => $tmp,
		];
		
		$attachment_id = media_handle_sideload($file_array, $post_id, $title);
		
		if (is_wp_error($attachment_id)) {
			@unlink($tmp);
			return false;
		}
		
		set_post_thumbnail($post_id, $attachment_id);
		return $attachment_id;
	}
	
	/**
	 * AJAX: Import single video
	 */
	public static function ajax_import() {
		check_ajax_referer('lh_bulk_import_nonce', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$tmdb_id = isset($_POST['tmdb_id']) ? intval($_POST['tmdb_id']) : 0;
		$title = isset($_POST['title']) ? sanitize_text_field($_POST['title']) : '';
		$url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
		
		if (!$tmdb_id || !$title) {
			wp_send_json_error('Missing TMDB ID or title');
		}
		
		// Check if already exists
		if (self::video_exists($tmdb_id)) {
			wp_send_json_error('Video with TMDB ID ' . $tmdb_id . ' already exists');
		}
		
		// Fetch TMDB data using LH_TMDB if available
		if (class_exists('LH_TMDB')) {
			$tmdb_data = LH_TMDB::get_movie($tmdb_id);
			if (is_wp_error($tmdb_data)) {
				wp_send_json_error('TMDB API error: ' . $tmdb_data->get_error_message());
			}
		} else {
			// Fallback to direct API call
			$tmdb_data = self::fetch_tmdb_data($tmdb_id);
			if (is_wp_error($tmdb_data)) {
				wp_send_json_error('TMDB API error: ' . $tmdb_data->get_error_message());
			}
		}
		
		// Create video
		$post_id = self::create_video($tmdb_data, $url);
		
		if (is_wp_error($post_id)) {
			wp_send_json_error('Failed to create video: ' . $post_id->get_error_message());
		}
		
		wp_send_json_success([
			'post_id' => $post_id,
			'title' => $tmdb_data['title'],
			'tmdb_title' => $tmdb_data['title'],
			'input_title' => $title,
			'url_received' => $url,
			'poster_path' => $tmdb_data['poster_path'] ?? '',
			'edit_url' => get_edit_post_link($post_id, 'raw'),
		]);
	}
	
	/**
	 * Fetch TMDB data directly (fallback)
	 */
	private static function fetch_tmdb_data($tmdb_id) {
		$api_key = get_option('lh_streaming_tmdb_api_key', '');
		$bearer_token = get_option('lh_streaming_tmdb_bearer_token', '');
		
		if (empty($api_key) && empty($bearer_token)) {
			return new WP_Error('not_configured', 'TMDB API not configured');
		}
		
		$request_args = ['timeout' => 15];
		if (!empty($bearer_token)) {
			$api_url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
				'language' => 'en-US',
				'append_to_response' => 'credits,translations',
			]);
			$request_args['headers'] = [
				'Authorization' => 'Bearer ' . $bearer_token,
				'Content-Type' => 'application/json',
			];
		} else {
			$api_url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
				'api_key' => $api_key,
				'language' => 'en-US',
				'append_to_response' => 'credits,translations',
			]);
		}
		
		$response = wp_remote_get($api_url, $request_args);
		if (is_wp_error($response)) {
			return $response;
		}
		
		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (!isset($data['id'])) {
			return new WP_Error('not_found', 'Movie not found on TMDB');
		}
		
		// Parse data similar to LH_TMDB
		$director = '';
		if (isset($data['credits']['crew'])) {
			foreach ($data['credits']['crew'] as $person) {
				if ($person['job'] === 'Director') {
					$director = $person['name'];
					break;
				}
			}
		}
		
		$cast = [];
		if (isset($data['credits']['cast'])) {
			$cast = array_slice(array_column($data['credits']['cast'], 'name'), 0, 10);
		}
		
		$translations = [];
		if (isset($data['translations']['translations'])) {
			foreach ($data['translations']['translations'] as $trans) {
				$lang_code = $trans['iso_639_1'] ?? '';
				if ($lang_code && isset($trans['data'])) {
					$t = $trans['data']['title'] ?? '';
					$o = $trans['data']['overview'] ?? '';
					if ($t || $o) {
						$translations[$lang_code] = ['title' => $t, 'overview' => $o];
					}
				}
			}
		}
		
		if (!isset($translations['en'])) {
			$translations['en'] = [
				'title' => $data['title'] ?? '',
				'overview' => $data['overview'] ?? '',
			];
		}
		
		$genres = isset($data['genres']) ? array_column($data['genres'], 'name') : [];
		
		// Get title - prefer translations, fallback to main data
		$title = !empty($translations['en']['title']) ? $translations['en']['title'] : ($data['title'] ?? '');
		$overview = !empty($translations['en']['overview']) ? $translations['en']['overview'] : ($data['overview'] ?? '');
		
		return [
			'id' => $data['id'],
			'title' => $title,
			'original_title' => $data['original_title'] ?? '',
			'overview' => $overview,
			'release_date' => $data['release_date'] ?? '',
			'poster_path' => $data['poster_path'] ?? '',
			'backdrop_path' => $data['backdrop_path'] ?? '',
			'runtime' => $data['runtime'] ?? 0,
			'genres' => $genres,
			'director' => $director,
			'cast' => $cast,
			'translations' => $translations,
		];
	}
}
