<?php
/**
 * LH Admin Pages
 * 
 * Handles rendering of admin pages. Delegates to LH_Streaming_Plugin for backwards compatibility.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Admin_Pages {
	
	/**
	 * Render settings page
	 */
	public static function render_settings_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_settings_page')) {
			LH_Streaming_Plugin::render_settings_page();
		}
	}
	
	/**
	 * Render dashboard page
	 */
	public static function render_dashboard_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_dashboard_page')) {
			LH_Streaming_Plugin::render_dashboard_page();
		}
	}
	
	/**
	 * Render Bunny Stream page
	 */
	public static function render_bunny_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_bunny_page')) {
			LH_Streaming_Plugin::render_bunny_page();
		}
	}
	
	/**
	 * Render Vimeo page
	 */
	public static function render_vimeo_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_vimeo_page')) {
			LH_Streaming_Plugin::render_vimeo_page();
		}
	}
	
	/**
	 * Render Video Data page
	 */
	public static function render_video_data_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_video_data_page')) {
			LH_Streaming_Plugin::render_video_data_page();
		}
	}
	
	/**
	 * Render Plans page
	 */
	public static function render_plans_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_plans_page')) {
			LH_Streaming_Plugin::render_plans_page();
		}
	}
	
	/**
	 * Render API Docs page
	 */
	public static function render_api_docs_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_api_docs_page')) {
			LH_Streaming_Plugin::render_api_docs_page();
		}
	}
	
	/**
	 * Render Help page
	 */
	public static function render_help_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_help_page')) {
			LH_Streaming_Plugin::render_help_page();
		}
	}
	
	/**
	 * Render Currencies page
	 */
	public static function render_currencies_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_currencies_page')) {
			LH_Streaming_Plugin::render_currencies_page();
		}
	}
	
	/**
	 * Render Bulk Import page
	 */
	public static function render_bulk_import_page() {
		if (method_exists('LH_Streaming_Plugin', 'render_bulk_import_page')) {
			LH_Streaming_Plugin::render_bulk_import_page();
		}
	}
}
