<?php
/**
 * LH YouTube Integration
 * 
 * Handles YouTube API integration for video metadata and playlist fetching.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_YouTube {
	
	/**
	 * YouTube API base URL
	 */
	const API_BASE = 'https://www.googleapis.com/youtube/v3';
	
	/**
	 * Initialize hooks
	 */
	public static function init() {
		add_action('wp_ajax_lh_youtube_fetch_playlist', [__CLASS__, 'ajax_fetch_playlist']);
		add_action('wp_ajax_lh_youtube_fetch_urls', [__CLASS__, 'ajax_fetch_urls']);
		add_action('wp_ajax_lh_youtube_get_metadata', [__CLASS__, 'ajax_get_metadata']);
	}
	
	/**
	 * Get YouTube API key
	 */
	public static function get_api_key() {
		return get_option('lh_streaming_youtube_api_key', '');
	}
	
	/**
	 * Check if YouTube API is configured
	 */
	public static function is_configured() {
		return !empty(self::get_api_key());
	}
	
	/**
	 * Extract video ID from YouTube URL
	 */
	public static function extract_video_id($url) {
		// youtube.com/watch?v=xxx
		if (preg_match('/[?&]v=([a-zA-Z0-9_-]{11})/', $url, $matches)) {
			return $matches[1];
		}
		// youtu.be/xxx
		if (preg_match('/youtu\.be\/([a-zA-Z0-9_-]{11})/', $url, $matches)) {
			return $matches[1];
		}
		// youtube.com/embed/xxx
		if (preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/', $url, $matches)) {
			return $matches[1];
		}
		// Just the ID
		if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $url)) {
			return $url;
		}
		return null;
	}
	
	/**
	 * Extract playlist ID from YouTube URL
	 */
	public static function extract_playlist_id($url) {
		if (preg_match('/[?&]list=([a-zA-Z0-9_-]+)/', $url, $matches)) {
			return $matches[1];
		}
		return null;
	}
	
	/**
	 * Get video title via oEmbed (no API key needed, no quota)
	 */
	public static function get_title_oembed($video_id) {
		$oembed_url = 'https://www.youtube.com/oembed?url=' . urlencode('https://www.youtube.com/watch?v=' . $video_id) . '&format=json';
		
		$response = wp_remote_get($oembed_url, [
			'timeout' => 10,
			'sslverify' => false,
		]);
		
		if (is_wp_error($response)) {
			return null;
		}
		
		$code = wp_remote_retrieve_response_code($response);
		if ($code !== 200) {
			return null;
		}
		
		$body = json_decode(wp_remote_retrieve_body($response), true);
		return isset($body['title']) ? $body['title'] : null;
	}
	
	/**
	 * Get thumbnail URL for video
	 */
	public static function get_thumbnail_url($video_id, $quality = 'mqdefault') {
		return 'https://img.youtube.com/vi/' . $video_id . '/' . $quality . '.jpg';
	}
	
	/**
	 * Fetch playlist videos from YouTube API
	 */
	public static function fetch_playlist($playlist_id, $max_results = 500) {
		$api_key = self::get_api_key();
		if (empty($api_key)) {
			return new WP_Error('not_configured', 'YouTube API Key not configured');
		}
		
		$videos = [];
		$page_token = '';
		$max_pages = ceil($max_results / 50);
		$page = 0;
		
		do {
			$api_url = self::API_BASE . '/playlistItems?' . http_build_query([
				'part' => 'snippet',
				'playlistId' => $playlist_id,
				'maxResults' => 50,
				'pageToken' => $page_token,
				'key' => $api_key,
			]);
			
			$response = wp_remote_get($api_url, ['timeout' => 30]);
			
			if (is_wp_error($response)) {
				return $response;
			}
			
			$code = wp_remote_retrieve_response_code($response);
			if ($code !== 200) {
				$body = json_decode(wp_remote_retrieve_body($response), true);
				$error = isset($body['error']['message']) ? $body['error']['message'] : 'API error (code: ' . $code . ')';
				
				if (strpos($error, 'quota') !== false || $code === 403) {
					return new WP_Error('quota_exceeded', 'YouTube API quota exceeded');
				}
				return new WP_Error('api_error', $error);
			}
			
			$body = json_decode(wp_remote_retrieve_body($response), true);
			
			if (isset($body['items'])) {
				foreach ($body['items'] as $item) {
					if (isset($item['snippet']['resourceId']['videoId'])) {
						$videos[] = [
							'id' => $item['snippet']['resourceId']['videoId'],
							'title' => $item['snippet']['title'],
							'description' => isset($item['snippet']['description']) ? substr($item['snippet']['description'], 0, 200) : '',
							'thumbnail' => isset($item['snippet']['thumbnails']['medium']['url']) ? $item['snippet']['thumbnails']['medium']['url'] : '',
						];
					}
				}
			}
			
			$page_token = isset($body['nextPageToken']) ? $body['nextPageToken'] : '';
			$page++;
		} while ($page_token && $page < $max_pages);
		
		return $videos;
	}
	
	/**
	 * Fetch video metadata from YouTube API
	 */
	public static function get_video_metadata($video_id) {
		$api_key = self::get_api_key();
		if (empty($api_key)) {
			return new WP_Error('not_configured', 'YouTube API Key not configured');
		}
		
		$api_url = self::API_BASE . '/videos?' . http_build_query([
			'part' => 'snippet,contentDetails',
			'id' => $video_id,
			'key' => $api_key,
		]);
		
		$response = wp_remote_get($api_url, ['timeout' => 15]);
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$code = wp_remote_retrieve_response_code($response);
		if ($code !== 200) {
			$body = json_decode(wp_remote_retrieve_body($response), true);
			return new WP_Error('api_error', isset($body['error']['message']) ? $body['error']['message'] : 'API error');
		}
		
		$body = json_decode(wp_remote_retrieve_body($response), true);
		
		if (empty($body['items'])) {
			return new WP_Error('not_found', 'Video not found');
		}
		
		$item = $body['items'][0];
		$snippet = $item['snippet'];
		$content = $item['contentDetails'];
		
		// Parse duration (ISO 8601)
		$duration = 0;
		if (isset($content['duration'])) {
			preg_match('/PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?/', $content['duration'], $matches);
			$hours = isset($matches[1]) ? intval($matches[1]) : 0;
			$minutes = isset($matches[2]) ? intval($matches[2]) : 0;
			$seconds = isset($matches[3]) ? intval($matches[3]) : 0;
			$duration = $hours * 3600 + $minutes * 60 + $seconds;
		}
		
		return [
			'id' => $video_id,
			'title' => $snippet['title'],
			'description' => $snippet['description'] ?? '',
			'thumbnail' => $snippet['thumbnails']['high']['url'] ?? $snippet['thumbnails']['medium']['url'] ?? '',
			'duration' => $duration,
			'published_at' => $snippet['publishedAt'] ?? '',
			'channel_title' => $snippet['channelTitle'] ?? '',
			'tags' => $snippet['tags'] ?? [],
		];
	}
	
	/**
	 * AJAX: Fetch playlist videos
	 */
	public static function ajax_fetch_playlist() {
		check_ajax_referer('lh_youtube_nonce', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$url = isset($_POST['url']) ? sanitize_text_field($_POST['url']) : '';
		if (empty($url)) {
			wp_send_json_error('No URL provided');
		}
		
		$playlist_id = self::extract_playlist_id($url);
		if (!$playlist_id) {
			wp_send_json_error('Could not extract playlist ID from URL');
		}
		
		$videos = self::fetch_playlist($playlist_id);
		
		if (is_wp_error($videos)) {
			$message = $videos->get_error_message();
			if ($videos->get_error_code() === 'quota_exceeded') {
				$message .= ' Try again tomorrow, or use "Option 2: YouTube Video URLs" instead.';
			}
			wp_send_json_error($message);
		}
		
		wp_send_json_success([
			'videos' => $videos,
			'total' => count($videos),
			'playlist_id' => $playlist_id,
		]);
	}
	
	/**
	 * AJAX: Fetch videos by URLs (no API quota)
	 */
	public static function ajax_fetch_urls() {
		check_ajax_referer('lh_youtube_nonce', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}
		
		$urls = isset($_POST['urls']) ? $_POST['urls'] : [];
		if (empty($urls) || !is_array($urls)) {
			wp_send_json_error('No URLs provided');
		}
		
		$video_ids = [];
		foreach ($urls as $url) {
			$url = sanitize_text_field($url);
			$video_id = self::extract_video_id($url);
			if ($video_id && !in_array($video_id, $video_ids)) {
				$video_ids[] = $video_id;
			}
		}
		
		if (empty($video_ids)) {
			wp_send_json_error('No valid YouTube video IDs found');
		}
		
		$videos = [];
		foreach ($video_ids as $id) {
			$title = self::get_title_oembed($id);
			$videos[] = [
				'id' => $id,
				'title' => $title ?: 'Video ' . $id,
				'description' => '',
				'thumbnail' => self::get_thumbnail_url($id),
			];
		}
		
		wp_send_json_success([
			'videos' => $videos,
			'total' => count($videos),
		]);
	}
	
	/**
	 * AJAX: Get video metadata
	 */
	public static function ajax_get_metadata() {
		check_ajax_referer('lh_youtube_nonce', 'nonce');
		
		$video_id = isset($_POST['video_id']) ? sanitize_text_field($_POST['video_id']) : '';
		if (empty($video_id)) {
			// Try to extract from URL
			$url = isset($_POST['url']) ? sanitize_text_field($_POST['url']) : '';
			$video_id = self::extract_video_id($url);
		}
		
		if (empty($video_id)) {
			wp_send_json_error('No video ID provided');
		}
		
		$metadata = self::get_video_metadata($video_id);
		
		if (is_wp_error($metadata)) {
			wp_send_json_error($metadata->get_error_message());
		}
		
		wp_send_json_success($metadata);
	}
}
