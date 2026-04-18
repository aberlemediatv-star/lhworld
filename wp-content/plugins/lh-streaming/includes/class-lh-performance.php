<?php
/**
 * LH Streaming Performance Optimizations
 * 
 * Provides caching and performance improvements for the plugin.
 * 
 * @package LH_Streaming
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Performance {
	
	const CACHE_GROUP = 'lh_streaming';
	const TRANSLATIONS_CACHE_KEY = 'lh_translations';
	const TRANSLATIONS_CACHE_TTL = DAY_IN_SECONDS;
	
	/**
	 * Initialize performance features
	 */
	public static function init() {
		// Lazy load video thumbnails
		add_filter('wp_get_attachment_image_attributes', [__CLASS__, 'add_lazy_loading'], 10, 3);
		
		// Preload critical assets
		add_action('wp_head', [__CLASS__, 'preload_critical_assets'], 1);
		
		// Add resource hints
		add_action('wp_head', [__CLASS__, 'add_resource_hints'], 2);
		
		// Optimize video queries
		add_filter('posts_clauses', [__CLASS__, 'optimize_video_queries'], 10, 2);
		
		// Cache video metadata
		add_action('save_post_lh_video', [__CLASS__, 'clear_video_cache'], 10, 3);
	}
	
	/**
	 * Add lazy loading to images
	 */
	public static function add_lazy_loading($attr, $attachment, $size) {
		if (!isset($attr['loading'])) {
			$attr['loading'] = 'lazy';
		}
		if (!isset($attr['decoding'])) {
			$attr['decoding'] = 'async';
		}
		return $attr;
	}
	
	/**
	 * Preload critical assets on video pages
	 */
	public static function preload_critical_assets() {
		if (!is_singular('lh_video')) {
			return;
		}
		
		// Preload HLS.js for video playback
		echo '<link rel="preload" href="https://cdn.jsdelivr.net/npm/hls.js@latest" as="script">' . "\n";
		
		// Preload the main CSS
		$css_url = plugins_url('assets/lh-streaming.css', dirname(__FILE__));
		echo '<link rel="preload" href="' . esc_url($css_url) . '" as="style">' . "\n";
	}
	
	/**
	 * Add resource hints for external domains
	 */
	public static function add_resource_hints() {
		$domains = [
			'https://www.youtube.com',
			'https://www.youtube-nocookie.com',
			'https://player.vimeo.com',
			'https://i.vimeocdn.com',
			'https://vod-progressive.akamaized.net',
			'https://js.stripe.com',
			'https://image.tmdb.org',
		];
		
		foreach ($domains as $domain) {
			echo '<link rel="dns-prefetch" href="' . esc_url($domain) . '">' . "\n";
			echo '<link rel="preconnect" href="' . esc_url($domain) . '" crossorigin>' . "\n";
		}
	}
	
	/**
	 * Optimize video queries by adding proper indexes usage hints
	 */
	public static function optimize_video_queries($clauses, $query) {
		if (!$query->is_main_query() || $query->get('post_type') !== 'lh_video') {
			return $clauses;
		}
		
		// Add fields optimization for catalog views
		if ($query->is_archive() || $query->is_tax('lh_genre')) {
			// Only select necessary fields for listing
			$clauses['fields'] = 'DISTINCT ' . $clauses['fields'];
		}
		
		return $clauses;
	}
	
	/**
	 * Get cached video metadata
	 */
	public static function get_video_meta_cached($post_id, $meta_key) {
		$cache_key = 'video_meta_' . $post_id . '_' . $meta_key;
		$cached = wp_cache_get($cache_key, self::CACHE_GROUP);
		
		if ($cached !== false) {
			return $cached;
		}
		
		$value = get_post_meta($post_id, $meta_key, true);
		wp_cache_set($cache_key, $value, self::CACHE_GROUP, HOUR_IN_SECONDS);
		
		return $value;
	}
	
	/**
	 * Clear video cache when updated
	 */
	public static function clear_video_cache($post_id, $post = null, $update = false) {
		$meta_keys = [
			'_lh_streaming_sources',
			'_lh_tmdb_data',
			'_lh_translations',
			'_lh_video_details',
		];
		
		foreach ($meta_keys as $key) {
			$cache_key = 'video_meta_' . $post_id . '_' . $key;
			wp_cache_delete($cache_key, self::CACHE_GROUP);
		}
		
		// Clear related videos cache
		wp_cache_delete('related_videos_' . $post_id, self::CACHE_GROUP);
	}
	
	/**
	 * Get related videos with caching
	 */
	public static function get_related_videos_cached($post_id, $limit = 6) {
		$cache_key = 'related_videos_' . $post_id;
		$cached = wp_cache_get($cache_key, self::CACHE_GROUP);
		
		if ($cached !== false) {
			return $cached;
		}
		
		// Get genres of current video
		$genres = wp_get_post_terms($post_id, 'lh_genre', ['fields' => 'ids']);
		
		if (empty($genres)) {
			// Fallback to recent videos
			$related = get_posts([
				'post_type' => 'lh_video',
				'posts_per_page' => $limit,
				'post__not_in' => [$post_id],
				'orderby' => 'rand',
				'post_status' => 'publish',
			]);
		} else {
			$related = get_posts([
				'post_type' => 'lh_video',
				'posts_per_page' => $limit,
				'post__not_in' => [$post_id],
				'tax_query' => [
					[
						'taxonomy' => 'lh_genre',
						'field' => 'term_id',
						'terms' => $genres,
					],
				],
				'orderby' => 'rand',
				'post_status' => 'publish',
			]);
		}
		
		wp_cache_set($cache_key, $related, self::CACHE_GROUP, 6 * HOUR_IN_SECONDS);
		
		return $related;
	}
	
	/**
	 * Batch get video thumbnails (reduces DB queries)
	 */
	public static function prime_video_thumbnails($post_ids) {
		if (empty($post_ids)) {
			return;
		}
		
		// Prime post thumbnail cache
		update_post_thumbnail_cache(new WP_Query([
			'post_type' => 'lh_video',
			'post__in' => $post_ids,
			'posts_per_page' => count($post_ids),
			'no_found_rows' => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		]));
	}
	
	/**
	 * Get optimized video list for catalog
	 */
	public static function get_catalog_videos($args = []) {
		$defaults = [
			'post_type' => 'lh_video',
			'posts_per_page' => 24,
			'post_status' => 'publish',
			'no_found_rows' => false,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
		];
		
		$args = wp_parse_args($args, $defaults);
		
		$query = new WP_Query($args);
		
		// Prime thumbnail cache
		if ($query->have_posts()) {
			self::prime_video_thumbnails(wp_list_pluck($query->posts, 'ID'));
		}
		
		return $query;
	}
	
	/**
	 * Minify inline CSS
	 */
	public static function minify_css($css) {
		// Remove comments
		$css = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);
		// Remove whitespace
		$css = str_replace(["\r\n", "\r", "\n", "\t"], '', $css);
		// Remove extra spaces
		$css = preg_replace('/\s+/', ' ', $css);
		$css = preg_replace('/\s*([:;{}])\s*/', '$1', $css);
		
		return trim($css);
	}
	
	/**
	 * Get video count by genre (cached)
	 */
	public static function get_genre_video_counts() {
		$cache_key = 'genre_video_counts';
		$cached = get_transient($cache_key);
		
		if ($cached !== false) {
			return $cached;
		}
		
		$terms = get_terms([
			'taxonomy' => 'lh_genre',
			'hide_empty' => true,
		]);
		
		$counts = [];
		foreach ($terms as $term) {
			$counts[$term->term_id] = [
				'name' => $term->name,
				'slug' => $term->slug,
				'count' => $term->count,
			];
		}
		
		set_transient($cache_key, $counts, HOUR_IN_SECONDS);
		
		return $counts;
	}
	
	/**
	 * Defer non-critical JavaScript
	 */
	public static function defer_scripts($tag, $handle, $src) {
		$defer_scripts = ['lh-streaming-js', 'hls-js', 'stripe-js'];
		
		if (in_array($handle, $defer_scripts)) {
			return str_replace(' src', ' defer src', $tag);
		}
		
		return $tag;
	}
	
	/**
	 * Add async to non-critical scripts
	 */
	public static function async_scripts($tag, $handle, $src) {
		$async_scripts = ['google-analytics', 'gtag'];
		
		if (in_array($handle, $async_scripts)) {
			return str_replace(' src', ' async src', $tag);
		}
		
		return $tag;
	}
	
	/**
	 * Optimize database queries - disable unnecessary features
	 */
	public static function optimize_queries() {
		// Disable emoji detection
		remove_action('wp_head', 'print_emoji_detection_script', 7);
		remove_action('wp_print_styles', 'print_emoji_styles');
		remove_action('admin_print_scripts', 'print_emoji_detection_script');
		remove_action('admin_print_styles', 'print_emoji_styles');
		
		// Remove RSD link
		remove_action('wp_head', 'rsd_link');
		
		// Remove Windows Live Writer manifest
		remove_action('wp_head', 'wlwmanifest_link');
		
		// Remove shortlink
		remove_action('wp_head', 'wp_shortlink_wp_head');
		
		// Remove REST API link
		remove_action('wp_head', 'rest_output_link_wp_head');
		
		// Remove oEmbed discovery links
		remove_action('wp_head', 'wp_oembed_add_discovery_links');
		
		// Remove generator meta tag
		remove_action('wp_head', 'wp_generator');
	}
	
	/**
	 * Optimize image loading with srcset
	 */
	public static function optimize_poster_images($post_id) {
		$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
		$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
		
		if (empty($tmdb['poster_path'])) {
			return '';
		}
		
		$base = 'https://image.tmdb.org/t/p/';
		$path = $tmdb['poster_path'];
		
		$srcset = [
			$base . 'w185' . $path . ' 185w',
			$base . 'w342' . $path . ' 342w',
			$base . 'w500' . $path . ' 500w',
			$base . 'w780' . $path . ' 780w',
		];
		
		return implode(', ', $srcset);
	}
	
	/**
	 * Cache homepage video rows
	 */
	public static function get_homepage_rows_cached() {
		$cache_key = 'lh_homepage_rows';
		$cached = get_transient($cache_key);
		
		if ($cached !== false) {
			return $cached;
		}
		
		$rows = [];
		
		// Featured
		$featured = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 1,
			'meta_key' => '_lh_featured',
			'meta_value' => '1',
			'post_status' => 'publish',
		]);
		$rows['featured'] = $featured;
		
		// New releases
		$rows['new'] = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 12,
			'orderby' => 'date',
			'order' => 'DESC',
			'post_status' => 'publish',
		]);
		
		// Popular
		$rows['popular'] = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => 12,
			'meta_key' => '_lh_view_count',
			'orderby' => 'meta_value_num',
			'order' => 'DESC',
			'post_status' => 'publish',
		]);
		
		// By genre (top 5)
		$genres = get_terms([
			'taxonomy' => 'lh_genre',
			'hide_empty' => true,
			'number' => 5,
			'orderby' => 'count',
			'order' => 'DESC',
		]);
		
		$rows['genres'] = [];
		if (!is_wp_error($genres)) {
			foreach ($genres as $genre) {
				$rows['genres'][$genre->slug] = [
					'name' => $genre->name,
					'videos' => get_posts([
						'post_type' => 'lh_video',
						'posts_per_page' => 12,
						'tax_query' => [[
							'taxonomy' => 'lh_genre',
							'field' => 'term_id',
							'terms' => $genre->term_id,
						]],
						'post_status' => 'publish',
					]),
				];
			}
		}
		
		set_transient($cache_key, $rows, 15 * MINUTE_IN_SECONDS);
		
		return $rows;
	}
	
	/**
	 * Clear homepage cache when video is updated
	 */
	public static function clear_homepage_cache($post_id) {
		delete_transient('lh_homepage_rows');
		delete_transient('genre_video_counts');
	}
	
	/**
	 * Add critical CSS inline
	 */
	public static function add_critical_css() {
		if (!is_singular('lh_video') && !is_post_type_archive('lh_video')) {
			return;
		}
		
		$critical_css = '
		.lh-video-card{position:relative;border-radius:4px;overflow:hidden;transition:transform .2s}
		.lh-video-card:hover{transform:scale(1.05)}
		.lh-video-poster{width:100%;aspect-ratio:2/3;object-fit:cover;background:#1a1a1a}
		.lh-video-title{color:#fff;font-size:14px;margin-top:8px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
		.lh-hero{position:relative;height:80vh;min-height:500px;background:#000}
		.lh-row{padding:20px 4%}
		.lh-row-title{color:#fff;font-size:1.4rem;margin-bottom:12px}
		.lh-slider{display:flex;gap:8px;overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch}
		.lh-slider::-webkit-scrollbar{display:none}
		';
		
		echo '<style id="lh-critical-css">' . self::minify_css($critical_css) . '</style>' . "\n";
	}
	
	/**
	 * Optimize WP_Query for video listings
	 */
	public static function optimized_video_query($args = []) {
		$defaults = [
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'no_found_rows' => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'fields' => 'ids',
		];
		
		return new WP_Query(wp_parse_args($args, $defaults));
	}
	
	/**
	 * Preload video poster on single video page
	 */
	public static function preload_video_poster() {
		if (!is_singular('lh_video')) {
			return;
		}
		
		$post_id = get_the_ID();
		$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
		$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
		
		if (!empty($tmdb['backdrop_path'])) {
			$backdrop = 'https://image.tmdb.org/t/p/w1280' . $tmdb['backdrop_path'];
			echo '<link rel="preload" as="image" href="' . esc_url($backdrop) . '" fetchpriority="high">' . "\n";
		}
		
		if (!empty($tmdb['poster_path'])) {
			$poster = 'https://image.tmdb.org/t/p/w500' . $tmdb['poster_path'];
			echo '<link rel="preload" as="image" href="' . esc_url($poster) . '">' . "\n";
		}
	}
	
	/**
	 * Add fetchpriority to LCP images
	 */
	public static function add_fetchpriority($attr, $attachment, $size) {
		if (is_singular('lh_video') && in_array($size, ['full', 'large', 'lh-poster'])) {
			$attr['fetchpriority'] = 'high';
		}
		return $attr;
	}
	
	/**
	 * Register performance hooks
	 */
	public static function register_hooks() {
		// Defer/async scripts
		add_filter('script_loader_tag', [__CLASS__, 'defer_scripts'], 10, 3);
		add_filter('script_loader_tag', [__CLASS__, 'async_scripts'], 10, 3);
		
		// Optimize queries
		add_action('init', [__CLASS__, 'optimize_queries']);
		
		// Critical CSS
		add_action('wp_head', [__CLASS__, 'add_critical_css'], 1);
		
		// Preload posters
		add_action('wp_head', [__CLASS__, 'preload_video_poster'], 2);
		
		// Fetchpriority for LCP
		add_filter('wp_get_attachment_image_attributes', [__CLASS__, 'add_fetchpriority'], 10, 3);
		
		// Clear caches
		add_action('save_post_lh_video', [__CLASS__, 'clear_homepage_cache']);
		add_action('edited_lh_genre', [__CLASS__, 'clear_homepage_cache']);
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Performance', 'init']);
add_action('after_setup_theme', ['LH_Performance', 'register_hooks']);
