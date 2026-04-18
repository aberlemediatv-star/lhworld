<?php
/**
 * LH Streaming Video Sitemap Generator
 * 
 * Generates Google-compliant video sitemaps for better SEO indexing.
 * Follows Google's Video Sitemap guidelines.
 * 
 * @package LH_Streaming
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Video_Sitemap {
	
	const SITEMAP_SLUG = 'video-sitemap.xml';
	const VIDEOS_PER_SITEMAP = 1000;
	
	/**
	 * Initialize the video sitemap functionality
	 */
	public static function init() {
		add_action('init', [__CLASS__, 'add_rewrite_rules']);
		add_action('template_redirect', [__CLASS__, 'render_sitemap']);
		add_filter('query_vars', [__CLASS__, 'add_query_vars']);
		
		// Ping search engines on video publish/update
		add_action('publish_lh_video', [__CLASS__, 'ping_search_engines']);
		add_action('save_post_lh_video', [__CLASS__, 'clear_sitemap_cache'], 10, 3);
	}
	
	/**
	 * Add rewrite rules for video sitemap
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule(
			'^video-sitemap\.xml$',
			'index.php?lh_video_sitemap=1',
			'top'
		);
		
		add_rewrite_rule(
			'^video-sitemap-([0-9]+)\.xml$',
			'index.php?lh_video_sitemap=1&lh_sitemap_page=$matches[1]',
			'top'
		);
	}
	
	/**
	 * Add query vars
	 */
	public static function add_query_vars($vars) {
		$vars[] = 'lh_video_sitemap';
		$vars[] = 'lh_sitemap_page';
		return $vars;
	}
	
	/**
	 * Render the video sitemap
	 */
	public static function render_sitemap() {
		if (!get_query_var('lh_video_sitemap')) {
			return;
		}
		
		$page = max(1, intval(get_query_var('lh_sitemap_page', 1)));
		
		// Check cache first
		$cache_key = 'lh_video_sitemap_' . $page;
		$cached = get_transient($cache_key);
		
		if ($cached !== false) {
			header('Content-Type: application/xml; charset=UTF-8');
			header('X-Robots-Tag: noindex, follow');
			echo $cached;
			exit;
		}
		
		$xml = self::generate_sitemap($page);
		
		// Cache for 1 hour
		set_transient($cache_key, $xml, HOUR_IN_SECONDS);
		
		header('Content-Type: application/xml; charset=UTF-8');
		header('X-Robots-Tag: noindex, follow');
		echo $xml;
		exit;
	}
	
	/**
	 * Generate the video sitemap XML
	 */
	private static function generate_sitemap($page = 1) {
		$offset = ($page - 1) * self::VIDEOS_PER_SITEMAP;
		
		$videos = get_posts([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => self::VIDEOS_PER_SITEMAP,
			'offset' => $offset,
			'orderby' => 'modified',
			'order' => 'DESC',
		]);
		
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		$xml .= '        xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
		
		foreach ($videos as $video) {
			$xml .= self::generate_video_entry($video);
		}
		
		$xml .= '</urlset>';
		
		return $xml;
	}
	
	/**
	 * Generate a single video entry
	 */
	private static function generate_video_entry($video) {
		$url = get_permalink($video->ID);
		$title = esc_html($video->post_title);
		$description = esc_html(wp_trim_words($video->post_content ?: $video->post_excerpt ?: $title, 160));
		
		// Get thumbnail
		$thumbnail = '';
		if (has_post_thumbnail($video->ID)) {
			$thumbnail = get_the_post_thumbnail_url($video->ID, 'large');
		}
		
		// Get TMDB data for additional info
		$tmdb_data = get_post_meta($video->ID, '_lh_tmdb_data', true);
		if (is_string($tmdb_data)) {
			$tmdb_data = json_decode($tmdb_data, true);
		}
		
		// Get video details
		$details = get_post_meta($video->ID, '_lh_video_details', true);
		if (is_string($details)) {
			$details = json_decode($details, true);
		}
		
		// Duration in seconds (from TMDB runtime in minutes)
		$duration = '';
		if (!empty($tmdb_data['runtime'])) {
			$duration = intval($tmdb_data['runtime']) * 60;
		}
		
		// Publication date
		$pub_date = get_the_date('c', $video);
		
		// Get genres
		$genres = wp_get_post_terms($video->ID, 'lh_genre', ['fields' => 'names']);
		$tags = is_array($genres) ? implode(', ', array_slice($genres, 0, 10)) : '';
		
		// Get video sources to determine content location
		$sources = get_post_meta($video->ID, '_lh_streaming_sources', true);
		if (is_string($sources)) {
			$sources = json_decode($sources, true);
		}
		
		$content_loc = '';
		$player_loc = $url;
		
		if (!empty($sources) && is_array($sources)) {
			$first_source = reset($sources);
			if (!empty($first_source['value'])) {
				if ($first_source['provider'] === 'youtube') {
					$vid = $first_source['value'];
					if (preg_match('/(?:v=|youtu\.be\/)([A-Za-z0-9_-]{11})/', $vid, $m)) {
						$vid = $m[1];
					}
					$player_loc = 'https://www.youtube.com/embed/' . $vid;
				} elseif ($first_source['provider'] === 'vimeo_token') {
					if (preg_match('/vimeo\.com\/(\d+)/', $first_source['value'], $m)) {
						$player_loc = 'https://player.vimeo.com/video/' . $m[1];
					}
				} elseif ($first_source['provider'] === 'bunny_hls') {
					$content_loc = $first_source['value'];
				}
			}
		}
		
		// Determine if video requires subscription
		$paywall = get_post_meta($video->ID, '_lh_streaming_paywall', true);
		$requires_subscription = ($paywall === 'subscribers_only') ? 'yes' : 'no';
		
		// Family friendly (default yes, could be enhanced with rating system)
		$family_friendly = 'yes';
		
		// Build XML entry
		$xml = "  <url>\n";
		$xml .= "    <loc>" . esc_url($url) . "</loc>\n";
		$xml .= "    <video:video>\n";
		
		if ($thumbnail) {
			$xml .= "      <video:thumbnail_loc>" . esc_url($thumbnail) . "</video:thumbnail_loc>\n";
		}
		
		$xml .= "      <video:title>" . $title . "</video:title>\n";
		$xml .= "      <video:description>" . $description . "</video:description>\n";
		
		if ($content_loc) {
			$xml .= "      <video:content_loc>" . esc_url($content_loc) . "</video:content_loc>\n";
		}
		
		$xml .= "      <video:player_loc>" . esc_url($player_loc) . "</video:player_loc>\n";
		
		if ($duration) {
			$xml .= "      <video:duration>" . intval($duration) . "</video:duration>\n";
		}
		
		$xml .= "      <video:publication_date>" . $pub_date . "</video:publication_date>\n";
		
		if ($tags) {
			$xml .= "      <video:tag>" . esc_html($tags) . "</video:tag>\n";
		}
		
		$xml .= "      <video:family_friendly>" . $family_friendly . "</video:family_friendly>\n";
		$xml .= "      <video:requires_subscription>" . $requires_subscription . "</video:requires_subscription>\n";
		$xml .= "      <video:live>no</video:live>\n";
		
		$xml .= "    </video:video>\n";
		$xml .= "  </url>\n";
		
		return $xml;
	}
	
	/**
	 * Generate sitemap index if we have multiple pages
	 */
	public static function generate_sitemap_index() {
		$total_videos = wp_count_posts('lh_video')->publish;
		$total_pages = ceil($total_videos / self::VIDEOS_PER_SITEMAP);
		
		if ($total_pages <= 1) {
			return self::generate_sitemap(1);
		}
		
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		
		for ($i = 1; $i <= $total_pages; $i++) {
			$xml .= "  <sitemap>\n";
			$xml .= "    <loc>" . home_url("/video-sitemap-{$i}.xml") . "</loc>\n";
			$xml .= "    <lastmod>" . date('c') . "</lastmod>\n";
			$xml .= "  </sitemap>\n";
		}
		
		$xml .= '</sitemapindex>';
		
		return $xml;
	}
	
	/**
	 * Clear sitemap cache when videos are updated
	 */
	public static function clear_sitemap_cache($post_id, $post = null, $update = false) {
		global $wpdb;
		
		// Delete all sitemap transients
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lh_video_sitemap_%'"
		);
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_lh_video_sitemap_%'"
		);
	}
	
	/**
	 * Ping search engines about sitemap update
	 */
	public static function ping_search_engines($post_id) {
		$sitemap_url = home_url('/video-sitemap.xml');
		
		// Ping Google
		wp_remote_get('https://www.google.com/ping?sitemap=' . urlencode($sitemap_url), [
			'blocking' => false,
			'timeout' => 3,
		]);
		
		// Ping Bing
		wp_remote_get('https://www.bing.com/ping?sitemap=' . urlencode($sitemap_url), [
			'blocking' => false,
			'timeout' => 3,
		]);
	}
	
	/**
	 * Get the video sitemap URL
	 */
	public static function get_sitemap_url() {
		return home_url('/video-sitemap.xml');
	}
	
	/**
	 * Add video sitemap to robots.txt
	 */
	public static function add_to_robots_txt($output, $public) {
		if ($public) {
			$output .= "\n# Video Sitemap\n";
			$output .= "Sitemap: " . self::get_sitemap_url() . "\n";
		}
		return $output;
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Video_Sitemap', 'init']);
add_filter('robots_txt', ['LH_Video_Sitemap', 'add_to_robots_txt'], 10, 2);
