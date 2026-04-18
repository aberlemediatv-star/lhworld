<?php
/**
 * LH CLI Commands
 * 
 * WP-CLI commands for LH Streaming plugin.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('WP_CLI')) {
	return;
}

class LH_CLI {
	
	/**
	 * List all videos
	 * 
	 * ## OPTIONS
	 * 
	 * [--format=<format>]
	 * : Output format (table, json, csv)
	 * ---
	 * default: table
	 * ---
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh videos list
	 *     wp lh videos list --format=json
	 * 
	 * @subcommand list
	 */
	public function list_videos($args, $assoc_args) {
		$format = isset($assoc_args['format']) ? $assoc_args['format'] : 'table';
		
		$videos = get_posts([
			'post_type' => 'lh_video',
			'posts_per_page' => -1,
			'post_status' => 'publish',
		]);
		
		$items = [];
		foreach ($videos as $video) {
			$items[] = [
				'ID' => $video->ID,
				'Title' => $video->post_title,
				'Paywall' => get_post_meta($video->ID, '_lh_paywall_type', true) ?: 'free',
				'Views' => get_post_meta($video->ID, '_lh_view_count', true) ?: 0,
				'Date' => $video->post_date,
			];
		}
		
		if (empty($items)) {
			WP_CLI::warning('No videos found.');
			return;
		}
		
		WP_CLI\Utils\format_items($format, $items, ['ID', 'Title', 'Paywall', 'Views', 'Date']);
	}
	
	/**
	 * Show video details
	 * 
	 * ## OPTIONS
	 * 
	 * <id>
	 * : Video ID
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh videos get 123
	 * 
	 * @subcommand get
	 */
	public function get_video($args, $assoc_args) {
		$video_id = intval($args[0]);
		$video = get_post($video_id);
		
		if (!$video || $video->post_type !== 'lh_video') {
			WP_CLI::error("Video not found: $video_id");
		}
		
		$sources = get_post_meta($video_id, '_lh_video_sources', true) ?: [];
		
		WP_CLI::line("ID: {$video->ID}");
		WP_CLI::line("Title: {$video->post_title}");
		WP_CLI::line("Status: {$video->post_status}");
		WP_CLI::line("Paywall: " . (get_post_meta($video_id, '_lh_paywall_type', true) ?: 'free'));
		WP_CLI::line("TMDB ID: " . (get_post_meta($video_id, '_lh_tmdb_id', true) ?: 'N/A'));
		WP_CLI::line("Views: " . (get_post_meta($video_id, '_lh_view_count', true) ?: 0));
		WP_CLI::line("Sources: " . count($sources));
		
		if (!empty($sources)) {
			WP_CLI::line("\nVideo Sources:");
			foreach ($sources as $i => $source) {
				WP_CLI::line("  [{$i}] {$source['type']} - {$source['lang']}");
			}
		}
	}
	
	/**
	 * Clear video cache
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh cache clear
	 * 
	 * @subcommand clear
	 */
	public function clear_cache($args, $assoc_args) {
		global $wpdb;
		
		// Clear transients
		$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_lh_%'");
		$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_lh_%'");
		
		// Clear object cache if available
		if (function_exists('wp_cache_flush')) {
			wp_cache_flush();
		}
		
		WP_CLI::success('Cache cleared successfully.');
	}
	
	/**
	 * Show subscription stats
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh stats subscriptions
	 * 
	 * @subcommand subscriptions
	 */
	public function stats_subscriptions($args, $assoc_args) {
		global $wpdb;
		
		$total_users = count_users()['total_users'];
		$active_subs = $wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = '_lh_stripe_subscription_id' AND meta_value != ''") ?: 0;
		$new_users_week = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
		
		WP_CLI::line("Total Users: $total_users");
		WP_CLI::line("Active Subscriptions: $active_subs");
		WP_CLI::line("New Users (7 days): $new_users_week");
		WP_CLI::line("Conversion Rate: " . ($total_users > 0 ? round(($active_subs / $total_users) * 100, 2) : 0) . "%");
	}
	
	/**
	 * Show video stats
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh stats videos
	 * 
	 * @subcommand videos
	 */
	public function stats_videos($args, $assoc_args) {
		global $wpdb;
		
		$total_videos = wp_count_posts('lh_video')->publish;
		$total_views = $wpdb->get_var("SELECT SUM(meta_value) FROM {$wpdb->postmeta} WHERE meta_key = '_lh_view_count'") ?: 0;
		$genres = wp_count_terms('lh_genre');
		
		WP_CLI::line("Total Videos: $total_videos");
		WP_CLI::line("Total Views: $total_views");
		WP_CLI::line("Genres: $genres");
		
		// Top 5 videos
		$top_videos = $wpdb->get_results("
			SELECT p.ID, p.post_title, pm.meta_value as views 
			FROM {$wpdb->posts} p 
			JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_lh_view_count'
			WHERE p.post_type = 'lh_video' AND p.post_status = 'publish'
			ORDER BY CAST(pm.meta_value AS UNSIGNED) DESC
			LIMIT 5
		");
		
		if (!empty($top_videos)) {
			WP_CLI::line("\nTop 5 Videos:");
			foreach ($top_videos as $v) {
				WP_CLI::line("  [{$v->ID}] {$v->post_title} - {$v->views} views");
			}
		}
	}
	
	/**
	 * Import video from TMDB
	 * 
	 * ## OPTIONS
	 * 
	 * <tmdb_id>
	 * : TMDB Movie ID
	 * 
	 * [--type=<type>]
	 * : Content type (movie or tv)
	 * ---
	 * default: movie
	 * ---
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh import tmdb 550
	 *     wp lh import tmdb 1399 --type=tv
	 * 
	 * @subcommand tmdb
	 */
	public function import_tmdb($args, $assoc_args) {
		$tmdb_id = intval($args[0]);
		$type = isset($assoc_args['type']) ? $assoc_args['type'] : 'movie';
		
		$api_key = get_option('lh_streaming_tmdb_api_key');
		if (empty($api_key)) {
			WP_CLI::error('TMDB API key not configured. Set it in Settings.');
		}
		
		$url = "https://api.themoviedb.org/3/{$type}/{$tmdb_id}?api_key={$api_key}&language=en-US";
		$response = wp_remote_get($url);
		
		if (is_wp_error($response)) {
			WP_CLI::error('Failed to fetch from TMDB: ' . $response->get_error_message());
		}
		
		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (empty($data) || isset($data['success']) && !$data['success']) {
			WP_CLI::error('TMDB returned an error: ' . ($data['status_message'] ?? 'Unknown'));
		}
		
		$title = $type === 'movie' ? $data['title'] : $data['name'];
		
		// Create post
		$post_id = wp_insert_post([
			'post_type' => 'lh_video',
			'post_title' => $title,
			'post_content' => $data['overview'] ?? '',
			'post_status' => 'draft',
		]);
		
		if (is_wp_error($post_id)) {
			WP_CLI::error('Failed to create video: ' . $post_id->get_error_message());
		}
		
		// Save metadata
		update_post_meta($post_id, '_lh_tmdb_id', $tmdb_id);
		update_post_meta($post_id, '_lh_content_type', $type);
		
		if (!empty($data['poster_path'])) {
			update_post_meta($post_id, '_lh_poster_url', 'https://image.tmdb.org/t/p/w500' . $data['poster_path']);
		}
		
		WP_CLI::success("Created video '{$title}' (ID: {$post_id}) - Status: draft");
		WP_CLI::line("Edit: " . admin_url("post.php?post={$post_id}&action=edit"));
	}
	
	/**
	 * Generate JWT token for user
	 * 
	 * ## OPTIONS
	 * 
	 * <user_id>
	 * : User ID
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh auth token 1
	 * 
	 * @subcommand token
	 */
	public function generate_token($args, $assoc_args) {
		$user_id = intval($args[0]);
		$user = get_user_by('ID', $user_id);
		
		if (!$user) {
			WP_CLI::error("User not found: $user_id");
		}
		
		if (class_exists('LH_API')) {
			$token = LH_API::generate_jwt_token($user_id);
			WP_CLI::success("Token generated for user: {$user->user_login}");
			WP_CLI::line($token);
		} else {
			WP_CLI::error('LH_API class not available');
		}
	}
	
	/**
	 * Show system health
	 * 
	 * ## EXAMPLES
	 * 
	 *     wp lh health check
	 * 
	 * @subcommand check
	 */
	public function health_check($args, $assoc_args) {
		$checks = [];
		
		// Database tables
		global $wpdb;
		$tables = ['lh_analytics', 'lh_subscription_plans', 'lh_logs'];
		foreach ($tables as $table) {
			$exists = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}{$table}'") !== null;
			$checks[] = [
				'Check' => "Table: {$table}",
				'Status' => $exists ? '✅ OK' : '❌ Missing',
			];
		}
		
		// API Keys
		$api_keys = [
			'TMDB' => get_option('lh_streaming_tmdb_api_key'),
			'Stripe' => get_option('lh_streaming_stripe_secret_key'),
			'Bunny' => get_option('lh_streaming_bunny_api_key'),
		];
		foreach ($api_keys as $name => $key) {
			$checks[] = [
				'Check' => "API Key: {$name}",
				'Status' => !empty($key) ? '✅ Configured' : '⚠️ Not set',
			];
		}
		
		// JWT Secret
		$jwt_secret = get_option('lh_streaming_jwt_secret');
		$checks[] = [
			'Check' => 'JWT Secret',
			'Status' => !empty($jwt_secret) ? '✅ OK' : '❌ Missing',
		];
		
		// Video count
		$video_count = wp_count_posts('lh_video')->publish;
		$checks[] = [
			'Check' => 'Published Videos',
			'Status' => $video_count > 0 ? "✅ {$video_count} videos" : '⚠️ No videos',
		];
		
		WP_CLI\Utils\format_items('table', $checks, ['Check', 'Status']);
	}
}

// Register commands
WP_CLI::add_command('lh videos', 'LH_CLI');
WP_CLI::add_command('lh cache', 'LH_CLI');
WP_CLI::add_command('lh stats', 'LH_CLI');
WP_CLI::add_command('lh import', 'LH_CLI');
WP_CLI::add_command('lh auth', 'LH_CLI');
WP_CLI::add_command('lh health', 'LH_CLI');
