<?php
/**
 * LH Streaming Emails Class
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Streaming_Emails {

	public static function get_email_template($content, $title = '') {
		$site_name = get_bloginfo('name');
		$site_url = home_url();
		$logo = get_option('lh_streaming_site_logo');
		
		$header_img = $logo ? '<img src="' . esc_url($logo) . '" alt="' . esc_attr($site_name) . '" style="max-height:50px;margin-bottom:20px;">' : '<h1 style="color:#e50914;margin:0 0 20px;">' . esc_html($site_name) . '</h1>';
		
		return '<!DOCTYPE html>
		<html>
		<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
		<body style="margin:0;padding:0;background:#141414;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;">
			<div style="max-width:600px;margin:0 auto;padding:40px 20px;">
				<div style="background:#1a1a1a;border-radius:8px;padding:40px;color:#fff;">
					' . $header_img . '
					' . ($title ? '<h2 style="color:#fff;margin:0 0 20px;font-size:24px;">' . esc_html($title) . '</h2>' : '') . '
					<div style="color:#b3b3b3;line-height:1.6;font-size:16px;">
						' . $content . '
					</div>
				</div>
				<div style="text-align:center;padding:20px;color:#666;font-size:12px;">
					<p>&copy; ' . date('Y') . ' ' . esc_html($site_name) . '</p>
					<p><a href="' . esc_url($site_url) . '" style="color:#e50914;">' . esc_html($site_url) . '</a></p>
				</div>
			</div>
		</body>
		</html>';
	}

	public static function send_welcome_email($user_id) {
		$user = get_userdata($user_id);
		if (!$user) return;

		$site_name = get_bloginfo('name');
		$login_url = wp_login_url();
		$videos_url = get_post_type_archive_link('lh_video');

		$content = '
			<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
			<p>Welcome to ' . esc_html($site_name) . '! Your account has been created successfully.</p>
			<p>You now have access to our streaming platform. Start exploring our video library today!</p>
			<div style="margin:30px 0;">
				<a href="' . esc_url($videos_url) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">Browse Videos</a>
			</div>
			<p style="color:#808080;font-size:14px;">If you have any questions, feel free to contact our support team.</p>
		';

		$subject = 'Welcome to ' . $site_name . '!';
		wp_mail($user->user_email, $subject, self::get_email_template($content, 'Welcome!'));
	}

	public static function send_subscription_email($user_id, $plan_name, $type = 'confirmed') {
		$user = get_userdata($user_id);
		if (!$user) return;

		$site_name = get_bloginfo('name');
		$account_url = home_url('/account/');

		if ($type === 'confirmed') {
			$title = 'Subscription Confirmed';
			$content = '
				<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
				<p>Thank you for subscribing to ' . esc_html($site_name) . '!</p>
				<p>Your <strong style="color:#fff;">' . esc_html($plan_name) . '</strong> subscription is now active.</p>
				<p>You now have unlimited access to all our premium content.</p>
				<div style="margin:30px 0;">
					<a href="' . esc_url($account_url) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">Manage Account</a>
				</div>
			';
			$subject = 'Subscription Confirmed - ' . $site_name;
		} else {
			$title = 'Subscription Cancelled';
			$content = '
				<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
				<p>Your subscription to ' . esc_html($site_name) . ' has been cancelled.</p>
				<p>You will continue to have access until the end of your current billing period.</p>
				<p>We hope to see you again soon!</p>
				<div style="margin:30px 0;">
					<a href="' . esc_url(home_url('/subscribe/')) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">Resubscribe</a>
				</div>
			';
			$subject = 'Subscription Cancelled - ' . $site_name;
		}

		wp_mail($user->user_email, $subject, self::get_email_template($content, $title));
	}
	
	/**
	 * Send password reset email
	 */
	public static function send_password_reset($user_id, $reset_link) {
		$user = get_userdata($user_id);
		if (!$user) return;

		$site_name = get_bloginfo('name');
		$content = '
			<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
			<p>We received a request to reset your password for your ' . esc_html($site_name) . ' account.</p>
			<p>Click the button below to reset your password:</p>
			<div style="margin:30px 0;">
				<a href="' . esc_url($reset_link) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">Reset Password</a>
			</div>
			<p style="color:#808080;font-size:14px;">If you did not request this, please ignore this email. This link expires in 24 hours.</p>
		';

		$subject = 'Password Reset - ' . $site_name;
		wp_mail($user->user_email, $subject, self::get_email_template($content, 'Reset Your Password'));
	}

	/**
	 * Send new video notification
	 */
	public static function send_new_video_notification($user_id, $video_id) {
		$user = get_userdata($user_id);
		$video = get_post($video_id);
		if (!$user || !$video) return;

		$site_name = get_bloginfo('name');
		$video_url = get_permalink($video_id);
		$thumbnail = get_the_post_thumbnail_url($video_id, 'medium') ?: '';

		$content = '
			<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
			<p>A new video has been added to ' . esc_html($site_name) . '!</p>
			' . ($thumbnail ? '<div style="margin:20px 0;"><img src="' . esc_url($thumbnail) . '" style="max-width:100%;border-radius:8px;"></div>' : '') . '
			<h3 style="color:#fff;margin:20px 0 10px;">' . esc_html($video->post_title) . '</h3>
			<p>' . esc_html(wp_trim_words($video->post_content, 30)) . '</p>
			<div style="margin:30px 0;">
				<a href="' . esc_url($video_url) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">Watch Now</a>
			</div>
		';

		$subject = 'New Video: ' . $video->post_title . ' - ' . $site_name;
		wp_mail($user->user_email, $subject, self::get_email_template($content, 'New Video Available'));
	}

	/**
	 * Send payment receipt
	 */
	public static function send_payment_receipt($user_id, $amount, $currency, $plan_name) {
		$user = get_userdata($user_id);
		if (!$user) return;

		$site_name = get_bloginfo('name');
		$date = date_i18n(get_option('date_format'));

		$content = '
			<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
			<p>Thank you for your payment!</p>
			<div style="background:#222;border-radius:8px;padding:20px;margin:20px 0;">
				<table style="width:100%;color:#b3b3b3;">
					<tr><td style="padding:8px 0;">Plan:</td><td style="text-align:right;color:#fff;">' . esc_html($plan_name) . '</td></tr>
					<tr><td style="padding:8px 0;">Amount:</td><td style="text-align:right;color:#fff;">' . esc_html(strtoupper($currency)) . ' ' . esc_html(number_format($amount, 2)) . '</td></tr>
					<tr><td style="padding:8px 0;">Date:</td><td style="text-align:right;color:#fff;">' . esc_html($date) . '</td></tr>
				</table>
			</div>
			<p style="color:#808080;font-size:14px;">This receipt confirms your payment has been processed successfully.</p>
		';

		$subject = 'Payment Receipt - ' . $site_name;
		wp_mail($user->user_email, $subject, self::get_email_template($content, 'Payment Receipt'));
	}

	/**
	 * Send referral reward notification
	 */
	public static function send_referral_reward($user_id, $referred_name, $reward_days) {
		$user = get_userdata($user_id);
		if (!$user) return;

		$site_name = get_bloginfo('name');
		$content = '
			<p style="color:#fff;font-size:18px;">Hi ' . esc_html($user->display_name) . ',</p>
			<p>Great news! Your friend <strong style="color:#fff;">' . esc_html($referred_name) . '</strong> just signed up using your referral link!</p>
			<p>As a thank you, we\'ve added <strong style="color:#e50914;">' . intval($reward_days) . ' free days</strong> to your subscription.</p>
			<div style="margin:30px 0;">
				<a href="' . esc_url(home_url('/account/')) . '" style="display:inline-block;background:#e50914;color:#fff;padding:14px 28px;text-decoration:none;border-radius:4px;font-weight:600;">View Account</a>
			</div>
			<p style="color:#808080;font-size:14px;">Keep sharing your referral link to earn more rewards!</p>
		';

		$subject = 'You earned free days! - ' . $site_name;
		wp_mail($user->user_email, $subject, self::get_email_template($content, 'Referral Reward'));
	}

	public static function init() {
		add_action('user_register', [__CLASS__, 'send_welcome_email']);
	}
}

LH_Streaming_Emails::init();
