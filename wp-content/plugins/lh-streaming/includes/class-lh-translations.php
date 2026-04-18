<?php
/**
 * LH Streaming Translations Handler
 * 
 * Loads translations from JSON files instead of hardcoded PHP arrays.
 * This reduces the main plugin file size significantly.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Translations {
	
	const SUPPORTED_LANGUAGES = ['en', 'de', 'fr', 'es', 'it', 'pt', 'ja', 'zh', 'zh-TW', 'ru', 'hi', 'nl', 'pl', 'ko', 'id', 'ar', 'he', 'ms', 'af', 'th', 'sv', 'fil', 'no', 'fi', 'da', 'tr', 'el', 'bn', 'vi', 'uk', 'ca', 'ro', 'cs', 'hu', 'fa', 'sw', 'ta', 'sr', 'hr', 'et', 'lt', 'lv', 'sk', 'sl', 'bg', 'am', 'ha', 'mr', 'te', 'ur', 'pa', 'lb'];
	const DEFAULT_LANGUAGE = 'en';
	const CACHE_GROUP = 'lh_translations';
	const CACHE_TTL = DAY_IN_SECONDS;
	
	private static $translations_cache = [];
	private static $current_language = null;
	
	/**
	 * Initialize translations
	 */
	public static function init() {
		add_action('init', [__CLASS__, 'init_language'], 1);
		add_action('wp_ajax_lh_set_language', [__CLASS__, 'ajax_set_language']);
		add_action('wp_ajax_nopriv_lh_set_language', [__CLASS__, 'ajax_set_language']);
	}
	
	/**
	 * Get the languages directory path
	 */
	public static function get_languages_dir() {
		return LH_STREAMING_PLUGIN_DIR . 'languages/';
	}
	
	/**
	 * Initialize language from URL, cookie, or browser
	 */
	public static function init_language() {
		if (isset($_GET['lang']) && in_array($_GET['lang'], self::SUPPORTED_LANGUAGES)) {
			setcookie('lh_language', $_GET['lang'], time() + YEAR_IN_SECONDS, '/');
			$_COOKIE['lh_language'] = $_GET['lang'];
			self::$current_language = $_GET['lang'];
		}
	}
	
	/**
	 * Get current language
	 */
	public static function get_current_language() {
		if (self::$current_language !== null) {
			return self::$current_language;
		}
		
		// Check URL parameter first
		if (isset($_GET['lang']) && in_array($_GET['lang'], self::SUPPORTED_LANGUAGES)) {
			self::$current_language = $_GET['lang'];
			return self::$current_language;
		}
		
		// Check cookie
		if (isset($_COOKIE['lh_language']) && in_array($_COOKIE['lh_language'], self::SUPPORTED_LANGUAGES)) {
			self::$current_language = $_COOKIE['lh_language'];
			return self::$current_language;
		}
		
		// Detect from browser
		if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
			$browser_lang = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2);
			if (in_array($browser_lang, self::SUPPORTED_LANGUAGES)) {
				self::$current_language = $browser_lang;
				return self::$current_language;
			}
		}
		
		self::$current_language = self::DEFAULT_LANGUAGE;
		return self::$current_language;
	}
	
	/**
	 * Load translations for a specific language
	 */
	public static function load_language($lang) {
		// Check memory cache first
		if (isset(self::$translations_cache[$lang])) {
			return self::$translations_cache[$lang];
		}
		
		// Check object cache
		$cache_key = 'lang_' . $lang;
		$cached = wp_cache_get($cache_key, self::CACHE_GROUP);
		if ($cached !== false) {
			self::$translations_cache[$lang] = $cached;
			return $cached;
		}
		
		// Load from JSON file
		$file_path = self::get_languages_dir() . $lang . '.json';
		
		if (!file_exists($file_path)) {
			// Fallback to English
			if ($lang !== 'en') {
				return self::load_language('en');
			}
			return [];
		}
		
		$json = file_get_contents($file_path);
		$translations = json_decode($json, true);
		
		if (!is_array($translations)) {
			return [];
		}
		
		// Cache in memory and object cache
		self::$translations_cache[$lang] = $translations;
		wp_cache_set($cache_key, $translations, self::CACHE_GROUP, self::CACHE_TTL);
		
		return $translations;
	}
	
	/**
	 * Get all translations (for backwards compatibility)
	 */
	public static function get_translations() {
		$all = [];
		foreach (self::SUPPORTED_LANGUAGES as $lang) {
			$all[$lang] = self::load_language($lang);
		}
		return $all;
	}
	
	/**
	 * Translate a key
	 */
	public static function t($key, $lang = null) {
		if ($lang === null) {
			$lang = self::get_current_language();
		}
		
		$translations = self::load_language($lang);
		
		if (isset($translations[$key])) {
			return $translations[$key];
		}
		
		// Fallback to English
		if ($lang !== 'en') {
			$en_translations = self::load_language('en');
			if (isset($en_translations[$key])) {
				return $en_translations[$key];
			}
		}
		
		// Return key as fallback
		return $key;
	}
	
	/**
	 * Get language metadata (name, flag, rtl)
	 */
	public static function get_language_meta($lang) {
		$translations = self::load_language($lang);
		return [
			'code' => $lang,
			'name' => $translations['name'] ?? strtoupper($lang),
			'flag' => $translations['flag'] ?? '🏳️',
			'rtl' => $translations['rtl'] ?? false,
		];
	}
	
	/**
	 * Get sorted languages list for language selector
	 */
	public static function get_sorted_languages($current_lang = null) {
		if ($current_lang === null) {
			$current_lang = self::get_current_language();
		}
		
		// Top languages by global importance
		$top_languages = ['en', 'de', 'es', 'fr', 'zh'];
		
		$sorted_codes = [];
		
		// 1. Current language first
		$sorted_codes[] = $current_lang;
		
		// 2. Top languages (excluding current)
		foreach ($top_languages as $lang) {
			if ($lang !== $current_lang && in_array($lang, self::SUPPORTED_LANGUAGES)) {
				$sorted_codes[] = $lang;
			}
		}
		
		// 3. Remaining languages alphabetically by name
		$remaining = array_diff(self::SUPPORTED_LANGUAGES, $sorted_codes);
		$remaining_with_names = [];
		foreach ($remaining as $lang) {
			$meta = self::get_language_meta($lang);
			$remaining_with_names[$lang] = $meta['name'];
		}
		asort($remaining_with_names);
		$sorted_codes = array_merge($sorted_codes, array_keys($remaining_with_names));
		
		// Build result array
		$result = [];
		foreach ($sorted_codes as $code) {
			$meta = self::get_language_meta($code);
			$meta['is_current'] = ($code === $current_lang);
			$meta['is_top'] = in_array($code, $top_languages);
			$result[] = $meta;
		}
		
		return $result;
	}
	
	/**
	 * Get language configuration for apps
	 */
	public static function get_language_config() {
		$current_lang = self::get_current_language();
		
		return [
			'current_language' => $current_lang,
			'default_language' => self::DEFAULT_LANGUAGE,
			'supported_languages' => self::SUPPORTED_LANGUAGES,
			'top_languages' => ['en', 'de', 'es', 'fr', 'zh'],
			'sorted_languages' => self::get_sorted_languages($current_lang),
			'translations' => self::load_language($current_lang),
		];
	}
	
	/**
	 * AJAX handler for setting language
	 */
	public static function ajax_set_language() {
		$lang = isset($_POST['lang']) ? sanitize_text_field($_POST['lang']) : '';
		if (in_array($lang, self::SUPPORTED_LANGUAGES)) {
			setcookie('lh_language', $lang, time() + YEAR_IN_SECONDS, '/');
			self::$current_language = $lang;
			wp_send_json_success(['lang' => $lang]);
		}
		wp_send_json_error('Invalid language');
	}
	
	/**
	 * Clear translation cache
	 */
	public static function clear_cache() {
		self::$translations_cache = [];
		foreach (self::SUPPORTED_LANGUAGES as $lang) {
			wp_cache_delete('lang_' . $lang, self::CACHE_GROUP);
		}
	}
	
	/**
	 * Check if translations JSON files exist
	 */
	public static function translations_exist() {
		return file_exists(self::get_languages_dir() . 'en.json');
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Translations', 'init'], 5);
