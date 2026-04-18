<?php
/**
 * LH Streaming Stripe Integration
 * 
 * Handles Stripe checkout, webhooks, and subscription management.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Stripe {
	
	/**
	 * Initialize Stripe functionality
	 */
	public static function init() {
		// AJAX handlers
		add_action('wp_ajax_lh_stripe_checkout', [__CLASS__, 'ajax_checkout']);
		add_action('wp_ajax_nopriv_lh_stripe_checkout', [__CLASS__, 'ajax_checkout']);
		add_action('wp_ajax_lh_stripe_cancel_subscription', [__CLASS__, 'ajax_cancel_subscription']);
		add_action('wp_ajax_lh_stripe_pause_subscription', [__CLASS__, 'ajax_pause_subscription']);
		add_action('wp_ajax_lh_stripe_resume_subscription', [__CLASS__, 'ajax_resume_subscription']);
		
		// REST API webhook
		add_action('rest_api_init', [__CLASS__, 'register_webhook']);
		
		// Paywall filter
		add_filter('lh_streaming_can_view', [__CLASS__, 'paywall_check'], 10, 2);
	}
	
	/**
	 * Get Stripe secret key
	 */
	private static function get_secret_key() {
		return get_option('lh_streaming_stripe_sk', '');
	}
	
	/**
	 * Check if Stripe is configured
	 */
	public static function is_configured() {
		return !empty(self::get_secret_key());
	}
	
	/**
	 * Make a Stripe API request
	 */
	private static function api_request($endpoint, $body = [], $method = 'POST') {
		$sk = self::get_secret_key();
		if (empty($sk)) {
			return new WP_Error('stripe_not_configured', 'Stripe not configured');
		}
		
		$args = [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'timeout' => 30,
		];
		
		if ($method === 'POST') {
			$args['body'] = $body;
			$response = wp_remote_post('https://api.stripe.com/v1/' . $endpoint, $args);
		} else {
			$response = wp_remote_get('https://api.stripe.com/v1/' . $endpoint . '?' . http_build_query($body), $args);
		}
		
		if (is_wp_error($response)) {
			return $response;
		}
		
		$data = json_decode(wp_remote_retrieve_body($response), true);
		
		if (isset($data['error'])) {
			return new WP_Error('stripe_error', $data['error']['message']);
		}
		
		return $data;
	}
	
	/**
	 * AJAX: Create checkout session
	 */
	public static function ajax_checkout() {
		if (!self::is_configured()) {
			wp_send_json_error('Stripe not configured');
		}
		
		$price_id = isset($_POST['price_id']) ? sanitize_text_field($_POST['price_id']) : '';
		if (empty($price_id)) {
			wp_send_json_error('Missing price ID');
		}
		
		$user_id = get_current_user_id();
		$customer_email = $user_id ? get_userdata($user_id)->user_email : null;
		
		// Get visitor country and currency
		$country = LH_Streaming_Plugin::get_visitor_country();
		$currency = LH_Streaming_Plugin::get_currency_for_country($country);
		
		$body = [
			'mode' => 'subscription',
			'line_items[0][price]' => $price_id,
			'line_items[0][quantity]' => 1,
			'success_url' => home_url('/subscribe/success/?session_id={CHECKOUT_SESSION_ID}'),
			'cancel_url' => home_url('/subscribe/'),
			'billing_address_collection' => 'auto',
		];
		
		if ($customer_email) {
			$body['customer_email'] = $customer_email;
		}
		if ($user_id) {
			$body['metadata[user_id]'] = $user_id;
		}
		
		$result = self::api_request('checkout/sessions', $body);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		wp_send_json_success([
			'session_id' => $result['id'],
			'currency' => $currency,
			'country' => $country,
		]);
	}
	
	/**
	 * Register webhook endpoint
	 */
	public static function register_webhook() {
		register_rest_route('lh-streaming/v1', '/stripe-webhook', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'handle_webhook'],
			'permission_callback' => '__return_true',
		]);
	}
	
	/**
	 * Handle Stripe webhook
	 */
	public static function handle_webhook($request) {
		$webhook_secret = get_option('lh_streaming_stripe_webhook_secret', '');
		$payload = $request->get_body();
		$sig_header = $request->get_header('stripe-signature');
		
		// Verify signature if webhook secret is set
		if ($webhook_secret && $sig_header) {
			$elements = [];
			foreach (explode(',', $sig_header) as $part) {
				if (strpos($part, '=') !== false) {
					list($key, $value) = explode('=', $part, 2);
					$elements[trim($key)] = trim($value);
				}
			}
			
			$timestamp = $elements['t'] ?? '';
			$signature = $elements['v1'] ?? '';
			$signed_payload = $timestamp . '.' . $payload;
			$expected = hash_hmac('sha256', $signed_payload, $webhook_secret);
			
			if (!hash_equals($expected, $signature)) {
				return new WP_REST_Response(['error' => 'Invalid signature'], 400);
			}
		}
		
		$event = json_decode($payload, true);
		if (!$event || !isset($event['type'])) {
			return new WP_REST_Response(['error' => 'Invalid payload'], 400);
		}
		
		$type = $event['type'];
		$object = $event['data']['object'] ?? [];
		
		switch ($type) {
			case 'checkout.session.completed':
				self::handle_checkout_completed($object);
				break;
				
			case 'customer.subscription.updated':
			case 'customer.subscription.deleted':
				self::handle_subscription_updated($object);
				break;
				
			case 'invoice.payment_failed':
				self::handle_payment_failed($object);
				break;
		}
		
		return new WP_REST_Response(['received' => true], 200);
	}
	
	/**
	 * Handle checkout.session.completed event
	 */
	private static function handle_checkout_completed($object) {
		$user_id = isset($object['metadata']['user_id']) ? intval($object['metadata']['user_id']) : 0;
		$subscription_id = $object['subscription'] ?? '';
		$customer_id = $object['customer'] ?? '';
		
		if ($user_id && $subscription_id) {
			update_user_meta($user_id, '_lh_stripe_subscription_id', $subscription_id);
			update_user_meta($user_id, '_lh_stripe_customer_id', $customer_id);
			update_user_meta($user_id, '_lh_subscription_status', 'active');
			
			// Send welcome email
			if (method_exists('LH_Streaming_Plugin', 'send_subscription_email')) {
				LH_Streaming_Plugin::send_subscription_email($user_id, 'Premium', 'confirmed');
			}
		}
	}
	
	/**
	 * Handle subscription updated/deleted events
	 */
	private static function handle_subscription_updated($object) {
		$subscription_id = $object['id'] ?? '';
		$status = $object['status'] ?? '';
		
		if (empty($subscription_id)) {
			return;
		}
		
		$users = get_users([
			'meta_key' => '_lh_stripe_subscription_id',
			'meta_value' => $subscription_id,
			'number' => 1,
		]);
		
		if (!empty($users)) {
			$user = $users[0];
			$active = in_array($status, ['active', 'trialing']);
			update_user_meta($user->ID, '_lh_subscription_status', $active ? 'active' : 'inactive');
		}
	}
	
	/**
	 * Handle payment failed event
	 */
	private static function handle_payment_failed($object) {
		$customer_id = $object['customer'] ?? '';
		
		if (empty($customer_id)) {
			return;
		}
		
		$users = get_users([
			'meta_key' => '_lh_stripe_customer_id',
			'meta_value' => $customer_id,
			'number' => 1,
		]);
		
		if (!empty($users)) {
			$user = $users[0];
			update_user_meta($user->ID, '_lh_subscription_status', 'past_due');
		}
	}
	
	/**
	 * Check if user has active subscription
	 */
	public static function user_has_active_subscription($user_id = null) {
		if ($user_id === null) {
			$user_id = get_current_user_id();
		}
		if (!$user_id) {
			return false;
		}
		$status = get_user_meta($user_id, '_lh_subscription_status', true);
		return $status === 'active';
	}
	
	/**
	 * Paywall check filter
	 */
	public static function paywall_check($can_view, $post_id) {
		$paywall = get_post_meta($post_id, '_lh_streaming_paywall', true);
		if ($paywall === 'subscribers_only') {
			return self::user_has_active_subscription();
		}
		return $can_view;
	}
	
	/**
	 * AJAX: Cancel subscription
	 */
	public static function ajax_cancel_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error('Please log in');
		}
		
		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error('No active subscription found');
		}
		
		$result = self::api_request('subscriptions/' . $subscription_id, [
			'cancel_at_period_end' => 'true',
		]);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		update_user_meta($user_id, '_lh_subscription_cancel_at_period_end', true);
		wp_send_json_success(['message' => 'Subscription will be cancelled at the end of the billing period']);
	}
	
	/**
	 * AJAX: Pause subscription
	 */
	public static function ajax_pause_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error('Please log in');
		}
		
		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error('No active subscription found');
		}
		
		$result = self::api_request('subscriptions/' . $subscription_id, [
			'pause_collection[behavior]' => 'void',
		]);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		update_user_meta($user_id, '_lh_subscription_status', 'paused');
		wp_send_json_success(['message' => 'Subscription paused successfully']);
	}
	
	/**
	 * AJAX: Resume subscription
	 */
	public static function ajax_resume_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error('Please log in');
		}
		
		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error('No active subscription found');
		}
		
		$result = self::api_request('subscriptions/' . $subscription_id, [
			'pause_collection' => '',
		]);
		
		if (is_wp_error($result)) {
			wp_send_json_error($result->get_error_message());
		}
		
		update_user_meta($user_id, '_lh_subscription_status', 'active');
		wp_send_json_success(['message' => 'Subscription resumed successfully']);
	}
	
	/**
	 * Get subscription details for a user
	 */
	public static function get_subscription_details($user_id = null) {
		if ($user_id === null) {
			$user_id = get_current_user_id();
		}
		if (!$user_id) {
			return null;
		}
		
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		$status = get_user_meta($user_id, '_lh_subscription_status', true);
		$cancel_at_period_end = get_user_meta($user_id, '_lh_subscription_cancel_at_period_end', true);
		
		if (empty($subscription_id)) {
			return null;
		}
		
		return [
			'subscription_id' => $subscription_id,
			'status' => $status ?: 'inactive',
			'cancel_at_period_end' => (bool) $cancel_at_period_end,
		];
	}
	
	/**
	 * Get subscription plans
	 */
	public static function get_plans() {
		return [
			'monthly' => [
				'price_id' => get_option('lh_streaming_stripe_price_monthly', ''),
				'name' => 'Monthly',
				'interval' => 'month',
			],
			'yearly' => [
				'price_id' => get_option('lh_streaming_stripe_price_yearly', ''),
				'name' => 'Yearly',
				'interval' => 'year',
			],
		];
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Stripe', 'init']);
