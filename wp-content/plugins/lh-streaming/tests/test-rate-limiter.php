<?php
/**
 * Rate Limiter Tests
 * 
 * @package LH_Streaming
 */

class Test_Rate_Limiter extends WP_UnitTestCase {
	
	public function setUp(): void {
		parent::setUp();
		// Clear any existing rate limits
	}
	
	public function tearDown(): void {
		parent::tearDown();
	}
	
	/**
	 * Test rate limit type detection
	 */
	public function test_get_limit_type() {
		$reflection = new ReflectionClass('LH_Rate_Limiter');
		$method = $reflection->getMethod('get_limit_type');
		$method->setAccessible(true);
		
		$this->assertEquals('auth', $method->invoke(null, '/lh-streaming/v1/auth/login'));
		$this->assertEquals('auth', $method->invoke(null, '/lh-streaming/v1/auth/register'));
		$this->assertEquals('search', $method->invoke(null, '/lh-streaming/v1/search'));
		$this->assertEquals('stream', $method->invoke(null, '/lh-streaming/v1/videos/123/stream'));
		$this->assertEquals('api', $method->invoke(null, '/lh-streaming/v1/videos'));
		$this->assertEquals('api', $method->invoke(null, '/lh-streaming/v1/genres'));
	}
	
	/**
	 * Test client IP detection
	 */
	public function test_get_client_ip() {
		$reflection = new ReflectionClass('LH_Rate_Limiter');
		$method = $reflection->getMethod('get_client_ip');
		$method->setAccessible(true);
		
		// Test with REMOTE_ADDR
		$_SERVER['REMOTE_ADDR'] = '192.168.1.1';
		$this->assertEquals('192.168.1.1', $method->invoke(null));
		
		// Test with X-Forwarded-For
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.1, 192.168.1.1';
		$this->assertEquals('10.0.0.1', $method->invoke(null));
		
		// Test with Cloudflare
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '8.8.8.8';
		$this->assertEquals('8.8.8.8', $method->invoke(null));
		
		// Cleanup
		unset($_SERVER['HTTP_CF_CONNECTING_IP']);
		unset($_SERVER['HTTP_X_FORWARDED_FOR']);
	}
	
	/**
	 * Test rate limit status
	 */
	public function test_get_status() {
		$status = LH_Rate_Limiter::get_status('test_client', 'api');
		
		$this->assertArrayHasKey('limit', $status);
		$this->assertArrayHasKey('remaining', $status);
		$this->assertArrayHasKey('reset', $status);
		$this->assertEquals(100, $status['limit']);
		$this->assertEquals(100, $status['remaining']);
	}
	
	/**
	 * Test clear limit
	 */
	public function test_clear_limit() {
		// This should not throw any errors
		LH_Rate_Limiter::clear_limit('test_client', 'auth');
		$this->assertTrue(true);
	}
}
