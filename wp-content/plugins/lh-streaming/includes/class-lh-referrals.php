<?php
/**
 * LH Referrals
 * 
 * Referral system for user growth.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Referrals {
	
	const REFERRAL_CODE_META = '_lh_referral_code';
	const REFERRED_BY_META = '_lh_referred_by';
	const REFERRAL_COUNT_META = '_lh_referral_count';
	const REFERRAL_REWARD_DAYS = 7;
	
	/**
	 * Initialize
	 */
	public static function init() {
		add_action('user_register', [__CLASS__, 'process_referral']);
		add_action('rest_api_init', [__CLASS__, 'register_routes']);
		add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
		add_shortcode('lh_referral', [__CLASS__, 'shortcode_referral']);
	}
	
	/**
	 * Generate unique referral code for user
	 */
	public static function get_referral_code($user_id) {
		$code = get_user_meta($user_id, self::REFERRAL_CODE_META, true);
		
		if (empty($code)) {
			$code = self::generate_code($user_id);
			update_user_meta($user_id, self::REFERRAL_CODE_META, $code);
		}
		
		return $code;
	}
	
	/**
	 * Generate unique code
	 */
	private static function generate_code($user_id) {
		$user = get_userdata($user_id);
		$base = $user ? sanitize_title($user->display_name) : 'user';
		$base = substr($base, 0, 10);
		$suffix = substr(md5($user_id . time()), 0, 4);
		return strtoupper($base . $suffix);
	}
	
	/**
	 * Get referral URL
	 */
	public static function get_referral_url($user_id) {
		$code = self::get_referral_code($user_id);
		return add_query_arg('ref', $code, home_url('/register/'));
	}
	
	/**
	 * Process referral on registration
	 */
	public static function process_referral($user_id) {
		// Check for referral code in cookie or session
		$ref_code = isset($_COOKIE['lh_ref']) ? sanitize_text_field($_COOKIE['lh_ref']) : '';
		
		if (empty($ref_code) && isset($_GET['ref'])) {
			$ref_code = sanitize_text_field($_GET['ref']);
		}
		
		if (empty($ref_code)) {
			return;
		}
		
		// Find referrer
		$referrer = self::get_user_by_code($ref_code);
		if (!$referrer || $referrer->ID === $user_id) {
			return;
		}
		
		// Save referral relationship
		update_user_meta($user_id, self::REFERRED_BY_META, $referrer->ID);
		
		// Increment referrer's count
		$count = intval(get_user_meta($referrer->ID, self::REFERRAL_COUNT_META, true));
		update_user_meta($referrer->ID, self::REFERRAL_COUNT_META, $count + 1);
		
		// Award referrer with free days
		self::award_free_days($referrer->ID, self::REFERRAL_REWARD_DAYS);
		
		// Send notification email
		$new_user = get_userdata($user_id);
		if (class_exists('LH_Streaming_Emails')) {
			LH_Streaming_Emails::send_referral_reward($referrer->ID, $new_user->display_name, self::REFERRAL_REWARD_DAYS);
		}
		
		// Clear cookie
		setcookie('lh_ref', '', time() - 3600, '/');
		
		// Log
		if (class_exists('LH_Logger')) {
			LH_Logger::info("Referral processed: User {$user_id} referred by {$referrer->ID}", 'referrals');
		}
	}
	
	/**
	 * Get user by referral code
	 */
	public static function get_user_by_code($code) {
		$users = get_users([
			'meta_key' => self::REFERRAL_CODE_META,
			'meta_value' => strtoupper($code),
			'number' => 1,
		]);
		
		return !empty($users) ? $users[0] : null;
	}
	
	/**
	 * Award free subscription days
	 */
	public static function award_free_days($user_id, $days) {
		$current_end = get_user_meta($user_id, '_lh_subscription_end', true);
		
		if (empty($current_end) || $current_end < time()) {
			$current_end = time();
		}
		
		$new_end = $current_end + ($days * DAY_IN_SECONDS);
		update_user_meta($user_id, '_lh_subscription_end', $new_end);
		
		// Track total bonus days
		$total_bonus = intval(get_user_meta($user_id, '_lh_bonus_days', true));
		update_user_meta($user_id, '_lh_bonus_days', $total_bonus + $days);
	}
	
	/**
	 * Get referral stats for user
	 */
	public static function get_stats($user_id) {
		return [
			'code' => self::get_referral_code($user_id),
			'url' => self::get_referral_url($user_id),
			'count' => intval(get_user_meta($user_id, self::REFERRAL_COUNT_META, true)),
			'bonus_days' => intval(get_user_meta($user_id, '_lh_bonus_days', true)),
			'reward_per_referral' => self::REFERRAL_REWARD_DAYS,
		];
	}
	
	/**
	 * Get referrals made by user
	 */
	public static function get_referrals($user_id, $limit = 10) {
		$users = get_users([
			'meta_key' => self::REFERRED_BY_META,
			'meta_value' => $user_id,
			'number' => $limit,
			'orderby' => 'registered',
			'order' => 'DESC',
		]);
		
		$referrals = [];
		foreach ($users as $user) {
			$referrals[] = [
				'id' => $user->ID,
				'name' => $user->display_name,
				'email' => $user->user_email,
				'date' => $user->user_registered,
			];
		}
		
		return $referrals;
	}
	
	/**
	 * Register REST routes
	 */
	public static function register_routes() {
		register_rest_route('lh-streaming/v1', '/referral/stats', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_get_stats'],
			'permission_callback' => function() {
				return is_user_logged_in();
			},
		]);
		
		register_rest_route('lh-streaming/v1', '/referral/validate', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_validate_code'],
			'permission_callback' => '__return_true',
		]);
	}
	
	/**
	 * API: Get referral stats
	 */
	public static function api_get_stats($request) {
		$user_id = get_current_user_id();
		return new WP_REST_Response(self::get_stats($user_id), 200);
	}
	
	/**
	 * API: Validate referral code
	 */
	public static function api_validate_code($request) {
		$code = $request->get_param('code');
		
		if (empty($code)) {
			return new WP_REST_Response(['valid' => false], 200);
		}
		
		$user = self::get_user_by_code($code);
		
		if ($user) {
			// Set cookie for later
			setcookie('lh_ref', strtoupper($code), time() + (7 * DAY_IN_SECONDS), '/');
		}
		
		return new WP_REST_Response([
			'valid' => $user !== null,
			'referrer' => $user ? $user->display_name : null,
		], 200);
	}
	
	/**
	 * Shortcode: Referral widget
	 */
	public static function shortcode_referral($atts) {
		if (!is_user_logged_in()) {
			return '<p>' . __('Please log in to see your referral link.', 'lh-streaming') . '</p>';
		}
		
		$user_id = get_current_user_id();
		$stats = self::get_stats($user_id);
		
		ob_start();
		?>
		<div class="lh-referral-widget" style="background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); border-radius: 12px; padding: 30px; color: #fff; max-width: 500px;">
			<h3 style="margin: 0 0 20px; font-size: 24px;">🎁 Invite Friends, Get Rewards!</h3>
			<p style="color: #b3b3b3; margin-bottom: 20px;">
				Share your referral link and earn <strong style="color: #e50914;"><?php echo $stats['reward_per_referral']; ?> free days</strong> for each friend who signs up!
			</p>
			
			<div style="background: rgba(255,255,255,0.1); border-radius: 8px; padding: 15px; margin-bottom: 20px;">
				<label style="display: block; font-size: 12px; color: #808080; margin-bottom: 5px;">Your Referral Link:</label>
				<div style="display: flex; gap: 10px;">
					<input type="text" id="lh-ref-url" value="<?php echo esc_url($stats['url']); ?>" readonly 
						style="flex: 1; background: #222; border: 1px solid #333; color: #fff; padding: 10px; border-radius: 4px; font-size: 14px;">
					<button type="button" onclick="navigator.clipboard.writeText(document.getElementById('lh-ref-url').value); this.textContent='Copied!';" 
						style="background: #e50914; color: #fff; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; font-weight: 600;">
						Copy
					</button>
				</div>
			</div>
			
			<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
				<div style="background: rgba(255,255,255,0.05); border-radius: 8px; padding: 15px; text-align: center;">
					<div style="font-size: 32px; font-weight: bold; color: #e50914;"><?php echo $stats['count']; ?></div>
					<div style="font-size: 12px; color: #808080;">Friends Invited</div>
				</div>
				<div style="background: rgba(255,255,255,0.05); border-radius: 8px; padding: 15px; text-align: center;">
					<div style="font-size: 32px; font-weight: bold; color: #4CAF50;"><?php echo $stats['bonus_days']; ?></div>
					<div style="font-size: 12px; color: #808080;">Free Days Earned</div>
				</div>
			</div>
			
			<div style="margin-top: 20px; display: flex; gap: 10px; justify-content: center;">
				<a href="https://twitter.com/intent/tweet?text=<?php echo urlencode('Join me on ' . get_bloginfo('name') . '! ' . $stats['url']); ?>" target="_blank" 
					style="background: #1DA1F2; color: #fff; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-size: 14px;">
					Share on Twitter
				</a>
				<a href="https://wa.me/?text=<?php echo urlencode('Join me on ' . get_bloginfo('name') . '! ' . $stats['url']); ?>" target="_blank"
					style="background: #25D366; color: #fff; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-size: 14px;">
					Share on WhatsApp
				</a>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
	
	/**
	 * Add admin menu
	 */
	public static function add_admin_menu() {
		add_submenu_page(
			'lh-streaming',
			'Referrals',
			'🔗 Referrals',
			'manage_options',
			'lh-streaming-referrals',
			[__CLASS__, 'render_admin_page']
		);
	}
	
	/**
	 * Render admin page
	 */
	public static function render_admin_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		global $wpdb;
		
		// Get top referrers
		$top_referrers = $wpdb->get_results("
			SELECT u.ID, u.display_name, u.user_email, 
				   COALESCE(m.meta_value, 0) as referral_count,
				   COALESCE(b.meta_value, 0) as bonus_days
			FROM {$wpdb->users} u
			LEFT JOIN {$wpdb->usermeta} m ON u.ID = m.user_id AND m.meta_key = '_lh_referral_count'
			LEFT JOIN {$wpdb->usermeta} b ON u.ID = b.user_id AND b.meta_key = '_lh_bonus_days'
			WHERE m.meta_value > 0
			ORDER BY CAST(m.meta_value AS UNSIGNED) DESC
			LIMIT 20
		");
		
		// Total stats
		$total_referrals = $wpdb->get_var("SELECT SUM(meta_value) FROM {$wpdb->usermeta} WHERE meta_key = '_lh_referral_count'") ?: 0;
		$total_bonus_days = $wpdb->get_var("SELECT SUM(meta_value) FROM {$wpdb->usermeta} WHERE meta_key = '_lh_bonus_days'") ?: 0;
		$users_with_referrals = $wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = '_lh_referral_count' AND meta_value > 0") ?: 0;
		?>
		<div class="wrap">
			<h1>🔗 Referral Program</h1>
			
			<div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin: 20px 0;">
				<div class="card" style="padding: 20px; text-align: center;">
					<div style="font-size: 36px; font-weight: bold; color: #0073aa;"><?php echo number_format($total_referrals); ?></div>
					<div style="color: #666;">Total Referrals</div>
				</div>
				<div class="card" style="padding: 20px; text-align: center;">
					<div style="font-size: 36px; font-weight: bold; color: #4CAF50;"><?php echo number_format($total_bonus_days); ?></div>
					<div style="color: #666;">Bonus Days Awarded</div>
				</div>
				<div class="card" style="padding: 20px; text-align: center;">
					<div style="font-size: 36px; font-weight: bold; color: #ff9800;"><?php echo number_format($users_with_referrals); ?></div>
					<div style="color: #666;">Active Referrers</div>
				</div>
			</div>
			
			<div class="card" style="padding: 20px;">
				<h2>Top Referrers</h2>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th>Rank</th>
							<th>User</th>
							<th>Email</th>
							<th>Referrals</th>
							<th>Bonus Days</th>
						</tr>
					</thead>
					<tbody>
						<?php if (empty($top_referrers)) : ?>
							<tr><td colspan="5" style="text-align: center;">No referrals yet.</td></tr>
						<?php else : ?>
							<?php foreach ($top_referrers as $i => $referrer) : ?>
								<tr>
									<td><?php echo $i + 1; ?></td>
									<td><strong><?php echo esc_html($referrer->display_name); ?></strong></td>
									<td><?php echo esc_html($referrer->user_email); ?></td>
									<td><span style="background: #0073aa; color: #fff; padding: 2px 8px; border-radius: 3px;"><?php echo intval($referrer->referral_count); ?></span></td>
									<td><span style="background: #4CAF50; color: #fff; padding: 2px 8px; border-radius: 3px;"><?php echo intval($referrer->bonus_days); ?> days</span></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			
			<div class="card" style="padding: 20px; margin-top: 20px;">
				<h2>Settings</h2>
				<p><strong>Reward per referral:</strong> <?php echo self::REFERRAL_REWARD_DAYS; ?> days</p>
				<p><strong>Shortcode:</strong> <code>[lh_referral]</code> - Display referral widget on any page</p>
			</div>
		</div>
		<?php
	}
}

LH_Referrals::init();
