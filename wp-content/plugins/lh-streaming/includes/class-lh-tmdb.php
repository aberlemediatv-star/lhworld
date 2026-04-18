<?php
/**
 * LH TMDB Integration
 * 
 * Handles TMDB API integration for movie metadata enrichment.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_TMDB {
	
	/**
	 * TMDB API base URL
	 */
	const API_BASE = 'https://api.themoviedb.org/3';
	
	/**
	 * TMDB image base URL
	 */
	const IMAGE_BASE = 'https://image.tmdb.org/t/p/';
	
	/**
	 * Initialize TMDB hooks
	 */
	public static function init() {
		add_action('wp_ajax_lh_tmdb_search', [__CLASS__, 'ajax_search']);
		add_action('wp_ajax_lh_tmdb_get', [__CLASS__, 'ajax_get']);
		add_action('save_post', [__CLASS__, 'save_meta'], 10, 1);
	}
	
	/**
	 * Get API credentials
	 */
	private static function get_credentials() {
		return [
			'api_key' => get_option('lh_streaming_tmdb_api_key', ''),
			'bearer_token' => get_option('lh_streaming_tmdb_bearer_token', ''),
		];
	}
	
	/**
	 * Check if TMDB is configured
	 */
	public static function is_configured() {
		$creds = self::get_credentials();
		return !empty($creds['api_key']) || !empty($creds['bearer_token']);
	}
	
	/**
	 * Build request arguments with authentication
	 */
	private static function build_request_args() {
		$creds = self::get_credentials();
		$args = ['timeout' => 15];
		
		if (!empty($creds['bearer_token'])) {
			$args['headers'] = [
				'Authorization' => 'Bearer ' . $creds['bearer_token'],
				'Content-Type' => 'application/json',
			];
		}
		
		return $args;
	}
	
	/**
	 * Build API URL with authentication
	 */
	private static function build_url($endpoint, $params = []) {
		$creds = self::get_credentials();
		
		// If using API key (not bearer token), add it to params
		if (empty($creds['bearer_token']) && !empty($creds['api_key'])) {
			$params['api_key'] = $creds['api_key'];
		}
		
		$query = !empty($params) ? '?' . http_build_query($params) : '';
		return self::API_BASE . $endpoint . $query;
	}
	
	/**
	 * Search movies on TMDB
	 */
	public static function search($query, $language = 'de-DE') {
		if (!self::is_configured()) {
			return new WP_Error('not_configured', 'TMDB API key not configured');
		}
		
		$url = self::build_url('/search/movie', [
			'query' => $query,
			'language' => $language,
		]);
		
		$response = wp_remote_get($url, self::build_request_args());
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$body = json_decode(wp_remote_retrieve_body($response), true);
		
		if (!isset($body['results'])) {
			return new WP_Error('invalid_response', 'Invalid TMDB response');
		}
		
		return array_slice($body['results'], 0, 10);
	}
	
	/**
	 * Get movie details from TMDB
	 */
	public static function get_movie($tmdb_id, $language = 'en-US') {
		if (!self::is_configured()) {
			return new WP_Error('not_configured', 'TMDB API key not configured');
		}
		
		$url = self::build_url("/movie/{$tmdb_id}", [
			'language' => $language,
			'append_to_response' => 'credits,translations',
		]);
		
		$response = wp_remote_get($url, self::build_request_args());
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$data = json_decode(wp_remote_retrieve_body($response), true);
		
		if (!isset($data['id'])) {
			return new WP_Error('not_found', 'Movie not found');
		}
		
		return self::parse_movie_data($data);
	}
	
	/**
	 * Parse movie data from TMDB response
	 */
	private static function parse_movie_data($data) {
		// Extract director
		$director = '';
		if (isset($data['credits']['crew'])) {
			foreach ($data['credits']['crew'] as $person) {
				if ($person['job'] === 'Director') {
					$director = $person['name'];
					break;
				}
			}
		}
		
		// Extract cast
		$cast = [];
		if (isset($data['credits']['cast'])) {
			$cast = array_slice(array_column($data['credits']['cast'], 'name'), 0, 10);
		}
		
		// Extract translations
		$translations = [];
		if (isset($data['translations']['translations'])) {
			foreach ($data['translations']['translations'] as $trans) {
				$lang_code = $trans['iso_639_1'] ?? '';
				if ($lang_code && isset($trans['data'])) {
					$title = $trans['data']['title'] ?? '';
					$overview = $trans['data']['overview'] ?? '';
					if ($title || $overview) {
						$translations[$lang_code] = [
							'title' => $title,
							'overview' => $overview,
						];
					}
				}
			}
		}
		
		// Ensure English is included
		if (!isset($translations['en'])) {
			$translations['en'] = [
				'title' => $data['title'] ?? '',
				'overview' => $data['overview'] ?? '',
			];
		}
		
		// Extract genres
		$genres = isset($data['genres']) ? array_column($data['genres'], 'name') : [];
		
		// Extract production countries
		$countries = [];
		if (isset($data['production_countries'])) {
			$countries = array_column($data['production_countries'], 'name');
		}
		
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
			'countries' => $countries,
			'translations' => $translations,
		];
	}
	
	/**
	 * Get poster URL
	 */
	public static function get_poster_url($poster_path, $size = 'w500') {
		if (empty($poster_path)) {
			return '';
		}
		return self::IMAGE_BASE . $size . $poster_path;
	}
	
	/**
	 * Get backdrop URL
	 */
	public static function get_backdrop_url($backdrop_path, $size = 'w1280') {
		if (empty($backdrop_path)) {
			return '';
		}
		return self::IMAGE_BASE . $size . $backdrop_path;
	}
	
	/**
	 * AJAX: Search movies
	 */
	public static function ajax_search() {
		check_ajax_referer('lh_tmdb_nonce', 'nonce');
		
		$query = isset($_POST['query']) ? sanitize_text_field($_POST['query']) : '';
		if (empty($query)) {
			wp_send_json_error('No search query');
		}
		
		$results = self::search($query);
		
		if (is_wp_error($results)) {
			wp_send_json_error($results->get_error_message());
		}
		
		wp_send_json_success(['results' => $results]);
	}
	
	/**
	 * AJAX: Get movie details
	 */
	public static function ajax_get() {
		check_ajax_referer('lh_tmdb_nonce', 'nonce');
		
		$tmdb_id = isset($_POST['tmdb_id']) ? intval($_POST['tmdb_id']) : 0;
		$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
		
		if (!$tmdb_id) {
			wp_send_json_error('No TMDB ID');
		}
		
		$data = self::get_movie($tmdb_id);
		
		if (is_wp_error($data)) {
			wp_send_json_error($data->get_error_message());
		}
		
		// Save to post if post_id provided
		if ($post_id) {
			self::save_to_post($post_id, $data);
		}
		
		wp_send_json_success($data);
	}
	
	/**
	 * Save TMDB data to post
	 */
	public static function save_to_post($post_id, $data) {
		update_post_meta($post_id, '_lh_tmdb_id', $data['id']);
		
		// Save as JSON
		if (method_exists('LH_Streaming_Plugin', 'save_json_meta')) {
			LH_Streaming_Plugin::save_json_meta($post_id, '_lh_tmdb_data', $data);
			LH_Streaming_Plugin::save_json_meta($post_id, '_lh_translations', $data['translations']);
		} else {
			update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($data));
			update_post_meta($post_id, '_lh_translations', wp_json_encode($data['translations']));
		}
	}
	
	/**
	 * Save TMDB meta on post save
	 */
	public static function save_meta($post_id) {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id)) return;
		
		if (isset($_POST['lh_tmdb_id'])) {
			$tmdb_id = sanitize_text_field($_POST['lh_tmdb_id']);
			update_post_meta($post_id, '_lh_tmdb_id', $tmdb_id);
		}
		
		// Save edited translations
		if (isset($_POST['lh_translations']) && is_array($_POST['lh_translations'])) {
			$translations = [];
			foreach ($_POST['lh_translations'] as $lang => $trans) {
				$lang = sanitize_text_field($lang);
				if (!$lang) continue;
				
				$translations[$lang] = [
					'title' => isset($trans['title']) ? sanitize_text_field($trans['title']) : '',
					'overview' => isset($trans['overview']) ? sanitize_textarea_field($trans['overview']) : '',
				];
			}
			
			if (!empty($translations)) {
				if (method_exists('LH_Streaming_Plugin', 'save_json_meta')) {
					LH_Streaming_Plugin::save_json_meta($post_id, '_lh_translations', $translations);
				} else {
					update_post_meta($post_id, '_lh_translations', wp_json_encode($translations));
				}
				
				// Also update translations in _lh_tmdb_data
				$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
				if ($tmdb_data) {
					$data = json_decode($tmdb_data, true);
					if (is_array($data)) {
						$data['translations'] = $translations;
						if (isset($translations['en'])) {
							if (!empty($translations['en']['title'])) {
								$data['title'] = $translations['en']['title'];
							}
							if (!empty($translations['en']['overview'])) {
								$data['overview'] = $translations['en']['overview'];
							}
						}
						if (method_exists('LH_Streaming_Plugin', 'save_json_meta')) {
							LH_Streaming_Plugin::save_json_meta($post_id, '_lh_tmdb_data', $data);
						} else {
							update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($data));
						}
					}
				}
			}
		}
	}
	
	/**
	 * Get TMDB data for a post
	 */
	public static function get_post_data($post_id) {
		$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
		if ($tmdb_data) {
			return json_decode($tmdb_data, true);
		}
		return null;
	}
	
	/**
	 * Get TMDB ID for a post
	 */
	public static function get_post_tmdb_id($post_id) {
		return get_post_meta($post_id, '_lh_tmdb_id', true);
	}
	
	/**
	 * Get translations for a post
	 */
	public static function get_post_translations($post_id) {
		$translations = get_post_meta($post_id, '_lh_translations', true);
		if ($translations) {
			return json_decode($translations, true);
		}
		return [];
	}
}
