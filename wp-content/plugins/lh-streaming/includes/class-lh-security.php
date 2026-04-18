<?php
/**
 * LH Streaming Security Enhancements
 * 
 * Provides security utilities and hardening for the plugin.
 * 
 * @package LH_Streaming
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Security {
	
	/**
	 * Initialize security features
	 */
	public static function init() {
		// Add security headers
		add_action('send_headers', [__CLASS__, 'add_security_headers']);
		
		// Rate limiting for AJAX endpoints
		add_action('wp_ajax_nopriv_lh_ajax_login', [__CLASS__, 'check_login_rate_limit'], 1);
		add_action('wp_ajax_nopriv_lh_ajax_register', [__CLASS__, 'check_register_rate_limit'], 1);
		add_action('wp_ajax_nopriv_lh_contact_form', [__CLASS__, 'check_contact_rate_limit'], 1);
		
		// Add Content Security Policy for video pages
		add_action('wp_head', [__CLASS__, 'add_csp_meta'], 1);
		
		// Sanitize all AJAX inputs
		add_action('admin_init', [__CLASS__, 'register_security_settings']);
	}
	
	/**
	 * Add security headers
	 */
	public static function add_security_headers() {
		if (headers_sent()) {
			return;
		}
		
		// Prevent clickjacking
		header('X-Frame-Options: SAMEORIGIN');
		
		// Prevent MIME type sniffing
		header('X-Content-Type-Options: nosniff');
		
		// XSS Protection
		header('X-XSS-Protection: 1; mode=block');
		
		// Referrer Policy
		header('Referrer-Policy: strict-origin-when-cross-origin');
		
		// Permissions Policy (restrict sensitive APIs)
		header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
	}
	
	/**
	 * Add CSP meta tag for video pages
	 */
	public static function add_csp_meta() {
		if (!is_singular('lh_video')) {
			return;
		}
		
		// Allow video sources from known providers
		$csp = "default-src 'self'; ";
		$csp .= "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.youtube.com https://player.vimeo.com https://js.stripe.com https://www.google.com https://www.gstatic.com; ";
		$csp .= "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; ";
		$csp .= "font-src 'self' https://fonts.gstatic.com; ";
		$csp .= "img-src 'self' data: https: blob:; ";
		$csp .= "media-src 'self' https: blob:; ";
		$csp .= "frame-src https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com https://js.stripe.com https://www.google.com; ";
		$csp .= "connect-src 'self' https://api.stripe.com https://vimeo.com https://*.vimeocdn.com https://*.bunny.net https://*.b-cdn.net;";
		
		echo '<meta http-equiv="Content-Security-Policy" content="' . esc_attr($csp) . '">' . "\n";
	}
	
	/**
	 * Rate limit check for login attempts
	 */
	public static function check_login_rate_limit() {
		self::check_rate_limit('login', 5, 300); // 5 attempts per 5 minutes
	}
	
	/**
	 * Rate limit check for registration attempts
	 */
	public static function check_register_rate_limit() {
		self::check_rate_limit('register', 3, 600); // 3 attempts per 10 minutes
	}
	
	/**
	 * Rate limit check for contact form
	 */
	public static function check_contact_rate_limit() {
		self::check_rate_limit('contact', 5, 3600); // 5 attempts per hour
	}
	
	/**
	 * Generic rate limiting function
	 */
	private static function check_rate_limit($action, $max_attempts, $window_seconds) {
		$ip = self::get_client_ip();
		$key = 'lh_rate_' . $action . '_' . md5($ip);
		
		$attempts = get_transient($key);
		
		if ($attempts === false) {
			$attempts = 0;
		}
		
		if ($attempts >= $max_attempts) {
			wp_send_json_error([
				'message' => 'Too many attempts. Please try again later.',
				'retry_after' => $window_seconds,
			], 429);
			exit;
		}
		
		set_transient($key, $attempts + 1, $window_seconds);
	}
	
	/**
	 * Get client IP address
	 */
	public static function get_client_ip() {
		$ip = '';
		
		// Check for CloudFlare
		if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
			$ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
		} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
			// Get first IP from forwarded list
			$ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
			$ip = trim($ips[0]);
		} elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
			$ip = $_SERVER['HTTP_X_REAL_IP'];
		} elseif (!empty($_SERVER['REMOTE_ADDR'])) {
			$ip = $_SERVER['REMOTE_ADDR'];
		}
		
		// Validate IP
		if (filter_var($ip, FILTER_VALIDATE_IP)) {
			return $ip;
		}
		
		return '0.0.0.0';
	}
	
	/**
	 * Verify AJAX nonce with proper error handling
	 */
	public static function verify_ajax_nonce($nonce_name, $nonce_action) {
		if (!isset($_POST[$nonce_name]) || !wp_verify_nonce($_POST[$nonce_name], $nonce_action)) {
			wp_send_json_error([
				'message' => 'Security verification failed. Please refresh the page and try again.',
				'code' => 'invalid_nonce',
			], 403);
			exit;
		}
		return true;
	}
	
	/**
	 * Sanitize and validate email
	 */
	public static function sanitize_email($email) {
		$email = sanitize_email($email);
		if (!is_email($email)) {
			return false;
		}
		return $email;
	}
	
	/**
	 * Sanitize text with length limit
	 */
	public static function sanitize_text($text, $max_length = 1000) {
		$text = sanitize_text_field($text);
		if (strlen($text) > $max_length) {
			$text = substr($text, 0, $max_length);
		}
		return $text;
	}
	
	/**
	 * Sanitize textarea with length limit
	 */
	public static function sanitize_textarea($text, $max_length = 10000) {
		$text = sanitize_textarea_field($text);
		if (strlen($text) > $max_length) {
			$text = substr($text, 0, $max_length);
		}
		return $text;
	}
	
	/**
	 * Check if request is from a bot (basic check)
	 */
	public static function is_bot() {
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
		
		$bot_patterns = [
			'bot', 'crawl', 'spider', 'slurp', 'curl', 'wget',
			'python', 'java', 'perl', 'ruby', 'go-http',
		];
		
		foreach ($bot_patterns as $pattern) {
			if (strpos($user_agent, $pattern) !== false) {
				return true;
			}
		}
		
		return false;
	}
	
	/**
	 * Generate a secure random token
	 */
	public static function generate_token($length = 32) {
		if (function_exists('random_bytes')) {
			return bin2hex(random_bytes($length / 2));
		}
		return wp_generate_password($length, false);
	}
	
	/**
	 * Register security settings in admin
	 */
	public static function register_security_settings() {
		register_setting('lh_streaming_settings', 'lh_streaming_enable_rate_limiting', [
			'type' => 'boolean',
			'default' => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
		]);
		
		register_setting('lh_streaming_settings', 'lh_streaming_enable_security_headers', [
			'type' => 'boolean',
			'default' => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
		]);
	}
	
	/**
	 * Log security events (for debugging)
	 */
	public static function log_security_event($event_type, $details = []) {
		if (!defined('WP_DEBUG') || !WP_DEBUG) {
			return;
		}
		
		$log_entry = [
			'time' => current_time('mysql'),
			'type' => $event_type,
			'ip' => self::get_client_ip(),
			'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 200) : '',
			'details' => $details,
		];
		
		error_log('LH Security: ' . wp_json_encode($log_entry));
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Security', 'init']);
