<?php
/**
 * LH Streaming AJAX Handlers
 * 
 * Centralized AJAX handler class for frontend operations.
 * Admin AJAX handlers remain in their respective classes.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Ajax {
	
	/**
	 * Initialize AJAX handlers
	 */
	public static function init() {
		// Language
		add_action('wp_ajax_lh_set_language', [__CLASS__, 'set_language']);
		add_action('wp_ajax_nopriv_lh_set_language', [__CLASS__, 'set_language']);
		
		// User interactions
		add_action('wp_ajax_lh_rate_video', [__CLASS__, 'rate_video']);
		add_action('wp_ajax_lh_toggle_favorite', [__CLASS__, 'toggle_favorite']);
		add_action('wp_ajax_lh_update_watch_progress', [__CLASS__, 'update_watch_progress']);
		
		// Search
		add_action('wp_ajax_lh_search_autocomplete', [__CLASS__, 'search_autocomplete']);
		add_action('wp_ajax_nopriv_lh_search_autocomplete', [__CLASS__, 'search_autocomplete']);
		
		// Analytics
		add_action('wp_ajax_lh_track_view', [__CLASS__, 'track_view']);
		add_action('wp_ajax_nopriv_lh_track_view', [__CLASS__, 'track_view']);
		
		// Contact form
		add_action('wp_ajax_lh_contact_form', [__CLASS__, 'contact_form']);
		add_action('wp_ajax_nopriv_lh_contact_form', [__CLASS__, 'contact_form']);
	}
	
	/**
	 * Set language preference
	 */
	public static function set_language() {
		$lang = isset($_POST['lang']) ? sanitize_text_field($_POST['lang']) : '';
		
		if (in_array($lang, LH_Translations::SUPPORTED_LANGUAGES)) {
			setcookie('lh_language', $lang, time() + YEAR_IN_SECONDS, '/');
			wp_send_json_success(['lang' => $lang]);
		}
		
		wp_send_json_error('Invalid language');
	}
	
	/**
	 * Rate a video
	 */
	public static function rate_video() {
		$user_id = get_current_user_id();
		if (!$user_id) {
			wp_send_json_error('Login required');
		}
		
		$video_id = intval($_POST['video_id'] ?? 0);
		if (!$video_id) {
			wp_send_json_error('Invalid video');
		}
		
		$rating = intval($_POST['rating'] ?? 0);
		if ($rating < 1 || $rating > 5) {
			wp_send_json_error('Invalid rating');
		}
		
		$ratings = get_post_meta($video_id, '_lh_ratings', true) ?: [];
		$ratings[$user_id] = $rating;
		update_post_meta($video_id, '_lh_ratings', $ratings);
		
		$avg = array_sum($ratings) / count($ratings);
		update_post_meta($video_id, '_lh_rating_avg', $avg);
		update_post_meta($video_id, '_lh_rating_count', count($ratings));
		
		wp_send_json_success([
			'average' => round($avg, 1),
			'count' => count($ratings),
			'user_rating' => $rating
		]);
	}
	
	/**
	 * Toggle favorite status
	 */
	public static function toggle_favorite() {
		$user_id = get_current_user_id();
		if (!$user_id) {
			wp_send_json_error('Login required');
		}
		
		$video_id = intval($_POST['video_id'] ?? 0);
		if (!$video_id) {
			wp_send_json_error('Invalid video');
		}
		
		$favorites = get_user_meta($user_id, '_lh_favorites', true) ?: [];
		$is_favorite = in_array($video_id, $favorites);
		
		if ($is_favorite) {
			$favorites = array_diff($favorites, [$video_id]);
		} else {
			$favorites[] = $video_id;
		}
		
		update_user_meta($user_id, '_lh_favorites', array_values($favorites));
		wp_send_json_success(['is_favorite' => !$is_favorite]);
	}
	
	/**
	 * Update watch progress
	 */
	public static function update_watch_progress() {
		$user_id = get_current_user_id();
		if (!$user_id) {
			wp_send_json_error('Login required');
		}
		
		$video_id = intval($_POST['video_id'] ?? 0);
		$progress = floatval($_POST['progress'] ?? 0);
		
		if (!$video_id) {
			wp_send_json_error('Invalid video');
		}
		
		$history = get_user_meta($user_id, '_lh_watch_history', true) ?: [];
		$history[$video_id] = [
			'progress' => $progress,
			'updated' => time()
		];
		
		update_user_meta($user_id, '_lh_watch_history', $history);
		wp_send_json_success(['saved' => true]);
	}
	
	/**
	 * Search autocomplete
	 */
	public static function search_autocomplete() {
		$q = isset($_GET['q']) ? sanitize_text_field($_GET['q']) : '';
		$resolution = isset($_GET['resolution']) ? sanitize_text_field($_GET['resolution']) : '';
		$audio = isset($_GET['audio']) ? sanitize_text_field($_GET['audio']) : '';
		$subtitles = isset($_GET['subtitles']) ? sanitize_text_field($_GET['subtitles']) : '';
		$country = isset($_GET['country']) ? sanitize_text_field($_GET['country']) : '';
		$genre = isset($_GET['genre']) ? sanitize_text_field($_GET['genre']) : '';
		
		$args = [
			'post_type' => 'lh_video',
			'posts_per_page' => 10,
			's' => $q,
			'post_status' => 'publish',
		];
		
		// Add meta queries for filters
		$meta_query = [];
		if ($resolution) {
			$meta_query[] = ['key' => '_lh_resolution', 'value' => $resolution, 'compare' => 'LIKE'];
		}
		if ($audio) {
			$meta_query[] = ['key' => '_lh_audio_languages', 'value' => $audio, 'compare' => 'LIKE'];
		}
		if ($subtitles) {
			$meta_query[] = ['key' => '_lh_subtitle_languages', 'value' => $subtitles, 'compare' => 'LIKE'];
		}
		if ($country) {
			$meta_query[] = ['key' => '_lh_country', 'value' => $country, 'compare' => 'LIKE'];
		}
		
		if (!empty($meta_query)) {
			$args['meta_query'] = $meta_query;
		}
		
		if ($genre) {
			$args['tax_query'] = [
				['taxonomy' => 'lh_genre', 'field' => 'slug', 'terms' => $genre]
			];
		}
		
		$query = new WP_Query($args);
		$results = [];
		
		while ($query->have_posts()) {
			$query->the_post();
			$meta = get_post_meta(get_the_ID(), '_lh_video_meta', true) ?: [];
			
			$results[] = [
				'id' => get_the_ID(),
				'title' => get_the_title(),
				'url' => get_permalink(),
				'poster' => $meta['poster'] ?? '',
				'year' => $meta['year'] ?? '',
			];
		}
		wp_reset_postdata();
		
		wp_send_json_success($results);
	}
	
	/**
	 * Track video view
	 */
	public static function track_view() {
		global $wpdb;
		
		$video_id = intval($_POST['video_id'] ?? 0);
		$event = sanitize_text_field($_POST['event'] ?? 'view');
		
		if (!$video_id) {
			wp_send_json_error('Invalid video');
		}
		
		$user_id = get_current_user_id();
		$table = $wpdb->prefix . 'lh_analytics';
		
		$wpdb->insert($table, [
			'video_id' => $video_id,
			'user_id' => $user_id,
			'event' => $event,
			'created_at' => current_time('mysql'),
		]);
		
		wp_send_json_success(['tracked' => true]);
	}
	
	/**
	 * Contact form submission
	 */
	public static function contact_form() {
		// Verify nonce
		if (!isset($_POST['lh_contact_nonce']) || !wp_verify_nonce($_POST['lh_contact_nonce'], 'lh_contact_form')) {
			wp_send_json_error(['message' => 'Security check failed.']);
		}
		
		// Rate limiting
		$ip = $_SERVER['REMOTE_ADDR'] ?? '';
		$rate_key = 'lh_contact_' . md5($ip);
		
		if (get_transient($rate_key)) {
			wp_send_json_error(['message' => 'Please wait before sending another message.']);
		}
		
		$name = sanitize_text_field($_POST['name'] ?? '');
		$email = sanitize_email($_POST['email'] ?? '');
		$subject = sanitize_text_field($_POST['subject'] ?? '');
		$message = sanitize_textarea_field($_POST['message'] ?? '');
		
		// Validation
		if (empty($name) || strlen($name) < 2) {
			wp_send_json_error(['message' => 'Please enter a valid name.']);
		}
		
		if (!is_email($email)) {
			wp_send_json_error(['message' => 'Please enter a valid email address.']);
		}
		
		if (empty($message) || strlen($message) < 10) {
			wp_send_json_error(['message' => 'Please enter a message (at least 10 characters).']);
		}
		
		// Send email
		$to = get_option('lh_streaming_support_email', get_option('admin_email'));
		$site_name = get_bloginfo('name');
		
		$email_subject = "[{$site_name}] Contact: {$subject}";
		$email_body = "Name: {$name}\nEmail: {$email}\nSubject: {$subject}\n\nMessage:\n{$message}";
		
		$headers = [
			'From: ' . $site_name . ' <' . get_option('admin_email') . '>',
			'Reply-To: ' . $name . ' <' . $email . '>',
		];
		
		if (wp_mail($to, $email_subject, $email_body, $headers)) {
			set_transient($rate_key, true, HOUR_IN_SECONDS);
			wp_send_json_success(['message' => 'Message sent successfully!']);
		} else {
			wp_send_json_error(['message' => 'Failed to send message. Please try again.']);
		}
	}
}

// NOTE: LH_Ajax is NOT auto-initialized to avoid duplicate handlers.
// The main LH_Streaming_Plugin class handles all AJAX registrations.
// This class is available for future refactoring when handlers are moved here.
