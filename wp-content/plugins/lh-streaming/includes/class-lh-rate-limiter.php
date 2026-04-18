<?php
/**
 * LH Rate Limiter
 * 
 * Provides rate limiting for API endpoints to prevent abuse.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Rate_Limiter {
	
	/**
	 * Rate limit configurations per endpoint type
	 */
	private static $limits = [
		'auth' => [
			'requests' => 5,
			'window' => 300, // 5 minutes
		],
		'api' => [
			'requests' => 100,
			'window' => 60, // 1 minute
		],
		'search' => [
			'requests' => 30,
			'window' => 60, // 1 minute
		],
		'stream' => [
			'requests' => 10,
			'window' => 60, // 1 minute
		],
	];
	
	/**
	 * Initialize rate limiter
	 */
	public static function init() {
		add_filter('rest_pre_dispatch', [__CLASS__, 'check_rate_limit'], 10, 3);
	}
	
	/**
	 * Check rate limit before processing request
	 */
	public static function check_rate_limit($result, $server, $request) {
		$route = $request->get_route();
		
		// Only apply to our API
		if (strpos($route, '/lh-streaming/') !== 0) {
			return $result;
		}
		
		// Determine limit type
		$type = self::get_limit_type($route);
		$limit = self::$limits[$type];
		
		// Get client identifier
		$client_id = self::get_client_id($request);
		$cache_key = "lh_rate_limit_{$type}_{$client_id}";
		
		// Get current count
		$data = get_transient($cache_key);
		
		if ($data === false) {
			// First request
			$data = [
				'count' => 1,
				'reset' => time() + $limit['window'],
			];
			set_transient($cache_key, $data, $limit['window']);
		} else {
			// Check if limit exceeded
			if ($data['count'] >= $limit['requests']) {
				$retry_after = $data['reset'] - time();
				
				return new WP_REST_Response([
					'code' => 'rate_limit_exceeded',
					'message' => 'Too many requests. Please try again later.',
					'retry_after' => max(0, $retry_after),
				], 429);
			}
			
			// Increment count
			$data['count']++;
			set_transient($cache_key, $data, $data['reset'] - time());
		}
		
		// Add rate limit headers
		add_filter('rest_post_dispatch', function($response) use ($limit, $data) {
			if ($response instanceof WP_REST_Response) {
				$response->header('X-RateLimit-Limit', $limit['requests']);
				$response->header('X-RateLimit-Remaining', max(0, $limit['requests'] - $data['count']));
				$response->header('X-RateLimit-Reset', $data['reset']);
			}
			return $response;
		});
		
		return $result;
	}
	
	/**
	 * Determine rate limit type based on route
	 */
	private static function get_limit_type($route) {
		if (strpos($route, '/auth/') !== false) {
			return 'auth';
		}
		if (strpos($route, '/search') !== false) {
			return 'search';
		}
		if (strpos($route, '/stream') !== false) {
			return 'stream';
		}
		return 'api';
	}
	
	/**
	 * Get unique client identifier
	 */
	private static function get_client_id($request) {
		// Try to get user ID from auth token
		$auth = $request->get_header('Authorization');
		if ($auth && strpos($auth, 'Bearer ') === 0) {
			$token = substr($auth, 7);
			if (class_exists('LH_API')) {
				$user_id = LH_API::verify_token($token);
				if ($user_id > 0) {
					return 'user_' . $user_id;
				}
			}
		}
		
		// Fall back to IP address
		return 'ip_' . md5(self::get_client_ip());
	}
	
	/**
	 * Get client IP address
	 */
	private static function get_client_ip() {
		$headers = [
			'HTTP_CF_CONNECTING_IP', // Cloudflare
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_REAL_IP',
			'REMOTE_ADDR',
		];
		
		foreach ($headers as $header) {
			if (!empty($_SERVER[$header])) {
				$ip = $_SERVER[$header];
				// Handle comma-separated IPs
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
	 * Clear rate limit for a client (useful after successful auth)
	 */
	public static function clear_limit($client_id, $type = 'auth') {
		$cache_key = "lh_rate_limit_{$type}_{$client_id}";
		delete_transient($cache_key);
	}
	
	/**
	 * Get current rate limit status
	 */
	public static function get_status($client_id, $type = 'api') {
		$cache_key = "lh_rate_limit_{$type}_{$client_id}";
		$data = get_transient($cache_key);
		$limit = self::$limits[$type];
		
		if ($data === false) {
			return [
				'limit' => $limit['requests'],
				'remaining' => $limit['requests'],
				'reset' => time() + $limit['window'],
			];
		}
		
		return [
			'limit' => $limit['requests'],
			'remaining' => max(0, $limit['requests'] - $data['count']),
			'reset' => $data['reset'],
		];
	}
}
