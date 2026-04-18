<?php
/**
 * LH Currency Handler
 * 
 * Handles currency conversion, formatting, and geo-location based currency detection.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Currency {
	
	/**
	 * Country to currency mapping (Wise-supported currencies)
	 * https://wise.com/help/articles/2897238/what-currencies-can-i-send-to-and-from
	 */
	private static $country_currency_map = null;
	
	/**
	 * Currency details (symbol, name, decimals)
	 */
	private static $currencies = null;
	
	/**
	 * Get currency for a country code
	 */
	public static function get_currency_for_country($country_code) {
		$map = self::get_country_currency_map();
		$country_code = strtoupper($country_code);
		return isset($map[$country_code]) ? $map[$country_code] : 'USD';
	}
	
	/**
	 * Get country to currency mapping
	 */
	public static function get_country_currency_map() {
		if (self::$country_currency_map !== null) {
			return self::$country_currency_map;
		}
		
		self::$country_currency_map = [
			// ============================================
			// NORTH AMERICA
			// ============================================
			'US' => 'USD', 'CA' => 'CAD', 'MX' => 'MXN',
			
			// Caribbean & Central America (USD zones)
			'PR' => 'USD', 'VI' => 'USD', 'GU' => 'USD', 'AS' => 'USD',
			'EC' => 'USD', 'SV' => 'USD', 'PA' => 'USD',
			'BZ' => 'USD', 'CR' => 'USD', 'GT' => 'USD', 'HN' => 'USD', 'NI' => 'USD',
			'JM' => 'USD', 'TT' => 'USD', 'BB' => 'USD', 'BS' => 'USD', 'HT' => 'USD',
			'DO' => 'USD', 'CU' => 'USD', 'AW' => 'USD', 'CW' => 'USD',
			
			// ============================================
			// EUROPE - EUROZONE (20 countries)
			// ============================================
			'DE' => 'EUR', 'FR' => 'EUR', 'IT' => 'EUR', 'ES' => 'EUR', 'NL' => 'EUR', 
			'BE' => 'EUR', 'AT' => 'EUR', 'PT' => 'EUR', 'IE' => 'EUR', 'FI' => 'EUR', 
			'GR' => 'EUR', 'SK' => 'EUR', 'SI' => 'EUR', 'EE' => 'EUR', 'LV' => 'EUR',
			'LT' => 'EUR', 'CY' => 'EUR', 'MT' => 'EUR', 'LU' => 'EUR', 'HR' => 'EUR',
			
			// Euro-using microstates & territories
			'MC' => 'EUR', 'SM' => 'EUR', 'VA' => 'EUR', 'AD' => 'EUR',
			'XK' => 'EUR', 'ME' => 'EUR',
			'GP' => 'EUR', 'MQ' => 'EUR', 'GF' => 'EUR', 'RE' => 'EUR', 'YT' => 'EUR',
			
			// ============================================
			// EUROPE - NON-EUROZONE
			// ============================================
			'GB' => 'GBP', 'CH' => 'CHF', 'SE' => 'SEK', 'NO' => 'NOK', 'DK' => 'DKK',
			'PL' => 'PLN', 'CZ' => 'CZK', 'HU' => 'HUF', 'RO' => 'RON', 'BG' => 'BGN',
			'UA' => 'UAH', 'TR' => 'TRY',
			
			// British territories (GBP)
			'GI' => 'GBP', 'IM' => 'GBP', 'JE' => 'GBP', 'GG' => 'GBP',
			'FK' => 'GBP', 'SH' => 'GBP', 'GS' => 'GBP',
			
			// Nordic territories
			'FO' => 'DKK', 'GL' => 'DKK',
			'AX' => 'EUR',
			'SJ' => 'NOK',
			
			// Balkans & Eastern Europe
			'RS' => 'EUR', 'BA' => 'EUR', 'MK' => 'EUR', 'AL' => 'EUR',
			'MD' => 'EUR', 'BY' => 'EUR',
			'IS' => 'EUR', 'LI' => 'CHF',
			
			// ============================================
			// ASIA-PACIFIC
			// ============================================
			'JP' => 'JPY', 'CN' => 'CNY', 'HK' => 'HKD', 'SG' => 'SGD', 'AU' => 'AUD',
			'NZ' => 'NZD', 'KR' => 'KRW', 'TW' => 'TWD', 'TH' => 'THB', 'MY' => 'MYR',
			'ID' => 'IDR', 'PH' => 'PHP', 'VN' => 'VND', 'IN' => 'INR', 'PK' => 'PKR',
			'BD' => 'BDT', 'LK' => 'LKR', 'NP' => 'NPR',
			
			// China territories
			'MO' => 'HKD',
			
			// Southeast Asia
			'KH' => 'USD', 'LA' => 'USD', 'MM' => 'USD',
			'BN' => 'SGD',
			'TL' => 'USD',
			
			// South Asia
			'MV' => 'USD', 'BT' => 'INR', 'AF' => 'USD',
			
			// Pacific Islands
			'FJ' => 'AUD', 'PG' => 'AUD', 'WS' => 'AUD', 'TO' => 'AUD', 'VU' => 'AUD',
			'SB' => 'AUD', 'NC' => 'EUR', 'PF' => 'EUR',
			'CK' => 'NZD', 'NU' => 'NZD', 'TK' => 'NZD',
			
			// Australian territories
			'NF' => 'AUD', 'CX' => 'AUD', 'CC' => 'AUD',
			
			// ============================================
			// MIDDLE EAST
			// ============================================
			'AE' => 'AED', 'SA' => 'SAR', 'IL' => 'ILS', 'QA' => 'QAR', 'KW' => 'KWD',
			'BH' => 'BHD', 'OM' => 'OMR', 'JO' => 'JOD', 'EG' => 'EGP',
			
			// Additional Middle East
			'LB' => 'USD', 'IQ' => 'USD', 'SY' => 'USD', 'YE' => 'USD',
			'PS' => 'ILS',
			'IR' => 'EUR',
			
			// ============================================
			// AFRICA
			// ============================================
			'ZA' => 'ZAR', 'NG' => 'NGN', 'KE' => 'KES', 'GH' => 'GHS', 'TZ' => 'TZS',
			'UG' => 'UGX', 'MA' => 'MAD', 'TN' => 'TND',
			
			// Southern Africa (ZAR zone)
			'NA' => 'ZAR', 'BW' => 'ZAR', 'SZ' => 'ZAR', 'LS' => 'ZAR',
			'ZW' => 'USD', 'MZ' => 'USD', 'ZM' => 'USD', 'MW' => 'USD',
			
			// East Africa
			'RW' => 'USD', 'BI' => 'USD', 'ET' => 'USD', 'SO' => 'USD', 'DJ' => 'USD',
			'ER' => 'USD', 'SS' => 'USD', 'SD' => 'USD',
			
			// West Africa (CFA Franc zone → EUR)
			'SN' => 'EUR', 'CI' => 'EUR', 'ML' => 'EUR', 'BF' => 'EUR', 'NE' => 'EUR',
			'TG' => 'EUR', 'BJ' => 'EUR', 'GW' => 'EUR',
			'CM' => 'EUR', 'CF' => 'EUR', 'TD' => 'EUR', 'CG' => 'EUR', 'GA' => 'EUR',
			'GQ' => 'EUR',
			
			// North Africa
			'DZ' => 'EUR', 'LY' => 'EUR',
			'EH' => 'MAD',
			
			// Other Africa
			'MU' => 'EUR', 'SC' => 'EUR', 'MG' => 'EUR',
			'CV' => 'EUR', 'ST' => 'EUR',
			'GM' => 'USD', 'SL' => 'USD', 'LR' => 'USD', 'GN' => 'USD',
			'AO' => 'USD', 'CD' => 'USD',
			
			// ============================================
			// SOUTH AMERICA
			// ============================================
			'BR' => 'BRL', 'AR' => 'ARS', 'CL' => 'CLP', 'CO' => 'COP', 'PE' => 'PEN',
			'UY' => 'UYU',
			
			// Additional South America
			'VE' => 'USD', 'BO' => 'USD', 'PY' => 'USD',
			'GY' => 'USD', 'SR' => 'USD',
			
			// ============================================
			// RUSSIA/CIS
			// ============================================
			'RU' => 'RUB', 'KZ' => 'KZT', 'GE' => 'GEL',
			'AM' => 'USD', 'AZ' => 'USD',
			'UZ' => 'USD', 'TM' => 'USD', 'TJ' => 'USD', 'KG' => 'USD',
			'MN' => 'USD',
		];
		
		return self::$country_currency_map;
	}
	
	/**
	 * Get all Wise-supported currencies with their details
	 */
	public static function get_wise_currencies() {
		if (self::$currencies !== null) {
			return self::$currencies;
		}
		
		self::$currencies = [
			// Major currencies
			'USD' => ['symbol' => '$', 'name' => 'US Dollar', 'decimals' => 2],
			'EUR' => ['symbol' => '€', 'name' => 'Euro', 'decimals' => 2],
			'GBP' => ['symbol' => '£', 'name' => 'British Pound', 'decimals' => 2],
			'JPY' => ['symbol' => '¥', 'name' => 'Japanese Yen', 'decimals' => 0],
			'CNY' => ['symbol' => '¥', 'name' => 'Chinese Yuan', 'decimals' => 2],
			'AUD' => ['symbol' => 'A$', 'name' => 'Australian Dollar', 'decimals' => 2],
			'CAD' => ['symbol' => 'C$', 'name' => 'Canadian Dollar', 'decimals' => 2],
			'CHF' => ['symbol' => 'CHF', 'name' => 'Swiss Franc', 'decimals' => 2],
			
			// European currencies
			'SEK' => ['symbol' => 'kr', 'name' => 'Swedish Krona', 'decimals' => 2],
			'NOK' => ['symbol' => 'kr', 'name' => 'Norwegian Krone', 'decimals' => 2],
			'DKK' => ['symbol' => 'kr', 'name' => 'Danish Krone', 'decimals' => 2],
			'PLN' => ['symbol' => 'zł', 'name' => 'Polish Zloty', 'decimals' => 2],
			'CZK' => ['symbol' => 'Kč', 'name' => 'Czech Koruna', 'decimals' => 2],
			'HUF' => ['symbol' => 'Ft', 'name' => 'Hungarian Forint', 'decimals' => 0],
			'RON' => ['symbol' => 'lei', 'name' => 'Romanian Leu', 'decimals' => 2],
			'BGN' => ['symbol' => 'лв', 'name' => 'Bulgarian Lev', 'decimals' => 2],
			'UAH' => ['symbol' => '₴', 'name' => 'Ukrainian Hryvnia', 'decimals' => 2],
			'TRY' => ['symbol' => '₺', 'name' => 'Turkish Lira', 'decimals' => 2],
			
			// Asia-Pacific currencies
			'HKD' => ['symbol' => 'HK$', 'name' => 'Hong Kong Dollar', 'decimals' => 2],
			'SGD' => ['symbol' => 'S$', 'name' => 'Singapore Dollar', 'decimals' => 2],
			'NZD' => ['symbol' => 'NZ$', 'name' => 'New Zealand Dollar', 'decimals' => 2],
			'KRW' => ['symbol' => '₩', 'name' => 'South Korean Won', 'decimals' => 0],
			'TWD' => ['symbol' => 'NT$', 'name' => 'Taiwan Dollar', 'decimals' => 0],
			'THB' => ['symbol' => '฿', 'name' => 'Thai Baht', 'decimals' => 2],
			'MYR' => ['symbol' => 'RM', 'name' => 'Malaysian Ringgit', 'decimals' => 2],
			'IDR' => ['symbol' => 'Rp', 'name' => 'Indonesian Rupiah', 'decimals' => 0],
			'PHP' => ['symbol' => '₱', 'name' => 'Philippine Peso', 'decimals' => 2],
			'VND' => ['symbol' => '₫', 'name' => 'Vietnamese Dong', 'decimals' => 0],
			'INR' => ['symbol' => '₹', 'name' => 'Indian Rupee', 'decimals' => 2],
			'PKR' => ['symbol' => '₨', 'name' => 'Pakistani Rupee', 'decimals' => 0],
			'BDT' => ['symbol' => '৳', 'name' => 'Bangladeshi Taka', 'decimals' => 2],
			'LKR' => ['symbol' => 'Rs', 'name' => 'Sri Lankan Rupee', 'decimals' => 2],
			'NPR' => ['symbol' => '₨', 'name' => 'Nepalese Rupee', 'decimals' => 2],
			
			// Middle East currencies
			'AED' => ['symbol' => 'د.إ', 'name' => 'UAE Dirham', 'decimals' => 2],
			'SAR' => ['symbol' => '﷼', 'name' => 'Saudi Riyal', 'decimals' => 2],
			'ILS' => ['symbol' => '₪', 'name' => 'Israeli Shekel', 'decimals' => 2],
			'QAR' => ['symbol' => '﷼', 'name' => 'Qatari Riyal', 'decimals' => 2],
			'KWD' => ['symbol' => 'د.ك', 'name' => 'Kuwaiti Dinar', 'decimals' => 3],
			'BHD' => ['symbol' => 'د.ب', 'name' => 'Bahraini Dinar', 'decimals' => 3],
			'OMR' => ['symbol' => '﷼', 'name' => 'Omani Rial', 'decimals' => 3],
			'JOD' => ['symbol' => 'د.ا', 'name' => 'Jordanian Dinar', 'decimals' => 3],
			'EGP' => ['symbol' => 'E£', 'name' => 'Egyptian Pound', 'decimals' => 2],
			
			// African currencies
			'ZAR' => ['symbol' => 'R', 'name' => 'South African Rand', 'decimals' => 2],
			'NGN' => ['symbol' => '₦', 'name' => 'Nigerian Naira', 'decimals' => 2],
			'KES' => ['symbol' => 'KSh', 'name' => 'Kenyan Shilling', 'decimals' => 2],
			'GHS' => ['symbol' => 'GH₵', 'name' => 'Ghanaian Cedi', 'decimals' => 2],
			'TZS' => ['symbol' => 'TSh', 'name' => 'Tanzanian Shilling', 'decimals' => 0],
			'UGX' => ['symbol' => 'USh', 'name' => 'Ugandan Shilling', 'decimals' => 0],
			'MAD' => ['symbol' => 'د.م.', 'name' => 'Moroccan Dirham', 'decimals' => 2],
			'TND' => ['symbol' => 'د.ت', 'name' => 'Tunisian Dinar', 'decimals' => 3],
			
			// South American currencies
			'BRL' => ['symbol' => 'R$', 'name' => 'Brazilian Real', 'decimals' => 2],
			'MXN' => ['symbol' => 'MX$', 'name' => 'Mexican Peso', 'decimals' => 2],
			'ARS' => ['symbol' => 'AR$', 'name' => 'Argentine Peso', 'decimals' => 2],
			'CLP' => ['symbol' => 'CL$', 'name' => 'Chilean Peso', 'decimals' => 0],
			'COP' => ['symbol' => 'CO$', 'name' => 'Colombian Peso', 'decimals' => 0],
			'PEN' => ['symbol' => 'S/', 'name' => 'Peruvian Sol', 'decimals' => 2],
			'UYU' => ['symbol' => '$U', 'name' => 'Uruguayan Peso', 'decimals' => 2],
			
			// Other currencies
			'RUB' => ['symbol' => '₽', 'name' => 'Russian Ruble', 'decimals' => 2],
			'KZT' => ['symbol' => '₸', 'name' => 'Kazakhstani Tenge', 'decimals' => 2],
			'GEL' => ['symbol' => '₾', 'name' => 'Georgian Lari', 'decimals' => 2],
		];
		
		return self::$currencies;
	}
	
	/**
	 * Format price number only (without symbol) based on currency decimals
	 */
	public static function format_price($amount, $currency_code) {
		$currencies = self::get_wise_currencies();
		$currency = isset($currencies[$currency_code]) ? $currencies[$currency_code] : ['decimals' => 2];
		$decimals = $currency['decimals'];
		return number_format($amount, $decimals, '.', ',');
	}
	
	/**
	 * Format price with currency symbol (full display format)
	 */
	public static function format_price_with_symbol($amount, $currency_code) {
		$currencies = self::get_wise_currencies();
		$currency = isset($currencies[$currency_code]) ? $currencies[$currency_code] : ['symbol' => '$', 'decimals' => 2];
		
		$decimals = $currency['decimals'];
		$symbol = $currency['symbol'];
		$formatted_amount = number_format($amount, $decimals, '.', ',');
		
		// Position symbol based on currency convention
		$symbol_after = in_array($currency_code, ['SEK', 'NOK', 'DKK', 'CZK', 'PLN', 'HUF', 'RON', 'BGN']);
		
		if ($symbol_after) {
			return $formatted_amount . ' ' . $symbol;
		}
		return $symbol . $formatted_amount;
	}
	
	/**
	 * Get marketing price from database for a currency and plan type
	 */
	public static function get_marketing_price($target_currency, $plan_type = 'monthly') {
		global $wpdb;
		
		$rates_table = $wpdb->prefix . 'lh_currency_rates';
		$column = $plan_type === 'yearly' ? 'price_yearly' : 'price_monthly';
		
		$row = $wpdb->get_row($wpdb->prepare(
			"SELECT {$column}, exchange_rate FROM {$rates_table} WHERE currency_code = %s AND is_active = 1",
			$target_currency
		));
		
		if ($row && !empty($row->$column)) {
			return floatval($row->$column);
		}
		
		return null;
	}
	
	/**
	 * Convert price from base currency (EUR) to target currency
	 */
	public static function convert_price($base_price, $target_currency, $plan_type = null) {
		global $wpdb;
		
		$currencies = self::get_wise_currencies();
		$currency_info = isset($currencies[$target_currency]) ? $currencies[$target_currency] : ['symbol' => '€', 'decimals' => 2];
		
		// Determine plan type from base price if not specified
		if ($plan_type === null) {
			$plan_type = ($base_price > 10) ? 'yearly' : 'monthly';
		}
		
		// Try to get marketing price from database first
		$marketing_price = self::get_marketing_price($target_currency, $plan_type);
		
		if ($marketing_price !== null) {
			return [
				'price' => $marketing_price,
				'symbol' => $currency_info['symbol'],
				'currency' => $target_currency
			];
		}
		
		// Fallback: EUR base price
		if ($target_currency === 'EUR') {
			return [
				'price' => $base_price,
				'symbol' => '€',
				'currency' => 'EUR'
			];
		}
		
		// Fallback: Calculate by exchange rate
		$rates_table = $wpdb->prefix . 'lh_currency_rates';
		$rate_row = $wpdb->get_row($wpdb->prepare(
			"SELECT exchange_rate FROM {$rates_table} WHERE currency_code = %s AND is_active = 1",
			$target_currency
		));
		$rate = $rate_row ? floatval($rate_row->exchange_rate) : 1.0;
		
		$converted = $base_price * $rate;
		
		// Round based on currency decimals
		$decimals = $currency_info['decimals'];
		if ($decimals === 0) {
			$converted = round($converted);
		} else {
			$converted = round($converted, 2);
		}
		
		return [
			'price' => $converted,
			'symbol' => $currency_info['symbol'],
			'currency' => $target_currency
		];
	}
	
	/**
	 * Get visitor's currency based on their country
	 */
	public static function get_visitor_currency() {
		$country = self::get_visitor_country();
		return self::get_currency_for_country($country);
	}
	
	/**
	 * Get visitor's country from IP
	 */
	public static function get_visitor_country() {
		// 1. Try CloudFlare header first (fastest, most reliable)
		if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
			return $_SERVER['HTTP_CF_IPCOUNTRY'];
		}
		
		// Get real visitor IP
		$ip = self::get_real_ip();
		
		// Check cache first
		$cache_key = 'lh_geo_' . md5($ip);
		$country = get_transient($cache_key);
		if ($country !== false) {
			return $country;
		}
		
		// 2. Try local IP database
		if (file_exists(plugin_dir_path(dirname(__FILE__)) . 'includes/ip-country.php')) {
			require_once plugin_dir_path(dirname(__FILE__)) . 'includes/ip-country.php';
			if (class_exists('LH_IP_Country')) {
				$country = LH_IP_Country::get_country($ip);
				if ($country !== null) {
					set_transient($cache_key, $country, DAY_IN_SECONDS);
					return $country;
				}
			}
		}
		
		// 3. Fallback to external API
		$response = wp_remote_get('http://ip-api.com/json/' . $ip . '?fields=countryCode', ['timeout' => 2]);
		if (!is_wp_error($response)) {
			$data = json_decode(wp_remote_retrieve_body($response), true);
			$country = isset($data['countryCode']) ? $data['countryCode'] : 'US';
		} else {
			$country = 'US';
		}
		
		set_transient($cache_key, $country, DAY_IN_SECONDS);
		return $country;
	}
	
	/**
	 * Get real visitor IP address
	 */
	private static function get_real_ip() {
		$headers = [
			'HTTP_CF_CONNECTING_IP',
			'HTTP_TRUE_CLIENT_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_CLIENT_IP',
			'HTTP_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		];
		
		foreach ($headers as $header) {
			if (!empty($_SERVER[$header])) {
				$ip = $_SERVER[$header];
				
				if (strpos($ip, ',') !== false) {
					$ips = explode(',', $ip);
					$ip = trim($ips[0]);
				}
				
				if (filter_var($ip, FILTER_VALIDATE_IP)) {
					return $ip;
				}
			}
		}
		
		return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
	}
	
	/**
	 * Get currency symbol
	 */
	public static function get_symbol($currency_code) {
		$currencies = self::get_wise_currencies();
		return isset($currencies[$currency_code]) ? $currencies[$currency_code]['symbol'] : '$';
	}
	
	/**
	 * Get currency name
	 */
	public static function get_name($currency_code) {
		$currencies = self::get_wise_currencies();
		return isset($currencies[$currency_code]) ? $currencies[$currency_code]['name'] : 'US Dollar';
	}
	
	/**
	 * Get currency decimals
	 */
	public static function get_decimals($currency_code) {
		$currencies = self::get_wise_currencies();
		return isset($currencies[$currency_code]) ? $currencies[$currency_code]['decimals'] : 2;
	}
}
