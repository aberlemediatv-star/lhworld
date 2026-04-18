<?php
/**
 * LH Templates
 * 
 * Handles template loading and overrides for video pages.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Templates {
	
	const CPT = 'lh_video';
	const TAX_GENRE = 'lh_genre';
	
	/**
	 * Initialize template hooks
	 */
	public static function init() {
		add_filter('single_template', [__CLASS__, 'single_video_template']);
		add_filter('archive_template', [__CLASS__, 'video_archive_template']);
		add_filter('taxonomy_template', [__CLASS__, 'genre_archive_template']);
		add_filter('page_template', [__CLASS__, 'custom_page_templates']);
	}
	
	/**
	 * Get plugin templates directory
	 */
	private static function get_templates_dir() {
		return plugin_dir_path(dirname(__FILE__)) . 'templates/';
	}
	
	/**
	 * Single video template
	 */
	public static function single_video_template($template) {
		global $post;
		if ($post && $post->post_type === self::CPT) {
			$plugin_template = self::get_templates_dir() . 'single-lh_video.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}
	
	/**
	 * Video archive template
	 */
	public static function video_archive_template($template) {
		if (is_post_type_archive(self::CPT)) {
			$plugin_template = self::get_templates_dir() . 'archive-lh_video.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}
	
	/**
	 * Genre taxonomy archive template
	 */
	public static function genre_archive_template($template) {
		if (is_tax(self::TAX_GENRE)) {
			$plugin_template = self::get_templates_dir() . 'taxonomy-lh_genre.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}
	
	/**
	 * Custom page templates (subscribe, account)
	 */
	public static function custom_page_templates($template) {
		if (!is_page()) return $template;
		
		global $post;
		if (!$post) return $template;
		
		$slug = $post->post_name;
		$templates_dir = self::get_templates_dir();
		
		$page_templates = [
			'subscribe' => 'page-subscribe.php',
			'account' => 'page-account.php',
		];
		
		if (isset($page_templates[$slug])) {
			$plugin_template = $templates_dir . $page_templates[$slug];
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		
		return $template;
	}
	
	/**
	 * Get template part (for use in templates)
	 */
	public static function get_template_part($slug, $name = null) {
		$templates_dir = self::get_templates_dir();
		
		$templates = [];
		if ($name) {
			$templates[] = "{$slug}-{$name}.php";
		}
		$templates[] = "{$slug}.php";
		
		foreach ($templates as $template) {
			$file = $templates_dir . $template;
			if (file_exists($file)) {
				include $file;
				return;
			}
		}
	}
	
	/**
	 * Check if current page uses a plugin template
	 */
	public static function is_plugin_template() {
		global $post;
		
		if (is_singular(self::CPT)) {
			return true;
		}
		
		if (is_post_type_archive(self::CPT)) {
			return true;
		}
		
		if (is_tax(self::TAX_GENRE)) {
			return true;
		}
		
		if (is_page() && $post) {
			$slug = $post->post_name;
			return in_array($slug, ['subscribe', 'account']);
		}
		
		return false;
	}
}
