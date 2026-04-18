<?php
/**
 * LH Video Providers
 * 
 * Handles Vimeo and Bunny Stream API integrations.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Video_Providers {
	
	/**
	 * Initialize hooks
	 */
	public static function init() {
		add_action('wp_ajax_lh_vimeo_list', [__CLASS__, 'ajax_vimeo_list']);
		add_action('wp_ajax_lh_vimeo_fetch_url', [__CLASS__, 'ajax_vimeo_fetch_url']);
		add_action('wp_ajax_lh_bunny_list', [__CLASS__, 'ajax_bunny_list']);
		add_action('wp_ajax_lh_bunny_upload', [__CLASS__, 'ajax_bunny_upload']);
	}
	
	// =========================================================================
	// VIMEO API
	// =========================================================================
	
	/**
	 * Get Vimeo access token for account
	 */
	public static function get_vimeo_token($account = 1) {
		if ($account === 2) {
			return get_option('lh_streaming_vimeo_access_token_2', '');
		}
		return get_option('lh_streaming_vimeo_access_token', '');
	}
	
	/**
	 * Get Vimeo account name
	 */
	public static function get_vimeo_account_name($account = 1) {
		if ($account === 2) {
			return get_option('lh_streaming_vimeo_account_name_2', 'Account 2');
		}
		return get_option('lh_streaming_vimeo_account_name', 'Account 1');
	}
	
	/**
	 * Check if Vimeo is configured
	 */
	public static function is_vimeo_configured() {
		return !empty(self::get_vimeo_token(1)) || !empty(self::get_vimeo_token(2));
	}
	
	/**
	 * Make Vimeo API request
	 */
	public static function vimeo_request($endpoint, $token = null) {
		if (!$token) {
			$token = self::get_vimeo_token(1);
			if (empty($token)) {
				$token = self::get_vimeo_token(2);
			}
		}
		
		if (empty($token)) {
			return new WP_Error('no_token', 'No Vimeo access token configured');
		}
		
		$response = wp_remote_get('https://api.vimeo.com' . $endpoint, [
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Accept' => 'application/vnd.vimeo.*+json;version=3.4',
			],
			'timeout' => 30,
		]);
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$code = wp_remote_retrieve_response_code($response);
		$body = json_decode(wp_remote_retrieve_body($response), true);
		
		if ($code !== 200) {
			return new WP_Error('api_error', isset($body['error']) ? $body['error'] : 'API error (code: ' . $code . ')');
		}
		
		return $body;
	}
	
	/**
	 * Get video by ID
	 */
	public static function get_vimeo_video($video_id) {
		return self::vimeo_request('/videos/' . $video_id);
	}
	
	/**
	 * List videos from account
	 */
	public static function list_vimeo_videos($account = 1, $per_page = 50) {
		$token = self::get_vimeo_token($account);
		return self::vimeo_request('/me/videos?per_page=' . $per_page . '&sort=date&direction=desc', $token);
	}
	
	/**
	 * Extract video ID from Vimeo URL
	 */
	public static function extract_vimeo_id($url) {
		if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $matches)) {
			return $matches[1];
		}
		if (preg_match('/player\.vimeo\.com\/video\/(\d+)/', $url, $matches)) {
			return $matches[1];
		}
		if (is_numeric($url)) {
			return $url;
		}
		return null;
	}
	
	/**
	 * AJAX: List Vimeo videos
	 */
	public static function ajax_vimeo_list() {
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$account = isset($_POST['account']) ? intval($_POST['account']) : 1;
		$result = self::list_vimeo_videos($account);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		wp_send_json_success([
			'videos' => isset($result['data']) ? $result['data'] : [],
			'paging' => isset($result['paging']) ? $result['paging'] : null,
			'total' => isset($result['total']) ? $result['total'] : 0,
		]);
	}
	
	/**
	 * AJAX: Fetch Vimeo video by URL
	 */
	public static function ajax_vimeo_fetch_url() {
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$url = isset($_POST['url']) ? sanitize_text_field($_POST['url']) : '';
		if (empty($url)) {
			wp_send_json_error('No URL provided');
		}
		
		$video_id = self::extract_vimeo_id($url);
		if (!$video_id) {
			wp_send_json_error('Could not extract video ID from URL');
		}
		
		$result = self::get_vimeo_video($video_id);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		if (!isset($result['uri'])) {
			wp_send_json_error('Invalid response from Vimeo API');
		}
		
		wp_send_json_success($result);
	}
	
	// =========================================================================
	// BUNNY STREAM API
	// =========================================================================
	
	/**
	 * Get Bunny API credentials
	 */
	public static function get_bunny_credentials() {
		return [
			'api_key' => get_option('lh_streaming_bunny_api_key', ''),
			'library_id' => get_option('lh_streaming_bunny_library_id', ''),
			'cdn_hostname' => get_option('lh_streaming_bunny_cdn_hostname', ''),
		];
	}
	
	/**
	 * Check if Bunny is configured
	 */
	public static function is_bunny_configured() {
		$creds = self::get_bunny_credentials();
		return !empty($creds['api_key']) && !empty($creds['library_id']);
	}
	
	/**
	 * Make Bunny API request
	 */
	public static function bunny_request($endpoint, $method = 'GET', $body = null) {
		$creds = self::get_bunny_credentials();
		
		if (empty($creds['api_key']) || empty($creds['library_id'])) {
			return new WP_Error('not_configured', 'Bunny Stream not configured');
		}
		
		$url = 'https://video.bunnycdn.com/library/' . $creds['library_id'] . $endpoint;
		
		$args = [
			'method' => $method,
			'headers' => [
				'AccessKey' => $creds['api_key'],
				'Content-Type' => 'application/json',
			],
			'timeout' => 30,
		];
		
		if ($body) {
			$args['body'] = wp_json_encode($body);
		}
		
		$response = wp_remote_request($url, $args);
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$code = wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);
		
		if ($code < 200 || $code >= 300) {
			return new WP_Error('api_error', isset($data['message']) ? $data['message'] : 'API error (code: ' . $code . ')');
		}
		
		return $data;
	}
	
	/**
	 * List Bunny videos
	 */
	public static function list_bunny_videos($page = 1, $per_page = 100) {
		return self::bunny_request('/videos?page=' . $page . '&itemsPerPage=' . $per_page);
	}
	
	/**
	 * Get Bunny video by ID
	 */
	public static function get_bunny_video($video_id) {
		return self::bunny_request('/videos/' . $video_id);
	}
	
	/**
	 * Get HLS URL for Bunny video
	 */
	public static function get_bunny_hls_url($video_id) {
		$creds = self::get_bunny_credentials();
		if (empty($creds['cdn_hostname'])) {
			return null;
		}
		return 'https://' . $creds['cdn_hostname'] . '/' . $video_id . '/playlist.m3u8';
	}
	
	/**
	 * AJAX: List Bunny videos
	 */
	public static function ajax_bunny_list() {
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$page = isset($_POST['page']) ? intval($_POST['page']) : 1;
		$result = self::list_bunny_videos($page);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		wp_send_json_success($result);
	}
	
	/**
	 * AJAX: Upload to Bunny (create video entry)
	 */
	public static function ajax_bunny_upload() {
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$title = isset($_POST['title']) ? sanitize_text_field($_POST['title']) : '';
		if (empty($title)) {
			wp_send_json_error('No title provided');
		}
		
		$result = self::bunny_request('/videos', 'POST', ['title' => $title]);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		wp_send_json_success($result);
	}
}
