<?php
/**
 * Currency Tests
 * 
 * @package LH_Streaming
 */

class Test_Currency extends WP_UnitTestCase {
	
	/**
	 * Test country to currency mapping
	 */
	public function test_country_to_currency() {
		if (!class_exists('LH_Currency')) {
			$this->markTestSkipped('LH_Currency class not loaded');
		}
		
		// Test known mappings
		$this->assertEquals('USD', LH_Currency::get_currency_for_country('US'));
		$this->assertEquals('EUR', LH_Currency::get_currency_for_country('DE'));
		$this->assertEquals('EUR', LH_Currency::get_currency_for_country('FR'));
		$this->assertEquals('GBP', LH_Currency::get_currency_for_country('GB'));
		$this->assertEquals('JPY', LH_Currency::get_currency_for_country('JP'));
		$this->assertEquals('THB', LH_Currency::get_currency_for_country('TH'));
		
		// Test default fallback
		$this->assertEquals('USD', LH_Currency::get_currency_for_country('XX'));
		$this->assertEquals('USD', LH_Currency::get_currency_for_country(''));
	}
	
	/**
	 * Test price formatting
	 */
	public function test_format_price() {
		if (!class_exists('LH_Currency')) {
			$this->markTestSkipped('LH_Currency class not loaded');
		}
		
		// Test USD formatting
		$formatted = LH_Currency::format_price(9.99, 'USD');
		$this->assertStringContainsString('9', $formatted);
		
		// Test EUR formatting
		$formatted = LH_Currency::format_price(9.99, 'EUR');
		$this->assertStringContainsString('9', $formatted);
		
		// Test JPY (no decimals)
		$formatted = LH_Currency::format_price(1000, 'JPY');
		$this->assertStringContainsString('1000', str_replace(',', '', $formatted));
	}
	
	/**
	 * Test Wise currencies list
	 */
	public function test_wise_currencies() {
		if (!class_exists('LH_Currency')) {
			$this->markTestSkipped('LH_Currency class not loaded');
		}
		
		$currencies = LH_Currency::get_wise_currencies();
		
		$this->assertIsArray($currencies);
		$this->assertArrayHasKey('USD', $currencies);
		$this->assertArrayHasKey('EUR', $currencies);
		$this->assertArrayHasKey('GBP', $currencies);
		
		// Check structure
		$usd = $currencies['USD'];
		$this->assertArrayHasKey('symbol', $usd);
		$this->assertArrayHasKey('decimals', $usd);
	}
}
