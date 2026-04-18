<?php
/**
 * LH Logger
 * 
 * Centralized logging system for debugging and monitoring.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Logger {
	
	const LOG_TABLE = 'lh_logs';
	const MAX_LOGS = 10000;
	
	const LEVEL_DEBUG = 'debug';
	const LEVEL_INFO = 'info';
	const LEVEL_WARNING = 'warning';
	const LEVEL_ERROR = 'error';
	const LEVEL_CRITICAL = 'critical';
	
	/**
	 * Initialize logger
	 */
	public static function init() {
		add_action('init', [__CLASS__, 'maybe_create_table']);
		add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
		add_action('wp_ajax_lh_clear_logs', [__CLASS__, 'ajax_clear_logs']);
		
		// Schedule cleanup
		if (!wp_next_scheduled('lh_cleanup_logs')) {
			wp_schedule_event(time(), 'daily', 'lh_cleanup_logs');
		}
		add_action('lh_cleanup_logs', [__CLASS__, 'cleanup_old_logs']);
	}
	
	/**
	 * Create logs table if not exists
	 */
	public static function maybe_create_table() {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
			$charset = $wpdb->get_charset_collate();
			$sql = "CREATE TABLE $table (
				id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
				level VARCHAR(20) NOT NULL DEFAULT 'info',
				context VARCHAR(100) NOT NULL DEFAULT 'general',
				message TEXT NOT NULL,
				data LONGTEXT,
				user_id BIGINT UNSIGNED DEFAULT 0,
				ip_address VARCHAR(45),
				created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
				INDEX idx_level (level),
				INDEX idx_context (context),
				INDEX idx_created (created_at)
			) $charset;";
			
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta($sql);
		}
	}
	
	/**
	 * Log a message
	 */
	public static function log($message, $level = self::LEVEL_INFO, $context = 'general', $data = null) {
		global $wpdb;
		
		// Skip debug logs in production unless enabled
		if ($level === self::LEVEL_DEBUG && !defined('WP_DEBUG') || !WP_DEBUG) {
			return;
		}
		
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		$wpdb->insert($table, [
			'level' => $level,
			'context' => $context,
			'message' => $message,
			'data' => $data ? wp_json_encode($data) : null,
			'user_id' => get_current_user_id(),
			'ip_address' => self::get_client_ip(),
			'created_at' => current_time('mysql'),
		]);
		
		// Also log to error_log for critical errors
		if ($level === self::LEVEL_CRITICAL || $level === self::LEVEL_ERROR) {
			error_log("[LH Streaming] [$level] [$context] $message");
		}
	}
	
	/**
	 * Shorthand methods
	 */
	public static function debug($message, $context = 'general', $data = null) {
		self::log($message, self::LEVEL_DEBUG, $context, $data);
	}
	
	public static function info($message, $context = 'general', $data = null) {
		self::log($message, self::LEVEL_INFO, $context, $data);
	}
	
	public static function warning($message, $context = 'general', $data = null) {
		self::log($message, self::LEVEL_WARNING, $context, $data);
	}
	
	public static function error($message, $context = 'general', $data = null) {
		self::log($message, self::LEVEL_ERROR, $context, $data);
	}
	
	public static function critical($message, $context = 'general', $data = null) {
		self::log($message, self::LEVEL_CRITICAL, $context, $data);
	}
	
	/**
	 * Get logs with filtering
	 */
	public static function get_logs($args = []) {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		$defaults = [
			'level' => null,
			'context' => null,
			'limit' => 100,
			'offset' => 0,
			'order' => 'DESC',
		];
		$args = wp_parse_args($args, $defaults);
		
		$where = '1=1';
		if ($args['level']) {
			$where .= $wpdb->prepare(' AND level = %s', $args['level']);
		}
		if ($args['context']) {
			$where .= $wpdb->prepare(' AND context = %s', $args['context']);
		}
		
		$order = $args['order'] === 'ASC' ? 'ASC' : 'DESC';
		$limit = intval($args['limit']);
		$offset = intval($args['offset']);
		
		return $wpdb->get_results(
			"SELECT * FROM $table WHERE $where ORDER BY created_at $order LIMIT $limit OFFSET $offset"
		);
	}
	
	/**
	 * Get log counts by level
	 */
	public static function get_counts() {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		$results = $wpdb->get_results(
			"SELECT level, COUNT(*) as count FROM $table GROUP BY level"
		);
		
		$counts = [
			'debug' => 0,
			'info' => 0,
			'warning' => 0,
			'error' => 0,
			'critical' => 0,
			'total' => 0,
		];
		
		foreach ($results as $row) {
			$counts[$row->level] = intval($row->count);
			$counts['total'] += intval($row->count);
		}
		
		return $counts;
	}
	
	/**
	 * Clear all logs
	 */
	public static function clear_logs($level = null) {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		if ($level) {
			$wpdb->delete($table, ['level' => $level]);
		} else {
			$wpdb->query("TRUNCATE TABLE $table");
		}
	}
	
	/**
	 * Cleanup old logs (keep last MAX_LOGS)
	 */
	public static function cleanup_old_logs() {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE;
		
		$count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
		if ($count > self::MAX_LOGS) {
			$delete_count = $count - self::MAX_LOGS;
			$wpdb->query("DELETE FROM $table ORDER BY created_at ASC LIMIT $delete_count");
		}
		
		// Also delete logs older than 30 days
		$wpdb->query("DELETE FROM $table WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
	}
	
	/**
	 * Get client IP
	 */
	private static function get_client_ip() {
		$headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
		foreach ($headers as $header) {
			if (!empty($_SERVER[$header])) {
				$ip = $_SERVER[$header];
				if (strpos($ip, ',') !== false) {
					$ip = trim(explode(',', $ip)[0]);
				}
				if (filter_var($ip, FILTER_VALIDATE_IP)) {
					return $ip;
				}
			}
		}
		return '127.0.0.1';
	}
	
	/**
	 * Add admin menu
	 */
	public static function add_admin_menu() {
		add_submenu_page(
			'lh-streaming',
			'System Logs',
			'📋 Logs',
			'manage_options',
			'lh-streaming-logs',
			[__CLASS__, 'render_logs_page']
		);
	}
	
	/**
	 * Render logs page
	 */
	public static function render_logs_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		$level_filter = isset($_GET['level']) ? sanitize_text_field($_GET['level']) : null;
		$context_filter = isset($_GET['context']) ? sanitize_text_field($_GET['context']) : null;
		$page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
		$per_page = 50;
		
		$logs = self::get_logs([
			'level' => $level_filter,
			'context' => $context_filter,
			'limit' => $per_page,
			'offset' => ($page - 1) * $per_page,
		]);
		
		$counts = self::get_counts();
		?>
		<div class="wrap">
			<h1>📋 System Logs</h1>
			
			<div style="margin: 20px 0; display: flex; gap: 10px; align-items: center;">
				<a href="?page=lh-streaming-logs" class="button <?php echo !$level_filter ? 'button-primary' : ''; ?>">
					All (<?php echo $counts['total']; ?>)
				</a>
				<a href="?page=lh-streaming-logs&level=error" class="button <?php echo $level_filter === 'error' ? 'button-primary' : ''; ?>" style="color: #dc3232;">
					Errors (<?php echo $counts['error']; ?>)
				</a>
				<a href="?page=lh-streaming-logs&level=warning" class="button <?php echo $level_filter === 'warning' ? 'button-primary' : ''; ?>" style="color: #ffb900;">
					Warnings (<?php echo $counts['warning']; ?>)
				</a>
				<a href="?page=lh-streaming-logs&level=info" class="button <?php echo $level_filter === 'info' ? 'button-primary' : ''; ?>">
					Info (<?php echo $counts['info']; ?>)
				</a>
				
				<span style="margin-left: auto;">
					<button type="button" class="button" id="lh-clear-logs" style="color: #dc3232;">
						🗑️ Clear All Logs
					</button>
				</span>
			</div>
			
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th style="width: 150px;">Time</th>
						<th style="width: 80px;">Level</th>
						<th style="width: 100px;">Context</th>
						<th>Message</th>
						<th style="width: 100px;">User</th>
						<th style="width: 120px;">IP</th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($logs)) : ?>
						<tr><td colspan="6" style="text-align: center; padding: 20px;">No logs found.</td></tr>
					<?php else : ?>
						<?php foreach ($logs as $log) : ?>
							<tr>
								<td><small><?php echo esc_html($log->created_at); ?></small></td>
								<td>
									<?php
									$badge_colors = [
										'debug' => '#999',
										'info' => '#0073aa',
										'warning' => '#ffb900',
										'error' => '#dc3232',
										'critical' => '#8b0000',
									];
									$color = $badge_colors[$log->level] ?? '#999';
									?>
									<span style="background: <?php echo $color; ?>; color: #fff; padding: 2px 8px; border-radius: 3px; font-size: 11px; text-transform: uppercase;">
										<?php echo esc_html($log->level); ?>
									</span>
								</td>
								<td><code><?php echo esc_html($log->context); ?></code></td>
								<td>
									<?php echo esc_html($log->message); ?>
									<?php if ($log->data) : ?>
										<br><small style="color: #666;"><code><?php echo esc_html(substr($log->data, 0, 200)); ?><?php echo strlen($log->data) > 200 ? '...' : ''; ?></code></small>
									<?php endif; ?>
								</td>
								<td><?php echo $log->user_id ? esc_html($log->user_id) : '-'; ?></td>
								<td><small><?php echo esc_html($log->ip_address); ?></small></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		
		<script>
		jQuery(function($) {
			$('#lh-clear-logs').on('click', function() {
				if (confirm('Are you sure you want to clear all logs?')) {
					$.post(ajaxurl, { action: 'lh_clear_logs' }, function(res) {
						if (res.success) {
							location.reload();
						} else {
							alert('Error clearing logs');
						}
					});
				}
			});
		});
		</script>
		<?php
	}
	
	/**
	 * AJAX: Clear logs
	 */
	public static function ajax_clear_logs() {
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		self::clear_logs();
		wp_send_json_success();
	}
}
