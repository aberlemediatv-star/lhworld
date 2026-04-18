<?php
/**
 * LH Streaming REST API
 * 
 * Provides REST API endpoints for mobile apps and external integrations.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_API {
	
	const NAMESPACE = 'lh-streaming/v1';
	const TOKEN_EXPIRY = 30 * DAY_IN_SECONDS;
	
	/**
	 * Initialize API
	 */
	public static function init() {
		add_action('rest_api_init', [__CLASS__, 'register_routes']);
	}
	
	/**
	 * Register all REST routes
	 */
	public static function register_routes() {
		// Auth routes
		register_rest_route(self::NAMESPACE, '/auth/login', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'login'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/auth/register', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'register'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/auth/me', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'me'],
			'permission_callback' => [__CLASS__, 'auth_check'],
		]);
		
		// Also register /user/me as alias for mobile app compatibility
		register_rest_route(self::NAMESPACE, '/user/me', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'me'],
			'permission_callback' => [__CLASS__, 'auth_check'],
		]);
		
		// Video routes
		register_rest_route(self::NAMESPACE, '/videos', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'videos'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/videos/featured', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'videos_featured'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/videos/search', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'search'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/videos/(?P<id>\d+)', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'video_single'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/videos/(?P<id>\d+)/stream', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'video_stream'],
			'permission_callback' => [__CLASS__, 'auth_check'],
		]);
		
		// Genre routes
		register_rest_route(self::NAMESPACE, '/genres', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'genres'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/genres/(?P<slug>[a-z0-9-]+)/videos', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'genre_videos'],
			'permission_callback' => '__return_true',
		]);
		
		// Subscription routes
		register_rest_route(self::NAMESPACE, '/subscription/status', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'subscription_status'],
			'permission_callback' => [__CLASS__, 'auth_check'],
		]);
		
		// Favorites routes (both /favorites and /user/favorites for app compat)
		foreach (['/favorites', '/user/favorites'] as $prefix) {
			register_rest_route(self::NAMESPACE, $prefix, [
				'methods' => 'GET',
				'callback' => [__CLASS__, 'favorites_list'],
				'permission_callback' => [__CLASS__, 'auth_check'],
			]);
			
			register_rest_route(self::NAMESPACE, $prefix . '/(?P<video_id>\d+)', [
				'methods' => 'POST',
				'callback' => [__CLASS__, 'favorites_add'],
				'permission_callback' => [__CLASS__, 'auth_check'],
			]);
			
			register_rest_route(self::NAMESPACE, $prefix . '/(?P<video_id>\d+)', [
				'methods' => 'DELETE',
				'callback' => [__CLASS__, 'favorites_remove'],
				'permission_callback' => [__CLASS__, 'auth_check'],
			]);
		}
		
		// History routes (both /history and /user/history for app compat)
		foreach (['/history', '/user/history'] as $prefix) {
			register_rest_route(self::NAMESPACE, $prefix, [
				'methods' => 'GET',
				'callback' => [__CLASS__, 'history_list'],
				'permission_callback' => [__CLASS__, 'auth_check'],
			]);
			
			register_rest_route(self::NAMESPACE, $prefix . '/(?P<video_id>\d+)', [
				'methods' => 'POST',
				'callback' => [__CLASS__, 'history_update'],
				'permission_callback' => [__CLASS__, 'auth_check'],
			]);
		}
		
		// Search
		register_rest_route(self::NAMESPACE, '/search', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'search'],
			'permission_callback' => '__return_true',
		]);
		
		// Home/Featured
		register_rest_route(self::NAMESPACE, '/home', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'home'],
			'permission_callback' => '__return_true',
		]);
		
		// Languages
		register_rest_route(self::NAMESPACE, '/languages', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'languages'],
			'permission_callback' => '__return_true',
		]);
		
		register_rest_route(self::NAMESPACE, '/languages/set', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'set_language'],
			'permission_callback' => '__return_true',
		]);
		
		// Translations
		register_rest_route(self::NAMESPACE, '/translations', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'translations'],
			'permission_callback' => '__return_true',
		]);
		
		// Config
		register_rest_route(self::NAMESPACE, '/config', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'config'],
			'permission_callback' => '__return_true',
		]);
	}
	
	// =========================================================================
	// Authentication
	// =========================================================================
	
	/**
	 * Check if request is authenticated
	 */
	public static function auth_check($request) {
		$auth = $request->get_header('Authorization');
		if (!$auth || strpos($auth, 'Bearer ') !== 0) {
			return false;
		}
		$token = substr($auth, 7);
		$user_id = self::verify_token($token);
		return $user_id > 0;
	}
	
	/**
	 * Get user from request
	 */
	public static function get_user_from_request($request) {
		$auth = $request->get_header('Authorization');
		if (!$auth || strpos($auth, 'Bearer ') !== 0) {
			return null;
		}
		$token = substr($auth, 7);
		$user_id = self::verify_token($token);
		if ($user_id > 0) {
			return get_user_by('ID', $user_id);
		}
		return null;
	}
	
	private static function base64url_encode($data) {
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}
	
	private static function base64url_decode($data) {
		return base64_decode(strtr($data, '-_', '+/'));
	}
	
	/**
	 * Generate JWT token
	 */
	public static function generate_token($user_id) {
		$secret = defined('AUTH_KEY') ? AUTH_KEY : 'lh-streaming-secret';
		$payload = [
			'user_id' => $user_id,
			'exp' => time() + self::TOKEN_EXPIRY,
			'iat' => time(),
		];
		$header = self::base64url_encode(wp_json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$payload_enc = self::base64url_encode(wp_json_encode($payload));
		$signature = hash_hmac('sha256', "$header.$payload_enc", $secret, true);
		$signature_enc = self::base64url_encode($signature);
		return "$header.$payload_enc.$signature_enc";
	}
	
	/**
	 * Verify JWT token
	 */
	public static function verify_token($token) {
		$parts = explode('.', $token);
		if (count($parts) !== 3) {
			return 0;
		}
		
		$secret = defined('AUTH_KEY') ? AUTH_KEY : 'lh-streaming-secret';
		$expected_sig = self::base64url_encode(hash_hmac('sha256', "{$parts[0]}.{$parts[1]}", $secret, true));
		
		if (!hash_equals($expected_sig, $parts[2])) {
			return 0;
		}
		
		$payload = json_decode(self::base64url_decode($parts[1]), true);
		if (!$payload || !isset($payload['user_id']) || !isset($payload['exp'])) {
			return 0;
		}
		if ($payload['exp'] < time()) {
			return 0;
		}
		
		return intval($payload['user_id']);
	}
	
	/**
	 * Login endpoint
	 */
	public static function login($request) {
		$email = sanitize_email($request->get_param('email') ?: $request->get_param('username'));
		$password = $request->get_param('password');
		
		if (empty($email) || empty($password)) {
			return new WP_REST_Response(['error' => 'Email and password required'], 400);
		}
		
		$user = wp_authenticate($email, $password);
		if (is_wp_error($user)) {
			return new WP_REST_Response(['error' => 'Invalid credentials'], 401);
		}
		
		$token = self::generate_token($user->ID);
		
		return new WP_REST_Response([
			'token' => $token,
			'user' => self::format_user($user),
		]);
	}
	
	/**
	 * Register endpoint
	 */
	public static function register($request) {
		$email = sanitize_email($request->get_param('email'));
		$password = $request->get_param('password');
		$name = sanitize_text_field($request->get_param('name') ?: $request->get_param('display_name'));
		
		if (empty($email) || empty($password)) {
			return new WP_REST_Response(['error' => 'Email and password required'], 400);
		}
		
		if (!is_email($email)) {
			return new WP_REST_Response(['error' => 'Invalid email'], 400);
		}
		
		if (strlen($password) < 8) {
			return new WP_REST_Response(['error' => 'Password must be at least 8 characters'], 400);
		}
		
		if (email_exists($email)) {
			return new WP_REST_Response(['error' => 'Email already registered'], 400);
		}
		
		$user_id = wp_create_user($email, $password, $email);
		if (is_wp_error($user_id)) {
			return new WP_REST_Response(['error' => $user_id->get_error_message()], 400);
		}
		
		if ($name) {
			wp_update_user(['ID' => $user_id, 'display_name' => $name]);
		}
		
		$user = get_user_by('ID', $user_id);
		$token = self::generate_token($user_id);
		
		return new WP_REST_Response([
			'token' => $token,
			'user' => self::format_user($user),
		]);
	}
	
	/**
	 * Get current user
	 */
	public static function me($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}
		
		return new WP_REST_Response([
			'user' => self::format_user($user),
		]);
	}
	
	/**
	 * Format user for API response
	 */
	private static function format_user($user) {
		$subscription_status = get_user_meta($user->ID, '_lh_subscription_status', true);
		$favorites = get_user_meta($user->ID, '_lh_favorites', true) ?: [];
		
		return [
			'id' => $user->ID,
			'email' => $user->user_email,
			'display_name' => $user->display_name,
			'avatar' => get_avatar_url($user->ID),
			'subscription' => self::format_subscription($user->ID),
			'favorites' => array_map('intval', $favorites),
			'watch_history' => self::format_watch_history($user->ID),
			'registered' => $user->user_registered,
		];
	}
	
	private static function format_subscription($user_id) {
		$status = get_user_meta($user_id, '_lh_subscription_status', true);
		if (empty($status) || $status === 'none') {
			return [
				'plan' => 'free',
				'status' => 'active',
				'expires_at' => null,
			];
		}
		$plan = get_user_meta($user_id, '_lh_subscription_plan', true) ?: 'monthly';
		return [
			'plan' => $plan,
			'status' => $status,
			'expires_at' => null,
		];
	}
	
	private static function format_watch_history($user_id) {
		$history = get_user_meta($user_id, '_lh_watch_history', true) ?: [];
		$items = [];
		foreach (array_slice($history, 0, 50) as $item) {
			$items[] = [
				'video_id' => intval($item['video_id'] ?? 0),
				'progress' => floatval($item['progress'] ?? 0),
				'last_watched' => $item['watched_at'] ?? $item['timestamp'] ?? null,
			];
		}
		return $items;
	}
	
	// =========================================================================
	// Videos
	// =========================================================================
	
	/**
	 * Get videos list
	 */
	public static function videos($request) {
		$page = max(1, intval($request->get_param('page')));
		$per_page = min(50, max(1, intval($request->get_param('per_page') ?: 20)));
		$genre = sanitize_text_field($request->get_param('genre'));
		
		$args = [
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $per_page,
			'paged' => $page,
		];
		
		if ($genre) {
			$args['tax_query'] = [[
				'taxonomy' => 'lh_genre',
				'field' => 'slug',
				'terms' => $genre,
			]];
		}
		
		$query = new WP_Query($args);
		$videos = [];
		
		foreach ($query->posts as $post) {
			$videos[] = self::format_video($post);
		}
		
		return new WP_REST_Response($videos);
	}
	
	/**
	 * Get single video
	 */
	public static function video_single($request) {
		$id = intval($request->get_param('id'));
		$post = get_post($id);
		
		if (!$post || $post->post_type !== 'lh_video') {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}
		
		return new WP_REST_Response(self::format_video($post, true));
	}
	
	/**
	 * Get video stream URL
	 */
	public static function video_stream($request) {
		$id = intval($request->get_param('id'));
		$post = get_post($id);
		
		if (!$post || $post->post_type !== 'lh_video') {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}
		
		// Check paywall
		$paywall = get_post_meta($id, '_lh_streaming_paywall', true);
		if ($paywall === 'subscribers_only') {
			$user = self::get_user_from_request($request);
			if (!$user || !LH_Stripe::user_has_active_subscription($user->ID)) {
				return new WP_REST_Response(['error' => 'Subscription required'], 403);
			}
		}
		
		$sources = get_post_meta($id, '_lh_streaming_sources', true);
		if (is_string($sources)) {
			$sources = json_decode($sources, true);
		}
		
		if (empty($sources)) {
			return new WP_REST_Response(['error' => 'No stream available'], 404);
		}
		
		return new WP_REST_Response([
			'sources' => $sources,
		]);
	}
	
	/**
	 * Format video for API response
	 */
	private static function format_video($post, $full = false) {
		$tmdb_data = get_post_meta($post->ID, '_lh_tmdb_data', true);
		if (is_string($tmdb_data)) {
			$tmdb_data = json_decode($tmdb_data, true);
		}
		
		$paywall = get_post_meta($post->ID, '_lh_streaming_paywall', true);
		$genre_terms = wp_get_post_terms($post->ID, 'lh_genre');
		$genres = [];
		if (is_array($genre_terms) && !is_wp_error($genre_terms)) {
			foreach ($genre_terms as $term) {
				$genres[] = [
					'id' => $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				];
			}
		}
		
		$year = null;
		if (!empty($tmdb_data['release_date'])) {
			$year = intval(substr($tmdb_data['release_date'], 0, 4));
		}
		
		$duration = null;
		if (!empty($tmdb_data['runtime'])) {
			$duration = intval($tmdb_data['runtime']) * 60;
		}
		
		$sources = get_post_meta($post->ID, '_lh_streaming_sources', true);
		if (is_string($sources)) {
			$sources = json_decode($sources, true);
		}
		$formatted_sources = [];
		if (is_array($sources)) {
			foreach ($sources as $src) {
				$provider = $src['provider'] ?? '';
				$type = 'mp4';
				if (strpos($provider, 'hls') !== false) $type = 'hls';
				elseif ($provider === 'youtube') $type = 'youtube';
				elseif ($provider === 'vimeo') $type = 'vimeo';
				
				$formatted_sources[] = [
					'url' => $src['value'] ?? '',
					'type' => $type,
					'quality' => null,
					'language' => $src['language'] ?? null,
				];
			}
		}
		
		$video_type_meta = get_post_meta($post->ID, '_lh_streaming_video_type', true);
		
		$video = [
			'id' => $post->ID,
			'title' => $post->post_title,
			'slug' => $post->post_name,
			'description' => wp_trim_words($post->post_content, 30),
			'thumbnail' => get_the_post_thumbnail_url($post->ID, 'large') ?: null,
			'genres' => $genres,
			'date' => $post->post_date,
			'is_free' => empty($paywall) || $paywall === 'free',
			'year' => $year,
			'duration' => $duration,
			'video_type' => $video_type_meta ?: 'movie',
			'sources' => $formatted_sources,
		];
		
		if ($full) {
			$video['content'] = $post->post_content;
			$video['backdrop'] = null;
			if (!empty($tmdb_data['backdrop_path'])) {
				$video['backdrop'] = 'https://image.tmdb.org/t/p/original' . $tmdb_data['backdrop_path'];
			}
			$video['director'] = null;
			$video['cast'] = [];
			if (!empty($tmdb_data['credits']['crew'])) {
				foreach ($tmdb_data['credits']['crew'] as $crew) {
					if (($crew['job'] ?? '') === 'Director') {
						$video['director'] = $crew['name'];
						break;
					}
				}
			}
			if (!empty($tmdb_data['credits']['cast'])) {
				$video['cast'] = array_column(array_slice($tmdb_data['credits']['cast'], 0, 10), 'name');
			}
		}
		
		return $video;
	}
	
	/**
	 * Get featured videos
	 */
	public static function videos_featured($request) {
		$featured = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 5,
			'meta_key' => '_lh_featured',
			'meta_value' => '1',
		]);
		
		if (empty($featured)) {
			$featured = get_posts([
				'post_type' => 'lh_video',
				'posts_per_page' => 5,
				'orderby' => 'date',
				'order' => 'DESC',
			]);
		}
		
		$videos = array_map([__CLASS__, 'format_video'], $featured);
		return new WP_REST_Response($videos);
	}
	
	// =========================================================================
	// Genres
	// =========================================================================
	
	/**
	 * Get genres list
	 */
	public static function genres($request) {
		$terms = get_terms([
			'taxonomy' => 'lh_genre',
			'hide_empty' => true,
		]);
		
		$genres = [];
		foreach ($terms as $term) {
			$genres[] = [
				'id' => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
				'count' => $term->count,
			];
		}
		
		return new WP_REST_Response($genres);
	}
	
	/**
	 * Get videos by genre
	 */
	public static function genre_videos($request) {
		$request->set_param('genre', $request->get_param('slug'));
		return self::videos($request);
	}
	
	// =========================================================================
	// Subscription
	// =========================================================================
	
	/**
	 * Get subscription status
	 */
	public static function subscription_status($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}
		
		$details = LH_Stripe::get_subscription_details($user->ID);
		
		return new WP_REST_Response([
			'has_subscription' => !empty($details),
			'status' => $details['status'] ?? 'none',
			'cancel_at_period_end' => $details['cancel_at_period_end'] ?? false,
		]);
	}
	
	// =========================================================================
	// Favorites
	// =========================================================================
	
	/**
	 * Get favorites list
	 */
	public static function favorites_list($request) {
		$user = self::get_user_from_request($request);
		$favorites = get_user_meta($user->ID, '_lh_favorites', true) ?: [];
		
		$videos = [];
		foreach ($favorites as $video_id) {
			$post = get_post($video_id);
			if ($post && $post->post_status === 'publish') {
				$videos[] = self::format_video($post);
			}
		}
		
		return new WP_REST_Response($videos);
	}
	
	/**
	 * Add to favorites
	 */
	public static function favorites_add($request) {
		$user = self::get_user_from_request($request);
		$video_id = intval($request->get_param('video_id'));
		
		$favorites = get_user_meta($user->ID, '_lh_favorites', true) ?: [];
		if (!in_array($video_id, $favorites)) {
			$favorites[] = $video_id;
			update_user_meta($user->ID, '_lh_favorites', $favorites);
		}
		
		return new WP_REST_Response(['success' => true]);
	}
	
	/**
	 * Remove from favorites
	 */
	public static function favorites_remove($request) {
		$user = self::get_user_from_request($request);
		$video_id = intval($request->get_param('video_id'));
		
		$favorites = get_user_meta($user->ID, '_lh_favorites', true) ?: [];
		$favorites = array_diff($favorites, [$video_id]);
		update_user_meta($user->ID, '_lh_favorites', array_values($favorites));
		
		return new WP_REST_Response(['success' => true]);
	}
	
	// =========================================================================
	// History
	// =========================================================================
	
	/**
	 * Get watch history
	 */
	public static function history_list($request) {
		$user = self::get_user_from_request($request);
		$history = get_user_meta($user->ID, '_lh_watch_history', true) ?: [];
		
		$videos = [];
		foreach ($history as $item) {
			$post = get_post($item['video_id']);
			if ($post && $post->post_status === 'publish') {
				$video = self::format_video($post);
				$video['progress'] = $item['progress'] ?? 0;
				$video['watched_at'] = $item['watched_at'] ?? null;
				$videos[] = $video;
			}
		}
		
		return new WP_REST_Response($videos);
	}
	
	/**
	 * Update watch history
	 */
	public static function history_update($request) {
		$user = self::get_user_from_request($request);
		$video_id = intval($request->get_param('video_id'));
		$progress = floatval($request->get_param('progress'));
		
		$history = get_user_meta($user->ID, '_lh_watch_history', true) ?: [];
		
		// Find existing entry
		$found = false;
		foreach ($history as &$item) {
			if ($item['video_id'] === $video_id) {
				$item['progress'] = $progress;
				$item['watched_at'] = current_time('mysql');
				$found = true;
				break;
			}
		}
		
		if (!$found) {
			array_unshift($history, [
				'video_id' => $video_id,
				'progress' => $progress,
				'watched_at' => current_time('mysql'),
			]);
		}
		
		// Keep only last 100 items
		$history = array_slice($history, 0, 100);
		update_user_meta($user->ID, '_lh_watch_history', $history);
		
		return new WP_REST_Response(['success' => true]);
	}
	
	// =========================================================================
	// Search
	// =========================================================================
	
	/**
	 * Search videos
	 */
	public static function search($request) {
		$query = sanitize_text_field($request->get_param('q'));
		
		if (empty($query) || strlen($query) < 2) {
			return new WP_REST_Response([]);
		}
		
		$args = [
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			's' => $query,
			'posts_per_page' => 20,
		];
		
		$wp_query = new WP_Query($args);
		$videos = [];
		
		foreach ($wp_query->posts as $post) {
			$videos[] = self::format_video($post);
		}
		
		return new WP_REST_Response($videos);
	}
	
	// =========================================================================
	// Home/Featured
	// =========================================================================
	
	/**
	 * Get home screen data
	 */
	public static function home($request) {
		// Featured video
		$featured = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 1,
			'meta_key' => '_lh_featured',
			'meta_value' => '1',
		]);
		
		if (empty($featured)) {
			$featured = get_posts([
				'post_type' => 'lh_video',
				'posts_per_page' => 1,
				'orderby' => 'date',
				'order' => 'DESC',
			]);
		}
		
		// Recent videos
		$recent = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 10,
			'orderby' => 'date',
			'order' => 'DESC',
		]);
		
		// Get genres with videos
		$genres = get_terms([
			'taxonomy' => 'lh_genre',
			'hide_empty' => true,
			'number' => 5,
		]);
		
		$rows = [];
		foreach ($genres as $genre) {
			$genre_videos = get_posts([
				'post_type' => 'lh_video',
				'posts_per_page' => 10,
				'tax_query' => [[
					'taxonomy' => 'lh_genre',
					'field' => 'term_id',
					'terms' => $genre->term_id,
				]],
			]);
			
			if (!empty($genre_videos)) {
				$rows[] = [
					'title' => $genre->name,
					'slug' => $genre->slug,
					'videos' => array_map([__CLASS__, 'format_video'], $genre_videos),
				];
			}
		}
		
		return new WP_REST_Response([
			'featured' => !empty($featured) ? self::format_video($featured[0], true) : null,
			'recent' => array_map([__CLASS__, 'format_video'], $recent),
			'rows' => $rows,
		]);
	}
	
	// =========================================================================
	// Languages
	// =========================================================================
	
	/**
	 * Get languages
	 */
	public static function languages($request) {
		if (class_exists('LH_Translations')) {
			return new WP_REST_Response(LH_Translations::get_language_config());
		}
		
		return new WP_REST_Response([
			'current_language' => 'en',
			'supported_languages' => ['en'],
		]);
	}
	
	/**
	 * Set language
	 */
	public static function set_language($request) {
		$lang = sanitize_text_field($request->get_param('lang'));
		
		if (class_exists('LH_Translations') && in_array($lang, LH_Translations::SUPPORTED_LANGUAGES)) {
			setcookie('lh_language', $lang, time() + YEAR_IN_SECONDS, '/');
			return new WP_REST_Response(['success' => true, 'lang' => $lang]);
		}
		
		return new WP_REST_Response(['error' => 'Invalid language'], 400);
	}
	
	/**
	 * Get translations
	 */
	public static function translations($request) {
		$lang = sanitize_text_field($request->get_param('lang'));
		
		if (class_exists('LH_Translations')) {
			if ($lang && in_array($lang, LH_Translations::SUPPORTED_LANGUAGES)) {
				return new WP_REST_Response(LH_Translations::load_language($lang));
			}
			return new WP_REST_Response(LH_Translations::load_language(LH_Translations::get_current_language()));
		}
		
		return new WP_REST_Response([]);
	}
	
	/**
	 * Get app config
	 */
	public static function config($request) {
		return new WP_REST_Response([
			'version' => LH_STREAMING_VERSION,
			'site_name' => get_bloginfo('name'),
			'site_url' => home_url(),
			'logo' => get_option('lh_streaming_site_logo', ''),
			'stripe_pk' => get_option('lh_streaming_stripe_pk', ''),
			'languages' => class_exists('LH_Translations') ? LH_Translations::SUPPORTED_LANGUAGES : ['en'],
		]);
	}
}

// Initialize
add_action('plugins_loaded', ['LH_API', 'init']);
