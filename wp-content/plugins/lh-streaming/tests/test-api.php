<?php
/**
 * API Tests
 * 
 * @package LH_Streaming
 */

class Test_API extends WP_UnitTestCase {
	
	/**
	 * Test JWT token generation and verification
	 */
	public function test_token_generation() {
		if (!class_exists('LH_API')) {
			$this->markTestSkipped('LH_API class not loaded');
		}
		
		$user_id = 123;
		$token = LH_API::generate_token($user_id);
		
		// Token should be a string with 3 parts
		$this->assertIsString($token);
		$parts = explode('.', $token);
		$this->assertCount(3, $parts);
		
		// Verify token returns correct user ID
		$verified_id = LH_API::verify_token($token);
		$this->assertEquals($user_id, $verified_id);
	}
	
	/**
	 * Test invalid token verification
	 */
	public function test_invalid_token() {
		if (!class_exists('LH_API')) {
			$this->markTestSkipped('LH_API class not loaded');
		}
		
		// Invalid format
		$this->assertEquals(0, LH_API::verify_token('invalid'));
		$this->assertEquals(0, LH_API::verify_token('a.b'));
		$this->assertEquals(0, LH_API::verify_token(''));
		
		// Tampered token
		$token = LH_API::generate_token(123);
		$parts = explode('.', $token);
		$parts[1] = base64_encode('{"user_id":999,"exp":' . (time() + 3600) . '}');
		$tampered = implode('.', $parts);
		$this->assertEquals(0, LH_API::verify_token($tampered));
	}
	
	/**
	 * Test expired token
	 */
	public function test_expired_token() {
		if (!class_exists('LH_API')) {
			$this->markTestSkipped('LH_API class not loaded');
		}
		
		// Create a token with expired timestamp
		$secret = defined('AUTH_KEY') ? AUTH_KEY : 'lh-streaming-secret';
		$payload = [
			'user_id' => 123,
			'exp' => time() - 3600, // Expired 1 hour ago
			'iat' => time() - 7200,
		];
		$header = base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$payload_enc = base64_encode(json_encode($payload));
		$signature = hash_hmac('sha256', "$header.$payload_enc", $secret, true);
		$signature_enc = base64_encode($signature);
		$expired_token = "$header.$payload_enc.$signature_enc";
		
		$this->assertEquals(0, LH_API::verify_token($expired_token));
	}
}
