<?php
/**
 * LH Streaming Shortcodes
 * 
 * Registers and manages all plugin shortcodes.
 * Note: The actual shortcode implementations remain in the main plugin class
 * for backwards compatibility. This class provides a cleaner registration point.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Shortcodes {
	
	/**
	 * List of all shortcodes with their callbacks
	 */
	private static $shortcodes = [
		// Video display
		'lh_catalog' => 'shortcode_catalog',
		'lh_netflix' => 'shortcode_netflix',
		'lh_player' => 'shortcode_player',
		'lh_related' => 'shortcode_related',
		'lh_recommendations' => 'shortcode_recommendations',
		'lh_search' => 'shortcode_search',
		
		// User features
		'lh_favorites' => 'shortcode_favorites',
		'lh_history' => 'shortcode_history',
		
		// Auth & Account
		'lh_login' => 'shortcode_login',
		'lh_register' => 'shortcode_register',
		'lh_account' => 'shortcode_account',
		'lh_subscribe' => 'shortcode_subscribe',
		
		// Static pages
		'lh_help' => 'shortcode_help',
		'lh_contact' => 'shortcode_contact',
		'lh_privacy' => 'shortcode_privacy',
		'lh_terms' => 'shortcode_terms',
		'lh_about' => 'shortcode_about',
	];
	
	/**
	 * Initialize shortcodes
	 */
	public static function init() {
		add_action('init', [__CLASS__, 'register_shortcodes']);
	}
	
	/**
	 * Register all shortcodes
	 */
	public static function register_shortcodes() {
		foreach (self::$shortcodes as $tag => $callback) {
			// Check if method exists in main plugin class
			if (method_exists('LH_Streaming_Plugin', $callback)) {
				add_shortcode($tag, ['LH_Streaming_Plugin', $callback]);
			}
		}
	}
	
	/**
	 * Get list of available shortcodes
	 */
	public static function get_shortcodes() {
		return array_keys(self::$shortcodes);
	}
	
	/**
	 * Check if a shortcode exists
	 */
	public static function shortcode_exists($tag) {
		return isset(self::$shortcodes[$tag]);
	}
	
	/**
	 * Get shortcode documentation
	 */
	public static function get_documentation() {
		return [
			'lh_catalog' => [
				'description' => 'Display video catalog grid',
				'attributes' => [
					'genre' => 'Filter by genre slug',
					'limit' => 'Number of videos to show (default: 12)',
				],
				'example' => '[lh_catalog genre="comedy" limit="8"]',
			],
			'lh_netflix' => [
				'description' => 'Netflix-style homepage with rows by genre',
				'attributes' => [
					'featured' => 'Show featured hero section (default: true)',
				],
				'example' => '[lh_netflix]',
			],
			'lh_player' => [
				'description' => 'Video player for a specific video',
				'attributes' => [
					'id' => 'Video post ID (required)',
				],
				'example' => '[lh_player id="123"]',
			],
			'lh_search' => [
				'description' => 'Search form and results',
				'attributes' => [],
				'example' => '[lh_search]',
			],
			'lh_related' => [
				'description' => 'Related videos based on current video',
				'attributes' => [
					'id' => 'Video post ID (optional, uses current post)',
					'limit' => 'Number of videos (default: 6)',
				],
				'example' => '[lh_related limit="4"]',
			],
			'lh_recommendations' => [
				'description' => 'Personalized recommendations for logged-in users',
				'attributes' => [
					'limit' => 'Number of videos (default: 12)',
				],
				'example' => '[lh_recommendations]',
			],
			'lh_favorites' => [
				'description' => 'User\'s favorites/watchlist',
				'attributes' => [],
				'example' => '[lh_favorites]',
			],
			'lh_history' => [
				'description' => 'User\'s watch history',
				'attributes' => [],
				'example' => '[lh_history]',
			],
			'lh_login' => [
				'description' => 'Login form',
				'attributes' => [
					'redirect' => 'URL to redirect after login',
				],
				'example' => '[lh_login redirect="/account/"]',
			],
			'lh_register' => [
				'description' => 'Registration form',
				'attributes' => [
					'redirect' => 'URL to redirect after registration',
				],
				'example' => '[lh_register]',
			],
			'lh_account' => [
				'description' => 'User account page with subscription management',
				'attributes' => [],
				'example' => '[lh_account]',
			],
			'lh_subscribe' => [
				'description' => 'Subscription plans and checkout',
				'attributes' => [],
				'example' => '[lh_subscribe]',
			],
			'lh_help' => [
				'description' => 'Help center / FAQ page',
				'attributes' => [],
				'example' => '[lh_help]',
			],
			'lh_contact' => [
				'description' => 'Contact form',
				'attributes' => [],
				'example' => '[lh_contact]',
			],
			'lh_privacy' => [
				'description' => 'Privacy policy page',
				'attributes' => [],
				'example' => '[lh_privacy]',
			],
			'lh_terms' => [
				'description' => 'Terms of service page',
				'attributes' => [],
				'example' => '[lh_terms]',
			],
			'lh_about' => [
				'description' => 'About us page',
				'attributes' => [],
				'example' => '[lh_about]',
			],
		];
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Shortcodes', 'init']);
