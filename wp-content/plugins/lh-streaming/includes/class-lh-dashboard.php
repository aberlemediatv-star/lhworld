<?php
/**
 * LH Streaming Admin Dashboard Widget
 * 
 * Provides an overview widget for the WordPress admin dashboard.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Dashboard {
	
	/**
	 * Initialize dashboard features
	 */
	public static function init() {
		add_action('wp_dashboard_setup', [__CLASS__, 'add_dashboard_widget']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_dashboard_styles']);
	}
	
	/**
	 * Add dashboard widget
	 */
	public static function add_dashboard_widget() {
		if (!current_user_can('edit_posts')) {
			return;
		}
		
		wp_add_dashboard_widget(
			'lh_streaming_dashboard',
			'🎬 LH Streaming Overview',
			[__CLASS__, 'render_dashboard_widget']
		);
	}
	
	/**
	 * Enqueue dashboard styles
	 */
	public static function enqueue_dashboard_styles($hook) {
		if ($hook !== 'index.php') {
			return;
		}
		
		wp_add_inline_style('dashboard', '
			#lh_streaming_dashboard .lh-stats-grid {
				display: grid;
				grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
				gap: 15px;
				margin-bottom: 20px;
			}
			#lh_streaming_dashboard .lh-stat-box {
				background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
				border-radius: 8px;
				padding: 15px;
				text-align: center;
				color: #fff;
			}
			#lh_streaming_dashboard .lh-stat-box.highlight {
				background: linear-gradient(135deg, #e50914 0%, #b20710 100%);
			}
			#lh_streaming_dashboard .lh-stat-number {
				font-size: 28px;
				font-weight: 700;
				line-height: 1.2;
			}
			#lh_streaming_dashboard .lh-stat-label {
				font-size: 11px;
				text-transform: uppercase;
				opacity: 0.8;
				margin-top: 5px;
			}
			#lh_streaming_dashboard .lh-quick-links {
				display: flex;
				flex-wrap: wrap;
				gap: 8px;
				margin-top: 15px;
			}
			#lh_streaming_dashboard .lh-quick-links a {
				display: inline-flex;
				align-items: center;
				gap: 5px;
				padding: 8px 12px;
				background: #f0f0f1;
				border-radius: 4px;
				text-decoration: none;
				font-size: 13px;
				transition: all 0.2s;
			}
			#lh_streaming_dashboard .lh-quick-links a:hover {
				background: #e50914;
				color: #fff;
			}
			#lh_streaming_dashboard .lh-section-title {
				font-size: 12px;
				text-transform: uppercase;
				color: #666;
				margin: 20px 0 10px;
				padding-bottom: 5px;
				border-bottom: 1px solid #eee;
			}
			#lh_streaming_dashboard .lh-recent-list {
				margin: 0;
				padding: 0;
				list-style: none;
			}
			#lh_streaming_dashboard .lh-recent-list li {
				display: flex;
				align-items: center;
				gap: 10px;
				padding: 8px 0;
				border-bottom: 1px solid #f0f0f1;
			}
			#lh_streaming_dashboard .lh-recent-list li:last-child {
				border-bottom: none;
			}
			#lh_streaming_dashboard .lh-recent-thumb {
				width: 40px;
				height: 60px;
				background: #1a1a2e;
				border-radius: 4px;
				object-fit: cover;
			}
			#lh_streaming_dashboard .lh-recent-info {
				flex: 1;
				min-width: 0;
			}
			#lh_streaming_dashboard .lh-recent-title {
				font-weight: 500;
				white-space: nowrap;
				overflow: hidden;
				text-overflow: ellipsis;
			}
			#lh_streaming_dashboard .lh-recent-meta {
				font-size: 11px;
				color: #666;
			}
			#lh_streaming_dashboard .lh-status-row {
				display: flex;
				justify-content: space-between;
				padding: 8px 0;
				border-bottom: 1px solid #f0f0f1;
			}
			#lh_streaming_dashboard .lh-status-row:last-child {
				border-bottom: none;
			}
			#lh_streaming_dashboard .lh-status-ok {
				color: #00a32a;
			}
			#lh_streaming_dashboard .lh-status-warn {
				color: #dba617;
			}
			#lh_streaming_dashboard .lh-status-error {
				color: #d63638;
			}
		');
	}
	
	/**
	 * Render dashboard widget
	 */
	public static function render_dashboard_widget() {
		$stats = self::get_stats();
		?>
		<div class="lh-stats-grid">
			<div class="lh-stat-box highlight">
				<div class="lh-stat-number"><?php echo esc_html($stats['total_videos']); ?></div>
				<div class="lh-stat-label">Videos</div>
			</div>
			<div class="lh-stat-box">
				<div class="lh-stat-number"><?php echo esc_html($stats['total_genres']); ?></div>
				<div class="lh-stat-label">Genres</div>
			</div>
			<div class="lh-stat-box">
				<div class="lh-stat-number"><?php echo esc_html($stats['total_views']); ?></div>
				<div class="lh-stat-label">Views</div>
			</div>
			<div class="lh-stat-box">
				<div class="lh-stat-number"><?php echo esc_html($stats['subscribers']); ?></div>
				<div class="lh-stat-label">Subscribers</div>
			</div>
		</div>
		
		<div class="lh-section-title">Quick Actions</div>
		<div class="lh-quick-links">
			<a href="<?php echo admin_url('post-new.php?post_type=lh_video'); ?>">
				<span class="dashicons dashicons-plus-alt"></span> Add Video
			</a>
			<a href="<?php echo admin_url('edit.php?post_type=lh_video'); ?>">
				<span class="dashicons dashicons-video-alt3"></span> All Videos
			</a>
			<a href="<?php echo admin_url('edit.php?post_type=lh_video&page=lh-tmdb-cache'); ?>">
				<span class="dashicons dashicons-images-alt2"></span> TMDB Cache
			</a>
			<a href="<?php echo admin_url('edit.php?post_type=lh_video&page=lh-streaming-settings'); ?>">
				<span class="dashicons dashicons-admin-settings"></span> Settings
			</a>
		</div>
		
		<?php if (!empty($stats['recent_videos'])): ?>
		<div class="lh-section-title">Recently Added</div>
		<ul class="lh-recent-list">
			<?php foreach ($stats['recent_videos'] as $video): ?>
			<li>
				<?php 
				$poster = '';
				if (class_exists('LH_Streaming_Plugin')) {
					$poster = LH_Streaming_Plugin::get_localized_poster_url($video->ID, 'w185');
				}
				?>
				<?php if ($poster): ?>
				<img src="<?php echo esc_url($poster); ?>" alt="" class="lh-recent-thumb">
				<?php else: ?>
				<div class="lh-recent-thumb"></div>
				<?php endif; ?>
				<div class="lh-recent-info">
					<div class="lh-recent-title">
						<a href="<?php echo get_edit_post_link($video->ID); ?>"><?php echo esc_html($video->post_title); ?></a>
					</div>
					<div class="lh-recent-meta">
						<?php echo human_time_diff(strtotime($video->post_date), current_time('timestamp')); ?> ago
						<?php 
						$views = get_post_meta($video->ID, '_lh_view_count', true);
						if ($views): ?>
						• <?php echo number_format_i18n($views); ?> views
						<?php endif; ?>
					</div>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
		
		<div class="lh-section-title">System Status</div>
		<div class="lh-status-list">
			<?php
			$cache_stats = class_exists('LH_TMDB_Cache') ? LH_TMDB_Cache::get_cache_stats() : null;
			$bunny_enabled = class_exists('LH_TMDB_Cache') && LH_TMDB_Cache::is_bunny_enabled();
			?>
			<div class="lh-status-row">
				<span>Image Cache</span>
				<?php if ($cache_stats && $cache_stats['posters'] > 0): ?>
				<span class="lh-status-ok">✓ <?php echo $cache_stats['posters']; ?> cached</span>
				<?php else: ?>
				<span class="lh-status-warn">⚠ Not cached</span>
				<?php endif; ?>
			</div>
			<div class="lh-status-row">
				<span>Bunny CDN</span>
				<?php if ($bunny_enabled): ?>
				<span class="lh-status-ok">✓ Enabled</span>
				<?php else: ?>
				<span class="lh-status-warn">○ Disabled</span>
				<?php endif; ?>
			</div>
			<div class="lh-status-row">
				<span>Languages</span>
				<span class="lh-status-ok">✓ <?php echo count(LH_Translations::SUPPORTED_LANGUAGES); ?> active</span>
			</div>
			<div class="lh-status-row">
				<span>Stripe</span>
				<?php if (get_option('lh_stripe_secret_key')): ?>
				<span class="lh-status-ok">✓ Configured</span>
				<?php else: ?>
				<span class="lh-status-warn">○ Not configured</span>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
	
	/**
	 * Get dashboard statistics
	 */
	private static function get_stats() {
		global $wpdb;
		
		// Cache stats for 5 minutes
		$cache_key = 'lh_dashboard_stats';
		$stats = get_transient($cache_key);
		
		if ($stats !== false) {
			return $stats;
		}
		
		$stats = [
			'total_videos' => 0,
			'total_genres' => 0,
			'total_views' => 0,
			'subscribers' => 0,
			'recent_videos' => [],
		];
		
		// Total videos
		$stats['total_videos'] = wp_count_posts('lh_video')->publish ?? 0;
		
		// Total genres
		$stats['total_genres'] = wp_count_terms(['taxonomy' => 'lh_genre', 'hide_empty' => true]);
		if (is_wp_error($stats['total_genres'])) {
			$stats['total_genres'] = 0;
		}
		
		// Total views
		$stats['total_views'] = $wpdb->get_var(
			"SELECT SUM(meta_value) FROM {$wpdb->postmeta} WHERE meta_key = '_lh_view_count'"
		) ?: 0;
		
		// Format large numbers
		if ($stats['total_views'] >= 1000000) {
			$stats['total_views'] = round($stats['total_views'] / 1000000, 1) . 'M';
		} elseif ($stats['total_views'] >= 1000) {
			$stats['total_views'] = round($stats['total_views'] / 1000, 1) . 'K';
		}
		
		// Subscribers (users with active subscription)
		$stats['subscribers'] = $wpdb->get_var(
			"SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} 
			WHERE meta_key = '_lh_subscription_status' AND meta_value = 'active'"
		) ?: 0;
		
		// Recent videos
		$stats['recent_videos'] = get_posts([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => 5,
			'orderby' => 'date',
			'order' => 'DESC',
		]);
		
		set_transient($cache_key, $stats, 5 * MINUTE_IN_SECONDS);
		
		return $stats;
	}
	
	/**
	 * Clear dashboard cache
	 */
	public static function clear_cache() {
		delete_transient('lh_dashboard_stats');
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Dashboard', 'init']);

// Clear cache when videos are updated
add_action('save_post_lh_video', ['LH_Dashboard', 'clear_cache']);
add_action('delete_post', ['LH_Dashboard', 'clear_cache']);
