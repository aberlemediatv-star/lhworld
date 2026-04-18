<?php
/**
 * LH Streaming Admin Settings
 * 
 * Handles all admin menu pages, settings registration, and settings fields.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Admin {
	
	/**
	 * Initialize admin functionality
	 */
	public static function init() {
		add_action('admin_menu', [__CLASS__, 'register_admin_menu']);
		add_action('admin_init', [__CLASS__, 'register_settings']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);
	}
	
	/**
	 * Enqueue admin assets
	 */
	public static function enqueue_admin_assets($hook) {
		// Only on our plugin pages
		if (strpos($hook, 'lh-streaming') === false) {
			return;
		}
		
		wp_enqueue_style('dashicons');
		wp_enqueue_media();
		
		// Add inline styles for admin
		wp_add_inline_style('dashicons', '
			.lh-password-field {
				display: flex;
				align-items: center;
				gap: 5px;
			}
			.lh-password-field input.regular-text {
				flex: 1;
			}
			.lh-toggle-password {
				padding: 4px 8px !important;
				min-height: 30px;
			}
			.lh-toggle-password .dashicons {
				font-size: 16px;
				width: 16px;
				height: 16px;
			}
		');
	}
	
	/**
	 * Register admin menu pages
	 */
	public static function register_admin_menu() {
		add_menu_page(
			'LH Streaming',
			'LH Streaming',
			'manage_options',
			'lh-streaming',
			[__CLASS__, 'render_settings_page'],
			'dashicons-video-alt3',
			30
		);
		
		add_submenu_page(
			'lh-streaming',
			'Dashboard',
			'Dashboard',
			'manage_options',
			'lh-streaming-dashboard',
			[__CLASS__, 'render_dashboard_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Settings',
			'Settings',
			'manage_options',
			'lh-streaming',
			[__CLASS__, 'render_settings_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Bunny Stream Library',
			'Bunny Library',
			'manage_options',
			'lh-streaming-bunny',
			['LH_Streaming_Plugin', 'render_bunny_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Subscription Plans',
			'Subscription Plans',
			'manage_options',
			'lh-streaming-plans',
			['LH_Streaming_Plugin', 'render_plans_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'API Documentation',
			'API Docs',
			'manage_options',
			'lh-streaming-api-docs',
			['LH_Streaming_Plugin', 'render_api_docs_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Help Center',
			'Help',
			'manage_options',
			'lh-streaming-help',
			['LH_Streaming_Plugin', 'render_help_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Currency Rates',
			'Currency Rates',
			'manage_options',
			'lh-streaming-currencies',
			['LH_Streaming_Plugin', 'render_currencies_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Bulk Import',
			'Bulk Import',
			'manage_options',
			'lh-streaming-bulk-import',
			['LH_Streaming_Plugin', 'render_bulk_import_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Vimeo Library',
			'Vimeo Library',
			'manage_options',
			'lh-streaming-vimeo',
			['LH_Streaming_Plugin', 'render_vimeo_page']
		);
		
		add_submenu_page(
			'lh-streaming',
			'Video Data Overview',
			'Video Data',
			'manage_options',
			'lh-streaming-video-data',
			['LH_Streaming_Plugin', 'render_video_data_page']
		);
	}
	
	/**
	 * Register all settings
	 */
	public static function register_settings() {
		// Core settings
		$settings = [
			'lh_streaming_site_logo',
			'lh_streaming_vast_tag',
			'lh_streaming_bunny_api_key',
			'lh_streaming_bunny_library_id',
			'lh_streaming_bunny_cdn_hostname',
			'lh_streaming_stripe_pk',
			'lh_streaming_stripe_sk',
			'lh_streaming_stripe_webhook_secret',
			'lh_streaming_stripe_price_monthly',
			'lh_streaming_stripe_price_yearly',
			'lh_streaming_tmdb_api_key',
			'lh_streaming_tmdb_bearer_token',
			'lh_streaming_vimeo_access_token',
			'lh_streaming_vimeo_account_name',
			'lh_streaming_vimeo_access_token_2',
			'lh_streaming_vimeo_account_name_2',
			'lh_streaming_youtube_api_key',
			'lh_streaming_support_email',
			'lh_streaming_contact_email',
			'lh_streaming_billing_email',
			'lh_streaming_company_name',
			'lh_streaming_company_address',
			'lh_streaming_google_enabled',
			'lh_streaming_google_client_id',
			'lh_streaming_google_client_secret',
			'lh_streaming_facebook_enabled',
			'lh_streaming_facebook_app_id',
			'lh_streaming_facebook_app_secret',
			'lh_streaming_apple_enabled',
			'lh_streaming_apple_client_id',
			'lh_streaming_apple_team_id',
			'lh_streaming_passkey_enabled',
			'lh_google_verification',
			'lh_bing_verification',
			'lh_yandex_verification',
			'lh_social_facebook',
			'lh_social_twitter',
			'lh_social_instagram',
			'lh_social_youtube',
		];
		
		foreach ($settings as $setting) {
			register_setting('lh_streaming_settings', $setting);
		}
		
		// Branding Section
		add_settings_section('lh_streaming_branding', 'Branding', null, 'lh-streaming');
		add_settings_field('lh_streaming_site_logo', 'Site Logo', [__CLASS__, 'field_site_logo'], 'lh-streaming', 'lh_streaming_branding');
		
		// Company Section
		add_settings_section('lh_streaming_company', 'Company Information', null, 'lh-streaming');
		add_settings_field('lh_streaming_company_name', 'Company Name', [__CLASS__, 'field_company_name'], 'lh-streaming', 'lh_streaming_company');
		add_settings_field('lh_streaming_company_address', 'Company Address', [__CLASS__, 'field_company_address'], 'lh-streaming', 'lh_streaming_company');
		
		// Contact Section
		add_settings_section('lh_streaming_contact', 'Contact & Support', null, 'lh-streaming');
		add_settings_field('lh_streaming_support_email', 'Support Email', [__CLASS__, 'field_support_email'], 'lh-streaming', 'lh_streaming_contact');
		add_settings_field('lh_streaming_contact_email', 'Contact Form Email', [__CLASS__, 'field_contact_email'], 'lh-streaming', 'lh_streaming_contact');
		add_settings_field('lh_streaming_billing_email', 'Billing Email', [__CLASS__, 'field_billing_email'], 'lh-streaming', 'lh_streaming_contact');
		
		// AVOD Section
		add_settings_section('lh_streaming_avod', 'AVOD Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_vast_tag', 'VAST Tag URL', [__CLASS__, 'field_vast_tag'], 'lh-streaming', 'lh_streaming_avod');
		
		// Bunny Section
		add_settings_section('lh_streaming_bunny', 'Bunny Stream Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_bunny_api_key', 'API Key', [__CLASS__, 'field_bunny_api_key'], 'lh-streaming', 'lh_streaming_bunny');
		add_settings_field('lh_streaming_bunny_library_id', 'Library ID', [__CLASS__, 'field_bunny_library_id'], 'lh-streaming', 'lh_streaming_bunny');
		add_settings_field('lh_streaming_bunny_cdn_hostname', 'CDN Hostname', [__CLASS__, 'field_bunny_cdn_hostname'], 'lh-streaming', 'lh_streaming_bunny');
		
		// Stripe Section
		add_settings_section('lh_streaming_stripe', 'Stripe Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_stripe_pk', 'Publishable Key', [__CLASS__, 'field_stripe_pk'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_sk', 'Secret Key', [__CLASS__, 'field_stripe_sk'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_webhook_secret', 'Webhook Secret', [__CLASS__, 'field_stripe_webhook_secret'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_price_monthly', 'Monthly Price ID', [__CLASS__, 'field_stripe_price_monthly'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_price_yearly', 'Yearly Price ID', [__CLASS__, 'field_stripe_price_yearly'], 'lh-streaming', 'lh_streaming_stripe');
		
		// Social Login Section
		add_settings_section('lh_streaming_social_login', 'Social Login Settings', [__CLASS__, 'section_social_login'], 'lh-streaming');
		add_settings_field('lh_streaming_google_enabled', 'Google Login', [__CLASS__, 'field_google_enabled'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_google_client_id', 'Google Client ID', [__CLASS__, 'field_google_client_id'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_google_client_secret', 'Google Client Secret', [__CLASS__, 'field_google_client_secret'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_facebook_enabled', 'Facebook Login', [__CLASS__, 'field_facebook_enabled'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_facebook_app_id', 'Facebook App ID', [__CLASS__, 'field_facebook_app_id'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_facebook_app_secret', 'Facebook App Secret', [__CLASS__, 'field_facebook_app_secret'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_apple_enabled', 'Apple Login', [__CLASS__, 'field_apple_enabled'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_apple_client_id', 'Apple Client ID', [__CLASS__, 'field_apple_client_id'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_apple_team_id', 'Apple Team ID', [__CLASS__, 'field_apple_team_id'], 'lh-streaming', 'lh_streaming_social_login');
		add_settings_field('lh_streaming_passkey_enabled', 'Passkey Login', [__CLASS__, 'field_passkey_enabled'], 'lh-streaming', 'lh_streaming_social_login');
		
		// TMDB Section
		add_settings_section('lh_streaming_tmdb', 'TMDB Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_tmdb_api_key', 'TMDB API Key (v3)', [__CLASS__, 'field_tmdb_api_key'], 'lh-streaming', 'lh_streaming_tmdb');
		add_settings_field('lh_streaming_tmdb_bearer_token', 'TMDB Bearer Token (v4)', [__CLASS__, 'field_tmdb_bearer_token'], 'lh-streaming', 'lh_streaming_tmdb');
		
		// Vimeo Section
		add_settings_section('lh_streaming_vimeo', 'Vimeo Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_vimeo_account_name', 'Account 1 Name', [__CLASS__, 'field_vimeo_account_name'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_access_token', 'Account 1 Access Token', [__CLASS__, 'field_vimeo_access_token'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_account_name_2', 'Account 2 Name', [__CLASS__, 'field_vimeo_account_name_2'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_access_token_2', 'Account 2 Access Token', [__CLASS__, 'field_vimeo_access_token_2'], 'lh-streaming', 'lh_streaming_vimeo');
		
		// YouTube Section
		add_settings_section('lh_streaming_youtube', 'YouTube Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_youtube_api_key', 'API Key', [__CLASS__, 'field_youtube_api_key'], 'lh-streaming', 'lh_streaming_youtube');
		
		// SEO Section
		add_settings_section('lh_streaming_seo', 'SEO & Search Engines', null, 'lh-streaming');
		add_settings_field('lh_google_verification', 'Google Search Console', [__CLASS__, 'field_google_verification'], 'lh-streaming', 'lh_streaming_seo');
		add_settings_field('lh_bing_verification', 'Bing Webmaster Tools', [__CLASS__, 'field_bing_verification'], 'lh-streaming', 'lh_streaming_seo');
		add_settings_field('lh_yandex_verification', 'Yandex Webmaster', [__CLASS__, 'field_yandex_verification'], 'lh-streaming', 'lh_streaming_seo');
		
		// Social Media Section
		add_settings_section('lh_streaming_social_media', 'Social Media Links', null, 'lh-streaming');
		add_settings_field('lh_social_facebook', 'Facebook URL', [__CLASS__, 'field_social_facebook'], 'lh-streaming', 'lh_streaming_social_media');
		add_settings_field('lh_social_twitter', 'Twitter/X URL', [__CLASS__, 'field_social_twitter'], 'lh-streaming', 'lh_streaming_social_media');
		add_settings_field('lh_social_instagram', 'Instagram URL', [__CLASS__, 'field_social_instagram'], 'lh-streaming', 'lh_streaming_social_media');
		add_settings_field('lh_social_youtube', 'YouTube URL', [__CLASS__, 'field_social_youtube'], 'lh-streaming', 'lh_streaming_social_media');
	}
	
	// =========================================================================
	// Settings Field Callbacks
	// =========================================================================
	
	public static function field_site_logo() {
		$val = get_option('lh_streaming_site_logo', '');
		wp_enqueue_media();
		echo '<div class="lh-logo-field">';
		echo '<input type="hidden" name="lh_streaming_site_logo" id="lh_streaming_site_logo" value="' . esc_attr($val) . '" />';
		echo $val ? '<img src="' . esc_url($val) . '" style="max-height:60px;margin-bottom:10px;display:block;" id="lh_logo_preview" />' : '<img src="" style="max-height:60px;margin-bottom:10px;display:none;" id="lh_logo_preview" />';
		echo '<button type="button" class="button" id="lh_upload_logo">Upload Logo</button> ';
		echo '<button type="button" class="button" id="lh_remove_logo" ' . ($val ? '' : 'style="display:none;"') . '>Remove</button>';
		echo '</div>';
		echo '<p class="description">Upload a logo image (recommended: PNG with transparent background, max height 60px)</p>';
		self::output_logo_script();
	}
	
	private static function output_logo_script() {
		?>
		<script>
		jQuery(function($){
			$("#lh_upload_logo").on("click",function(e){
				e.preventDefault();
				var frame = wp.media({title:"Select Logo",multiple:false,library:{type:"image"}});
				frame.on("select",function(){
					var attachment = frame.state().get("selection").first().toJSON();
					$("#lh_streaming_site_logo").val(attachment.url);
					$("#lh_logo_preview").attr("src",attachment.url).show();
					$("#lh_remove_logo").show();
				});
				frame.open();
			});
			$("#lh_remove_logo").on("click",function(){
				$("#lh_streaming_site_logo").val("");
				$("#lh_logo_preview").hide();
				$(this).hide();
			});
		});
		</script>
		<?php
	}
	
	public static function field_support_email() {
		$val = get_option('lh_streaming_support_email', get_option('admin_email'));
		echo '<input type="email" name="lh_streaming_support_email" value="' . esc_attr($val) . '" class="regular-text" placeholder="support@example.com" />';
		echo '<p class="description">Email displayed on Help Center and support pages</p>';
	}
	
	public static function field_contact_email() {
		$val = get_option('lh_streaming_contact_email', get_option('admin_email'));
		echo '<input type="email" name="lh_streaming_contact_email" value="' . esc_attr($val) . '" class="regular-text" placeholder="contact@example.com" />';
		echo '<p class="description">Email where contact form submissions are sent</p>';
	}
	
	public static function field_billing_email() {
		$val = get_option('lh_streaming_billing_email', get_option('admin_email'));
		echo '<input type="email" name="lh_streaming_billing_email" value="' . esc_attr($val) . '" class="regular-text" placeholder="billing@example.com" />';
		echo '<p class="description">Email for billing and subscription inquiries</p>';
	}
	
	public static function field_company_name() {
		$val = get_option('lh_streaming_company_name', 'IMH Group, Inc.');
		echo '<input type="text" name="lh_streaming_company_name" value="' . esc_attr($val) . '" class="regular-text" placeholder="Company Name" />';
		echo '<p class="description">Legal company name displayed on About, Privacy, and Terms pages</p>';
	}
	
	public static function field_company_address() {
		$val = get_option('lh_streaming_company_address', '8 The Green Ste B, Dover, DE 19901, USA');
		echo '<textarea name="lh_streaming_company_address" class="large-text" rows="2" placeholder="Company Address">' . esc_textarea($val) . '</textarea>';
		echo '<p class="description">Company address displayed on legal pages</p>';
	}
	
	public static function field_vast_tag() {
		$val = get_option('lh_streaming_vast_tag', '');
		echo '<input type="url" name="lh_streaming_vast_tag" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://pubads.g.doubleclick.net/..." />';
		echo '<p class="description">VAST Tag URL for pre-roll ads (Google Ad Manager, etc.)</p>';
	}
	
	public static function field_bunny_api_key() {
		$val = get_option('lh_streaming_bunny_api_key', '');
		echo '<input type="password" name="lh_streaming_bunny_api_key" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<p class="description">Your Bunny Stream API Key</p>';
	}
	
	public static function field_bunny_library_id() {
		$val = get_option('lh_streaming_bunny_library_id', '');
		echo '<input type="text" name="lh_streaming_bunny_library_id" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<p class="description">Your Bunny Stream Library ID</p>';
	}
	
	public static function field_bunny_cdn_hostname() {
		$val = get_option('lh_streaming_bunny_cdn_hostname', '');
		echo '<input type="text" name="lh_streaming_bunny_cdn_hostname" value="' . esc_attr($val) . '" class="regular-text" placeholder="vz-xxxxx.b-cdn.net" />';
		echo '<p class="description">CDN hostname for HLS playback URLs</p>';
	}
	
	public static function field_stripe_pk() {
		$val = get_option('lh_streaming_stripe_pk', '');
		echo '<input type="text" name="lh_streaming_stripe_pk" value="' . esc_attr($val) . '" class="regular-text" placeholder="pk_live_..." />';
		echo '<p class="description">Stripe Publishable Key (starts with pk_)</p>';
	}
	
	public static function field_stripe_sk() {
		$val = get_option('lh_streaming_stripe_sk', '');
		echo '<input type="password" name="lh_streaming_stripe_sk" value="' . esc_attr($val) . '" class="regular-text" placeholder="sk_live_..." />';
		echo '<p class="description">Stripe Secret Key (starts with sk_)</p>';
	}
	
	public static function field_stripe_webhook_secret() {
		$val = get_option('lh_streaming_stripe_webhook_secret', '');
		echo '<input type="password" name="lh_streaming_stripe_webhook_secret" value="' . esc_attr($val) . '" class="regular-text" placeholder="whsec_..." />';
		echo '<p class="description">Webhook signing secret from Stripe Dashboard</p>';
	}
	
	public static function field_stripe_price_monthly() {
		$val = get_option('lh_streaming_stripe_price_monthly', '');
		echo '<input type="text" name="lh_streaming_stripe_price_monthly" value="' . esc_attr($val) . '" class="regular-text" placeholder="price_..." />';
		echo '<p class="description">Stripe Price ID for monthly subscription</p>';
	}
	
	public static function field_stripe_price_yearly() {
		$val = get_option('lh_streaming_stripe_price_yearly', '');
		echo '<input type="text" name="lh_streaming_stripe_price_yearly" value="' . esc_attr($val) . '" class="regular-text" placeholder="price_..." />';
		echo '<p class="description">Stripe Price ID for yearly subscription</p>';
	}
	
	public static function section_social_login() {
		echo '<p>Configure social login providers. Enable each provider and enter the API credentials. Callback URLs:</p>';
		echo '<ul style="list-style:disc;margin-left:20px;color:#666;">';
		echo '<li><strong>Google:</strong> <code>' . esc_html(home_url('/wp-json/lh-streaming/v1/auth/google/callback')) . '</code></li>';
		echo '<li><strong>Facebook:</strong> <code>' . esc_html(home_url('/wp-json/lh-streaming/v1/auth/facebook/callback')) . '</code></li>';
		echo '<li><strong>Apple:</strong> <code>' . esc_html(home_url('/wp-json/lh-streaming/v1/auth/apple/callback')) . '</code></li>';
		echo '</ul>';
	}
	
	public static function field_google_enabled() {
		$val = get_option('lh_streaming_google_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_google_enabled" value="1" ' . checked($val, '1', false) . ' /> Enabled</label>';
	}
	
	public static function field_facebook_enabled() {
		$val = get_option('lh_streaming_facebook_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_facebook_enabled" value="1" ' . checked($val, '1', false) . ' /> Enabled</label>';
	}
	
	public static function field_apple_enabled() {
		$val = get_option('lh_streaming_apple_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_apple_enabled" value="1" ' . checked($val, '1', false) . ' /> Enabled</label>';
	}
	
	public static function field_passkey_enabled() {
		$val = get_option('lh_streaming_passkey_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_passkey_enabled" value="1" ' . checked($val, '1', false) . ' /> Enabled</label>';
	}
	
	public static function field_google_client_id() {
		$val = get_option('lh_streaming_google_client_id', '');
		echo '<input type="text" name="lh_streaming_google_client_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="xxx.apps.googleusercontent.com" />';
	}
	
	public static function field_google_client_secret() {
		$val = get_option('lh_streaming_google_client_secret', '');
		echo '<input type="password" name="lh_streaming_google_client_secret" value="' . esc_attr($val) . '" class="regular-text" />';
	}
	
	public static function field_facebook_app_id() {
		$val = get_option('lh_streaming_facebook_app_id', '');
		echo '<input type="text" name="lh_streaming_facebook_app_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="123456789" />';
	}
	
	public static function field_facebook_app_secret() {
		$val = get_option('lh_streaming_facebook_app_secret', '');
		echo '<input type="password" name="lh_streaming_facebook_app_secret" value="' . esc_attr($val) . '" class="regular-text" />';
	}
	
	public static function field_apple_client_id() {
		$val = get_option('lh_streaming_apple_client_id', '');
		echo '<input type="text" name="lh_streaming_apple_client_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="com.yourapp.service" />';
	}
	
	public static function field_apple_team_id() {
		$val = get_option('lh_streaming_apple_team_id', '');
		echo '<input type="text" name="lh_streaming_apple_team_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="ABCD1234" />';
	}
	
	public static function field_tmdb_api_key() {
		$val = get_option('lh_streaming_tmdb_api_key', '');
		self::render_password_field('lh_streaming_tmdb_api_key', $val);
		echo '<p class="description">TMDB API Key (v3 auth). Get one at <a href="https://www.themoviedb.org/settings/api" target="_blank">themoviedb.org</a></p>';
	}
	
	public static function field_tmdb_bearer_token() {
		$val = get_option('lh_streaming_tmdb_bearer_token', '');
		self::render_password_field('lh_streaming_tmdb_bearer_token', $val);
		echo '<p class="description">TMDB Bearer Token (v4 auth / Read Access Token)</p>';
	}
	
	public static function field_vimeo_account_name() {
		$val = get_option('lh_streaming_vimeo_account_name', '');
		echo '<input type="text" name="lh_streaming_vimeo_account_name" value="' . esc_attr($val) . '" class="regular-text" placeholder="Main Account" />';
	}
	
	public static function field_vimeo_access_token() {
		$val = get_option('lh_streaming_vimeo_access_token', '');
		self::render_password_field('lh_streaming_vimeo_access_token', $val);
	}
	
	public static function field_vimeo_account_name_2() {
		$val = get_option('lh_streaming_vimeo_account_name_2', '');
		echo '<input type="text" name="lh_streaming_vimeo_account_name_2" value="' . esc_attr($val) . '" class="regular-text" placeholder="Second Account" />';
	}
	
	public static function field_vimeo_access_token_2() {
		$val = get_option('lh_streaming_vimeo_access_token_2', '');
		self::render_password_field('lh_streaming_vimeo_access_token_2', $val);
	}
	
	public static function field_youtube_api_key() {
		$val = get_option('lh_streaming_youtube_api_key', '');
		self::render_password_field('lh_streaming_youtube_api_key', $val);
		echo '<p class="description">YouTube Data API Key</p>';
	}
	
	public static function field_google_verification() {
		$val = get_option('lh_google_verification', '');
		echo '<input type="text" name="lh_google_verification" value="' . esc_attr($val) . '" class="regular-text" placeholder="e.g. abc123xyz..." />';
		echo '<p class="description">Verification code from Google Search Console</p>';
	}
	
	public static function field_bing_verification() {
		$val = get_option('lh_bing_verification', '');
		echo '<input type="text" name="lh_bing_verification" value="' . esc_attr($val) . '" class="regular-text" />';
	}
	
	public static function field_yandex_verification() {
		$val = get_option('lh_yandex_verification', '');
		echo '<input type="text" name="lh_yandex_verification" value="' . esc_attr($val) . '" class="regular-text" />';
	}
	
	public static function field_social_facebook() {
		$val = get_option('lh_social_facebook', '');
		echo '<input type="url" name="lh_social_facebook" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://facebook.com/yourpage" />';
	}
	
	public static function field_social_twitter() {
		$val = get_option('lh_social_twitter', '');
		echo '<input type="url" name="lh_social_twitter" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://twitter.com/yourhandle" />';
	}
	
	public static function field_social_instagram() {
		$val = get_option('lh_social_instagram', '');
		echo '<input type="url" name="lh_social_instagram" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://instagram.com/yourhandle" />';
	}
	
	public static function field_social_youtube() {
		$val = get_option('lh_social_youtube', '');
		echo '<input type="url" name="lh_social_youtube" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://youtube.com/@yourchannel" />';
	}
	
	/**
	 * Helper: Render password field with toggle
	 */
	private static function render_password_field($name, $value) {
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr($value) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="' . esc_attr($name) . '" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
	}
	
	// =========================================================================
	// Page Renderers
	// =========================================================================
	
	public static function render_settings_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html(get_admin_page_title()); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields('lh_streaming_settings');
				do_settings_sections('lh-streaming');
				submit_button('Save Settings');
				?>
			</form>
		</div>
		<script>
		jQuery(function($) {
			$(document).on('click', '.lh-toggle-password', function() {
				var target = $('#' + $(this).data('target'));
				var icon = $(this).find('.dashicons');
				if (target.attr('type') === 'password') {
					target.attr('type', 'text');
					icon.removeClass('dashicons-visibility').addClass('dashicons-hidden');
				} else {
					target.attr('type', 'password');
					icon.removeClass('dashicons-hidden').addClass('dashicons-visibility');
				}
			});
		});
		</script>
		<?php
	}
	
	public static function render_dashboard_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		// Get stats
		$total_videos = wp_count_posts('lh_video')->publish;
		$total_users = count_users()['total_users'];
		$active_subscribers = count(get_users([
			'meta_key' => '_lh_subscription_status',
			'meta_value' => 'active',
		]));
		
		?>
		<div class="wrap">
			<h1>LH Streaming Dashboard</h1>
			
			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px;">
				<div style="background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
					<h3 style="margin: 0 0 10px 0; color: #666;">Total Videos</h3>
					<p style="font-size: 36px; margin: 0; font-weight: bold;"><?php echo esc_html($total_videos); ?></p>
				</div>
				
				<div style="background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
					<h3 style="margin: 0 0 10px 0; color: #666;">Total Users</h3>
					<p style="font-size: 36px; margin: 0; font-weight: bold;"><?php echo esc_html($total_users); ?></p>
				</div>
				
				<div style="background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
					<h3 style="margin: 0 0 10px 0; color: #666;">Active Subscribers</h3>
					<p style="font-size: 36px; margin: 0; font-weight: bold; color: #46b450;"><?php echo esc_html($active_subscribers); ?></p>
				</div>
				
				<div style="background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
					<h3 style="margin: 0 0 10px 0; color: #666;">Plugin Version</h3>
					<p style="font-size: 36px; margin: 0; font-weight: bold;"><?php echo esc_html(LH_STREAMING_VERSION); ?></p>
				</div>
			</div>
			
			<div style="margin-top: 30px; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
				<h2>Quick Links</h2>
				<p>
					<a href="<?php echo admin_url('edit.php?post_type=lh_video'); ?>" class="button">Manage Videos</a>
					<a href="<?php echo admin_url('admin.php?page=lh-streaming'); ?>" class="button">Settings</a>
					<a href="<?php echo admin_url('admin.php?page=lh-streaming-bulk-import'); ?>" class="button">Bulk Import</a>
					<a href="<?php echo home_url('/video-sitemap.xml'); ?>" class="button" target="_blank">Video Sitemap</a>
				</p>
			</div>
		</div>
		<?php
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Admin', 'init']);
