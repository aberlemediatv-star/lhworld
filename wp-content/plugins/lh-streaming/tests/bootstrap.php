<?php
/**
 * PHPUnit Bootstrap for LH Streaming Plugin
 * 
 * @package LH_Streaming
 */

// Define test environment
define('LH_STREAMING_TESTING', true);

// Load WordPress test environment
$_tests_dir = getenv('WP_TESTS_DIR');
if (!$_tests_dir) {
	$_tests_dir = '/tmp/wordpress-tests-lib';
}

// Check if WordPress test suite is available
if (!file_exists($_tests_dir . '/includes/functions.php')) {
	echo "WordPress test suite not found. Running standalone tests.\n";
	
	// Minimal WordPress stubs for standalone testing
	if (!defined('ABSPATH')) {
		define('ABSPATH', dirname(__DIR__) . '/');
	}
	if (!defined('DAY_IN_SECONDS')) {
		define('DAY_IN_SECONDS', 86400);
	}

	// PHPUnit fallback base class for standalone mode.
	if (!class_exists('WP_UnitTestCase') && class_exists('\PHPUnit\Framework\TestCase')) {
		class WP_UnitTestCase extends \PHPUnit\Framework\TestCase {}
	}
	
	// Mock WordPress functions
	if (!function_exists('add_action')) {
		function add_action($hook, $callback, $priority = 10, $args = 1) {}
	}
	if (!function_exists('add_filter')) {
		function add_filter($hook, $callback, $priority = 10, $args = 1) {}
	}
	if (!function_exists('get_transient')) {
		function get_transient($key) { return false; }
	}
	if (!function_exists('set_transient')) {
		function set_transient($key, $value, $expiration = 0) { return true; }
	}
	if (!function_exists('delete_transient')) {
		function delete_transient($key) { return true; }
	}
	if (!function_exists('sanitize_text_field')) {
		function sanitize_text_field($str) { return trim(strip_tags($str)); }
	}
	if (!function_exists('sanitize_email')) {
		function sanitize_email($email) { return filter_var($email, FILTER_SANITIZE_EMAIL); }
	}
	if (!function_exists('wp_json_encode')) {
		function wp_json_encode($data) { return json_encode($data); }
	}
	if (!function_exists('esc_html')) {
		function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
	}
	if (!function_exists('esc_attr')) {
		function esc_attr($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
	}
	if (!function_exists('esc_url')) {
		function esc_url($url) { return filter_var($url, FILTER_SANITIZE_URL); }
	}
	if (!function_exists('__')) {
		function __($text, $domain = 'default') { return $text; }
	}
	if (!function_exists('_e')) {
		function _e($text, $domain = 'default') { echo $text; }
	}
	
	// Load plugin files
	require_once dirname(__DIR__) . '/includes/class-lh-rate-limiter.php';
	require_once dirname(__DIR__) . '/includes/class-lh-api.php';
	require_once dirname(__DIR__) . '/includes/class-lh-currency.php';
	
	return;
}

// Load WordPress test functions
require_once $_tests_dir . '/includes/functions.php';

// Load plugin before WordPress
function _manually_load_plugin() {
	require dirname(__DIR__) . '/lh-streaming.php';
}
tests_add_filter('muplugins_loaded', '_manually_load_plugin');

// Start WordPress test environment
require $_tests_dir . '/includes/bootstrap.php';
