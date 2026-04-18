<?php
/**
 * Plugin Name: LH Streaming
 * Description: Video streaming platform with Netflix-style UI, HLS player, and multi-source support.
 * Version: 1.2.2
 * Author: IMH Group, Inc.
 * Author URI: https://imhgroup.com
 * License: Proprietary
 */

if (!defined('ABSPATH')) {
	exit;
}

// Define plugin constants
define('LH_STREAMING_VERSION', '1.2.2');
define('LH_STREAMING_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LH_STREAMING_PLUGIN_URL', plugin_dir_url(__FILE__));

// Autoloader for LH classes
spl_autoload_register(function($class) {
	// Only handle LH_ prefixed classes
	if (strpos($class, 'LH_') !== 0) {
		return;
	}
	
	// Convert class name to file name: LH_Translations -> class-lh-translations.php
	$file_name = 'class-' . strtolower(str_replace('_', '-', $class)) . '.php';
	$file_path = LH_STREAMING_PLUGIN_DIR . 'includes/' . $file_name;
	
	if (file_exists($file_path)) {
		require_once $file_path;
	}
});

// Preload essential classes that are needed immediately
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-translations.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-rate-limiter.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-admin-render.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-admin.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-logger.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-referrals.php';
require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-theme-installer.php';

// Install bundled theme on plugin activation
register_activation_hook(__FILE__, function() {
	LH_Theme_Installer::maybe_install_theme();
});

// Show notice if theme installation failed
add_action('admin_notices', ['LH_Theme_Installer', 'admin_notice_theme_missing']);

// Load WP-CLI commands if available
if (defined('WP_CLI') && WP_CLI) {
	require_once LH_STREAMING_PLUGIN_DIR . 'includes/class-lh-cli.php';
}

// Initialize Rate Limiter for API protection
add_action('init', ['LH_Rate_Limiter', 'init']);
add_action('init', ['LH_Logger', 'init']);

final class LH_Streaming_Plugin {
	const CPT = 'lh_video';
	const TAX_GENRE = 'lh_genre';
	const META_SOURCES = '_lh_streaming_sources';
	const META_AVOD = '_lh_streaming_avod';
	const META_PAYWALL = '_lh_streaming_paywall';
	const META_VIDEO_TYPE = '_lh_streaming_video_type';

	// Languages are now managed centrally in LH_Translations class
	// Use self::get_supported_languages() instead of self::SUPPORTED_LANGUAGES
	const DEFAULT_LANGUAGE = 'en';
	
	/**
	 * Get supported languages from central source (LH_Translations)
	 * @return array List of supported language codes
	 */
	public static function get_supported_languages() {
		if (class_exists('LH_Translations')) {
			return LH_Translations::SUPPORTED_LANGUAGES;
		}
		return ['en']; // Fallback
	}

	public static function init() {
		add_action('init', [__CLASS__, 'register_post_type']);
		add_action('init', [__CLASS__, 'register_taxonomy']);
		add_action('init', [__CLASS__, 'init_language']);
		add_action('add_meta_boxes', [__CLASS__, 'register_metaboxes']);
		add_action('save_post', [__CLASS__, 'save_sources_metabox']);

		add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
		add_action('wp_body_open', [__CLASS__, 'render_site_header']);
		add_action('wp_footer', [__CLASS__, 'render_site_footer']);
		add_action('wp_footer', [__CLASS__, 'render_cookie_banner']);
		
		add_action('wp_ajax_lh_set_language', [__CLASS__, 'ajax_set_language']);
		add_action('wp_ajax_nopriv_lh_set_language', [__CLASS__, 'ajax_set_language']);

		add_shortcode('lh_catalog', [__CLASS__, 'shortcode_catalog']);
		add_shortcode('lh_netflix', [__CLASS__, 'shortcode_netflix']);
		add_shortcode('lh_player', [__CLASS__, 'shortcode_player']);

		add_filter('single_template', [__CLASS__, 'single_video_template']);
		add_filter('archive_template', [__CLASS__, 'video_archive_template']);
		add_filter('taxonomy_template', [__CLASS__, 'genre_archive_template']);
		// Custom page templates disabled - using CSS fixes instead
		add_filter('lh_streaming_can_view', [__CLASS__, 'default_paywall_check'], 10, 2);

		// Admin menu and settings handled by LH_Admin class (includes/class-lh-admin.php)
		add_action('init', [__CLASS__, 'create_footer_pages']); // Create pages on any page load

		add_filter('manage_' . self::CPT . '_posts_columns', [__CLASS__, 'admin_columns']);
		add_action('manage_' . self::CPT . '_posts_custom_column', [__CLASS__, 'admin_column_content'], 10, 2);

		// Bulk actions for TMDB data fetch
		add_filter('bulk_actions-edit-' . self::CPT, [__CLASS__, 'register_bulk_actions']);
		add_filter('handle_bulk_actions-edit-' . self::CPT, [__CLASS__, 'handle_bulk_actions'], 10, 3);
		add_action('admin_notices', [__CLASS__, 'bulk_action_admin_notice']);

		add_action('wp_ajax_lh_bunny_list', [__CLASS__, 'ajax_bunny_list']);
		add_action('wp_ajax_lh_bunny_upload', [__CLASS__, 'ajax_bunny_upload']);
		add_action('wp_ajax_lh_vimeo_list', [__CLASS__, 'ajax_vimeo_list']);
		add_action('wp_ajax_lh_vimeo_fetch_url', [__CLASS__, 'ajax_vimeo_fetch_url']);
		add_action('wp_ajax_lh_youtube_fetch_playlist', [__CLASS__, 'ajax_youtube_fetch_playlist']);
		add_action('wp_ajax_lh_youtube_fetch_urls', [__CLASS__, 'ajax_youtube_fetch_urls']);
		add_action('wp_ajax_lh_save_video_data', [__CLASS__, 'ajax_save_video_data']);

		// Stripe handlers moved to LH_Stripe class (includes/class-lh-stripe.php)
		add_action('rest_api_init', [__CLASS__, 'register_app_api']);
		add_shortcode('lh_subscribe', [__CLASS__, 'shortcode_subscribe']);
		add_shortcode('lh_account', [__CLASS__, 'shortcode_account']);
		add_shortcode('lh_login', [__CLASS__, 'shortcode_login']);
		add_shortcode('lh_register', [__CLASS__, 'shortcode_register']);
		
		// Custom login/register AJAX handlers
		add_action('wp_ajax_nopriv_lh_ajax_login', [__CLASS__, 'ajax_login']);
		add_action('wp_ajax_nopriv_lh_ajax_register', [__CLASS__, 'ajax_register']);
		add_action('wp_ajax_nopriv_lh_social_auth', [__CLASS__, 'ajax_social_auth']);
		add_action('wp_ajax_lh_social_auth', [__CLASS__, 'ajax_social_auth']);
		
		// Override WordPress login page
		add_action('login_init', [__CLASS__, 'redirect_login_page']);
		add_filter('login_url', [__CLASS__, 'custom_login_url'], 10, 3);
		add_filter('register_url', [__CLASS__, 'custom_register_url']);

		add_action('wp_ajax_lh_tmdb_search', [__CLASS__, 'ajax_tmdb_search']);
		add_action('wp_ajax_lh_tmdb_get', [__CLASS__, 'ajax_tmdb_get']);
		add_action('wp_ajax_lh_youtube_get_metadata', [__CLASS__, 'ajax_youtube_get_metadata']);
		add_action('wp_ajax_lh_bulk_import', [__CLASS__, 'ajax_bulk_import']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);

		add_action('wp_ajax_lh_search_autocomplete', [__CLASS__, 'ajax_search_autocomplete']);
		add_action('wp_ajax_nopriv_lh_search_autocomplete', [__CLASS__, 'ajax_search_autocomplete']);
		add_shortcode('lh_search', [__CLASS__, 'shortcode_search']);

		add_action('wp_ajax_lh_rate_video', [__CLASS__, 'ajax_rate_video']);
		add_action('wp_ajax_lh_toggle_favorite', [__CLASS__, 'ajax_toggle_favorite']);
		add_action('wp_ajax_lh_update_watch_progress', [__CLASS__, 'ajax_update_watch_progress']);

		add_shortcode('lh_favorites', [__CLASS__, 'shortcode_favorites']);
		add_shortcode('lh_history', [__CLASS__, 'shortcode_history']);
		add_shortcode('lh_related', [__CLASS__, 'shortcode_related']);
		add_shortcode('lh_recommendations', [__CLASS__, 'shortcode_recommendations']);
		add_shortcode('lh_help', [__CLASS__, 'shortcode_help']);
		add_shortcode('lh_contact', [__CLASS__, 'shortcode_contact']);
		add_shortcode('lh_privacy', [__CLASS__, 'shortcode_privacy']);
		add_shortcode('lh_terms', [__CLASS__, 'shortcode_terms']);
		add_shortcode('lh_about', [__CLASS__, 'shortcode_about']);

		add_action('init', [__CLASS__, 'create_analytics_table']);
		add_action('wp_ajax_lh_track_view', [__CLASS__, 'ajax_track_view']);
		add_action('wp_ajax_nopriv_lh_track_view', [__CLASS__, 'ajax_track_view']);

		add_action('wp_ajax_lh_contact_form', [__CLASS__, 'ajax_contact_form']);
		add_action('wp_ajax_nopriv_lh_contact_form', [__CLASS__, 'ajax_contact_form']);

		// Email notifications
		add_filter('wp_mail_content_type', function() { return 'text/html'; });

		// Extend search to include video metadata (resolution, audio, subtitles, country, cast, director)
		add_filter('posts_search', [__CLASS__, 'extend_video_search'], 10, 2);
		add_filter('posts_join', [__CLASS__, 'extend_video_search_join'], 10, 2);
		add_filter('posts_distinct', [__CLASS__, 'extend_video_search_distinct'], 10, 2);
	}

	/**
	 * Save JSON meta data directly to database to avoid WordPress escaping issues
	 * WordPress's update_post_meta can corrupt JSON with special characters
	 */
	public static function save_json_meta($post_id, $meta_key, $data) {
		global $wpdb;
		
		// Encode with proper flags
		$json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		
		// Delete existing meta
		$wpdb->delete($wpdb->postmeta, [
			'post_id' => $post_id,
			'meta_key' => $meta_key,
		]);
		
		// Insert directly
		$wpdb->insert($wpdb->postmeta, [
			'post_id' => $post_id,
			'meta_key' => $meta_key,
			'meta_value' => $json,
		]);
		
		// Clear cache
		wp_cache_delete($post_id, 'post_meta');
	}

	public static function register_post_type() {
		register_post_type(self::CPT, [
			'labels' => [
				'name' => 'Videos',
				'singular_name' => 'Video',
			],
			'public' => true,
			'show_in_rest' => true,
			'has_archive' => true,
			'menu_icon' => 'dashicons-video-alt3',
			'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
			'rewrite' => ['slug' => 'videos'],
		]);
	}

	public static function register_taxonomy() {
		register_taxonomy(self::TAX_GENRE, self::CPT, [
			'labels' => [
				'name' => 'Genres',
				'singular_name' => 'Genre',
				'add_new_item' => 'Add New Genre',
			],
			'public' => true,
			'hierarchical' => true,
			'show_in_rest' => true,
			'rewrite' => ['slug' => 'genre'],
		]);
	}

	public static function register_metaboxes() {
		add_meta_box(
			'lh_streaming_sources',
			'Video Sources / Dubs',
			[__CLASS__, 'render_sources_metabox'],
			self::CPT,
			'normal',
			'high'
		);
		add_meta_box(
			'lh_streaming_options',
			'Video Options (AVOD / Paywall)',
			[__CLASS__, 'render_options_metabox'],
			self::CPT,
			'side',
			'default'
		);
		add_meta_box(
			'lh_streaming_tmdb',
			'TMDB Data Enrichment',
			[__CLASS__, 'render_tmdb_metabox'],
			self::CPT,
			'normal',
			'high'
		);
		add_meta_box(
			'lh_streaming_details',
			'Video Details (Cast, Country, Resolution, Languages)',
			[__CLASS__, 'render_details_metabox'],
			self::CPT,
			'normal',
			'default'
		);
	}

	public static function render_tmdb_metabox($post) {
		$tmdb_id = get_post_meta($post->ID, '_lh_tmdb_id', true);
		$tmdb_data = get_post_meta($post->ID, '_lh_tmdb_data', true);
		$translations = json_decode(get_post_meta($post->ID, '_lh_translations', true), true) ?: [];
		?>
		<div id="lh-tmdb-box">
			<p>
				<label><strong>Search TMDB:</strong></label><br>
				<input type="text" id="lh-tmdb-search" class="regular-text" placeholder="Enter movie title..." style="width:60%" />
				<button type="button" class="button" id="lh-tmdb-search-btn">Search</button>
			</p>
			<div id="lh-tmdb-results" style="margin:10px 0;max-height:300px;overflow-y:auto;"></div>
			<input type="hidden" name="lh_tmdb_id" id="lh-tmdb-id" value="<?php echo esc_attr($tmdb_id); ?>" />
			<?php if ($tmdb_id && $tmdb_data) : $data = json_decode($tmdb_data, true); ?>
			<div id="lh-tmdb-selected" style="background:#f9f9f9;padding:10px;border-radius:4px;margin-top:10px;">
				<strong>Selected:</strong> <?php echo esc_html($data['title'] ?? ''); ?> (<?php echo esc_html(substr($data['release_date'] ?? '', 0, 4)); ?>)
				<br><small>TMDB ID: <?php echo esc_html($tmdb_id); ?></small>
				<button type="button" class="button button-small" id="lh-tmdb-apply">Apply Data to Post</button>
			</div>
			<?php else : ?>
			<div id="lh-tmdb-selected" style="display:none;background:#f9f9f9;padding:10px;border-radius:4px;margin-top:10px;"></div>
			<?php endif; ?>
			
			<?php if (!empty($translations)) : ?>
			<div style="margin-top:15px;">
				<h4 style="margin-bottom:10px;">🌍 Language-Specific Titles & Descriptions</h4>
				<p class="description">Edit titles and descriptions for each language. Changes are saved when you update the post.</p>
				<div id="lh-translations-editor" style="max-height:400px;overflow-y:auto;">
					<?php 
					$lang_names = [
						'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'es' => 'Español',
						'it' => 'Italiano', 'pt' => 'Português', 'nl' => 'Nederlands', 'pl' => 'Polski',
						'ru' => 'Русский', 'ja' => '日本語', 'ko' => '한국어', 'zh' => '中文',
						'ar' => 'العربية', 'hi' => 'हिन्दी', 'tr' => 'Türkçe', 'sv' => 'Svenska',
						'da' => 'Dansk', 'no' => 'Norsk', 'fi' => 'Suomi', 'cs' => 'Čeština',
						'hu' => 'Magyar', 'ro' => 'Română', 'el' => 'Ελληνικά', 'he' => 'עברית',
						'th' => 'ไทย', 'vi' => 'Tiếng Việt', 'id' => 'Bahasa Indonesia', 'ms' => 'Bahasa Melayu',
					];
					foreach ($translations as $lang => $trans) : 
						$lang_label = $lang_names[$lang] ?? strtoupper($lang);
					?>
					<div style="border:1px solid #ddd;padding:10px;margin-bottom:10px;border-radius:4px;background:#fff;">
						<strong><?php echo esc_html($lang_label); ?> (<?php echo esc_html($lang); ?>)</strong>
						<div style="margin-top:8px;">
							<label style="display:block;margin-bottom:3px;">Title:</label>
							<input type="text" name="lh_translations[<?php echo esc_attr($lang); ?>][title]" 
								value="<?php echo esc_attr($trans['title'] ?? ''); ?>" 
								style="width:100%;" />
						</div>
						<div style="margin-top:8px;">
							<label style="display:block;margin-bottom:3px;">Description:</label>
							<textarea name="lh_translations[<?php echo esc_attr($lang); ?>][overview]" 
								rows="3" style="width:100%;"><?php echo esc_textarea($trans['overview'] ?? ''); ?></textarea>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function enqueue_admin_assets($hook) {
		global $post_type;
		if (($hook === 'post.php' || $hook === 'post-new.php') && $post_type === self::CPT) {
			wp_enqueue_script('lh-streaming-admin', plugins_url('assets/lh-admin.js', __FILE__), ['jquery'], '0.1.0', true);
			wp_localize_script('lh-streaming-admin', 'LHAdmin', [
				'ajaxurl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('lh_tmdb_nonce'),
				'youtube_nonce' => wp_create_nonce('lh_youtube_nonce'),
			]);
		}
	}

	public static function render_options_metabox($post) {
		$video_type = get_post_meta($post->ID, self::META_VIDEO_TYPE, true);
		$avod = get_post_meta($post->ID, self::META_AVOD, true);
		$paywall = get_post_meta($post->ID, self::META_PAYWALL, true);
		
		if (!$video_type) $video_type = 'avod';

		echo '<p><strong>Video Type</strong></p>';
		echo '<select name="lh_streaming_video_type" style="width:100%">';
		echo '<option value="avod" ' . selected($video_type, 'avod', false) . '>AVOD (Free with Ads)</option>';
		echo '<option value="svod" ' . selected($video_type, 'svod', false) . '>SVOD (Subscription Only)</option>';
		echo '<option value="tvod" ' . selected($video_type, 'tvod', false) . '>TVOD (Pay Per View)</option>';
		echo '<option value="free" ' . selected($video_type, 'free', false) . '>Free (No Ads, No Subscription)</option>';
		echo '</select>';
		echo '<p class="description">AVOD = Ads, SVOD = Subscription, TVOD = Purchase, Free = Open</p>';

		echo '<p style="margin-top:12px"><strong>AVOD Settings</strong></p>';
		echo '<label><input type="checkbox" name="lh_streaming_avod" value="enabled" ' . checked($avod, 'enabled', false) . ' /> Enable Pre-Roll Ads</label>';
		echo '<p class="description">Only applies to AVOD videos. Requires VAST Tag URL.</p>';

		echo '<p style="margin-top:12px"><strong>Access Control</strong></p>';
		echo '<select name="lh_streaming_paywall" style="width:100%">';
		echo '<option value="public" ' . selected($paywall, 'public', false) . '>Public (everyone)</option>';
		echo '<option value="members_only" ' . selected($paywall, 'members_only', false) . '>Members Only (logged in)</option>';
		echo '<option value="subscribers_only" ' . selected($paywall, 'subscribers_only', false) . '>Subscribers Only (Stripe)</option>';
		echo '</select>';
		echo '<p class="description">For SVOD, set to "Subscribers Only".</p>';
	}

	public static function render_details_metabox($post) {
		$details = get_post_meta($post->ID, '_lh_video_details', true);
		// Handle both JSON string and array formats for backwards compatibility
		if (is_string($details) && !empty($details)) {
			$details = json_decode($details, true) ?: [];
		} elseif (!is_array($details)) {
			$details = [];
		}
		
		$resolution = $details['resolution'] ?? '';
		$audio_tracks = $details['audio_tracks'] ?? '';
		$subtitle_tracks = $details['subtitle_tracks'] ?? '';
		$country = $details['country'] ?? '';
		?>
		<table class="form-table">
			<tr>
				<th><label for="lh_resolution">Resolution</label></th>
				<td>
					<select name="lh_video_details[resolution]" id="lh_resolution" style="width:200px">
						<option value="">-- Select --</option>
						<option value="4K UHD" <?php selected($resolution, '4K UHD'); ?>>4K UHD (2160p)</option>
						<option value="1080p" <?php selected($resolution, '1080p'); ?>>Full HD (1080p)</option>
						<option value="720p" <?php selected($resolution, '720p'); ?>>HD (720p)</option>
						<option value="480p" <?php selected($resolution, '480p'); ?>>SD (480p)</option>
					</select>
					<p class="description">Maximum video resolution available</p>
				</td>
			</tr>
			<tr>
				<th><label for="lh_audio_tracks">Audio Tracks</label></th>
				<td>
					<input type="text" name="lh_video_details[audio_tracks]" id="lh_audio_tracks" value="<?php echo esc_attr($audio_tracks); ?>" class="regular-text" placeholder="e.g. German, English, Japanese" />
					<p class="description">Comma-separated list of available audio languages</p>
				</td>
			</tr>
			<tr>
				<th><label for="lh_subtitle_tracks">Subtitle Tracks</label></th>
				<td>
					<input type="text" name="lh_video_details[subtitle_tracks]" id="lh_subtitle_tracks" value="<?php echo esc_attr($subtitle_tracks); ?>" class="regular-text" placeholder="e.g. German, English, French" />
					<p class="description">Comma-separated list of available subtitle languages</p>
				</td>
			</tr>
			<tr>
				<th><label for="lh_country">Country</label></th>
				<td>
					<input type="text" name="lh_video_details[country]" id="lh_country" value="<?php echo esc_attr($country); ?>" class="regular-text" placeholder="e.g. USA, Japan" />
					<p class="description">Production country/countries</p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function get_sources($post_id) {
		$raw = get_post_meta($post_id, self::META_SOURCES, true);
		if (!is_string($raw) || $raw === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : [];
	}

	public static function render_sources_metabox($post) {
		wp_nonce_field('lh_streaming_save_sources', 'lh_streaming_sources_nonce');
		$sources = self::get_sources($post->ID);
		if (!is_array($sources)) {
			$sources = [];
		}

		$providers = [
			'bunny_hls' => 'Bunny HLS (.m3u8)',
			'vimeo_token' => 'Vimeo (token/URL embed)',
			'youtube' => 'YouTube (embed)',
		];

		echo '<div id="lh-streaming-sources">';
		echo '<p>Each source represents one dub/language option.</p>';

		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th style="width: 12%">Lang</th>';
		echo '<th style="width: 18%">Label</th>';
		echo '<th style="width: 18%">Provider</th>';
		echo '<th>URL / ID</th>';
		echo '<th style="width: 18%">Brand (optional)</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		if (count($sources) === 0) {
			$sources[] = ['language' => 'de', 'label' => 'Deutsch', 'provider' => 'bunny_hls', 'value' => '', 'brand' => ''];
		}

		foreach ($sources as $idx => $src) {
			$language = isset($src['language']) ? sanitize_text_field($src['language']) : '';
			$label = isset($src['label']) ? sanitize_text_field($src['label']) : '';
			$provider = isset($src['provider']) ? sanitize_text_field($src['provider']) : 'bunny_hls';
			$value = isset($src['value']) ? esc_attr($src['value']) : '';
			$brand = isset($src['brand']) ? sanitize_text_field($src['brand']) : '';

			echo '<tr>';
			echo '<td><input type="text" name="lh_streaming_sources[' . intval($idx) . '][language]" value="' . esc_attr($language) . '" placeholder="de" /></td>';
			echo '<td><input type="text" name="lh_streaming_sources[' . intval($idx) . '][label]" value="' . esc_attr($label) . '" placeholder="Deutsch (Dub)" /></td>';
			echo '<td><select name="lh_streaming_sources[' . intval($idx) . '][provider]">';
			foreach ($providers as $key => $name) {
				$selected = selected($provider, $key, false);
				echo '<option value="' . esc_attr($key) . '" ' . $selected . '>' . esc_html($name) . '</option>';
			}
			echo '</select></td>';
			echo '<td><input style="width: 100%" type="text" name="lh_streaming_sources[' . intval($idx) . '][value]" value="' . $value . '" placeholder="https://...m3u8 OR vimeo url/id OR youtube id" /></td>';
			echo '<td><input type="text" name="lh_streaming_sources[' . intval($idx) . '][brand]" value="' . esc_attr($brand) . '" placeholder="Powered by YouTube" /></td>';
			echo '</tr>';
		}

		echo '</tbody>';
		echo '</table>';
		echo '<p><button type="button" class="button" id="lh-streaming-add-source">Add source</button></p>';
		echo '</div>';

		$tpl_row = '<tr>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][language]" value="" placeholder="de" /></td>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][label]" value="" placeholder="Deutsch (Dub)" /></td>'
			. '<td><select name="lh_streaming_sources[__i__][provider]">'
			. implode('', array_map(function ($key) use ($providers) {
				return '<option value="' . esc_attr($key) . '">' . esc_html($providers[$key]) . '</option>';
			}, array_keys($providers)))
			. '</select></td>'
			. '<td><input style="width: 100%" type="text" name="lh_streaming_sources[__i__][value]" value="" placeholder="https://...m3u8 OR vimeo url/id OR youtube id" /></td>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][brand]" value="" placeholder="Powered by YouTube" /></td>'
			. '</tr>';

		echo '<script type="text/javascript">window.LH_STREAMING_ROW_TPL = ' . wp_json_encode($tpl_row) . ';</script>';
	}

	public static function save_sources_metabox($post_id) {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}
		if (!isset($_POST['lh_streaming_sources_nonce']) || !wp_verify_nonce($_POST['lh_streaming_sources_nonce'], 'lh_streaming_save_sources')) {
			return;
		}
		if (!current_user_can('edit_post', $post_id)) {
			return;
		}

		$sources = isset($_POST['lh_streaming_sources']) && is_array($_POST['lh_streaming_sources']) ? $_POST['lh_streaming_sources'] : [];
		$clean = [];

		foreach ($sources as $src) {
			if (!is_array($src)) {
				continue;
			}
			$language = isset($src['language']) ? sanitize_text_field($src['language']) : '';
			$label = isset($src['label']) ? sanitize_text_field($src['label']) : '';
			$provider = isset($src['provider']) ? sanitize_text_field($src['provider']) : '';
			$value = isset($src['value']) ? sanitize_text_field($src['value']) : '';
			$brand = isset($src['brand']) ? sanitize_text_field($src['brand']) : '';

			if ($provider === '' || $value === '') {
				continue;
			}

			$clean[] = [
				'language' => $language,
				'label' => $label,
				'provider' => $provider,
				'value' => $value,
				'brand' => $brand,
			];
		}

		update_post_meta($post_id, self::META_SOURCES, wp_json_encode($clean));

		$video_type = isset($_POST['lh_streaming_video_type']) ? sanitize_text_field($_POST['lh_streaming_video_type']) : 'avod';
		update_post_meta($post_id, self::META_VIDEO_TYPE, $video_type);

		$avod = isset($_POST['lh_streaming_avod']) ? 'enabled' : '';
		update_post_meta($post_id, self::META_AVOD, $avod);

		$paywall = isset($_POST['lh_streaming_paywall']) ? sanitize_text_field($_POST['lh_streaming_paywall']) : 'public';
		update_post_meta($post_id, self::META_PAYWALL, $paywall);

		// Save video details (resolution, audio tracks, subtitle tracks, country)
		if (isset($_POST['lh_video_details']) && is_array($_POST['lh_video_details'])) {
			$details = [
				'resolution' => sanitize_text_field($_POST['lh_video_details']['resolution'] ?? ''),
				'audio_tracks' => sanitize_text_field($_POST['lh_video_details']['audio_tracks'] ?? ''),
				'subtitle_tracks' => sanitize_text_field($_POST['lh_video_details']['subtitle_tracks'] ?? ''),
				'country' => sanitize_text_field($_POST['lh_video_details']['country'] ?? ''),
			];
			update_post_meta($post_id, '_lh_video_details', wp_json_encode($details));
		}
	}

	private static $translations_cache = null;
	
	/**
	 * Get all translations - wrapper for LH_Translations class
	 * @deprecated Use LH_Translations::get_translations() directly
	 */
	public static function get_translations() {
		// Use JSON-based translations if available
		if (class_exists('LH_Translations') && LH_Translations::translations_exist()) {
			return LH_Translations::get_translations();
		}
		
		// Fallback: return empty array (translations moved to JSON files)
		return ['en' => ['name' => 'English', 'flag' => '🇺🇸']];
	}

	/**
	 * Initialize language - wrapper for LH_Translations
	 * @deprecated Use LH_Translations::init_language() directly
	 */
	public static function init_language() {
		// Handled by LH_Translations class
		if (class_exists('LH_Translations')) {
			return;
		}
		// Fallback
		if (isset($_GET['lang']) && in_array($_GET['lang'], self::get_supported_languages())) {
			setcookie('lh_language', $_GET['lang'], time() + YEAR_IN_SECONDS, '/');
			$_COOKIE['lh_language'] = $_GET['lang'];
		}
	}

	/**
	 * Get current language - wrapper for LH_Translations
	 * @deprecated Use LH_Translations::get_current_language() directly
	 */
	public static function get_current_language() {
		if (class_exists('LH_Translations')) {
			return LH_Translations::get_current_language();
		}
		return self::DEFAULT_LANGUAGE;
	}

	/**
	 * Translate a key - wrapper for LH_Translations
	 * @deprecated Use LH_Translations::t() directly
	 */
	public static function t($key) {
		if (class_exists('LH_Translations')) {
			return LH_Translations::t($key);
		}
		return $key;
	}

	/**
	 * Translate country name to current language
	 */
	public static function translate_country($country_name) {
		$lang = self::get_current_language();
		
		// Country translations map
		$country_translations = [
			'France' => [
				'de' => 'Frankreich',
				'es' => 'Francia',
				'fr' => 'France',
				'it' => 'Francia',
				'pt' => 'França',
				'ja' => 'フランス',
				'zh' => '法国',
				'ru' => 'Франция',
				'pl' => 'Francja',
				'nl' => 'Frankrijk',
				'sv' => 'Frankrike',
			],
			'Italy' => [
				'de' => 'Italien',
				'es' => 'Italia',
				'fr' => 'Italie',
				'it' => 'Italia',
				'pt' => 'Itália',
				'ja' => 'イタリア',
				'zh' => '意大利',
				'ru' => 'Италия',
				'pl' => 'Włochy',
				'nl' => 'Italië',
				'sv' => 'Italien',
			],
			'United States of America' => [
				'de' => 'USA',
				'es' => 'Estados Unidos',
				'fr' => 'États-Unis',
				'it' => 'Stati Uniti',
				'pt' => 'Estados Unidos',
				'ja' => 'アメリカ',
				'zh' => '美国',
				'ru' => 'США',
				'pl' => 'USA',
				'nl' => 'Verenigde Staten',
				'sv' => 'USA',
			],
			'United States' => [
				'de' => 'USA',
				'es' => 'Estados Unidos',
				'fr' => 'États-Unis',
				'it' => 'Stati Uniti',
				'pt' => 'Estados Unidos',
				'ja' => 'アメリカ',
				'zh' => '美国',
				'ru' => 'США',
				'pl' => 'USA',
				'nl' => 'Verenigde Staten',
				'sv' => 'USA',
			],
			'Germany' => [
				'de' => 'Deutschland',
				'es' => 'Alemania',
				'fr' => 'Allemagne',
				'it' => 'Germania',
				'pt' => 'Alemanha',
				'ja' => 'ドイツ',
				'zh' => '德国',
				'ru' => 'Германия',
				'pl' => 'Niemcy',
				'nl' => 'Duitsland',
				'sv' => 'Tyskland',
			],
			'United Kingdom' => [
				'de' => 'Vereinigtes Königreich',
				'es' => 'Reino Unido',
				'fr' => 'Royaume-Uni',
				'it' => 'Regno Unito',
				'pt' => 'Reino Unido',
				'ja' => 'イギリス',
				'zh' => '英国',
				'ru' => 'Великобритания',
				'pl' => 'Wielka Brytania',
				'nl' => 'Verenigd Koninkrijk',
				'sv' => 'Storbritannien',
			],
			'Spain' => [
				'de' => 'Spanien',
				'es' => 'España',
				'fr' => 'Espagne',
				'it' => 'Spagna',
				'pt' => 'Espanha',
				'ja' => 'スペイン',
				'zh' => '西班牙',
				'ru' => 'Испания',
				'pl' => 'Hiszpania',
				'nl' => 'Spanje',
				'sv' => 'Spanien',
			],
			'Japan' => [
				'de' => 'Japan',
				'es' => 'Japón',
				'fr' => 'Japon',
				'it' => 'Giappone',
				'pt' => 'Japão',
				'ja' => '日本',
				'zh' => '日本',
				'ru' => 'Япония',
				'pl' => 'Japonia',
				'nl' => 'Japan',
				'sv' => 'Japan',
			],
			'China' => [
				'de' => 'China',
				'es' => 'China',
				'fr' => 'Chine',
				'it' => 'Cina',
				'pt' => 'China',
				'ja' => '中国',
				'zh' => '中国',
				'ru' => 'Китай',
				'pl' => 'Chiny',
				'nl' => 'China',
				'sv' => 'Kina',
			],
			'Russia' => [
				'de' => 'Russland',
				'es' => 'Rusia',
				'fr' => 'Russie',
				'it' => 'Russia',
				'pt' => 'Rússia',
				'ja' => 'ロシア',
				'zh' => '俄罗斯',
				'ru' => 'Россия',
				'pl' => 'Rosja',
				'nl' => 'Rusland',
				'sv' => 'Ryssland',
			],
			'Canada' => [
				'de' => 'Kanada',
				'es' => 'Canadá',
				'fr' => 'Canada',
				'it' => 'Canada',
				'pt' => 'Canadá',
				'ja' => 'カナダ',
				'zh' => '加拿大',
				'ru' => 'Канада',
				'pl' => 'Kanada',
				'nl' => 'Canada',
				'sv' => 'Kanada',
			],
			'Australia' => [
				'de' => 'Australien',
				'es' => 'Australia',
				'fr' => 'Australie',
				'it' => 'Australia',
				'pt' => 'Austrália',
				'ja' => 'オーストラリア',
				'zh' => '澳大利亚',
				'ru' => 'Австралия',
				'pl' => 'Australia',
				'nl' => 'Australië',
				'sv' => 'Australien',
			],
		];

		if ($lang === 'en') {
			return $country_name;
		}

		if (isset($country_translations[$country_name][$lang])) {
			return $country_translations[$country_name][$lang];
		}

		return $country_name;
	}

	/**
	 * Translate multiple country names (comma-separated or array)
	 */
	public static function translate_countries($countries) {
		if (is_string($countries)) {
			$countries = array_map('trim', explode(',', $countries));
		}
		
		$translated = array_map([__CLASS__, 'translate_country'], $countries);
		return implode(', ', $translated);
	}

	public static function ajax_set_language() {
		$lang = isset($_POST['lang']) ? sanitize_text_field($_POST['lang']) : '';
		if (in_array($lang, self::get_supported_languages())) {
			setcookie('lh_language', $lang, time() + YEAR_IN_SECONDS, '/');
			wp_send_json_success(['lang' => $lang]);
		}
		wp_send_json_error('Invalid language');
	}

	/**
	 * Get sorted languages list for language selector
	 * Order: current language first, top languages by importance, rest alphabetically
	 * This function can be used by web and mobile apps
	 * 
	 * @param string|null $current_lang Current language code (defaults to detected language)
	 * @return array Sorted array of language data with code, name, flag, and is_current
	 */
	public static function get_sorted_languages($current_lang = null) {
		if ($current_lang === null) {
			$current_lang = self::get_current_language();
		}
		
		$translations = self::get_translations();
		
		// Top languages by global importance (speakers + internet usage)
		$top_languages = ['en', 'de', 'es', 'fr', 'zh'];
		
		$sorted_codes = [];
		
		// 1. Current language first
		$sorted_codes[] = $current_lang;
		
		// 2. Top languages (excluding current)
		foreach ($top_languages as $lang) {
			if ($lang !== $current_lang && in_array($lang, self::get_supported_languages())) {
				$sorted_codes[] = $lang;
			}
		}
		
		// 3. Remaining languages alphabetically by name
		$remaining = array_diff(self::get_supported_languages(), $sorted_codes);
		$remaining_with_names = [];
		foreach ($remaining as $lang) {
			$remaining_with_names[$lang] = $translations[$lang]['name'];
		}
		asort($remaining_with_names);
		$sorted_codes = array_merge($sorted_codes, array_keys($remaining_with_names));
		
		// Build result array with full language data
		$result = [];
		foreach ($sorted_codes as $code) {
			$result[] = [
				'code' => $code,
				'name' => $translations[$code]['name'],
				'flag' => $translations[$code]['flag'],
				'is_current' => ($code === $current_lang),
				'is_top' => in_array($code, $top_languages),
			];
		}
		
		return $result;
	}

	/**
	 * Get language configuration for apps
	 * Returns all language-related settings in one call
	 * 
	 * @return array Language configuration
	 */
	public static function get_language_config() {
		$current_lang = self::get_current_language();
		
		return [
			'current_language' => $current_lang,
			'default_language' => self::DEFAULT_LANGUAGE,
			'supported_languages' => self::get_supported_languages(),
			'top_languages' => ['en', 'de', 'es', 'fr', 'zh'],
			'sorted_languages' => self::get_sorted_languages($current_lang),
			'translations' => self::get_translations()[$current_lang],
		];
	}

	public static function ajax_contact_form() {
		// Verify nonce
		if (!isset($_POST['lh_contact_nonce']) || !wp_verify_nonce($_POST['lh_contact_nonce'], 'lh_contact_form')) {
			wp_send_json_error(['message' => 'Security check failed. Please refresh and try again.']);
		}

		// Honeypot check - if filled, it's a bot
		if (!empty($_POST['contact_website'])) {
			wp_send_json_error(['message' => 'Spam detected.']);
		}

		// Time check - form submitted too fast (less than 3 seconds)
		$form_time = isset($_POST['lh_contact_time']) ? intval($_POST['lh_contact_time']) : 0;
		if ($form_time > 0 && (time() - $form_time) < 3) {
			wp_send_json_error(['message' => 'Please wait a moment before submitting.']);
		}

		// Rate limiting - max 3 submissions per hour per IP
		$ip = $_SERVER['REMOTE_ADDR'];
		$rate_key = 'lh_contact_rate_' . md5($ip);
		$submissions = get_transient($rate_key) ?: 0;
		if ($submissions >= 3) {
			wp_send_json_error(['message' => 'Too many submissions. Please try again later.']);
		}

		// Sanitize inputs
		$name = sanitize_text_field($_POST['contact_name'] ?? '');
		$email = sanitize_email($_POST['contact_email'] ?? '');
		$subject_key = sanitize_text_field($_POST['contact_subject'] ?? '');
		$message = sanitize_textarea_field($_POST['contact_message'] ?? '');

		// Valid subject options
		$valid_subjects = [
			'general' => 'General Inquiry',
			'technical' => 'Technical Support',
			'billing' => 'Billing Question',
			'subscription' => 'Subscription Help',
			'feedback' => 'Feedback / Suggestion',
			'partnership' => 'Partnership / Business',
			'other' => 'Other'
		];

		// Validate
		if (empty($name) || empty($email) || empty($subject_key) || empty($message)) {
			wp_send_json_error(['message' => 'Please fill in all fields.']);
		}

		// Validate name (2-100 chars, letters only)
		if (strlen($name) < 2 || strlen($name) > 100) {
			wp_send_json_error(['message' => 'Name must be between 2 and 100 characters.']);
		}

		// Strict email validation
		if (!is_email($email) || !preg_match('/^[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/', $email)) {
			wp_send_json_error(['message' => 'Please enter a valid email address.']);
		}

		// Validate subject is from allowed list
		if (!array_key_exists($subject_key, $valid_subjects)) {
			wp_send_json_error(['message' => 'Please select a valid subject.']);
		}
		$subject = $valid_subjects[$subject_key];

		// Validate message length
		if (strlen($message) < 10 || strlen($message) > 5000) {
			wp_send_json_error(['message' => 'Message must be between 10 and 5000 characters.']);
		}

		// Get contact email
		$to = get_option('lh_streaming_contact_email', get_option('admin_email'));
		$site_name = get_bloginfo('name');

		// Build email
		$email_subject = "[{$site_name}] Contact: {$subject}";
		$email_body = "
			<h2>New Contact Form Submission</h2>
			<p><strong>Name:</strong> " . esc_html($name) . "</p>
			<p><strong>Email:</strong> " . esc_html($email) . "</p>
			<p><strong>Subject:</strong> " . esc_html($subject) . "</p>
			<p><strong>Message:</strong></p>
			<p>" . nl2br(esc_html($message)) . "</p>
			<hr>
			<p style='color: #888; font-size: 12px;'>Sent from {$site_name} contact form</p>
		";

		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'Reply-To: ' . $name . ' <' . $email . '>',
		];

		// Send email
		$sent = wp_mail($to, $email_subject, $email_body, $headers);

		if ($sent) {
			// Update rate limit
			set_transient($rate_key, $submissions + 1, HOUR_IN_SECONDS);
			wp_send_json_success(['message' => self::t('contact_success') ?: 'Thank you! Your message has been sent.']);
		} else {
			wp_send_json_error(['message' => 'Failed to send message. Please try again.']);
		}
	}

	public static function get_currency_for_country($country_code) {
		return LH_Currency::get_currency_for_country($country_code);
	}
	
	public static function get_wise_currencies() {
		return LH_Currency::get_wise_currencies();
	}
	
	public static function format_price($amount, $currency_code) {
		return LH_Currency::format_price($amount, $currency_code);
	}
	
	public static function format_price_with_symbol($amount, $currency_code) {
		return LH_Currency::format_price_with_symbol($amount, $currency_code);
	}
	
	public static function get_marketing_price($target_currency, $plan_type = 'monthly') {
		return LH_Currency::get_marketing_price($target_currency, $plan_type);
	}
	
	public static function convert_price($base_price, $target_currency, $plan_type = null) {
		return LH_Currency::convert_price($base_price, $target_currency, $plan_type);
	}
	
	public static function get_visitor_currency() {
		return LH_Currency::get_visitor_currency();
	}

	public static function get_visitor_country() {
		return LH_Currency::get_visitor_country();
	}

	public static function enqueue_assets() {
		$css = plugins_url('assets/lh-streaming.css', __FILE__);
		$js = plugins_url('assets/lh-streaming.js', __FILE__);

		wp_register_style('lh-streaming', $css, [], '1.0.7');
		wp_register_script('lh-streaming', $js, [], '1.0.7', true);

		wp_enqueue_style('lh-streaming');
		wp_enqueue_script('lh-streaming');

		wp_localize_script('lh-streaming', 'lhStreaming', [
			'hlsJsUrl' => 'https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js',
			'ajaxUrl' => admin_url('admin-ajax.php'),
			'siteLogo' => get_option('lh_streaming_site_logo', ''),
			'siteName' => get_bloginfo('name'),
		]);
	}

	public static function render_site_header() {
		if (is_admin()) {
			return;
		}
		
		$logo = get_option('lh_streaming_site_logo', '');
		$site_name = get_bloginfo('name');
		$is_logged_in = is_user_logged_in();
		
		echo '<header class="lh-header" id="lh-header">';
		
		// Left side: Logo + Nav
		echo '<div class="lh-header__left">';
		echo '<div class="lh-header__logo">';
		if ($logo) {
			echo '<a href="' . esc_url(home_url('/')) . '"><img src="' . esc_url($logo) . '" alt="' . esc_attr($site_name) . '"></a>';
		} else {
			echo '<a href="' . esc_url(home_url('/')) . '" class="lh-header__logo-text">' . esc_html($site_name) . '</a>';
		}
		echo '</div>';
		
		echo '<nav class="lh-header__nav">';
		echo '<a href="' . esc_url(home_url('/')) . '">' . esc_html(self::t('home')) . '</a>';
		echo '<a href="' . esc_url(get_post_type_archive_link(self::CPT)) . '">' . esc_html(self::t('videos')) . '</a>';
		echo '<a href="#">' . esc_html(self::t('new_popular')) . '</a>';
		if ($is_logged_in) {
			echo '<a href="#">' . esc_html(self::t('my_list')) . '</a>';
		}
		echo '</nav>';
		echo '</div>';
		
		// Right side: Search + Actions
		echo '<div class="lh-header__right">';
		
		// Search
		echo '<div class="lh-header__search" id="lh-search">';
		echo '<button class="lh-header__search-btn" id="lh-search-toggle" aria-label="' . esc_attr__('Search', 'lh-streaming') . '">';
		echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M21 21L15 15M17 10C17 13.866 13.866 17 10 17C6.13401 17 3 13.866 3 10C3 6.13401 6.13401 3 10 3C13.866 3 17 6.13401 17 10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '</button>';
		echo '<input type="search" class="lh-header__search-input" id="lh-search-input" placeholder="' . esc_attr__('Titles, people, genres', 'lh-streaming') . '" />';
		echo '</div>';
		
		// Auth buttons / User menu
		echo '<div class="lh-header__actions">';
		if ($is_logged_in) {
			$current_user = wp_get_current_user();
			$avatar_url = get_avatar_url($current_user->ID, ['size' => 32]);
			$display_name = $current_user->display_name ?: $current_user->user_login;
			
			// Notifications icon
			echo '<a href="#" class="lh-header__icon" title="' . esc_attr__('Notifications', 'lh-streaming') . '">';
			echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M18 8C18 6.4087 17.3679 4.88258 16.2426 3.75736C15.1174 2.63214 13.5913 2 12 2C10.4087 2 8.88258 2.63214 7.75736 3.75736C6.63214 4.88258 6 6.4087 6 8C6 15 3 17 3 17H21C21 17 18 15 18 8Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M13.73 21C13.5542 21.3031 13.3019 21.5547 12.9982 21.7295C12.6946 21.9044 12.3504 21.9965 12 21.9965C11.6496 21.9965 11.3054 21.9044 11.0018 21.7295C10.6982 21.5547 10.4458 21.3031 10.27 21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			echo '</a>';
			
			// User dropdown menu
			echo '<div class="lh-user-menu">';
			echo '<button class="lh-user-menu__trigger" aria-label="' . esc_attr__('User menu', 'lh-streaming') . '">';
			echo '<img src="' . esc_url($avatar_url) . '" alt="' . esc_attr($display_name) . '" class="lh-user-menu__avatar" />';
			echo '<svg class="lh-user-menu__caret" width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			echo '</button>';
			echo '<div class="lh-user-menu__dropdown">';
			echo '<div class="lh-user-menu__header">';
			echo '<img src="' . esc_url($avatar_url) . '" alt="" class="lh-user-menu__avatar-lg" />';
			echo '<div class="lh-user-menu__info">';
			echo '<span class="lh-user-menu__name">' . esc_html($display_name) . '</span>';
			echo '<span class="lh-user-menu__email">' . esc_html($current_user->user_email) . '</span>';
			echo '</div>';
			echo '</div>';
			echo '<div class="lh-user-menu__divider"></div>';
			echo '<a href="' . esc_url(home_url('/account/?tab=profile')) . '" class="lh-user-menu__item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M20 21V19C20 17.9391 19.5786 16.9217 18.8284 16.1716C18.0783 15.4214 17.0609 15 16 15H8C6.93913 15 5.92172 15.4214 5.17157 16.1716C4.42143 16.9217 4 17.9391 4 19V21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="7" r="4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html(self::t('my_profile')) . '</a>';
			echo '<a href="' . esc_url(home_url('/account/?tab=list')) . '" class="lh-user-menu__item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M19 21L12 16L5 21V5C5 4.46957 5.21071 3.96086 5.58579 3.58579C5.96086 3.21071 6.46957 3 7 3H17C17.5304 3 18.0391 3.21071 18.4142 3.58579C18.7893 3.96086 19 4.46957 19 5V21Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html(self::t('my_list')) . '</a>';
			echo '<a href="' . esc_url(home_url('/account/?tab=history')) . '" class="lh-user-menu__item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 8V12L15 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/></svg>' . esc_html(self::t('watch_history')) . '</a>';
			echo '<a href="' . esc_url(home_url('/account/?tab=settings')) . '" class="lh-user-menu__item"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12.22 2H11.78C11.2496 2 10.7409 2.21071 10.3658 2.58579C9.99072 2.96086 9.78 3.46957 9.78 4V4.18C9.77964 4.53073 9.68706 4.87519 9.51154 5.17884C9.33602 5.48248 9.08374 5.73464 8.78 5.91L8.35 6.16C8.04596 6.33554 7.70108 6.42795 7.35 6.42795C6.99893 6.42795 6.65404 6.33554 6.35 6.16L6.2 6.08C5.74107 5.81526 5.19584 5.74344 4.684 5.88031C4.17217 6.01717 3.73555 6.35154 3.47 6.81L3.25 7.19C2.98526 7.64893 2.91345 8.19416 3.05031 8.706C3.18717 9.21783 3.52154 9.65446 3.98 9.92L4.13 10.02C4.43228 10.1945 4.68362 10.4451 4.85905 10.7468C5.03448 11.0486 5.1279 11.391 5.13 11.74V12.25C5.1314 12.6024 5.03965 12.949 4.86405 13.2545C4.68844 13.5601 4.43521 13.8138 4.13 13.99L3.98 14.08C3.52154 14.3455 3.18717 14.7822 3.05031 15.294C2.91345 15.8058 2.98526 16.3511 3.25 16.81L3.47 17.19C3.73555 17.6485 4.17217 17.9828 4.684 18.1197C5.19584 18.2566 5.74107 18.1847 6.2 17.92L6.35 17.84C6.65404 17.6645 6.99893 17.5721 7.35 17.5721C7.70108 17.5721 8.04596 17.6645 8.35 17.84L8.78 18.09C9.08374 18.2654 9.33602 18.5175 9.51154 18.8212C9.68706 19.1248 9.77964 19.4693 9.78 19.82V20C9.78 20.5304 9.99072 21.0391 10.3658 21.4142C10.7409 21.7893 11.2496 22 11.78 22H12.22C12.7504 22 13.2591 21.7893 13.6342 21.4142C14.0093 21.0391 14.22 20.5304 14.22 20V19.82C14.2204 19.4693 14.3129 19.1248 14.4885 18.8212C14.664 18.5175 14.9163 18.2654 15.22 18.09L15.65 17.84C15.954 17.6645 16.2989 17.5721 16.65 17.5721C17.0011 17.5721 17.346 17.6645 17.65 17.84L17.8 17.92C18.2589 18.1847 18.8042 18.2566 19.316 18.1197C19.8278 17.9828 20.2645 17.6485 20.53 17.19L20.75 16.8C21.0147 16.3411 21.0866 15.7958 20.9497 15.284C20.8128 14.7722 20.4785 14.3355 20.02 14.07L19.87 13.99C19.5648 13.8138 19.3116 13.5601 19.136 13.2545C18.9604 12.949 18.8686 12.6024 18.87 12.25V11.75C18.8686 11.3976 18.9604 11.051 19.136 10.7455C19.3116 10.4399 19.5648 10.1862 19.87 10.01L20.02 9.92C20.4785 9.65446 20.8128 9.21783 20.9497 8.706C21.0866 8.19416 21.0147 7.64893 20.75 7.19L20.53 6.81C20.2645 6.35154 19.8278 6.01717 19.316 5.88031C18.8042 5.74344 18.2589 5.81526 17.8 6.08L17.65 6.16C17.346 6.33554 17.0011 6.42795 16.65 6.42795C16.2989 6.42795 15.954 6.33554 15.65 6.16L15.22 5.91C14.9163 5.73464 14.664 5.48248 14.4885 5.17884C14.3129 4.87519 14.2204 4.53073 14.22 4.18V4C14.22 3.46957 14.0093 2.96086 13.6342 2.58579C13.2591 2.21071 12.7504 2 12.22 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>' . esc_html(self::t('settings')) . '</a>';
			echo '<div class="lh-user-menu__divider"></div>';
			echo '<a href="' . esc_url(wp_logout_url(home_url('/'))) . '" class="lh-user-menu__item lh-user-menu__item--logout"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M16 17L21 12L16 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' . esc_html(self::t('sign_out')) . '</a>';
			echo '</div>';
			echo '</div>';
		} else {
			echo '<a href="' . esc_url(wp_login_url()) . '" class="lh-btn lh-btn--ghost">' . esc_html(self::t('sign_in')) . '</a>';
			echo '<a href="' . esc_url(wp_registration_url()) . '" class="lh-btn lh-btn--primary">' . esc_html(self::t('subscribe')) . '</a>';
		}
		echo '</div>';
		echo '</div>';
		
		echo '</header>';
	}

	public static function render_site_footer() {
		if (is_admin()) {
			return;
		}
		
		$site_name = get_bloginfo('name');
		$current_lang = self::get_current_language();
		$translations = self::get_translations();
		$year = date('Y');
		
		echo '<footer class="lh-footer">';
		echo '<div class="lh-footer__container">';
		
		// Footer columns
		echo '<div class="lh-footer__grid">';
		
		// Column 1: Company
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">' . esc_html($site_name) . '</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/about/')) . '">' . esc_html(self::t('about')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/contact/')) . '">' . esc_html(self::t('contact')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/help/')) . '">' . esc_html(self::t('faq')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 2: Legal
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Legal</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/terms/')) . '">' . esc_html(self::t('terms')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/privacy/')) . '">' . esc_html(self::t('privacy')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 3: Support
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Support</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/help/')) . '">' . esc_html(self::t('help')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 4: Social
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Social</h4>';
		echo '<div class="lh-footer__social">';
		echo '<a href="#" aria-label="Facebook"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg></a>';
		echo '<a href="#" aria-label="Twitter"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M23 3a10.9 10.9 0 0 1-3.14 1.53 4.48 4.48 0 0 0-7.86 3v1A10.66 10.66 0 0 1 3 4s-4 9 5 13a11.64 11.64 0 0 1-7 2c9 5 20 0 20-11.5a4.5 4.5 0 0 0-.08-.83A7.72 7.72 0 0 0 23 3z"/></svg></a>';
		echo '<a href="#" aria-label="Instagram"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg></a>';
		echo '<a href="#" aria-label="YouTube"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"/><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02" fill="#141414"/></svg></a>';
		echo '</div>';
		echo '</div>';
		
		echo '</div>'; // grid
		
		// Footer bottom
		echo '<div class="lh-footer__bottom">';
		
		// Language selector
		echo '<div class="lh-footer__language">';
		echo '<button class="lh-footer__lang-btn" id="lh-lang-toggle">';
		echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';
		echo '<span>' . esc_html($translations[$current_lang]['name']) . '</span>';
		echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>';
		echo '</button>';
		echo '<div class="lh-footer__lang-dropdown" id="lh-lang-dropdown">';
		
		// Use centralized sorted languages function (same logic used by apps)
		$sorted_languages = self::get_sorted_languages($current_lang);
		
		foreach ($sorted_languages as $lang_data) {
			$active = $lang_data['is_current'] ? ' class="active"' : '';
			echo '<a href="?lang=' . esc_attr($lang_data['code']) . '"' . $active . '>' . esc_html($lang_data['flag'] . ' ' . $lang_data['name']) . '</a>';
		}
		echo '</div>';
		echo '</div>';
		
		// Copyright
		echo '<div class="lh-footer__copyright">';
		echo esc_html(sprintf(self::t('copyright'), $year));
		echo '</div>';
		
		echo '</div>'; // bottom
		echo '</div>'; // container
		echo '</footer>';
		
		// Language switcher JS
		echo '<script>
		(function() {
			var toggle = document.getElementById("lh-lang-toggle");
			var dropdown = document.getElementById("lh-lang-dropdown");
			if (toggle && dropdown) {
				toggle.addEventListener("click", function(e) {
					e.stopPropagation();
					dropdown.classList.toggle("open");
				});
				document.addEventListener("click", function() {
					dropdown.classList.remove("open");
				});
			}
		})();
		</script>';
	}

	public static function render_cookie_banner() {
		if (is_admin()) {
			return;
		}
		?>
		<div class="lh-cookie-banner" id="lh-cookie-banner" style="display:none;">
			<div class="lh-cookie-banner__content">
				<div class="lh-cookie-banner__text">
					<h3 class="lh-cookie-banner__title"><?php echo esc_html(self::t('cookie_title')); ?></h3>
					<p class="lh-cookie-banner__desc"><?php echo esc_html(self::t('cookie_text')); ?></p>
				</div>
				<div class="lh-cookie-banner__actions">
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--settings" id="lh-cookie-settings-btn"><?php echo esc_html(self::t('cookie_settings')); ?></button>
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--necessary" id="lh-cookie-necessary-btn"><?php echo esc_html(self::t('cookie_accept_necessary')); ?></button>
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--accept" id="lh-cookie-accept-btn"><?php echo esc_html(self::t('cookie_accept_all')); ?></button>
				</div>
			</div>
		</div>

		<div class="lh-cookie-modal" id="lh-cookie-modal" style="display:none;">
			<div class="lh-cookie-modal__overlay" id="lh-cookie-modal-close"></div>
			<div class="lh-cookie-modal__content">
				<h3 class="lh-cookie-modal__title"><?php echo esc_html(self::t('cookie_settings')); ?></h3>
				
				<div class="lh-cookie-modal__options">
					<div class="lh-cookie-modal__option">
						<div class="lh-cookie-modal__option-header">
							<label class="lh-cookie-modal__label">
								<input type="checkbox" id="lh-cookie-necessary" checked disabled>
								<span class="lh-cookie-modal__checkbox"></span>
								<?php echo esc_html(self::t('cookie_necessary')); ?>
							</label>
						</div>
						<p class="lh-cookie-modal__option-desc"><?php echo esc_html(self::t('cookie_necessary_desc')); ?></p>
					</div>
					
					<div class="lh-cookie-modal__option">
						<div class="lh-cookie-modal__option-header">
							<label class="lh-cookie-modal__label">
								<input type="checkbox" id="lh-cookie-analytics">
								<span class="lh-cookie-modal__checkbox"></span>
								<?php echo esc_html(self::t('cookie_analytics')); ?>
							</label>
						</div>
						<p class="lh-cookie-modal__option-desc"><?php echo esc_html(self::t('cookie_analytics_desc')); ?></p>
					</div>
					
					<div class="lh-cookie-modal__option">
						<div class="lh-cookie-modal__option-header">
							<label class="lh-cookie-modal__label">
								<input type="checkbox" id="lh-cookie-marketing">
								<span class="lh-cookie-modal__checkbox"></span>
								<?php echo esc_html(self::t('cookie_marketing')); ?>
							</label>
						</div>
						<p class="lh-cookie-modal__option-desc"><?php echo esc_html(self::t('cookie_marketing_desc')); ?></p>
					</div>
				</div>
				
				<div class="lh-cookie-modal__footer">
					<a href="#" class="lh-cookie-modal__privacy-link"><?php echo esc_html(self::t('cookie_privacy_link')); ?></a>
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--accept" id="lh-cookie-save-btn"><?php echo esc_html(self::t('cookie_save')); ?></button>
				</div>
			</div>
		</div>

		<script>
		(function() {
			var banner = document.getElementById('lh-cookie-banner');
			var modal = document.getElementById('lh-cookie-modal');
			var acceptBtn = document.getElementById('lh-cookie-accept-btn');
			var necessaryBtn = document.getElementById('lh-cookie-necessary-btn');
			var settingsBtn = document.getElementById('lh-cookie-settings-btn');
			var saveBtn = document.getElementById('lh-cookie-save-btn');
			var modalClose = document.getElementById('lh-cookie-modal-close');
			
			function getCookie(name) {
				var value = "; " + document.cookie;
				var parts = value.split("; " + name + "=");
				if (parts.length === 2) return parts.pop().split(";").shift();
				return null;
			}
			
			function setCookie(name, value, days) {
				var expires = "";
				if (days) {
					var date = new Date();
					date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
					expires = "; expires=" + date.toUTCString();
				}
				document.cookie = name + "=" + (value || "") + expires + "; path=/; SameSite=Lax";
			}
			
			function saveCookiePreferences(prefs) {
				setCookie('lh_cookie_consent', JSON.stringify(prefs), 365);
				banner.style.display = 'none';
				modal.style.display = 'none';
			}
			
			// Check if consent already given
			var consent = getCookie('lh_cookie_consent');
			if (!consent) {
				banner.style.display = 'block';
			}
			
			// Accept all
			if (acceptBtn) {
				acceptBtn.addEventListener('click', function() {
					saveCookiePreferences({ necessary: true, analytics: true, marketing: true });
				});
			}
			
			// Accept necessary only
			if (necessaryBtn) {
				necessaryBtn.addEventListener('click', function() {
					saveCookiePreferences({ necessary: true, analytics: false, marketing: false });
				});
			}
			
			// Open settings modal
			if (settingsBtn) {
				settingsBtn.addEventListener('click', function() {
					modal.style.display = 'flex';
				});
			}
			
			// Close modal
			if (modalClose) {
				modalClose.addEventListener('click', function() {
					modal.style.display = 'none';
				});
			}
			
			// Save preferences
			if (saveBtn) {
				saveBtn.addEventListener('click', function() {
					var analytics = document.getElementById('lh-cookie-analytics').checked;
					var marketing = document.getElementById('lh-cookie-marketing').checked;
					saveCookiePreferences({ necessary: true, analytics: analytics, marketing: marketing });
				});
			}
		})();
		</script>
		<?php
	}

	public static function shortcode_catalog($atts) {
		$atts = shortcode_atts([
			'count' => 24,
		], $atts);

		$q = new WP_Query([
			'post_type' => self::CPT,
			'posts_per_page' => intval($atts['count']),
			'post_status' => 'publish',
		]);

		ob_start();
		echo '<div class="lh-catalog">';
		while ($q->have_posts()) {
			$q->the_post();
			$id = get_the_ID();
			$thumb = self::get_localized_poster_url($id, 'w300') ?: '';
			$localized = self::get_localized_video_data($id);
			$title = $localized['title'] ?: get_the_title();
			echo '<a class="lh-card" href="' . esc_url(get_permalink()) . '">';
			echo '<div class="lh-card__img" style="background-image:url(' . esc_url($thumb) . ')"></div>';
			echo '<div class="lh-card__title">' . esc_html($title) . '</div>';
			echo '</a>';
		}
		wp_reset_postdata();
		echo '</div>';
		return ob_get_clean();
	}

	public static function shortcode_player($atts) {
		$atts = shortcode_atts([
			'id' => 0,
			'lang' => '',
		], $atts);

		$post_id = intval($atts['id']);
		if ($post_id <= 0) {
			$post_id = get_the_ID();
		}
		if (!$post_id) {
			return '';
		}

		$sources = self::get_sources($post_id);
		if (count($sources) === 0) {
			return '<div class="lh-player">No sources configured.</div>';
		}

		$selected = $sources[0];
		if ($atts['lang'] !== '') {
			foreach ($sources as $src) {
				if (isset($src['language']) && $src['language'] === $atts['lang']) {
					$selected = $src;
					break;
				}
			}
		}

		ob_start();
		echo '<div class="lh-player" data-post-id="' . esc_attr($post_id) . '">';
		echo '<div class="lh-player__toolbar">';
		echo '<label>Audio/Dub: <select class="lh-player__source">';
		foreach ($sources as $idx => $src) {
			// Support both old keys (lang, type) and new keys (language, label, provider)
			$label = '';
			if (isset($src['label']) && $src['label'] !== '') {
				$label = $src['label'];
			} elseif (isset($src['language']) && $src['language'] !== '') {
				$label = $src['language'];
			} elseif (isset($src['lang']) && $src['lang'] !== '') {
				$label = $src['lang'];
			} else {
				$label = 'Source ' . ($idx + 1);
			}
			$opt = base64_encode(wp_json_encode($src));
			$sel = ($src === $selected) ? ' selected' : '';
			echo '<option value="' . esc_attr($opt) . '"' . $sel . '>' . esc_html($label) . '</option>';
		}
		echo '</select></label>';
		echo '</div>';

		echo '<div class="lh-player__stage">';
		echo '<div class="lh-player__embed" style="display:none"></div>';
		echo '<div class="lh-player__hls" style="display:none">';
		echo '<video class="lh-video" playsinline></video>';
		echo '<div class="lh-controls">';
		echo '<button type="button" class="lh-btn lh-play">Play</button>';
		echo '<input type="range" class="lh-seek" min="0" max="100" value="0" step="0.1" />';
		echo '<span class="lh-time">0:00 / 0:00</span>';
		echo '<input type="range" class="lh-vol" min="0" max="1" value="1" step="0.01" />';
		echo '<button type="button" class="lh-btn lh-full">Full</button>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '<div class="lh-player__brand" style="display:none"></div>';
		echo '</div>';

		return ob_get_clean();
	}

	public static function shortcode_netflix($atts) {
		$atts = shortcode_atts([
			'count' => 10,
		], $atts);

		$genres = get_terms([
			'taxonomy' => self::TAX_GENRE,
			'hide_empty' => true,
		]);

		if (is_wp_error($genres) || empty($genres)) {
			return self::shortcode_catalog($atts);
		}

		ob_start();
		
		// Render header if not already rendered
		if (!defined('LH_HEADER_RENDERED')) {
			define('LH_HEADER_RENDERED', true);
			self::render_site_header();
		}
		
		echo '<div class="lh-netflix">';

		foreach ($genres as $genre) {
			$q = new WP_Query([
				'post_type' => self::CPT,
				'posts_per_page' => intval($atts['count']),
				'post_status' => 'publish',
				'tax_query' => [
					[
						'taxonomy' => self::TAX_GENRE,
						'field' => 'term_id',
						'terms' => $genre->term_id,
					],
				],
			]);

			if (!$q->have_posts()) {
				continue;
			}

			echo '<div class="lh-row">';
			echo '<h2 class="lh-row__title">' . esc_html($genre->name) . '</h2>';
			echo '<div class="lh-row__scroll">';

			while ($q->have_posts()) {
				$q->the_post();
				$id = get_the_ID();
				$thumb = self::get_localized_poster_url($id, 'w300') ?: '';
				$localized = self::get_localized_video_data($id);
				$title = $localized['title'] ?: get_the_title();
				echo '<a class="lh-card" href="' . esc_url(get_permalink()) . '">';
				echo '<div class="lh-card__img" style="background-image:url(' . esc_url($thumb) . ')"></div>';
				echo '<div class="lh-card__title">' . esc_html($title) . '</div>';
				echo '</a>';
			}
			wp_reset_postdata();

			echo '</div>';
			echo '</div>';
		}

		echo '</div>';
		return ob_get_clean();
	}

	public static function single_video_template($template) {
		global $post;
		if ($post && $post->post_type === self::CPT) {
			$plugin_template = plugin_dir_path(__FILE__) . 'templates/single-lh_video.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}

	public static function video_archive_template($template) {
		if (is_post_type_archive(self::CPT)) {
			$plugin_template = plugin_dir_path(__FILE__) . 'templates/archive-lh_video.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}

	public static function genre_archive_template($template) {
		if (is_tax(self::TAX_GENRE)) {
			$plugin_template = plugin_dir_path(__FILE__) . 'templates/taxonomy-lh_genre.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		return $template;
	}

	public static function custom_page_templates($template) {
		if (!is_page()) return $template;
		
		global $post;
		if (!$post) return $template;
		
		$slug = $post->post_name;
		
		if ($slug === 'subscribe') {
			$plugin_template = plugin_dir_path(__FILE__) . 'templates/page-subscribe.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		
		if ($slug === 'account') {
			$plugin_template = plugin_dir_path(__FILE__) . 'templates/page-account.php';
			if (file_exists($plugin_template)) {
				return $plugin_template;
			}
		}
		
		return $template;
	}

	public static function default_paywall_check($can_view, $post_id) {
		$paywall = get_post_meta($post_id, self::META_PAYWALL, true);
		if ($paywall === 'members_only') {
			return is_user_logged_in();
		}
		return true;
	}

	public static function extend_video_search($search, $query) {
		global $wpdb;
		
		if (!$query->is_search() || !$query->get('s')) {
			return $search;
		}
		
		// Only apply to lh_video post type searches
		$post_type = $query->get('post_type');
		if ($post_type !== self::CPT && !in_array(self::CPT, (array)$post_type)) {
			return $search;
		}
		
		$search_term = $query->get('s');
		$like = '%' . $wpdb->esc_like($search_term) . '%';
		
		// Build meta search conditions for video details and TMDB data
		$meta_search = $wpdb->prepare(
			" OR (lh_meta.meta_key = '_lh_video_details' AND lh_meta.meta_value LIKE %s)
			  OR (lh_meta.meta_key = '_lh_tmdb_data' AND lh_meta.meta_value LIKE %s)",
			$like, $like
		);
		
		// Insert meta search before the closing parenthesis of the search clause
		if (!empty($search)) {
			$search = preg_replace('/\)\s*$/', $meta_search . ')', $search);
		}
		
		return $search;
	}

	public static function extend_video_search_join($join, $query) {
		global $wpdb;
		
		if (!$query->is_search() || !$query->get('s')) {
			return $join;
		}
		
		$post_type = $query->get('post_type');
		if ($post_type !== self::CPT && !in_array(self::CPT, (array)$post_type)) {
			return $join;
		}
		
		$join .= " LEFT JOIN {$wpdb->postmeta} AS lh_meta ON ({$wpdb->posts}.ID = lh_meta.post_id)";
		
		return $join;
	}

	public static function extend_video_search_distinct($distinct, $query) {
		if (!$query->is_search() || !$query->get('s')) {
			return $distinct;
		}
		
		$post_type = $query->get('post_type');
		if ($post_type !== self::CPT && !in_array(self::CPT, (array)$post_type)) {
			return $distinct;
		}
		
		return 'DISTINCT';
	}

	public static function render_player_with_paywall($post_id, $lang = '') {
		$can_view = apply_filters('lh_streaming_can_view', true, $post_id);
		if (!$can_view) {
			return '<div class="lh-paywall-notice">This content is for members only. Please <a href="' . esc_url(wp_login_url(get_permalink($post_id))) . '">log in</a> to watch.</div>';
		}

		$avod = get_post_meta($post_id, self::META_AVOD, true);
		$vast_tag = '';
		if ($avod === 'enabled') {
			$vast_tag = get_option('lh_streaming_vast_tag', '');
		}

		$sources = self::get_sources($post_id);
		if (count($sources) === 0) {
			return '<div class="lh-player">No sources configured.</div>';
		}

		$selected = $sources[0];
		if ($lang !== '') {
			foreach ($sources as $src) {
				if (isset($src['language']) && $src['language'] === $lang) {
					$selected = $src;
					break;
				}
			}
		}

		ob_start();
		echo '<div class="lh-player" data-post-id="' . esc_attr($post_id) . '" data-vast-tag="' . esc_attr($vast_tag) . '">';
		echo '<div class="lh-player__toolbar">';
		echo '<label>Audio/Dub: <select class="lh-player__source">';
		foreach ($sources as $idx => $src) {
			// Support both old keys (lang, type) and new keys (language, label, provider)
			$label = '';
			if (isset($src['label']) && $src['label'] !== '') {
				$label = $src['label'];
			} elseif (isset($src['language']) && $src['language'] !== '') {
				$label = $src['language'];
			} elseif (isset($src['lang']) && $src['lang'] !== '') {
				$label = $src['lang'];
			} else {
				$label = 'Source ' . ($idx + 1);
			}
			$opt = base64_encode(wp_json_encode($src));
			$sel = ($src === $selected) ? ' selected' : '';
			echo '<option value="' . esc_attr($opt) . '"' . $sel . '>' . esc_html($label) . '</option>';
		}
		echo '</select></label>';
		echo '</div>';

		echo '<div class="lh-player__stage">';
		echo '<div class="lh-player__embed" style="display:none"></div>';
		echo '<div class="lh-player__hls" style="display:none">';
		echo '<video class="lh-video" playsinline></video>';
		echo '<div class="lh-controls">';
		echo '<button type="button" class="lh-btn lh-play">Play</button>';
		echo '<input type="range" class="lh-seek" min="0" max="100" value="0" step="0.1" />';
		echo '<span class="lh-time">0:00 / 0:00</span>';
		echo '<input type="range" class="lh-vol" min="0" max="1" value="1" step="0.01" />';
		echo '<button type="button" class="lh-btn lh-full">Full</button>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '<div class="lh-player__brand" style="display:none"></div>';
		echo '</div>';

		return ob_get_clean();
	}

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
			[__CLASS__, 'render_bunny_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Subscription Plans',
			'Subscription Plans',
			'manage_options',
			'lh-streaming-plans',
			[__CLASS__, 'render_plans_page']
		);
		add_submenu_page(
			'lh-streaming',
			'API Documentation',
			'API Docs',
			'manage_options',
			'lh-streaming-api-docs',
			[__CLASS__, 'render_api_docs_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Help Center',
			'Help',
			'manage_options',
			'lh-streaming-help',
			[__CLASS__, 'render_help_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Currency Rates',
			'Currency Rates',
			'manage_options',
			'lh-streaming-currencies',
			[__CLASS__, 'render_currencies_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Bulk Import',
			'Bulk Import',
			'manage_options',
			'lh-streaming-bulk-import',
			[__CLASS__, 'render_bulk_import_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Vimeo Library',
			'Vimeo Library',
			'manage_options',
			'lh-streaming-vimeo',
			[__CLASS__, 'render_vimeo_page']
		);
		add_submenu_page(
			'lh-streaming',
			'Video Data Overview',
			'Video Data',
			'manage_options',
			'lh-streaming-video-data',
			[__CLASS__, 'render_video_data_page']
		);
	}

	public static function register_settings() {
		register_setting('lh_streaming_settings', 'lh_streaming_site_logo');
		register_setting('lh_streaming_settings', 'lh_streaming_vast_tag');
		register_setting('lh_streaming_settings', 'lh_streaming_bunny_api_key');
		register_setting('lh_streaming_settings', 'lh_streaming_bunny_library_id');
		register_setting('lh_streaming_settings', 'lh_streaming_bunny_cdn_hostname');
		register_setting('lh_streaming_settings', 'lh_streaming_stripe_pk');
		register_setting('lh_streaming_settings', 'lh_streaming_stripe_sk');
		register_setting('lh_streaming_settings', 'lh_streaming_stripe_webhook_secret');
		register_setting('lh_streaming_settings', 'lh_streaming_stripe_price_monthly');
		register_setting('lh_streaming_settings', 'lh_streaming_stripe_price_yearly');
		register_setting('lh_streaming_settings', 'lh_streaming_tmdb_api_key');
		register_setting('lh_streaming_settings', 'lh_streaming_tmdb_bearer_token');
		register_setting('lh_streaming_settings', 'lh_streaming_vimeo_access_token');
		register_setting('lh_streaming_settings', 'lh_streaming_vimeo_account_name');
		register_setting('lh_streaming_settings', 'lh_streaming_vimeo_access_token_2');
		register_setting('lh_streaming_settings', 'lh_streaming_vimeo_account_name_2');
		register_setting('lh_streaming_settings', 'lh_streaming_youtube_api_key');
		register_setting('lh_streaming_settings', 'lh_streaming_support_email');
		register_setting('lh_streaming_settings', 'lh_streaming_contact_email');
		register_setting('lh_streaming_settings', 'lh_streaming_billing_email');
		register_setting('lh_streaming_settings', 'lh_streaming_company_name');
		register_setting('lh_streaming_settings', 'lh_streaming_company_address');

		add_settings_section('lh_streaming_branding', 'Branding', null, 'lh-streaming');
		add_settings_field('lh_streaming_site_logo', 'Site Logo', [__CLASS__, 'field_site_logo'], 'lh-streaming', 'lh_streaming_branding');

		add_settings_section('lh_streaming_company', 'Company Information', null, 'lh-streaming');
		add_settings_field('lh_streaming_company_name', 'Company Name', [__CLASS__, 'field_company_name'], 'lh-streaming', 'lh_streaming_company');
		add_settings_field('lh_streaming_company_address', 'Company Address', [__CLASS__, 'field_company_address'], 'lh-streaming', 'lh_streaming_company');

		add_settings_section('lh_streaming_contact', 'Contact & Support', null, 'lh-streaming');
		add_settings_field('lh_streaming_support_email', 'Support Email', [__CLASS__, 'field_support_email'], 'lh-streaming', 'lh_streaming_contact');
		add_settings_field('lh_streaming_contact_email', 'Contact Form Email', [__CLASS__, 'field_contact_email'], 'lh-streaming', 'lh_streaming_contact');
		add_settings_field('lh_streaming_billing_email', 'Billing Email', [__CLASS__, 'field_billing_email'], 'lh-streaming', 'lh_streaming_contact');

		add_settings_section('lh_streaming_avod', 'AVOD Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_vast_tag', 'VAST Tag URL', [__CLASS__, 'field_vast_tag'], 'lh-streaming', 'lh_streaming_avod');

		add_settings_section('lh_streaming_bunny', 'Bunny Stream Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_bunny_api_key', 'API Key', [__CLASS__, 'field_bunny_api_key'], 'lh-streaming', 'lh_streaming_bunny');
		add_settings_field('lh_streaming_bunny_library_id', 'Library ID', [__CLASS__, 'field_bunny_library_id'], 'lh-streaming', 'lh_streaming_bunny');
		add_settings_field('lh_streaming_bunny_cdn_hostname', 'CDN Hostname', [__CLASS__, 'field_bunny_cdn_hostname'], 'lh-streaming', 'lh_streaming_bunny');

		add_settings_section('lh_streaming_stripe', 'Stripe Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_stripe_pk', 'Publishable Key', [__CLASS__, 'field_stripe_pk'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_sk', 'Secret Key', [__CLASS__, 'field_stripe_sk'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_webhook_secret', 'Webhook Secret', [__CLASS__, 'field_stripe_webhook_secret'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_price_monthly', 'Monthly Price ID', [__CLASS__, 'field_stripe_price_monthly'], 'lh-streaming', 'lh_streaming_stripe');
		add_settings_field('lh_streaming_stripe_price_yearly', 'Yearly Price ID', [__CLASS__, 'field_stripe_price_yearly'], 'lh-streaming', 'lh_streaming_stripe');

		// Social Login Settings
		add_settings_section('lh_streaming_social', 'Social Login Settings', [__CLASS__, 'section_social_login'], 'lh-streaming');
		add_settings_field('lh_streaming_google_enabled', 'Google Login', [__CLASS__, 'field_google_enabled'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_google_client_id', 'Google Client ID', [__CLASS__, 'field_google_client_id'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_google_client_secret', 'Google Client Secret', [__CLASS__, 'field_google_client_secret'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_facebook_enabled', 'Facebook Login', [__CLASS__, 'field_facebook_enabled'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_facebook_app_id', 'Facebook App ID', [__CLASS__, 'field_facebook_app_id'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_facebook_app_secret', 'Facebook App Secret', [__CLASS__, 'field_facebook_app_secret'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_apple_enabled', 'Apple Login', [__CLASS__, 'field_apple_enabled'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_apple_client_id', 'Apple Client ID', [__CLASS__, 'field_apple_client_id'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_apple_team_id', 'Apple Team ID', [__CLASS__, 'field_apple_team_id'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_streaming_passkey_enabled', 'Passkey Login', [__CLASS__, 'field_passkey_enabled'], 'lh-streaming', 'lh_streaming_social');
		
		register_setting('lh_streaming_settings', 'lh_streaming_google_enabled');
		register_setting('lh_streaming_settings', 'lh_streaming_google_client_id');
		register_setting('lh_streaming_settings', 'lh_streaming_google_client_secret');
		register_setting('lh_streaming_settings', 'lh_streaming_facebook_enabled');
		register_setting('lh_streaming_settings', 'lh_streaming_facebook_app_id');
		register_setting('lh_streaming_settings', 'lh_streaming_facebook_app_secret');
		register_setting('lh_streaming_settings', 'lh_streaming_apple_enabled');
		register_setting('lh_streaming_settings', 'lh_streaming_apple_client_id');
		register_setting('lh_streaming_settings', 'lh_streaming_apple_team_id');
		register_setting('lh_streaming_settings', 'lh_streaming_passkey_enabled');

		add_settings_section('lh_streaming_tmdb', 'TMDB Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_tmdb_api_key', 'TMDB API Key (v3)', [__CLASS__, 'field_tmdb_api_key'], 'lh-streaming', 'lh_streaming_tmdb');
		add_settings_field('lh_streaming_tmdb_bearer_token', 'TMDB Bearer Token (v4)', [__CLASS__, 'field_tmdb_bearer_token'], 'lh-streaming', 'lh_streaming_tmdb');

		add_settings_section('lh_streaming_vimeo', 'Vimeo Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_vimeo_account_name', 'Account 1 Name', [__CLASS__, 'field_vimeo_account_name'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_access_token', 'Account 1 Access Token', [__CLASS__, 'field_vimeo_access_token'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_account_name_2', 'Account 2 Name', [__CLASS__, 'field_vimeo_account_name_2'], 'lh-streaming', 'lh_streaming_vimeo');
		add_settings_field('lh_streaming_vimeo_access_token_2', 'Account 2 Access Token', [__CLASS__, 'field_vimeo_access_token_2'], 'lh-streaming', 'lh_streaming_vimeo');

		add_settings_section('lh_streaming_youtube', 'YouTube Settings', null, 'lh-streaming');
		add_settings_field('lh_streaming_youtube_api_key', 'API Key', [__CLASS__, 'field_youtube_api_key'], 'lh-streaming', 'lh_streaming_youtube');

		// SEO Settings
		register_setting('lh_streaming_settings', 'lh_google_verification');
		register_setting('lh_streaming_settings', 'lh_bing_verification');
		register_setting('lh_streaming_settings', 'lh_yandex_verification');
		register_setting('lh_streaming_settings', 'lh_social_facebook');
		register_setting('lh_streaming_settings', 'lh_social_twitter');
		register_setting('lh_streaming_settings', 'lh_social_instagram');
		register_setting('lh_streaming_settings', 'lh_social_youtube');

		add_settings_section('lh_streaming_seo', 'SEO & Search Engines', null, 'lh-streaming');
		add_settings_field('lh_google_verification', 'Google Search Console', [__CLASS__, 'field_google_verification'], 'lh-streaming', 'lh_streaming_seo');
		add_settings_field('lh_bing_verification', 'Bing Webmaster Tools', [__CLASS__, 'field_bing_verification'], 'lh-streaming', 'lh_streaming_seo');
		add_settings_field('lh_yandex_verification', 'Yandex Webmaster', [__CLASS__, 'field_yandex_verification'], 'lh-streaming', 'lh_streaming_seo');

		add_settings_section('lh_streaming_social', 'Social Media Links', null, 'lh-streaming');
		add_settings_field('lh_social_facebook', 'Facebook URL', [__CLASS__, 'field_social_facebook'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_social_twitter', 'Twitter/X URL', [__CLASS__, 'field_social_twitter'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_social_instagram', 'Instagram URL', [__CLASS__, 'field_social_instagram'], 'lh-streaming', 'lh_streaming_social');
		add_settings_field('lh_social_youtube', 'YouTube URL', [__CLASS__, 'field_social_youtube'], 'lh-streaming', 'lh_streaming_social');
	}

	public static function field_site_logo() {
		$val = get_option('lh_streaming_site_logo', '');
		wp_enqueue_media();
		echo '<div class="lh-logo-field">';
		echo '<input type="hidden" name="lh_streaming_site_logo" id="lh_streaming_site_logo" value="' . esc_attr($val) . '" />';
		if ($val) {
			echo '<img src="' . esc_url($val) . '" style="max-height:60px;margin-bottom:10px;display:block;" id="lh_logo_preview" />';
		} else {
			echo '<img src="" style="max-height:60px;margin-bottom:10px;display:none;" id="lh_logo_preview" />';
		}
		echo '<button type="button" class="button" id="lh_upload_logo">Upload Logo</button> ';
		echo '<button type="button" class="button" id="lh_remove_logo" ' . ($val ? '' : 'style="display:none;"') . '>Remove</button>';
		echo '</div>';
		echo '<p class="description">Upload a logo image (recommended: PNG with transparent background, max height 60px)</p>';
		echo '<script>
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
		</script>';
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
		echo '<li><strong>Apple:</strong> <code>' . esc_html(home_url('/wp-json/lh-streaming/v1/auth/apple/callback')) . '</code> (nur auf Apple-Geräten sichtbar)</li>';
		echo '</ul>';
	}

	public static function field_google_enabled() {
		$val = get_option('lh_streaming_google_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_google_enabled" value="1" ' . checked($val, '1', false) . ' /> Aktiviert</label>';
		echo '<p class="description">Google Login auf Login/Register-Seiten anzeigen</p>';
	}

	public static function field_facebook_enabled() {
		$val = get_option('lh_streaming_facebook_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_facebook_enabled" value="1" ' . checked($val, '1', false) . ' /> Aktiviert</label>';
		echo '<p class="description">Facebook Login auf Login/Register-Seiten anzeigen</p>';
	}

	public static function field_apple_enabled() {
		$val = get_option('lh_streaming_apple_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_apple_enabled" value="1" ' . checked($val, '1', false) . ' /> Aktiviert</label>';
		echo '<p class="description">Apple Login anzeigen (nur auf Apple-Geräten: iPhone, iPad, Mac)</p>';
	}

	public static function field_passkey_enabled() {
		$val = get_option('lh_streaming_passkey_enabled', '0');
		echo '<label><input type="checkbox" name="lh_streaming_passkey_enabled" value="1" ' . checked($val, '1', false) . ' /> Aktiviert</label>';
		echo '<p class="description">Passkey/WebAuthn Login auf der Login-Seite anzeigen (nur wenn Browser unterstützt)</p>';
	}

	public static function field_google_client_id() {
		$val = get_option('lh_streaming_google_client_id', '');
		echo '<input type="text" name="lh_streaming_google_client_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="xxx.apps.googleusercontent.com" />';
		echo '<p class="description">From <a href="https://console.cloud.google.com/apis/credentials" target="_blank">Google Cloud Console</a></p>';
	}

	public static function field_google_client_secret() {
		$val = get_option('lh_streaming_google_client_secret', '');
		echo '<input type="password" name="lh_streaming_google_client_secret" value="' . esc_attr($val) . '" class="regular-text" />';
	}

	public static function field_facebook_app_id() {
		$val = get_option('lh_streaming_facebook_app_id', '');
		echo '<input type="text" name="lh_streaming_facebook_app_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="123456789" />';
		echo '<p class="description">From <a href="https://developers.facebook.com/apps/" target="_blank">Facebook Developers</a></p>';
	}

	public static function field_facebook_app_secret() {
		$val = get_option('lh_streaming_facebook_app_secret', '');
		echo '<input type="password" name="lh_streaming_facebook_app_secret" value="' . esc_attr($val) . '" class="regular-text" />';
	}

	public static function field_apple_client_id() {
		$val = get_option('lh_streaming_apple_client_id', '');
		echo '<input type="text" name="lh_streaming_apple_client_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="com.yourapp.service" />';
		echo '<p class="description">Service ID from <a href="https://developer.apple.com/account/resources/identifiers/list/serviceId" target="_blank">Apple Developer</a></p>';
	}

	public static function field_apple_team_id() {
		$val = get_option('lh_streaming_apple_team_id', '');
		echo '<input type="text" name="lh_streaming_apple_team_id" value="' . esc_attr($val) . '" class="regular-text" placeholder="ABCD1234" />';
	}

	public static function field_tmdb_api_key() {
		$val = get_option('lh_streaming_tmdb_api_key', '');
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="lh_streaming_tmdb_api_key" id="lh_streaming_tmdb_api_key" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="lh_streaming_tmdb_api_key" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
		echo '<p class="description">TMDB API Key (v3 auth). Get one at <a href="https://www.themoviedb.org/settings/api" target="_blank">themoviedb.org</a></p>';
	}

	public static function field_tmdb_bearer_token() {
		$val = get_option('lh_streaming_tmdb_bearer_token', '');
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="lh_streaming_tmdb_bearer_token" id="lh_streaming_tmdb_bearer_token" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="lh_streaming_tmdb_bearer_token" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
		echo '<p class="description">TMDB Bearer Token (v4 auth / Read Access Token). Get one at <a href="https://www.themoviedb.org/settings/api" target="_blank">themoviedb.org</a></p>';
	}

	public static function field_vimeo_account_name() {
		$val = get_option('lh_streaming_vimeo_account_name', '');
		echo '<input type="text" name="lh_streaming_vimeo_account_name" value="' . esc_attr($val) . '" class="regular-text" placeholder="Main Account" />';
		echo '<p class="description">Display name for this Vimeo account (e.g., "Main Account" or "Google Login")</p>';
	}

	public static function field_vimeo_access_token() {
		$val = get_option('lh_streaming_vimeo_access_token', '');
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="lh_streaming_vimeo_access_token" id="lh_streaming_vimeo_access_token" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="lh_streaming_vimeo_access_token" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
		echo '<p class="description">Vimeo Access Token for private/unlisted videos. Get one at <a href="https://developer.vimeo.com/apps" target="_blank">developer.vimeo.com</a></p>';
	}

	public static function field_vimeo_account_name_2() {
		$val = get_option('lh_streaming_vimeo_account_name_2', '');
		echo '<input type="text" name="lh_streaming_vimeo_account_name_2" value="' . esc_attr($val) . '" class="regular-text" placeholder="Second Account" />';
		echo '<p class="description">Display name for second Vimeo account (optional)</p>';
	}

	public static function field_vimeo_access_token_2() {
		$val = get_option('lh_streaming_vimeo_access_token_2', '');
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="lh_streaming_vimeo_access_token_2" id="lh_streaming_vimeo_access_token_2" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="lh_streaming_vimeo_access_token_2" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
		echo '<p class="description">Access Token for second Vimeo account (optional)</p>';
	}

	public static function field_youtube_api_key() {
		$val = get_option('lh_streaming_youtube_api_key', '');
		echo '<div class="lh-password-field">';
		echo '<input type="password" name="lh_streaming_youtube_api_key" id="lh_streaming_youtube_api_key" value="' . esc_attr($val) . '" class="regular-text" />';
		echo '<button type="button" class="button lh-toggle-password" data-target="lh_streaming_youtube_api_key" title="Show/Hide"><span class="dashicons dashicons-visibility"></span></button>';
		echo '</div>';
		echo '<p class="description">YouTube Data API Key (optional, for metadata). Get one at <a href="https://console.cloud.google.com/apis/credentials" target="_blank">Google Cloud Console</a></p>';
	}

	public static function field_google_verification() {
		$val = get_option('lh_google_verification', '');
		echo '<input type="text" name="lh_google_verification" value="' . esc_attr($val) . '" class="regular-text" placeholder="e.g. abc123xyz..." />';
		echo '<p class="description">Verification code from <a href="https://search.google.com/search-console" target="_blank">Google Search Console</a>. Only the content value, not the full meta tag.</p>';
	}

	public static function field_bing_verification() {
		$val = get_option('lh_bing_verification', '');
		echo '<input type="text" name="lh_bing_verification" value="' . esc_attr($val) . '" class="regular-text" placeholder="e.g. ABC123DEF456..." />';
		echo '<p class="description">Verification code from <a href="https://www.bing.com/webmasters" target="_blank">Bing Webmaster Tools</a>. Only the content value.</p>';
	}

	public static function field_yandex_verification() {
		$val = get_option('lh_yandex_verification', '');
		echo '<input type="text" name="lh_yandex_verification" value="' . esc_attr($val) . '" class="regular-text" placeholder="e.g. a1b2c3d4e5f6..." />';
		echo '<p class="description">Verification code from <a href="https://webmaster.yandex.com" target="_blank">Yandex Webmaster</a>. Only the content value.</p>';
	}

	public static function field_social_facebook() {
		$val = get_option('lh_social_facebook', '');
		echo '<input type="url" name="lh_social_facebook" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://facebook.com/yourpage" />';
		echo '<p class="description">Full URL to your Facebook page (used in Schema.org markup)</p>';
	}

	public static function field_social_twitter() {
		$val = get_option('lh_social_twitter', '');
		echo '<input type="url" name="lh_social_twitter" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://twitter.com/yourhandle" />';
		echo '<p class="description">Full URL to your Twitter/X profile</p>';
	}

	public static function field_social_instagram() {
		$val = get_option('lh_social_instagram', '');
		echo '<input type="url" name="lh_social_instagram" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://instagram.com/yourhandle" />';
		echo '<p class="description">Full URL to your Instagram profile</p>';
	}

	public static function field_social_youtube() {
		$val = get_option('lh_social_youtube', '');
		echo '<input type="url" name="lh_social_youtube" value="' . esc_attr($val) . '" class="regular-text" placeholder="https://youtube.com/@yourchannel" />';
		echo '<p class="description">Full URL to your YouTube channel</p>';
	}

	public static function render_settings_page() {
		LH_Admin_Render::settings_page();
	}

	public static function render_bunny_page() {
		LH_Admin_Render::bunny_page();
	}

	public static function render_vimeo_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$token_1 = get_option('lh_streaming_vimeo_access_token', '');
		$name_1 = get_option('lh_streaming_vimeo_account_name', 'Account 1');
		$token_2 = get_option('lh_streaming_vimeo_access_token_2', '');
		$name_2 = get_option('lh_streaming_vimeo_account_name_2', 'Account 2');
		$has_account_1 = !empty($token_1);
		$has_account_2 = !empty($token_2);
		?>
		<div class="wrap">
			<h1>Vimeo Library</h1>
			
			<?php if (!$has_account_1 && !$has_account_2) : ?>
				<div class="notice notice-warning">
					<p>Please configure at least one Vimeo Access Token in <a href="<?php echo esc_url(admin_url('admin.php?page=lh-streaming')); ?>">Settings</a> first.</p>
				</div>
			<?php else : ?>
				<div style="margin-bottom: 20px;">
					<h3>Fetch Video by URL</h3>
					<p>Enter a Vimeo URL to fetch video details:</p>
					<input type="text" id="lh-vimeo-url" placeholder="https://vimeo.com/123456789" style="width: 400px;" />
					<button type="button" class="button" id="lh-vimeo-fetch-url">Fetch Video Info</button>
					<div id="lh-vimeo-url-result" style="margin-top: 10px;"></div>
				</div>
				
				<hr style="margin: 20px 0;" />
				
				<h3>Browse Videos from Account</h3>
				<p>
					<label>Select Account: </label>
					<select id="lh-vimeo-account">
						<?php if ($has_account_1) : ?>
							<option value="1"><?php echo esc_html($name_1 ?: 'Account 1'); ?></option>
						<?php endif; ?>
						<?php if ($has_account_2) : ?>
							<option value="2"><?php echo esc_html($name_2 ?: 'Account 2'); ?></option>
						<?php endif; ?>
					</select>
					<button type="button" class="button button-primary" id="lh-vimeo-load">Load Videos</button>
				</p>
				
				<div id="lh-vimeo-app">
					<p>Select an account and click "Load Videos" to browse your Vimeo library.</p>
				</div>
				
				<script>
				jQuery(function($) {
					$('#lh-vimeo-load').on('click', function() {
						var account = $('#lh-vimeo-account').val();
						$('#lh-vimeo-app').html('<p>Loading Vimeo videos...</p>');
						$.post(ajaxurl, { action: 'lh_vimeo_list', account: account }, function(res) {
							if (res.success && res.data.videos) {
								var html = '<table class="wp-list-table widefat striped"><thead><tr><th>Thumbnail</th><th>Title</th><th>Duration</th><th>Privacy</th><th>Vimeo URL</th></tr></thead><tbody>';
								res.data.videos.forEach(function(v) {
									var thumb = v.pictures && v.pictures.sizes && v.pictures.sizes[2] ? v.pictures.sizes[2].link : '';
									var duration = Math.floor(v.duration / 60) + ':' + ('0' + (v.duration % 60)).slice(-2);
									var privacy = v.privacy && v.privacy.view ? v.privacy.view : 'unknown';
									html += '<tr>';
									html += '<td>' + (thumb ? '<img src="' + thumb + '" style="width:120px;border-radius:4px" />' : '-') + '</td>';
									html += '<td><strong>' + v.name + '</strong><br><small>' + (v.description ? v.description.substring(0, 100) + '...' : '') + '</small></td>';
									html += '<td>' + duration + '</td>';
									html += '<td>' + privacy + '</td>';
									html += '<td><input type="text" value="' + v.link + '" readonly style="width:100%" onclick="this.select()" /></td>';
									html += '</tr>';
								});
								html += '</tbody></table>';
								if (res.data.paging && res.data.paging.next) {
									html += '<p><em>Showing first ' + res.data.videos.length + ' videos. More videos available.</em></p>';
								}
								$('#lh-vimeo-app').html(html);
							} else {
								$('#lh-vimeo-app').html('<div class="notice notice-error"><p>Error: ' + (res.data || 'Unknown error') + '</p></div>');
							}
						});
					});
					
					$('#lh-vimeo-fetch-url').on('click', function() {
						var url = $('#lh-vimeo-url').val();
						if (!url) {
							alert('Please enter a Vimeo URL');
							return;
						}
						$('#lh-vimeo-url-result').html('<p>Fetching video info...</p>');
						$.post(ajaxurl, { action: 'lh_vimeo_fetch_url', url: url }, function(res) {
							if (res.success && res.data) {
								var v = res.data;
								var html = '<div class="notice notice-success" style="padding: 15px;">';
								html += '<strong>Title:</strong> ' + v.name + '<br>';
								html += '<strong>Duration:</strong> ' + Math.floor(v.duration / 60) + ':' + ('0' + (v.duration % 60)).slice(-2) + '<br>';
								html += '<strong>Privacy:</strong> ' + (v.privacy ? v.privacy.view : 'unknown') + '<br>';
								html += '<strong>Vimeo ID:</strong> <input type="text" value="' + v.uri.replace('/videos/', '') + '" readonly onclick="this.select()" style="width:150px" /><br>';
								html += '<strong>Embed URL:</strong> <input type="text" value="https://player.vimeo.com/video/' + v.uri.replace('/videos/', '') + '" readonly onclick="this.select()" style="width:400px" />';
								html += '</div>';
								$('#lh-vimeo-url-result').html(html);
							} else {
								$('#lh-vimeo-url-result').html('<div class="notice notice-error"><p>Error: ' + (res.data || 'Could not fetch video') + '</p></div>');
							}
						});
					});
				});
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Video Data Overview page - manual entry of video metadata
	 */
	public static function render_video_data_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		// Get all videos
		$videos = get_posts([
			'post_type' => self::CPT,
			'posts_per_page' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
			'post_status' => ['publish', 'draft', 'pending'],
		]);
		?>
		<div class="wrap">
			<h1>📊 Video Data Overview</h1>
			<p>View and edit video metadata directly. Changes are saved automatically via AJAX.</p>
			
			<div style="margin-bottom:20px;">
				<label><strong>Filter:</strong></label>
				<select id="lh-video-filter" style="margin-left:10px;">
					<option value="all">All Videos (<?php echo count($videos); ?>)</option>
					<option value="missing_year">Missing Year</option>
					<option value="missing_description">Missing Description</option>
					<option value="missing_poster">Missing Poster</option>
					<option value="draft">Draft Only</option>
				</select>
				<input type="text" id="lh-video-search" placeholder="Search by title..." style="margin-left:20px;width:250px;" />
			</div>
			
			<div id="lh-video-data-status" style="margin-bottom:10px;"></div>
			
			<table class="wp-list-table widefat fixed striped" id="lh-video-data-table">
				<thead>
					<tr>
						<th style="width:50px;">ID</th>
						<th style="width:60px;">Poster</th>
						<th style="width:200px;">Title</th>
						<th style="width:60px;">Year</th>
						<th style="width:80px;">Runtime</th>
						<th style="width:120px;">Director</th>
						<th>Description</th>
						<th style="width:80px;">Status</th>
						<th style="width:100px;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($videos as $video) : 
						$tmdb_data = json_decode(get_post_meta($video->ID, '_lh_tmdb_data', true), true) ?: [];
						$year = isset($tmdb_data['release_date']) ? substr($tmdb_data['release_date'], 0, 4) : '';
						$runtime = $tmdb_data['runtime'] ?? '';
						$director = $tmdb_data['director'] ?? '';
						$poster = isset($tmdb_data['poster_path']) ? 'https://image.tmdb.org/t/p/w92' . $tmdb_data['poster_path'] : '';
						$description = $video->post_content;
						$has_poster = !empty($poster) || has_post_thumbnail($video->ID);
					?>
					<tr data-id="<?php echo $video->ID; ?>" 
						data-has-year="<?php echo !empty($year) ? '1' : '0'; ?>"
						data-has-description="<?php echo !empty($description) ? '1' : '0'; ?>"
						data-has-poster="<?php echo $has_poster ? '1' : '0'; ?>"
						data-status="<?php echo esc_attr($video->post_status); ?>">
						<td><?php echo $video->ID; ?></td>
						<td>
							<?php if ($poster) : ?>
								<img src="<?php echo esc_url($poster); ?>" style="width:40px;border-radius:4px;" />
							<?php elseif (has_post_thumbnail($video->ID)) : ?>
								<?php echo get_the_post_thumbnail($video->ID, [40, 60], ['style' => 'border-radius:4px;']); ?>
							<?php else : ?>
								<span style="color:#999;">—</span>
							<?php endif; ?>
						</td>
						<td>
							<input type="text" class="lh-edit-title" value="<?php echo esc_attr($video->post_title); ?>" style="width:100%;" />
						</td>
						<td>
							<input type="text" class="lh-edit-year" value="<?php echo esc_attr($year); ?>" style="width:100%;" placeholder="YYYY" maxlength="4" />
						</td>
						<td>
							<input type="number" class="lh-edit-runtime" value="<?php echo esc_attr($runtime); ?>" style="width:100%;" placeholder="min" />
						</td>
						<td>
							<input type="text" class="lh-edit-director" value="<?php echo esc_attr($director); ?>" style="width:100%;" />
						</td>
						<td>
							<textarea class="lh-edit-description" rows="2" style="width:100%;font-size:11px;"><?php echo esc_textarea($description); ?></textarea>
						</td>
						<td>
							<span class="lh-status-badge" style="padding:2px 6px;border-radius:3px;font-size:11px;background:<?php echo $video->post_status === 'publish' ? '#00a32a' : '#dba617'; ?>;color:#fff;">
								<?php echo ucfirst($video->post_status); ?>
							</span>
						</td>
						<td>
							<button type="button" class="button button-small lh-save-row" title="Save">💾</button>
							<a href="<?php echo get_edit_post_link($video->ID); ?>" class="button button-small" title="Edit Post">✏️</a>
							<a href="<?php echo get_permalink($video->ID); ?>" class="button button-small" target="_blank" title="View">👁️</a>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		
		<script type="text/javascript">
		(function($) {
			$(document).ready(function() {
				var saveTimeout = {};
				var lhAjaxUrl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
				var lhNonce = '<?php echo wp_create_nonce('lh_save_video_data'); ?>';
				
				// Filter functionality
				$(document).on('change', '#lh-video-filter', function() {
					var filter = $(this).val();
					$('#lh-video-data-table tbody tr').each(function() {
						var $row = $(this);
						var show = true;
						
						if (filter === 'missing_year' && $row.attr('data-has-year') === '1') show = false;
						if (filter === 'missing_description' && $row.attr('data-has-description') === '1') show = false;
						if (filter === 'missing_poster' && $row.attr('data-has-poster') === '1') show = false;
						if (filter === 'draft' && $row.attr('data-status') !== 'draft') show = false;
						
						if (show) {
							$row.show();
						} else {
							$row.hide();
						}
					});
				});
				
				// Search functionality
				$(document).on('keyup', '#lh-video-search', function() {
					var search = $(this).val().toLowerCase();
					$('#lh-video-data-table tbody tr').each(function() {
						var title = $(this).find('.lh-edit-title').val().toLowerCase();
						if (title.indexOf(search) !== -1) {
							$(this).show();
						} else {
							$(this).hide();
						}
					});
				});
				
				// Save row on button click
				$(document).on('click', '.lh-save-row', function(e) {
					e.preventDefault();
					e.stopPropagation();
					var $row = $(this).closest('tr');
					saveRow($row);
					return false;
				});
				
				// Auto-save on blur (disabled for Safari compatibility - use save button)
				$(document).on('change', '#lh-video-data-table input, #lh-video-data-table textarea', function() {
					var $row = $(this).closest('tr');
					$row.addClass('lh-row-changed');
				});
				
				function saveRow($row) {
					var id = $row.attr('data-id');
					if (!id) {
						alert('Error: No post ID found');
						return;
					}
					
					var postData = {
						action: 'lh_save_video_data',
						nonce: lhNonce,
						post_id: id,
						title: $row.find('.lh-edit-title').val() || '',
						year: $row.find('.lh-edit-year').val() || '',
						runtime: $row.find('.lh-edit-runtime').val() || '',
						director: $row.find('.lh-edit-director').val() || '',
						description: $row.find('.lh-edit-description').val() || ''
					};
					
					$row.css('opacity', '0.5');
					$('#lh-video-data-status').html('<span style="color:#0073aa;">Saving to ' + lhAjaxUrl + '...</span>');
					
					$.ajax({
						url: lhAjaxUrl,
						type: 'POST',
						data: postData,
						dataType: 'json',
						success: function(res) {
							$row.css('opacity', '1');
							$row.removeClass('lh-row-changed');
							if (res && res.success) {
								$('#lh-video-data-status').html('<span style="color:#00a32a;">✓ Saved: ' + postData.title + '</span>');
								$row.attr('data-has-year', postData.year ? '1' : '0');
								$row.attr('data-has-description', postData.description ? '1' : '0');
							} else {
								var errMsg = (res && res.data) ? res.data : 'Unknown error';
								$('#lh-video-data-status').html('<span style="color:#d63638;">✗ Error: ' + errMsg + '</span>');
							}
						},
						error: function(xhr, status, error) {
							$row.css('opacity', '1');
							$('#lh-video-data-status').html('<span style="color:#d63638;">✗ Request failed: ' + error + '</span>');
						}
					});
				}
			});
		})(jQuery);
		</script>
		<?php
	}

	public static function render_plans_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		global $wpdb;
		$plans_table = $wpdb->prefix . 'lh_subscription_plans';
		$rates_table = $wpdb->prefix . 'lh_currency_rates';
		
		// Handle form submissions
		if (isset($_POST['lh_save_plans']) && wp_verify_nonce($_POST['_wpnonce'], 'lh_save_plans')) {
			// Update plans
			if (!empty($_POST['plans'])) {
				foreach ($_POST['plans'] as $id => $plan_data) {
					$wpdb->update($plans_table, [
						'base_price' => floatval($plan_data['base_price']),
						'stripe_price_id' => sanitize_text_field($plan_data['stripe_price_id']),
						'features' => sanitize_textarea_field($plan_data['features']),
						'is_featured' => isset($plan_data['is_featured']) ? 1 : 0,
						'is_active' => isset($plan_data['is_active']) ? 1 : 0,
					], ['id' => intval($id)]);
				}
			}
			echo '<div class="notice notice-success"><p>Plans updated successfully!</p></div>';
		}
		
		if (isset($_POST['lh_save_rates']) && wp_verify_nonce($_POST['_wpnonce'], 'lh_save_rates')) {
			// Update currency rates
			if (!empty($_POST['rates'])) {
				foreach ($_POST['rates'] as $id => $rate_data) {
					$wpdb->update($rates_table, [
						'exchange_rate' => floatval($rate_data['exchange_rate']),
						'is_active' => isset($rate_data['is_active']) ? 1 : 0,
					], ['id' => intval($id)]);
				}
			}
			echo '<div class="notice notice-success"><p>Currency rates updated successfully!</p></div>';
		}
		
		// Add new currency
		if (isset($_POST['lh_add_currency']) && wp_verify_nonce($_POST['_wpnonce'], 'lh_add_currency')) {
			$wpdb->insert($rates_table, [
				'currency_code' => strtoupper(sanitize_text_field($_POST['new_currency_code'])),
				'currency_symbol' => sanitize_text_field($_POST['new_currency_symbol']),
				'exchange_rate' => floatval($_POST['new_exchange_rate']),
				'is_active' => 1,
			]);
			echo '<div class="notice notice-success"><p>Currency added successfully!</p></div>';
		}
		
		$plans = $wpdb->get_results("SELECT * FROM {$plans_table} ORDER BY sort_order ASC");
		$rates = $wpdb->get_results("SELECT * FROM {$rates_table} ORDER BY currency_code ASC");
		?>
		<div class="wrap">
			<h1>Subscription Plans & Currency Management</h1>
			
			<h2>Subscription Plans</h2>
			<p>Base prices are in EUR. Other currencies will be calculated automatically based on exchange rates.</p>
			<form method="post">
				<?php wp_nonce_field('lh_save_plans'); ?>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th>Plan</th>
							<th>Interval</th>
							<th>Base Price (EUR)</th>
							<th>Stripe Price ID</th>
							<th>Features (pipe-separated)</th>
							<th>Featured</th>
							<th>Active</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($plans as $plan): ?>
						<tr>
							<td><strong><?php echo esc_html($plan->plan_name); ?></strong></td>
							<td><?php echo esc_html($plan->interval_type); ?></td>
							<td><input type="number" step="0.01" name="plans[<?php echo $plan->id; ?>][base_price]" value="<?php echo esc_attr($plan->base_price); ?>" style="width:100px" /></td>
							<td><input type="text" name="plans[<?php echo $plan->id; ?>][stripe_price_id]" value="<?php echo esc_attr($plan->stripe_price_id); ?>" style="width:200px" placeholder="price_xxx" /></td>
							<td><input type="text" name="plans[<?php echo $plan->id; ?>][features]" value="<?php echo esc_attr($plan->features); ?>" style="width:100%" /></td>
							<td><input type="checkbox" name="plans[<?php echo $plan->id; ?>][is_featured]" <?php checked($plan->is_featured, 1); ?> /></td>
							<td><input type="checkbox" name="plans[<?php echo $plan->id; ?>][is_active]" <?php checked($plan->is_active, 1); ?> /></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><input type="submit" name="lh_save_plans" class="button button-primary" value="Save Plans" /></p>
			</form>
			
			<hr style="margin: 40px 0;" />
			
			<h2>Currency Exchange Rates</h2>
			<p>Exchange rates relative to EUR (EUR = 1.0). Prices will be automatically converted for users based on their language.</p>
			<form method="post">
				<?php wp_nonce_field('lh_save_rates'); ?>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th>Currency Code</th>
							<th>Symbol</th>
							<th>Exchange Rate (vs EUR)</th>
							<th>Monthly Preview</th>
							<th>Yearly Preview</th>
							<th>Active</th>
						</tr>
					</thead>
					<tbody>
						<?php 
						$monthly_base = 4.99;
						$yearly_base = 49.99;
						foreach ($plans as $p) {
							if ($p->interval_type === 'monthly') $monthly_base = floatval($p->base_price);
							if ($p->interval_type === 'yearly') $yearly_base = floatval($p->base_price);
						}
						foreach ($rates as $rate): 
							$monthly_converted = round($monthly_base * $rate->exchange_rate, $rate->currency_code === 'JPY' ? 0 : 2);
							$yearly_converted = round($yearly_base * $rate->exchange_rate, $rate->currency_code === 'JPY' ? 0 : 2);
						?>
						<tr>
							<td><strong><?php echo esc_html($rate->currency_code); ?></strong></td>
							<td><?php echo esc_html($rate->currency_symbol); ?></td>
							<td><input type="number" step="0.0001" name="rates[<?php echo $rate->id; ?>][exchange_rate]" value="<?php echo esc_attr($rate->exchange_rate); ?>" style="width:120px" /></td>
							<td><?php echo esc_html($rate->currency_symbol . number_format($monthly_converted, $rate->currency_code === 'JPY' ? 0 : 2)); ?></td>
							<td><?php echo esc_html($rate->currency_symbol . number_format($yearly_converted, $rate->currency_code === 'JPY' ? 0 : 2)); ?></td>
							<td><input type="checkbox" name="rates[<?php echo $rate->id; ?>][is_active]" <?php checked($rate->is_active, 1); ?> /></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><input type="submit" name="lh_save_rates" class="button button-primary" value="Save Currency Rates" /></p>
			</form>
			
			<hr style="margin: 40px 0;" />
			
			<h3>Add New Currency</h3>
			<form method="post" style="display:flex; gap:10px; align-items:flex-end;">
				<?php wp_nonce_field('lh_add_currency'); ?>
				<div>
					<label>Code (e.g. CAD)</label><br>
					<input type="text" name="new_currency_code" maxlength="3" style="width:80px" required />
				</div>
				<div>
					<label>Symbol (e.g. C$)</label><br>
					<input type="text" name="new_currency_symbol" maxlength="10" style="width:80px" required />
				</div>
				<div>
					<label>Exchange Rate vs EUR</label><br>
					<input type="number" step="0.0001" name="new_exchange_rate" style="width:120px" required />
				</div>
				<div>
					<input type="submit" name="lh_add_currency" class="button" value="Add Currency" />
				</div>
			</form>
			
			<hr style="margin: 40px 0;" />
			
			<h3>Country → Currency Mapping</h3>
			<p>Currency is determined by visitor's country (via geo-IP), not by language selection.</p>
			<table class="wp-list-table widefat striped" style="max-width:600px">
				<thead><tr><th>Region</th><th>Countries</th><th>Currency</th></tr></thead>
				<tbody>
					<tr><td>USA/Canada</td><td>US, CA</td><td>USD / CAD</td></tr>
					<tr><td>Eurozone</td><td>DE, FR, IT, ES, NL, BE, AT, PT, IE, FI, GR, etc.</td><td>EUR</td></tr>
					<tr><td>UK</td><td>GB</td><td>GBP</td></tr>
					<tr><td>Switzerland</td><td>CH</td><td>CHF</td></tr>
					<tr><td>Japan</td><td>JP</td><td>JPY</td></tr>
					<tr><td>China</td><td>CN</td><td>CNY</td></tr>
					<tr><td>Thailand</td><td>TH</td><td>THB</td></tr>
					<tr><td>Australia</td><td>AU</td><td>AUD</td></tr>
					<tr><td>Brazil</td><td>BR</td><td>BRL</td></tr>
					<tr><td>Other</td><td>All other countries</td><td>USD (default)</td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function render_api_docs_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$api_base = rest_url('lh-streaming/v1');
		?>
		<div class="wrap">
			<h1>🔌 API Documentation</h1>
			<p>Complete REST API documentation for building apps on iOS, Android, Apple TV, Roku, and other platforms.</p>
			
			<style>
				.lh-api-docs { max-width: 1200px; }
				.lh-api-section { background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; margin: 20px 0; padding: 20px; }
				.lh-api-section h2 { margin-top: 0; padding-bottom: 10px; border-bottom: 2px solid #0073aa; }
				.lh-api-endpoint { background: #f6f7f7; border-left: 4px solid #0073aa; padding: 15px; margin: 15px 0; }
				.lh-api-endpoint.post { border-left-color: #46b450; }
				.lh-api-endpoint.delete { border-left-color: #dc3232; }
				.lh-api-method { display: inline-block; padding: 3px 8px; border-radius: 3px; font-weight: bold; font-size: 12px; margin-right: 10px; }
				.lh-api-method.get { background: #0073aa; color: #fff; }
				.lh-api-method.post { background: #46b450; color: #fff; }
				.lh-api-method.delete { background: #dc3232; color: #fff; }
				.lh-api-url { font-family: monospace; font-size: 14px; }
				.lh-api-desc { margin: 10px 0; color: #555; }
				.lh-api-params { margin-top: 10px; }
				.lh-api-params table { width: 100%; border-collapse: collapse; }
				.lh-api-params th, .lh-api-params td { text-align: left; padding: 8px; border-bottom: 1px solid #ddd; }
				.lh-api-params th { background: #f1f1f1; }
				.lh-api-response { background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 4px; font-family: monospace; font-size: 12px; overflow-x: auto; margin-top: 10px; }
				.lh-api-auth-note { background: #fff8e5; border: 1px solid #ffb900; padding: 10px 15px; border-radius: 4px; margin: 10px 0; }
			</style>
			
			<div class="lh-api-docs">
				<div class="lh-api-section">
					<h2>🔐 Authentication</h2>
					<p>All authenticated endpoints require a Bearer token in the Authorization header:</p>
					<pre class="lh-api-response">Authorization: Bearer &lt;your_jwt_token&gt;</pre>
					
					<div class="lh-api-endpoint post">
						<span class="lh-api-method post">POST</span>
						<span class="lh-api-url">/auth/login</span>
						<p class="lh-api-desc">Authenticate user and receive JWT token (valid for 30 days)</p>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>username</td><td>string</td><td>Email or username</td></tr>
								<tr><td>password</td><td>string</td><td>User password</td></tr>
							</table>
						</div>
						<pre class="lh-api-response">{
  "token": "eyJ...",
  "user": {
    "id": 1,
    "email": "user@example.com",
    "name": "John Doe",
    "subscription_active": true
  }
}</pre>
					</div>
					
					<div class="lh-api-endpoint post">
						<span class="lh-api-method post">POST</span>
						<span class="lh-api-url">/auth/register</span>
						<p class="lh-api-desc">Register new user account</p>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>email</td><td>string</td><td>User email (required)</td></tr>
								<tr><td>password</td><td>string</td><td>Password (required)</td></tr>
								<tr><td>name</td><td>string</td><td>Display name (optional)</td></tr>
							</table>
						</div>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/auth/me</span>
						<p class="lh-api-desc">Get current user info (requires auth)</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>🎬 Videos</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/videos</span>
						<p class="lh-api-desc">Get video catalog with pagination</p>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>page</td><td>int</td><td>Page number (default: 1)</td></tr>
								<tr><td>per_page</td><td>int</td><td>Items per page (max: 50)</td></tr>
								<tr><td>genre</td><td>string</td><td>Filter by genre slug</td></tr>
								<tr><td>search</td><td>string</td><td>Search query</td></tr>
							</table>
						</div>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/videos/{id}</span>
						<p class="lh-api-desc">Get single video details with TMDB metadata</p>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/videos/{id}/stream</span>
						<p class="lh-api-desc">Get video stream URL (respects paywall settings)</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication for protected content</div>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>lang</td><td>string</td><td>Preferred language code (e.g., "de", "en")</td></tr>
							</table>
						</div>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/search?q={query}</span>
						<p class="lh-api-desc">Search videos by title</p>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>🏠 Home & Featured</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/home</span>
						<p class="lh-api-desc">Get complete home screen data (featured, continue watching, new releases, popular, genres)</p>
						<pre class="lh-api-response">{
  "featured": [...],
  "continue_watching": [...],
  "new_releases": [...],
  "popular": [...],
  "genres": [
    { "title": "Action", "slug": "action", "videos": [...] }
  ]
}</pre>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/featured</span>
						<p class="lh-api-desc">Get featured/hero videos</p>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/continue-watching</span>
						<p class="lh-api-desc">Get videos user is currently watching (5-95% progress)</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/genres</span>
						<p class="lh-api-desc">Get all genres with video counts</p>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/genres/{slug}/videos</span>
						<p class="lh-api-desc">Get videos for a specific genre</p>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>❤️ Favorites</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/favorites</span>
						<p class="lh-api-desc">Get user's favorite videos</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
					
					<div class="lh-api-endpoint post">
						<span class="lh-api-method post">POST</span>
						<span class="lh-api-url">/favorites/{video_id}</span>
						<p class="lh-api-desc">Add video to favorites</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
					
					<div class="lh-api-endpoint delete">
						<span class="lh-api-method delete">DELETE</span>
						<span class="lh-api-url">/favorites/{video_id}</span>
						<p class="lh-api-desc">Remove video from favorites</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>📜 Watch History</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/history</span>
						<p class="lh-api-desc">Get user's watch history with progress</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
					
					<div class="lh-api-endpoint post">
						<span class="lh-api-method post">POST</span>
						<span class="lh-api-url">/history/{video_id}</span>
						<p class="lh-api-desc">Update watch progress (in seconds)</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>progress</td><td>int</td><td>Current position in seconds</td></tr>
							</table>
						</div>
					</div>
					
					<div class="lh-api-endpoint delete">
						<span class="lh-api-method delete">DELETE</span>
						<span class="lh-api-url">/history/{video_id}</span>
						<p class="lh-api-desc">Remove video from history</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>💳 Subscriptions</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/subscription/status</span>
						<p class="lh-api-desc">Get user's subscription status</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
					</div>
					
					<div class="lh-api-endpoint post">
						<span class="lh-api-method post">POST</span>
						<span class="lh-api-url">/subscription/checkout</span>
						<p class="lh-api-desc">Create Stripe checkout session</p>
						<div class="lh-api-auth-note">🔒 Requires Authentication</div>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>price_id</td><td>string</td><td>Stripe Price ID</td></tr>
								<tr><td>success_url</td><td>string</td><td>Redirect URL on success</td></tr>
								<tr><td>cancel_url</td><td>string</td><td>Redirect URL on cancel</td></tr>
							</table>
						</div>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>🌐 App Configuration</h2>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/config</span>
						<p class="lh-api-desc">Get app configuration (name, features, subscription plans)</p>
						<pre class="lh-api-response">{
  "app_name": "LH World",
  "api_version": "1.0",
  "supported_languages": ["en", "de", "fr", "es", "it", "pt", "ja", "zh"],
  "features": {
    "subscriptions": true,
    "favorites": true,
    "watch_history": true,
    "search": true,
    "multi_language": true
  },
  "subscription_plans": [...]
}</pre>
					</div>
					
					<div class="lh-api-endpoint">
						<span class="lh-api-method get">GET</span>
						<span class="lh-api-url">/translations?lang={code}</span>
						<p class="lh-api-desc">Get all UI translations for a language</p>
						<div class="lh-api-params">
							<table>
								<tr><th>Parameter</th><th>Type</th><th>Description</th></tr>
								<tr><td>lang</td><td>string</td><td>Language code (en, de, fr, es, it, pt, ja, zh)</td></tr>
							</table>
						</div>
					</div>
				</div>
				
				<div class="lh-api-section">
					<h2>📱 Platform Integration</h2>
					<table class="wp-list-table widefat striped">
						<thead>
							<tr><th>Platform</th><th>Framework</th><th>Notes</th></tr>
						</thead>
						<tbody>
							<tr><td><strong>iOS / iPadOS</strong></td><td>Swift / SwiftUI</td><td>Use URLSession for API calls, AVPlayer for HLS playback</td></tr>
							<tr><td><strong>Apple TV (tvOS)</strong></td><td>Swift / TVUIKit</td><td>Focus-based navigation, AVPlayerViewController</td></tr>
							<tr><td><strong>Android / Android TV</strong></td><td>Kotlin / Jetpack Compose</td><td>Retrofit for API, ExoPlayer for HLS</td></tr>
							<tr><td><strong>Roku</strong></td><td>BrightScript / SceneGraph</td><td>roUrlTransfer for API, Video node for playback</td></tr>
							<tr><td><strong>Fire TV</strong></td><td>Kotlin (same as Android TV)</td><td>Leanback library for TV UI</td></tr>
							<tr><td><strong>Rakuten TV</strong></td><td>Partner Integration</td><td>MRSS feed + API integration</td></tr>
							<tr><td><strong>Web (PWA)</strong></td><td>React / Next.js</td><td>HLS.js for video playback</td></tr>
						</tbody>
					</table>
				</div>
				
				<div class="lh-api-section">
					<h2>🔗 API Base URL</h2>
					<p>All endpoints are relative to:</p>
					<pre class="lh-api-response"><?php echo esc_html($api_base); ?></pre>
					<p><strong>Example full URL:</strong></p>
					<pre class="lh-api-response"><?php echo esc_html($api_base); ?>/videos</pre>
				</div>
			</div>
		</div>
		<?php
	}

	public static function render_dashboard_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		global $wpdb;

		// Stats
		$total_videos = wp_count_posts(self::CPT)->publish;
		$total_users = count_users()['total_users'];
		$new_users_week = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
		$total_views = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lh_analytics WHERE event_type = 'view'") ?: 0;

		// Active subscriptions (Stripe)
		$active_subs = $wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = '_lh_stripe_subscription_id' AND meta_value != ''") ?: 0;

		// Watch time from user meta (sum all watch history progress)
		$total_watch_seconds = 0;
		$watch_history_users = $wpdb->get_results("SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = '_lh_watch_history'");
		foreach ($watch_history_users as $wh) {
			$history = maybe_unserialize($wh->meta_value);
			if (is_array($history)) {
				foreach ($history as $item) {
					$total_watch_seconds += isset($item['progress']) ? intval($item['progress']) : 0;
				}
			}
		}
		$total_watch_hours = round($total_watch_seconds / 3600, 1);

		// Watch time today
		$today_watch_seconds = 0;
		$today_start = strtotime('today midnight');
		foreach ($watch_history_users as $wh) {
			$history = maybe_unserialize($wh->meta_value);
			if (is_array($history)) {
				foreach ($history as $item) {
					if (isset($item['timestamp']) && $item['timestamp'] >= $today_start) {
						$today_watch_seconds += isset($item['progress']) ? intval($item['progress']) : 0;
					}
				}
			}
		}
		$today_watch_hours = round($today_watch_seconds / 3600, 1);

		// Views today
		$views_today = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lh_analytics WHERE event_type = 'view' AND DATE(created_at) = CURDATE()") ?: 0;

		// Views this week
		$views_week = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lh_analytics WHERE event_type = 'view' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)") ?: 0;

		// Total watch time from analytics table
		$total_watch_time_db = $wpdb->get_var("SELECT SUM(watch_time) FROM {$wpdb->prefix}lh_analytics WHERE event_type IN ('watch', 'complete')") ?: 0;
		$total_watch_hours = round(max($total_watch_seconds, $total_watch_time_db) / 3600, 1);

		// Average watch time per user (active users with history)
		$users_with_history = count($watch_history_users);
		$avg_watch_minutes = $users_with_history > 0 ? round(($total_watch_seconds / $users_with_history) / 60) : 0;

		// Top videos
		$top_videos = $wpdb->get_results("SELECT video_id, COUNT(*) as views FROM {$wpdb->prefix}lh_analytics WHERE event_type = 'view' GROUP BY video_id ORDER BY views DESC LIMIT 10");

		// Top videos by watch time (from analytics table)
		$top_watch_time_videos = [];
		$watch_time_results = $wpdb->get_results("SELECT video_id, SUM(watch_time) as total_time FROM {$wpdb->prefix}lh_analytics WHERE event_type IN ('watch', 'complete') GROUP BY video_id ORDER BY total_time DESC LIMIT 10");
		foreach ($watch_time_results as $row) {
			$top_watch_time_videos[$row->video_id] = intval($row->total_time);
		}
		
		// Also check user meta watch history as fallback
		foreach ($watch_history_users as $wh) {
			$history = maybe_unserialize($wh->meta_value);
			if (is_array($history)) {
				foreach ($history as $vid => $item) {
					if (!isset($top_watch_time_videos[$vid])) $top_watch_time_videos[$vid] = 0;
					$top_watch_time_videos[$vid] += isset($item['progress']) ? intval($item['progress']) : 0;
				}
			}
		}
		arsort($top_watch_time_videos);
		$top_watch_time_videos = array_slice($top_watch_time_videos, 0, 10, true);

		// Genre popularity
		$genre_views = [];
		foreach ($top_videos as $tv) {
			$genres = wp_get_post_terms($tv->video_id, self::TAX_GENRE, ['fields' => 'names']);
			if (!is_wp_error($genres)) {
				foreach ($genres as $genre) {
					if (!isset($genre_views[$genre])) $genre_views[$genre] = 0;
					$genre_views[$genre] += intval($tv->views);
				}
			}
		}
		arsort($genre_views);

		// Recent users
		$recent_users = get_users(['number' => 10, 'orderby' => 'registered', 'order' => 'DESC']);

		// Daily views for chart (last 7 days)
		$daily_views = $wpdb->get_results("
			SELECT DATE(created_at) as date, COUNT(*) as views 
			FROM {$wpdb->prefix}lh_analytics 
			WHERE event_type = 'view' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
			GROUP BY DATE(created_at) 
			ORDER BY date ASC
		");
		?>
		<div class="wrap">
			<h1>📊 LH Streaming Dashboard</h1>
			
			<style>
				.lh-dash-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin: 20px 0; }
				.lh-dash-stat { background: #fff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px; text-align: center; }
				.lh-dash-stat__value { font-size: 2rem; font-weight: 700; color: #1d2327; }
				.lh-dash-stat__label { color: #50575e; margin-top: 5px; font-size: 13px; }
				.lh-dash-stat__sub { color: #787c82; font-size: 11px; margin-top: 3px; }
				.lh-dash-stat--primary .lh-dash-stat__value { color: #0073aa; }
				.lh-dash-stat--success .lh-dash-stat__value { color: #00a32a; }
				.lh-dash-stat--warning .lh-dash-stat__value { color: #dba617; }
				.lh-dash-stat--purple .lh-dash-stat__value { color: #8b5cf6; }
				.lh-dash-stat--pink .lh-dash-stat__value { color: #ec4899; }
				.lh-dash-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px; }
				.lh-dash-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-top: 20px; }
				.lh-dash-card { background: #fff; border: 1px solid #ccd0d4; border-radius: 8px; padding: 20px; }
				.lh-dash-card h2 { margin-top: 0; padding-bottom: 10px; border-bottom: 2px solid #0073aa; font-size: 16px; }
				.lh-dash-table { width: 100%; border-collapse: collapse; }
				.lh-dash-table th, .lh-dash-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
				.lh-dash-table th { font-weight: 600; color: #1d2327; }
				.lh-dash-table tr:hover { background: #f6f7f7; }
				.lh-dash-chart { height: 200px; display: flex; align-items: flex-end; gap: 8px; padding: 20px 0; }
				.lh-dash-chart__bar { flex: 1; background: linear-gradient(to top, #0073aa, #00a0d2); border-radius: 4px 4px 0 0; min-height: 10px; position: relative; }
				.lh-dash-chart__bar:hover { opacity: 0.8; }
				.lh-dash-chart__label { position: absolute; bottom: -25px; left: 50%; transform: translateX(-50%); font-size: 10px; color: #666; white-space: nowrap; }
				.lh-dash-chart__value { position: absolute; top: -20px; left: 50%; transform: translateX(-50%); font-size: 11px; font-weight: 600; color: #1d2327; }
				.lh-genre-bar { display: flex; align-items: center; margin: 8px 0; }
				.lh-genre-bar__name { width: 100px; font-size: 12px; color: #50575e; }
				.lh-genre-bar__fill { height: 20px; background: linear-gradient(to right, #0073aa, #00a0d2); border-radius: 3px; margin-right: 10px; }
				.lh-genre-bar__count { font-size: 12px; color: #1d2327; font-weight: 600; }
				@media (max-width: 1400px) { .lh-dash-grid-3 { grid-template-columns: 1fr 1fr; } }
				@media (max-width: 1200px) { .lh-dash-grid { grid-template-columns: 1fr; } .lh-dash-grid-3 { grid-template-columns: 1fr; } }
			</style>

			<div class="lh-dash-stats">
				<div class="lh-dash-stat lh-dash-stat--purple">
					<div class="lh-dash-stat__value"><?php echo number_format($total_watch_hours); ?>h</div>
					<div class="lh-dash-stat__label">⏱️ Total Watch Time</div>
					<div class="lh-dash-stat__sub">Today: <?php echo $today_watch_hours; ?>h</div>
				</div>
				<div class="lh-dash-stat lh-dash-stat--primary">
					<div class="lh-dash-stat__value"><?php echo number_format($total_views); ?></div>
					<div class="lh-dash-stat__label">👁️ Total Views</div>
					<div class="lh-dash-stat__sub">Today: <?php echo number_format($views_today); ?> | Week: <?php echo number_format($views_week); ?></div>
				</div>
				<div class="lh-dash-stat">
					<div class="lh-dash-stat__value"><?php echo number_format($total_users); ?></div>
					<div class="lh-dash-stat__label">👥 Total Users</div>
					<div class="lh-dash-stat__sub"><?php echo $users_with_history; ?> active viewers</div>
				</div>
				<div class="lh-dash-stat lh-dash-stat--success">
					<div class="lh-dash-stat__value"><?php echo number_format($active_subs); ?></div>
					<div class="lh-dash-stat__label">💳 Active Subscriptions</div>
				</div>
				<div class="lh-dash-stat lh-dash-stat--warning">
					<div class="lh-dash-stat__value">+<?php echo number_format($new_users_week); ?></div>
					<div class="lh-dash-stat__label">🆕 New Users (7 days)</div>
				</div>
				<div class="lh-dash-stat lh-dash-stat--pink">
					<div class="lh-dash-stat__value"><?php echo $avg_watch_minutes; ?>m</div>
					<div class="lh-dash-stat__label">📊 Avg Watch Time/User</div>
				</div>
				<div class="lh-dash-stat lh-dash-stat--primary">
					<div class="lh-dash-stat__value"><?php echo number_format($total_videos); ?></div>
					<div class="lh-dash-stat__label">📹 Total Videos</div>
				</div>
			</div>

			<div class="lh-dash-grid">
				<div class="lh-dash-card">
					<h2>🔥 Top 10 Videos</h2>
					<table class="lh-dash-table">
						<thead><tr><th>#</th><th>Video</th><th>Views</th></tr></thead>
						<tbody>
						<?php if ($top_videos): foreach ($top_videos as $i => $row): $title = get_the_title($row->video_id); ?>
							<tr>
								<td><?php echo $i + 1; ?></td>
								<td><a href="<?php echo get_edit_post_link($row->video_id); ?>"><?php echo esc_html($title ?: 'Video #' . $row->video_id); ?></a></td>
								<td><?php echo number_format($row->views); ?></td>
							</tr>
						<?php endforeach; else: ?>
							<tr><td colspan="3">No view data yet</td></tr>
						<?php endif; ?>
						</tbody>
					</table>
				</div>

				<div class="lh-dash-card">
					<h2>⏱️ Top 10 by Watch Time</h2>
					<table class="lh-dash-table">
						<thead><tr><th>#</th><th>Video</th><th>Watch Time</th></tr></thead>
						<tbody>
						<?php if ($top_watch_time_videos): $i = 0; foreach ($top_watch_time_videos as $vid => $seconds): $title = get_the_title($vid); $i++; ?>
							<tr>
								<td><?php echo $i; ?></td>
								<td><a href="<?php echo get_edit_post_link($vid); ?>"><?php echo esc_html($title ?: 'Video #' . $vid); ?></a></td>
								<td><?php echo round($seconds / 3600, 1); ?>h</td>
							</tr>
						<?php endforeach; else: ?>
							<tr><td colspan="3">No watch data yet</td></tr>
						<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="lh-dash-grid-3">
				<div class="lh-dash-card">
					<h2>📈 Views (Last 7 Days)</h2>
					<?php 
					$max_views = 1;
					foreach ($daily_views as $dv) {
						if ($dv->views > $max_views) $max_views = $dv->views;
					}
					?>
					<div class="lh-dash-chart">
						<?php foreach ($daily_views as $dv): 
							$height = ($dv->views / $max_views) * 100;
							$day = date('D', strtotime($dv->date));
						?>
						<div class="lh-dash-chart__bar" style="height: <?php echo $height; ?>%">
							<span class="lh-dash-chart__value"><?php echo number_format($dv->views); ?></span>
							<span class="lh-dash-chart__label"><?php echo $day; ?></span>
						</div>
						<?php endforeach; ?>
						<?php if (empty($daily_views)): ?>
							<p style="color:#666;text-align:center;width:100%;">No data yet</p>
						<?php endif; ?>
					</div>
				</div>

				<div class="lh-dash-card">
					<h2>🎭 Genre Popularity</h2>
					<?php 
					$max_genre = max($genre_views ?: [1]);
					$i = 0;
					foreach ($genre_views as $genre => $views): 
						if ($i++ >= 8) break;
						$width = ($views / $max_genre) * 100;
					?>
					<div class="lh-genre-bar">
						<span class="lh-genre-bar__name"><?php echo esc_html($genre); ?></span>
						<div class="lh-genre-bar__fill" style="width: <?php echo $width; ?>%"></div>
						<span class="lh-genre-bar__count"><?php echo number_format($views); ?></span>
					</div>
					<?php endforeach; ?>
					<?php if (empty($genre_views)): ?>
						<p style="color:#666;">No genre data yet</p>
					<?php endif; ?>
				</div>

				<div class="lh-dash-card">
					<h2>🆕 Recent Users</h2>
					<table class="lh-dash-table">
						<thead><tr><th>User</th><th>Registered</th></tr></thead>
						<tbody>
						<?php foreach ($recent_users as $user): ?>
							<tr>
								<td><a href="<?php echo get_edit_user_link($user->ID); ?>"><?php echo esc_html($user->display_name); ?></a></td>
								<td><?php echo human_time_diff(strtotime($user->user_registered)) . ' ago'; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	public static function render_help_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		?>
		<div class="wrap">
			<h1>📚 LH Streaming Help Center</h1>
			
			<style>
				.lh-help-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px; margin-top: 20px; }
				.lh-help-card { background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; padding: 20px; }
				.lh-help-card h2 { margin-top: 0; display: flex; align-items: center; gap: 10px; }
				.lh-help-card ul { margin: 15px 0; padding-left: 20px; }
				.lh-help-card li { margin: 8px 0; }
				.lh-help-card code { background: #f0f0f1; padding: 2px 6px; border-radius: 3px; }
				.lh-help-section { margin-top: 30px; background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; padding: 20px; }
				.lh-help-section h2 { margin-top: 0; border-bottom: 2px solid #0073aa; padding-bottom: 10px; }
				.lh-faq-item { border-bottom: 1px solid #eee; padding: 15px 0; }
				.lh-faq-item:last-child { border-bottom: none; }
				.lh-faq-q { font-weight: bold; color: #1d2327; margin-bottom: 8px; }
				.lh-faq-a { color: #50575e; line-height: 1.6; }
			</style>
			
			<div class="lh-help-grid">
				<div class="lh-help-card">
					<h2>🎬 Video Management</h2>
					<ul>
						<li><strong>Add Video:</strong> Go to <code>Videos → Add New</code></li>
						<li><strong>Video Sources:</strong> Support for Bunny Stream, Vimeo, YouTube, HLS, MP4</li>
						<li><strong>Multi-Language:</strong> Add multiple sources for different languages</li>
						<li><strong>TMDB Integration:</strong> Auto-fetch metadata by entering TMDB ID</li>
						<li><strong>Paywall Types:</strong> Free, Members Only, Subscribers Only, TVOD</li>
					</ul>
				</div>
				
				<div class="lh-help-card">
					<h2>💳 Subscriptions</h2>
					<ul>
						<li><strong>Stripe Setup:</strong> Add API keys in <code>Settings</code></li>
						<li><strong>Plans:</strong> Configure in <code>Subscription Plans</code></li>
						<li><strong>Currencies:</strong> 8 currencies with auto-conversion</li>
						<li><strong>Webhook:</strong> <code><?php echo esc_html(rest_url('lh-streaming/v1/stripe-webhook')); ?></code></li>
					</ul>
				</div>
				
				<div class="lh-help-card">
					<h2>🌐 Multi-Language</h2>
					<ul>
						<li><strong>Supported:</strong> EN, DE, FR, ES, IT, PT, JA, ZH</li>
						<li><strong>Auto-Detection:</strong> Based on browser/user preference</li>
						<li><strong>Currency Mapping:</strong> Language → Currency automatic</li>
						<li><strong>Video Streams:</strong> Per-language video sources</li>
					</ul>
				</div>
				
				<div class="lh-help-card">
					<h2>📺 Bunny Stream</h2>
					<ul>
						<li><strong>Setup:</strong> Add API Key & Library ID in Settings</li>
						<li><strong>Library:</strong> Browse videos in <code>Bunny Library</code></li>
						<li><strong>Import:</strong> One-click import to WordPress</li>
						<li><strong>CDN:</strong> Automatic HLS streaming</li>
					</ul>
				</div>
				
				<div class="lh-help-card">
					<h2>📱 App Development</h2>
					<ul>
						<li><strong>REST API:</strong> Full documentation in <code>API Docs</code></li>
						<li><strong>JWT Auth:</strong> 30-day tokens for mobile apps</li>
						<li><strong>Platforms:</strong> iOS, Android, Apple TV, Roku, Fire TV</li>
						<li><strong>Features:</strong> Favorites, History, Continue Watching</li>
					</ul>
				</div>
				
				<div class="lh-help-card">
					<h2>🎯 Shortcodes</h2>
					<ul>
						<li><code>[lh_catalog]</code> - Video catalog grid</li>
						<li><code>[lh_netflix]</code> - Netflix-style rows</li>
						<li><code>[lh_player id="123"]</code> - Single video player</li>
						<li><code>[lh_subscribe]</code> - Subscription page</li>
						<li><code>[lh_account]</code> - User account page</li>
						<li><code>[lh_favorites]</code> - User favorites</li>
						<li><code>[lh_history]</code> - Watch history</li>
						<li><code>[lh_help]</code> - Public help center</li>
						<li><code>[lh_contact]</code> - Contact form</li>
					</ul>
				</div>
			</div>
			
			<div class="lh-help-section">
				<h2>❓ Frequently Asked Questions</h2>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I add a new video?</div>
					<div class="lh-faq-a">Go to <strong>Videos → Add New</strong>. Enter a title, add video sources (Bunny, Vimeo, YouTube, or direct URL), set the paywall type, and optionally enter a TMDB ID to auto-fetch metadata like poster, description, and cast.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I set up Stripe payments?</div>
					<div class="lh-faq-a">1) Create a Stripe account. 2) Get your API keys from the Stripe Dashboard. 3) Add them in <strong>LH Streaming → Settings → Stripe Settings</strong>. 4) Create Products/Prices in Stripe and add the Price IDs. 5) Set up the webhook endpoint in Stripe pointing to the URL shown in Settings.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I import videos from Bunny Stream?</div>
					<div class="lh-faq-a">1) Add your Bunny Stream API Key and Library ID in Settings. 2) Go to <strong>LH Streaming → Bunny Library</strong>. 3) Browse your videos and click "Import" to create a WordPress post with the video source pre-configured.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I add multi-language video sources?</div>
					<div class="lh-faq-a">When editing a video, you can add multiple sources. Each source has a "Language" dropdown. Add one source per language (e.g., German dub, English original) and the player will let users switch between them.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I build a mobile app?</div>
					<div class="lh-faq-a">Use the REST API documented in <strong>API Docs</strong>. The API provides all endpoints needed: authentication, video catalog, streaming URLs, favorites, watch history, and subscriptions. Use JWT tokens for authentication.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">What video formats are supported?</div>
					<div class="lh-faq-a">The player supports HLS (.m3u8), MP4, and embedded players from Bunny Stream, Vimeo, and YouTube. For best compatibility across devices, HLS is recommended.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do I enable AVOD (ads)?</div>
					<div class="lh-faq-a">Add your VAST tag URL in <strong>Settings → AVOD Settings</strong>. Then set individual videos to "Free (with ads)" paywall type. The player will show pre-roll ads using your VAST tag.</div>
				</div>
				
				<div class="lh-faq-item">
					<div class="lh-faq-q">How do currency conversions work?</div>
					<div class="lh-faq-a">Base prices are set in EUR. Go to <strong>Subscription Plans</strong> to set exchange rates for other currencies. Prices are automatically converted based on the user's language (e.g., Japanese users see JPY prices).</div>
				</div>
			</div>
			
			<div class="lh-help-section">
				<h2>🔧 Quick Setup Checklist</h2>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr><th style="width:30px">✓</th><th>Step</th><th>Location</th></tr>
					</thead>
					<tbody>
						<tr><td>☐</td><td>Add Site Logo</td><td>Settings → Branding</td></tr>
						<tr><td>☐</td><td>Configure Bunny Stream</td><td>Settings → Bunny Stream</td></tr>
						<tr><td>☐</td><td>Add TMDB API Key</td><td>Settings → TMDB</td></tr>
						<tr><td>☐</td><td>Configure Stripe</td><td>Settings → Stripe</td></tr>
						<tr><td>☐</td><td>Set Subscription Prices</td><td>Subscription Plans</td></tr>
						<tr><td>☐</td><td>Add First Video</td><td>Videos → Add New</td></tr>
						<tr><td>☐</td><td>Create Homepage</td><td>Pages → Add [lh_netflix]</td></tr>
						<tr><td>☐</td><td>Create Subscribe Page</td><td>Pages → Add [lh_subscribe]</td></tr>
						<tr><td>☐</td><td>Create Account Page</td><td>Pages → Add [lh_account]</td></tr>
					</tbody>
				</table>
			</div>
			
			<div class="lh-help-section">
				<h2>📞 Support</h2>
				<p>Need help? Here are your options:</p>
				<ul>
					<li><strong>Documentation:</strong> Check the API Docs for technical details</li>
					<li><strong>Email:</strong> support@example.com</li>
					<li><strong>Response Time:</strong> Usually within 24 hours</li>
				</ul>
			</div>
		</div>
		<?php
	}

	public static function ajax_bunny_list() {
		LH_Video_Providers::ajax_bunny_list();
	}

	public static function ajax_bunny_upload() {
		LH_Video_Providers::ajax_bunny_upload();
	}

	public static function ajax_vimeo_list() {
		LH_Video_Providers::ajax_vimeo_list();
	}

	public static function ajax_vimeo_fetch_url() {
		LH_Video_Providers::ajax_vimeo_fetch_url();
	}

	public static function ajax_youtube_fetch_playlist() {
		LH_YouTube::ajax_fetch_playlist();
	}

	public static function ajax_youtube_fetch_urls() {
		LH_YouTube::ajax_fetch_urls();
	}

	/**
	 * AJAX handler for saving video data from Video Data Overview page
	 */
	public static function ajax_save_video_data() {
		check_ajax_referer('lh_save_video_data', 'nonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
		if (!$post_id) {
			wp_send_json_error('Invalid post ID');
		}
		
		$post = get_post($post_id);
		if (!$post || $post->post_type !== self::CPT) {
			wp_send_json_error('Post not found');
		}
		
		$title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
		$year = isset($_POST['year']) ? sanitize_text_field($_POST['year']) : '';
		$runtime = isset($_POST['runtime']) ? intval($_POST['runtime']) : 0;
		$director = isset($_POST['director']) ? sanitize_text_field(wp_unslash($_POST['director'])) : '';
		$description = isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : '';
		
		// Update post title and content
		$update_result = wp_update_post([
			'ID' => $post_id,
			'post_title' => $title,
			'post_content' => $description,
		], true);
		
		// Update TMDB data - first delete then add to ensure it saves
		$existing_tmdb = get_post_meta($post_id, '_lh_tmdb_data', true);
		$tmdb_data = !empty($existing_tmdb) ? json_decode($existing_tmdb, true) : [];
		if (!is_array($tmdb_data)) {
			$tmdb_data = [];
		}
		
		// Update release_date from year
		if ($year && strlen($year) === 4) {
			$tmdb_data['release_date'] = $year . '-01-01';
		} else {
			$tmdb_data['release_date'] = '';
		}
		
		$tmdb_data['runtime'] = $runtime;
		$tmdb_data['director'] = $director;
		$tmdb_data['title'] = $title;
		$tmdb_data['overview'] = $description;
		
		// Force save by deleting all existing entries first, then adding fresh
		global $wpdb;
		$wpdb->delete($wpdb->postmeta, ['post_id' => $post_id, 'meta_key' => '_lh_tmdb_data']);
		$wpdb->insert($wpdb->postmeta, [
			'post_id' => $post_id,
			'meta_key' => '_lh_tmdb_data',
			'meta_value' => wp_json_encode($tmdb_data, JSON_UNESCAPED_UNICODE)
		]);
		
		// Also update translations if they exist
		$translations = json_decode(get_post_meta($post_id, '_lh_translations', true), true) ?: [];
		if (isset($translations['en'])) {
			$translations['en']['title'] = $title;
			$translations['en']['overview'] = $description;
			self::save_json_meta($post_id, '_lh_translations', $translations);
		}
		
		wp_send_json_success(['post_id' => $post_id]);
	}

	public static function render_currencies_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		global $wpdb;
		$table = $wpdb->prefix . 'lh_currency_rates';
		
		// Handle reset request
		if (isset($_GET['reset_currencies']) && wp_verify_nonce($_GET['_wpnonce'], 'reset_currencies')) {
			// Drop and recreate table
			$wpdb->query("DROP TABLE IF EXISTS {$table}");
			delete_option('lh_currency_rates_version');
			
			// Create table
			$charset = $wpdb->get_charset_collate();
			$wpdb->query("CREATE TABLE {$table} (
				id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
				currency_code VARCHAR(3) NOT NULL UNIQUE,
				currency_name VARCHAR(50) NOT NULL,
				exchange_rate DECIMAL(12,6) NOT NULL DEFAULT 1.000000,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
				INDEX idx_code (currency_code),
				INDEX idx_active (is_active)
			) {$charset}");
			
			// Insert all currencies
			$default_rates = [
				['EUR', 'Euro', 1.00], ['USD', 'US Dollar', 1.08], ['GBP', 'British Pound', 0.86],
				['JPY', 'Japanese Yen', 162.00], ['CNY', 'Chinese Yuan', 7.80], ['AUD', 'Australian Dollar', 1.65],
				['CAD', 'Canadian Dollar', 1.47], ['CHF', 'Swiss Franc', 0.94], ['SEK', 'Swedish Krona', 11.50],
				['NOK', 'Norwegian Krone', 11.80], ['DKK', 'Danish Krone', 7.46], ['PLN', 'Polish Zloty', 4.32],
				['CZK', 'Czech Koruna', 25.20], ['HUF', 'Hungarian Forint', 395.00], ['RON', 'Romanian Leu', 4.97],
				['BGN', 'Bulgarian Lev', 1.96], ['UAH', 'Ukrainian Hryvnia', 40.00], ['TRY', 'Turkish Lira', 35.00],
				['HKD', 'Hong Kong Dollar', 8.45], ['SGD', 'Singapore Dollar', 1.45], ['NZD', 'New Zealand Dollar', 1.78],
				['KRW', 'South Korean Won', 1450.00], ['TWD', 'Taiwan Dollar', 34.50], ['THB', 'Thai Baht', 38.00],
				['MYR', 'Malaysian Ringgit', 4.80], ['IDR', 'Indonesian Rupiah', 17000.00], ['PHP', 'Philippine Peso', 60.00],
				['VND', 'Vietnamese Dong', 26500.00], ['INR', 'Indian Rupee', 90.00], ['PKR', 'Pakistani Rupee', 300.00],
				['BDT', 'Bangladeshi Taka', 118.00], ['LKR', 'Sri Lankan Rupee', 350.00], ['NPR', 'Nepalese Rupee', 144.00],
				['AED', 'UAE Dirham', 3.97], ['SAR', 'Saudi Riyal', 4.05], ['ILS', 'Israeli Shekel', 4.00],
				['QAR', 'Qatari Riyal', 3.93], ['KWD', 'Kuwaiti Dinar', 0.33], ['BHD', 'Bahraini Dinar', 0.41],
				['OMR', 'Omani Rial', 0.42], ['JOD', 'Jordanian Dinar', 0.77], ['EGP', 'Egyptian Pound', 33.50],
				['ZAR', 'South African Rand', 19.50], ['NGN', 'Nigerian Naira', 870.00], ['KES', 'Kenyan Shilling', 165.00],
				['GHS', 'Ghanaian Cedi', 13.50], ['TZS', 'Tanzanian Shilling', 2700.00], ['UGX', 'Ugandan Shilling', 4100.00],
				['MAD', 'Moroccan Dirham', 10.80], ['TND', 'Tunisian Dinar', 3.35], ['BRL', 'Brazilian Real', 5.40],
				['MXN', 'Mexican Peso', 18.50], ['ARS', 'Argentine Peso', 900.00], ['CLP', 'Chilean Peso', 980.00],
				['COP', 'Colombian Peso', 4300.00], ['PEN', 'Peruvian Sol', 4.00], ['UYU', 'Uruguayan Peso', 42.00],
				['RUB', 'Russian Ruble', 98.00], ['KZT', 'Kazakhstani Tenge', 490.00], ['GEL', 'Georgian Lari', 2.90],
			];
			
			$inserted = 0;
			foreach ($default_rates as $rate) {
				$result = $wpdb->insert($table, [
					'currency_code' => $rate[0],
					'currency_name' => $rate[1],
					'exchange_rate' => $rate[2],
					'is_active' => 1
				]);
				if ($result) $inserted++;
			}
			
			update_option('lh_currency_rates_version', '1.6');
			
			if ($wpdb->last_error) {
				echo '<div class="notice notice-error"><p>Database error: ' . esc_html($wpdb->last_error) . '</p></div>';
			} else {
				echo '<div class="notice notice-success"><p>Table recreated! Inserted <strong>' . $inserted . '</strong> currencies.</p></div>';
			}
		}
		
		// Handle API rate update
		if (isset($_GET['update_rates_api']) && wp_verify_nonce($_GET['_wpnonce'], 'update_rates_api')) {
			$result = self::update_exchange_rates_from_api();
			if ($result['success']) {
				echo '<div class="notice notice-success"><p>✅ ' . esc_html($result['message']) . '</p></div>';
			} else {
				echo '<div class="notice notice-error"><p>❌ ' . esc_html($result['message']) . '</p></div>';
			}
		}
		
		// Handle form submission
		if (isset($_POST['lh_save_currencies']) && wp_verify_nonce($_POST['_wpnonce'], 'lh_currencies_nonce')) {
			$currencies = isset($_POST['currencies']) ? $_POST['currencies'] : [];
			foreach ($currencies as $code => $data) {
				$update_data = [
					'exchange_rate' => floatval($data['rate']),
					'is_active' => isset($data['active']) ? 1 : 0,
				];
				// Add marketing prices if provided
				if (isset($data['price_monthly'])) {
					$update_data['price_monthly'] = $data['price_monthly'] !== '' ? floatval($data['price_monthly']) : null;
				}
				if (isset($data['price_yearly'])) {
					$update_data['price_yearly'] = $data['price_yearly'] !== '' ? floatval($data['price_yearly']) : null;
				}
				$wpdb->update(
					$table,
					$update_data,
					['currency_code' => sanitize_text_field($code)]
				);
			}
			echo '<div class="notice notice-success"><p>Currency rates and marketing prices updated successfully!</p></div>';
		}
		
		// Add new currency
		if (isset($_POST['lh_add_currency']) && wp_verify_nonce($_POST['_wpnonce'], 'lh_currencies_nonce')) {
			$new_code = strtoupper(sanitize_text_field($_POST['new_currency_code']));
			$new_name = sanitize_text_field($_POST['new_currency_name']);
			$new_rate = floatval($_POST['new_currency_rate']);
			
			if (strlen($new_code) === 3 && !empty($new_name) && $new_rate > 0) {
				$wpdb->replace($table, [
					'currency_code' => $new_code,
					'currency_name' => $new_name,
					'exchange_rate' => $new_rate,
					'is_active' => 1,
				]);
				echo '<div class="notice notice-success"><p>Currency ' . esc_html($new_code) . ' added!</p></div>';
			}
		}
		
		// Get all currencies
		$currencies = $wpdb->get_results("SELECT * FROM {$table} ORDER BY currency_code ASC");
		$wise_currencies = self::get_wise_currencies();
		$currency_count = count($currencies);
		?>
		<div class="wrap">
			<h1>💱 Currency Rates & Marketing Prices</h1>
			<p>Manage exchange rates and <strong>marketing prices</strong> for Wise-supported currencies. Base currency is <strong>EUR</strong>. <strong><?php echo $currency_count; ?> currencies</strong> loaded.</p>
			
			<div class="notice notice-info" style="padding:12px;">
				<strong>💰 Marketing Prices:</strong> Set fixed prices per currency instead of calculating by exchange rate. 
				Leave empty to auto-calculate from EUR base price (€4.99/month, €49.99/year).
				<br><em>Example: Set USD monthly to $5.99 instead of calculated $5.39</em>
			</div>
			
			<?php if (empty($currencies)) : ?>
			<div class="notice notice-warning">
				<p><strong>No currencies found in database.</strong> The table may not have been created yet. Try refreshing this page.</p>
			</div>
			<?php endif; ?>
			
			<p style="display:flex;gap:10px;flex-wrap:wrap;">
				<a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lh-streaming-currencies&update_rates_api=1'), 'update_rates_api'); ?>" class="button button-primary">📡 Update Rates from API (Free)</a>
				<a href="<?php echo wp_nonce_url(admin_url('admin.php?page=lh-streaming-currencies&reset_currencies=1'), 'reset_currencies'); ?>" class="button button-secondary" onclick="return confirm('This will reload all 53 Wise currencies. Continue?');">🔄 Reset & Reload All Currencies</a>
			</p>
			<p class="description" style="margin-top:5px;">
				<em>API uses <a href="https://www.frankfurter.app/" target="_blank">Frankfurter API</a> (ECB data) + <a href="https://www.exchangerate-api.com/" target="_blank">ExchangeRate-API</a> for exotic currencies. Free, no API key required.</em>
			</p>
			
			<form method="post">
				<?php wp_nonce_field('lh_currencies_nonce'); ?>
				
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th style="width:50px">Active</th>
							<th style="width:60px">Code</th>
							<th style="width:150px">Name</th>
							<th style="width:60px">Symbol</th>
							<th style="width:100px">Rate (1 EUR)</th>
							<th style="width:100px;background:#e7f3ff;">💰 Monthly</th>
							<th style="width:100px;background:#e7f3ff;">💰 Yearly</th>
							<th style="width:120px">Preview</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($currencies as $currency) : 
							$info = isset($wise_currencies[$currency->currency_code]) ? $wise_currencies[$currency->currency_code] : ['symbol' => '', 'decimals' => 2];
							$price_monthly = isset($currency->price_monthly) ? $currency->price_monthly : '';
							$price_yearly = isset($currency->price_yearly) ? $currency->price_yearly : '';
							$preview_monthly = $price_monthly ? self::format_price_with_symbol($price_monthly, $currency->currency_code) : '-';
							$preview_yearly = $price_yearly ? self::format_price_with_symbol($price_yearly, $currency->currency_code) : '-';
						?>
						<tr>
							<td>
								<input type="checkbox" name="currencies[<?php echo esc_attr($currency->currency_code); ?>][active]" value="1" <?php checked($currency->is_active, 1); ?>>
							</td>
							<td><strong><?php echo esc_html($currency->currency_code); ?></strong></td>
							<td><?php echo esc_html($currency->currency_name); ?></td>
							<td><?php echo esc_html($info['symbol']); ?></td>
							<td>
								<input type="number" step="0.000001" min="0" name="currencies[<?php echo esc_attr($currency->currency_code); ?>][rate]" value="<?php echo esc_attr($currency->exchange_rate); ?>" style="width:90px" <?php echo $currency->currency_code === 'EUR' ? 'readonly' : ''; ?>>
							</td>
							<td style="background:#f0f7ff;">
								<input type="number" step="0.01" min="0" name="currencies[<?php echo esc_attr($currency->currency_code); ?>][price_monthly]" value="<?php echo esc_attr($price_monthly); ?>" style="width:90px" placeholder="auto">
							</td>
							<td style="background:#f0f7ff;">
								<input type="number" step="0.01" min="0" name="currencies[<?php echo esc_attr($currency->currency_code); ?>][price_yearly]" value="<?php echo esc_attr($price_yearly); ?>" style="width:90px" placeholder="auto">
							</td>
							<td style="font-size:11px;">
								<?php echo esc_html($preview_monthly); ?> / <?php echo esc_html($preview_yearly); ?>
							</td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				
				<p class="submit">
					<input type="submit" name="lh_save_currencies" class="button-primary" value="Save Rates">
				</p>
			</form>
			
			<hr>
			
			<h2>Add New Currency</h2>
			<form method="post" style="display:flex;gap:10px;align-items:flex-end;">
				<?php wp_nonce_field('lh_currencies_nonce'); ?>
				<div>
					<label>Code (3 letters)</label><br>
					<input type="text" name="new_currency_code" maxlength="3" style="width:80px" placeholder="TWD">
				</div>
				<div>
					<label>Name</label><br>
					<input type="text" name="new_currency_name" style="width:200px" placeholder="Taiwan Dollar">
				</div>
				<div>
					<label>Rate (1 EUR =)</label><br>
					<input type="number" step="0.000001" min="0" name="new_currency_rate" style="width:120px" placeholder="34.50">
				</div>
				<div>
					<input type="submit" name="lh_add_currency" class="button" value="Add Currency">
				</div>
			</form>
			
			<hr>
			
			<h2>🌍 Country → Currency Mapping</h2>
			<p>Visitors from these countries will see prices in their local currency:</p>
			<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;max-width:800px;">
				<?php
				$country_map = [
					'US' => '🇺🇸 USA → USD', 'CA' => '🇨🇦 Canada → CAD', 'GB' => '🇬🇧 UK → GBP', 'AU' => '🇦🇺 Australia → AUD',
					'DE' => '🇩🇪 Germany → EUR', 'FR' => '🇫🇷 France → EUR', 'JP' => '🇯🇵 Japan → JPY', 'CN' => '🇨🇳 China → CNY',
					'IN' => '🇮🇳 India → INR', 'BR' => '🇧🇷 Brazil → BRL', 'MX' => '🇲🇽 Mexico → MXN', 'KR' => '🇰🇷 Korea → KRW',
					'CH' => '🇨🇭 Switzerland → CHF', 'SE' => '🇸🇪 Sweden → SEK', 'PL' => '🇵🇱 Poland → PLN', 'TH' => '🇹🇭 Thailand → THB',
				];
				foreach ($country_map as $code => $label) {
					echo '<div style="padding:5px;background:#f0f0f1;border-radius:4px;font-size:12px;">' . esc_html($label) . '</div>';
				}
				?>
			</div>
			<p style="margin-top:15px;color:#666;">
				<em>Full list: 70+ countries mapped to Wise-supported currencies. See <code>get_currency_for_country()</code> in plugin code.</em>
			</p>
		</div>
		<?php
	}

	/**
	 * Update exchange rates from free APIs
	 * Uses Frankfurter API (ECB data) as primary, ExchangeRate-API as fallback for exotic currencies
	 */
	public static function update_exchange_rates_from_api() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_currency_rates';
		
		// Get all currencies from database
		$currencies = $wpdb->get_results("SELECT currency_code FROM {$table}");
		if (empty($currencies)) {
			return ['success' => false, 'message' => 'No currencies found in database'];
		}
		
		$currency_codes = array_map(function($c) { return $c->currency_code; }, $currencies);
		$updated = 0;
		$failed = [];
		
		// === PRIMARY API: Frankfurter (ECB data, ~33 currencies) ===
		// Free, no API key, reliable, based on European Central Bank
		$frankfurter_url = 'https://api.frankfurter.app/latest?from=EUR';
		$response = wp_remote_get($frankfurter_url, [
			'timeout' => 15,
			'sslverify' => true,
		]);
		
		$frankfurter_rates = [];
		if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
			$data = json_decode(wp_remote_retrieve_body($response), true);
			if (isset($data['rates'])) {
				$frankfurter_rates = $data['rates'];
			}
		}
		
		// === SECONDARY API: ExchangeRate-API (free tier, more currencies) ===
		// Free tier: 1500 requests/month, no API key needed for open endpoint
		$exchangerate_url = 'https://open.er-api.com/v6/latest/EUR';
		$response2 = wp_remote_get($exchangerate_url, [
			'timeout' => 15,
			'sslverify' => true,
		]);
		
		$exchangerate_rates = [];
		if (!is_wp_error($response2) && wp_remote_retrieve_response_code($response2) === 200) {
			$data2 = json_decode(wp_remote_retrieve_body($response2), true);
			if (isset($data2['rates'])) {
				$exchangerate_rates = $data2['rates'];
			}
		}
		
		// === TERTIARY API: Fawaz Ahmed's free API (backup for exotic currencies) ===
		$fawaz_url = 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/eur.json';
		$response3 = wp_remote_get($fawaz_url, [
			'timeout' => 15,
			'sslverify' => true,
		]);
		
		$fawaz_rates = [];
		if (!is_wp_error($response3) && wp_remote_retrieve_response_code($response3) === 200) {
			$data3 = json_decode(wp_remote_retrieve_body($response3), true);
			if (isset($data3['eur'])) {
				// Convert to uppercase keys
				foreach ($data3['eur'] as $code => $rate) {
					$fawaz_rates[strtoupper($code)] = $rate;
				}
			}
		}
		
		// Merge rates: Frankfurter > ExchangeRate-API > Fawaz
		$all_rates = array_merge($fawaz_rates, $exchangerate_rates, $frankfurter_rates);
		
		if (empty($all_rates)) {
			return ['success' => false, 'message' => 'Failed to fetch rates from all APIs. Please try again later.'];
		}
		
		// Update each currency
		foreach ($currency_codes as $code) {
			if ($code === 'EUR') {
				// EUR is base currency, always 1.0
				$wpdb->update($table, ['exchange_rate' => 1.0], ['currency_code' => 'EUR']);
				$updated++;
				continue;
			}
			
			if (isset($all_rates[$code])) {
				$rate = floatval($all_rates[$code]);
				if ($rate > 0) {
					$wpdb->update(
						$table,
						['exchange_rate' => $rate],
						['currency_code' => $code]
					);
					$updated++;
				} else {
					$failed[] = $code;
				}
			} else {
				$failed[] = $code;
			}
		}
		
		// Update last sync time
		update_option('lh_currency_rates_last_sync', current_time('mysql'));
		
		$message = "Updated {$updated} of " . count($currency_codes) . " currencies.";
		if (!empty($failed)) {
			$message .= " Failed: " . implode(', ', array_slice($failed, 0, 10));
			if (count($failed) > 10) {
				$message .= " +" . (count($failed) - 10) . " more";
			}
		}
		
		return ['success' => true, 'message' => $message, 'updated' => $updated, 'failed' => $failed];
	}

	/**
	 * Render Bulk Import page
	 */
	public static function render_bulk_import_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		
		$api_key = get_option('lh_streaming_tmdb_api_key', '');
		$bearer_token = get_option('lh_streaming_tmdb_bearer_token', '');
		$has_api = !empty($api_key) || !empty($bearer_token);
		?>
		<div class="wrap">
			<h1>🎬 Bulk Import Videos</h1>
			
			<?php if (!$has_api) : ?>
			<div class="notice notice-error">
				<p><strong>TMDB API not configured!</strong> Please set your TMDB API Key in <a href="<?php echo admin_url('admin.php?page=lh-streaming'); ?>">Settings</a> first.</p>
			</div>
			<?php endif; ?>
			
			<?php 
			$youtube_api_key = get_option('lh_streaming_youtube_api_key', '');
			$has_youtube = !empty($youtube_api_key);
			?>
			
			<!-- YouTube Playlist Import Section -->
			<div style="background:#fff;border:1px solid #ccd0d4;padding:20px;margin-bottom:20px;">
				<h2>📺 YouTube Playlist/URL Import</h2>
				<p>Import videos from a YouTube playlist or multiple YouTube URLs. Titles will be matched with TMDB.</p>
				
				<?php if (!$has_youtube) : ?>
				<div class="notice notice-warning" style="margin:10px 0;">
					<p>YouTube API Key not configured. <a href="<?php echo admin_url('admin.php?page=lh-streaming'); ?>">Add it in Settings</a> for playlist import.</p>
				</div>
				<?php endif; ?>
				
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
					<div>
						<h4>Option 1: YouTube Playlist URL</h4>
						<input type="text" id="lh-yt-playlist-url" style="width:100%;" placeholder="https://www.youtube.com/playlist?list=PLxxxxxxxx" <?php echo !$has_youtube ? 'disabled' : ''; ?> />
						<button type="button" id="lh-yt-fetch-playlist" class="button" style="margin-top:10px;" <?php echo !$has_youtube ? 'disabled' : ''; ?>>
							📥 Fetch Playlist Videos
						</button>
						
						<h4 style="margin-top:20px;">Option 2: YouTube Video URLs (one per line)</h4>
						<textarea id="lh-yt-urls" rows="5" style="width:100%;font-family:monospace;" placeholder="https://www.youtube.com/watch?v=xxxxx
https://youtu.be/yyyyy
https://www.youtube.com/watch?v=zzzzz"></textarea>
						<button type="button" id="lh-yt-fetch-urls" class="button" style="margin-top:10px;">
							📥 Fetch Video Info
						</button>
					</div>
					
					<div>
						<h4>Fetched YouTube Videos</h4>
						<div id="lh-yt-results" style="max-height:250px;overflow-y:auto;border:1px solid #ccc;padding:10px;background:#f9f9f9;">
							<p style="color:#666;">Fetched videos will appear here...</p>
						</div>
						<button type="button" id="lh-yt-to-bulk" class="button button-primary" style="margin-top:10px;" disabled>
							➡️ Send to TMDB Search
						</button>
					</div>
				</div>
			</div>
			
			<!-- Manual Bulk Import Section -->
			<div style="background:#fff;border:1px solid #ccd0d4;padding:20px;">
				<h2>📝 Manual Bulk Import</h2>
				<p>Enter one entry per line in the format: <code>Title</code> or <code>Title | URL</code></p>
			
			<div id="lh-bulk-import-app">
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px;">
					<div>
						<h3>📝 Input</h3>
						<textarea id="lh-bulk-input" rows="15" style="width:100%;font-family:monospace;" placeholder="The Great Dictator
Modern Times | https://example.com/video.m3u8
City Lights
Atoll K | https://bunny.net/video/123/playlist.m3u8"></textarea>
						<p class="description">Format: <code>Movie Title</code> or <code>Movie Title | Video URL</code></p>
						<p class="description">Supported URL types: Bunny HLS (.m3u8), Vimeo, YouTube</p>
						<br>
						<button type="button" id="lh-bulk-search" class="button button-primary" <?php echo !$has_api ? 'disabled' : ''; ?>>
							🔍 Search TMDB for All
						</button>
						<button type="button" id="lh-bulk-clear" class="button">Clear</button>
					</div>
					
					<div>
						<h3>🎯 TMDB Results</h3>
						<div id="lh-bulk-results" style="max-height:400px;overflow-y:auto;border:1px solid #ccc;padding:10px;background:#f9f9f9;">
							<p style="color:#666;">Results will appear here after searching...</p>
						</div>
						<br>
						<button type="button" id="lh-bulk-import-btn" class="button button-primary" disabled>
							📥 Import Selected Videos
						</button>
						<span id="lh-bulk-status" style="margin-left:10px;"></span>
					</div>
				</div>
				
				<div id="lh-bulk-log" style="margin-top:20px;display:none;">
					<h3>📋 Import Log</h3>
					<div id="lh-bulk-log-content" style="background:#1e1e1e;color:#0f0;padding:15px;font-family:monospace;font-size:12px;max-height:300px;overflow-y:auto;border-radius:4px;"></div>
				</div>
			</div>
			
			<script>
			jQuery(function($) {
				var results = [];
				
				$('#lh-bulk-clear').on('click', function() {
					$('#lh-bulk-input').val('');
					$('#lh-bulk-results').html('<p style="color:#666;">Results will appear here after searching...</p>');
					$('#lh-bulk-import-btn').prop('disabled', true);
					results = [];
				});
				
				$('#lh-bulk-search').on('click', function() {
					var input = $('#lh-bulk-input').val().trim();
					if (!input) {
						alert('Please enter at least one title');
						return;
					}
					
					var rawLines = input.split('\n').filter(function(l) { return l.trim(); });
					
					// Pre-process: merge URL-only lines with previous title line
					var lines = [];
					rawLines.forEach(function(line) {
						line = line.trim();
						// Check if this line is just a URL (starts with http or is a youtu.be/vimeo/etc link)
						var isUrlOnly = /^(https?:\/\/|youtu\.be\/|vimeo\.com\/)/.test(line);
						
						if (isUrlOnly && lines.length > 0) {
							// Append URL to previous line
							var lastIdx = lines.length - 1;
							if (lines[lastIdx].indexOf('|') === -1) {
								lines[lastIdx] = lines[lastIdx] + ' | ' + line;
							}
						} else {
							lines.push(line);
						}
					});
					
					var $btn = $(this);
					var $results = $('#lh-bulk-results');
					
					$btn.prop('disabled', true).text('⏳ Searching...');
					$results.html('<p>Searching TMDB for ' + lines.length + ' titles...</p>');
					results = [];
					
					var html = '';
					var processed = 0;
					
					lines.forEach(function(line, idx) {
						var parts = line.split('|').map(function(s) { return s.trim(); });
						var title = parts[0];
						var url = parts[1] || '';
						
						$.post(ajaxurl, {
							action: 'lh_tmdb_search',
							nonce: '<?php echo wp_create_nonce('lh_tmdb_nonce'); ?>',
							query: title
						}, function(res) {
							processed++;
							
							var itemHtml = '<div class="lh-bulk-item" style="border-bottom:1px solid #ddd;padding:10px 0;" data-idx="' + idx + '">';
							itemHtml += '<strong>' + $('<div>').text(title).html() + '</strong>';
							if (url) {
								itemHtml += ' <span style="color:#666;font-size:11px;">(' + $('<div>').text(url).html().substring(0, 40) + '...)</span>';
							}
							
							if (res.success && res.data.results && res.data.results.length > 0) {
								var movie = res.data.results[0];
								itemHtml += '<div style="margin-top:5px;">';
								itemHtml += '<label><input type="checkbox" class="lh-bulk-select" checked data-idx="' + idx + '" data-tmdb="' + movie.id + '" data-title="' + $('<div>').text(movie.title).html() + '" data-url="' + $('<div>').text(url).html() + '"> ';
								itemHtml += '✅ <strong>' + $('<div>').text(movie.title).html() + '</strong>';
								if (movie.release_date) {
									itemHtml += ' (' + movie.release_date.substring(0, 4) + ')';
								}
								itemHtml += '</label>';
								if (movie.poster_path) {
									itemHtml += '<img src="https://image.tmdb.org/t/p/w92' + movie.poster_path + '" style="height:50px;margin-left:10px;vertical-align:middle;border-radius:4px;">';
								}
								itemHtml += '</div>';
								
								if (res.data.results.length > 1) {
									itemHtml += '<details style="margin-top:5px;font-size:12px;"><summary style="cursor:pointer;color:#0073aa;">Other matches (' + (res.data.results.length - 1) + ')</summary>';
									res.data.results.slice(1, 5).forEach(function(alt) {
										itemHtml += '<div style="margin:5px 0 5px 20px;"><label><input type="radio" name="alt_' + idx + '" data-idx="' + idx + '" data-tmdb="' + alt.id + '" data-title="' + $('<div>').text(alt.title).html() + '" data-url="' + $('<div>').text(url).html() + '"> ';
										itemHtml += alt.title;
										if (alt.release_date) itemHtml += ' (' + alt.release_date.substring(0, 4) + ')';
										itemHtml += '</label></div>';
									});
									itemHtml += '</details>';
								}
							} else {
								itemHtml += '<div style="color:#d63638;margin-top:5px;">❌ No TMDB match found</div>';
							}
							
							itemHtml += '</div>';
							
							results[idx] = { html: itemHtml, title: title, url: url };
							
							if (processed === lines.length) {
								var finalHtml = '';
								results.forEach(function(r) {
									if (r) finalHtml += r.html;
								});
								$results.html(finalHtml);
								$btn.prop('disabled', false).text('🔍 Search TMDB for All');
								$('#lh-bulk-import-btn').prop('disabled', false);
							}
						});
					});
				});
				
				// Handle alternative selection
				$(document).on('change', 'input[type="radio"][name^="alt_"]', function() {
					var idx = $(this).data('idx');
					$('.lh-bulk-select[data-idx="' + idx + '"]').prop('checked', false);
					$(this).closest('.lh-bulk-item').find('.lh-bulk-select').prop('checked', false);
					
					// Create new checkbox for this selection
					var $radio = $(this);
					$radio.closest('.lh-bulk-item').find('.lh-bulk-select')
						.data('tmdb', $radio.data('tmdb'))
						.data('title', $radio.data('title'))
						.prop('checked', true);
				});
				
				$('#lh-bulk-import-btn').on('click', function() {
					var selected = [];
					$('.lh-bulk-select:checked').each(function() {
						selected.push({
							tmdb_id: $(this).data('tmdb'),
							title: $(this).data('title'),
							url: $(this).data('url')
						});
					});
					
					if (selected.length === 0) {
						alert('Please select at least one video to import');
						return;
					}
					
					var $btn = $(this);
					var $status = $('#lh-bulk-status');
					var $log = $('#lh-bulk-log');
					var $logContent = $('#lh-bulk-log-content');
					
					$btn.prop('disabled', true).text('⏳ Importing...');
					$log.show();
					$logContent.html('Starting import of ' + selected.length + ' videos...\n');
					
					var imported = 0;
					var errors = 0;
					
					function importNext(idx) {
						if (idx >= selected.length) {
							$btn.prop('disabled', false).text('📥 Import Selected Videos');
							$status.html('<span style="color:green;">✅ Done! ' + imported + ' imported, ' + errors + ' errors</span>');
							$logContent.append('\n=== Import complete: ' + imported + ' success, ' + errors + ' errors ===');
							return;
						}
						
						var item = selected[idx];
						$logContent.append('\n[' + (idx + 1) + '/' + selected.length + '] Importing: ' + item.title + '...');
						
						$.post(ajaxurl, {
							action: 'lh_bulk_import',
							nonce: '<?php echo wp_create_nonce('lh_bulk_import_nonce'); ?>',
							tmdb_id: item.tmdb_id,
							title: item.title,
							url: item.url
						}, function(res) {
							if (res.success) {
								imported++;
								$logContent.append(' ✅ Created (ID: ' + res.data.post_id + ', Title: "' + res.data.title + '")');
								if (res.data.title !== res.data.tmdb_title) {
									$logContent.append(' [DEBUG: TMDB="' + res.data.tmdb_title + '", Input="' + res.data.input_title + '"]');
								}
							} else {
								errors++;
								$logContent.append(' ❌ Error: ' + res.data);
							}
							$logContent.scrollTop($logContent[0].scrollHeight);
							$status.text('Importing ' + (idx + 1) + '/' + selected.length + '...');
							
							setTimeout(function() { importNext(idx + 1); }, 500);
						}).fail(function() {
							errors++;
							$logContent.append(' ❌ Request failed');
							setTimeout(function() { importNext(idx + 1); }, 500);
						});
					}
					
					importNext(0);
				});
				
				// YouTube Playlist Import
				var ytVideos = [];
				
				$('#lh-yt-fetch-playlist').on('click', function() {
					var url = $('#lh-yt-playlist-url').val().trim();
					if (!url) {
						alert('Please enter a YouTube playlist URL');
						return;
					}
					
					var $btn = $(this);
					$btn.prop('disabled', true).text('⏳ Fetching...');
					$('#lh-yt-results').html('<p>Fetching playlist videos...</p>');
					
					$.post(ajaxurl, {
						action: 'lh_youtube_fetch_playlist',
						nonce: '<?php echo wp_create_nonce('lh_youtube_nonce'); ?>',
						url: url
					}, function(res) {
						$btn.prop('disabled', false).text('📥 Fetch Playlist Videos');
						if (res.success && res.data.videos) {
							ytVideos = res.data.videos;
							renderYtResults();
						} else {
							$('#lh-yt-results').html('<p style="color:red;">Error: ' + (res.data || 'Unknown error') + '</p>');
						}
					}).fail(function() {
						$btn.prop('disabled', false).text('📥 Fetch Playlist Videos');
						$('#lh-yt-results').html('<p style="color:red;">Request failed</p>');
					});
				});
				
				$('#lh-yt-fetch-urls').on('click', function() {
					var urls = $('#lh-yt-urls').val().trim();
					if (!urls) {
						alert('Please enter at least one YouTube URL');
						return;
					}
					
					var $btn = $(this);
					var lines = urls.split('\n').filter(function(l) { return l.trim(); });
					
					$btn.prop('disabled', true).text('⏳ Fetching...');
					$('#lh-yt-results').html('<p>Fetching ' + lines.length + ' videos...</p>');
					
					$.post(ajaxurl, {
						action: 'lh_youtube_fetch_urls',
						nonce: '<?php echo wp_create_nonce('lh_youtube_nonce'); ?>',
						urls: lines
					}, function(res) {
						$btn.prop('disabled', false).text('📥 Fetch Video Info');
						if (res.success && res.data.videos) {
							ytVideos = res.data.videos;
							renderYtResults();
						} else {
							$('#lh-yt-results').html('<p style="color:red;">Error: ' + (res.data || 'Unknown error') + '</p>');
						}
					}).fail(function() {
						$btn.prop('disabled', false).text('📥 Fetch Video Info');
						$('#lh-yt-results').html('<p style="color:red;">Request failed</p>');
					});
				});
				
				function renderYtResults() {
					if (ytVideos.length === 0) {
						$('#lh-yt-results').html('<p style="color:#666;">No videos found</p>');
						$('#lh-yt-to-bulk').prop('disabled', true);
						return;
					}
					
					var html = '';
					ytVideos.forEach(function(v, idx) {
						html += '<div style="border-bottom:1px solid #ddd;padding:5px 0;font-size:12px;">';
						html += '<label><input type="checkbox" class="lh-yt-select" checked data-idx="' + idx + '"> ';
						html += '<strong>' + $('<div>').text(v.title).html() + '</strong></label>';
						html += '<br><span style="color:#666;">ID: ' + v.id + '</span>';
						html += '</div>';
					});
					$('#lh-yt-results').html(html);
					$('#lh-yt-to-bulk').prop('disabled', false);
				}
				
				$('#lh-yt-to-bulk').on('click', function() {
					var selected = [];
					$('.lh-yt-select:checked').each(function() {
						var idx = $(this).data('idx');
						selected.push(ytVideos[idx]);
					});
					
					if (selected.length === 0) {
						alert('Please select at least one video');
						return;
					}
					
					// Convert to bulk import format: Title | YouTube URL
					var lines = selected.map(function(v) {
						// Clean title: remove common suffixes like "(Full Movie)", "HD", etc.
						var cleanTitle = v.title
							.replace(/\s*[\(\[].*(full|movie|film|hd|4k|1080p|720p|official|trailer|deutsch|german|english).*[\)\]]\s*/gi, '')
							.replace(/\s*[\|\-]\s*(full|movie|film|hd|4k|1080p|720p).*$/gi, '')
							.replace(/\s*(full movie|ganzer film|complete|hd|4k).*$/gi, '')
							.trim();
						return cleanTitle + ' | https://www.youtube.com/watch?v=' + v.id;
					});
					
					$('#lh-bulk-input').val(lines.join('\n'));
					
					// Scroll to bulk import section
					$('html, body').animate({
						scrollTop: $('#lh-bulk-import-app').offset().top - 50
					}, 500);
					
					// Auto-trigger search
					setTimeout(function() {
						$('#lh-bulk-search').click();
					}, 600);
				});
			});
			</script>
			
			<style>
			.lh-bulk-item:hover { background: #f0f0f1; }
			#lh-bulk-log-content { white-space: pre-wrap; }
			</style>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler for bulk import - delegates to LH_Bulk_Import
	 */
	public static function ajax_bulk_import() {
		try {
			if (!class_exists('LH_Bulk_Import')) {
				wp_send_json_error('LH_Bulk_Import class not found');
				return;
			}
			LH_Bulk_Import::ajax_import();
		} catch (Exception $e) {
			wp_send_json_error('Exception: ' . $e->getMessage());
		}
	}

	public static function admin_columns($columns) {
		$new = [];
		foreach ($columns as $key => $val) {
			$new[$key] = $val;
			if ($key === 'title') {
				$new['lh_provider'] = 'Provider';
				$new['lh_paywall'] = 'Access';
			}
		}
		return $new;
	}

	public static function admin_column_content($column, $post_id) {
		if ($column === 'lh_provider') {
			$sources = self::get_sources($post_id);
			if (count($sources) > 0) {
				$providers = array_unique(array_column($sources, 'provider'));
				echo esc_html(implode(', ', $providers));
			} else {
				echo '—';
			}
		}
		if ($column === 'lh_paywall') {
			$paywall = get_post_meta($post_id, self::META_PAYWALL, true);
			echo $paywall === 'members_only' ? '🔒 Members' : '🌐 Public';
		}
	}

	/**
	 * Register bulk actions for video list
	 */
	public static function register_bulk_actions($bulk_actions) {
		$bulk_actions['lh_fetch_tmdb'] = 'Fetch TMDB Data';
		return $bulk_actions;
	}

	/**
	 * Handle bulk actions for video list
	 */
	public static function handle_bulk_actions($redirect_to, $doaction, $post_ids) {
		if ($doaction !== 'lh_fetch_tmdb') {
			return $redirect_to;
		}

		$api_key = get_option('lh_streaming_tmdb_api_key', '');
		$bearer_token = get_option('lh_streaming_tmdb_bearer_token', '');
		
		if (empty($api_key) && empty($bearer_token)) {
			$redirect_to = add_query_arg('lh_tmdb_error', 'no_api_key', $redirect_to);
			return $redirect_to;
		}

		$fetched = 0;
		$skipped = 0;
		$errors = 0;

		foreach ($post_ids as $post_id) {
			$tmdb_id = get_post_meta($post_id, '_lh_tmdb_id', true);
			
			if (empty($tmdb_id)) {
				$skipped++;
				continue;
			}

			// Build request - prefer Bearer token if available
			$request_args = ['timeout' => 15];
			if (!empty($bearer_token)) {
				$url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
					'language' => 'en-US',
					'append_to_response' => 'credits,translations',
				]);
				$request_args['headers'] = [
					'Authorization' => 'Bearer ' . $bearer_token,
					'Content-Type' => 'application/json',
				];
			} else {
				$url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
					'api_key' => $api_key,
					'language' => 'en-US',
					'append_to_response' => 'credits,translations',
				]);
			}

			$response = wp_remote_get($url, $request_args);
			if (is_wp_error($response)) {
				$errors++;
				continue;
			}

			$base_data = json_decode(wp_remote_retrieve_body($response), true);
			if (!isset($base_data['id'])) {
				$errors++;
				continue;
			}

			// Extract director and cast
			$director = '';
			$cast = [];
			if (isset($base_data['credits']['crew'])) {
				foreach ($base_data['credits']['crew'] as $person) {
					if ($person['job'] === 'Director') {
						$director = $person['name'];
						break;
					}
				}
			}
			if (isset($base_data['credits']['cast'])) {
				$cast = array_slice(array_column($base_data['credits']['cast'], 'name'), 0, 10);
			}

			// Extract translations
			$translations = [];
			if (isset($base_data['translations']['translations'])) {
				foreach ($base_data['translations']['translations'] as $trans) {
					$lang_code = $trans['iso_639_1'] ?? '';
					if ($lang_code && isset($trans['data'])) {
						$title = $trans['data']['title'] ?? '';
						$overview = $trans['data']['overview'] ?? '';
						if ($title || $overview) {
							$translations[$lang_code] = [
								'title' => $title,
								'overview' => $overview,
							];
						}
					}
				}
			}

			// Ensure English is included
			if (!isset($translations['en'])) {
				$translations['en'] = [
					'title' => $base_data['title'] ?? '',
					'overview' => $base_data['overview'] ?? '',
				];
			}

			$genres = isset($base_data['genres']) ? array_column($base_data['genres'], 'name') : [];
			
			// Extract production countries
			$countries = [];
			if (isset($base_data['production_countries'])) {
				$countries = array_column($base_data['production_countries'], 'name');
			}

			$data = [
				'id' => $base_data['id'],
				'title' => $translations['en']['title'] ?? $base_data['title'] ?? '',
				'original_title' => $base_data['original_title'] ?? '',
				'overview' => $translations['en']['overview'] ?? $base_data['overview'] ?? '',
				'release_date' => $base_data['release_date'] ?? '',
				'poster_path' => $base_data['poster_path'] ?? '',
				'backdrop_path' => $base_data['backdrop_path'] ?? '',
				'runtime' => $base_data['runtime'] ?? 0,
				'genres' => $genres,
				'director' => $director,
				'cast' => $cast,
				'countries' => $countries,
				'translations' => $translations,
			];

			self::save_json_meta($post_id, '_lh_tmdb_data', $data);
			self::save_json_meta($post_id, '_lh_translations', $translations);
			
			// Import genres from TMDB into WordPress taxonomy
			if (!empty($genres)) {
				$genre_ids = [];
				foreach ($genres as $genre_name) {
					$term = term_exists($genre_name, self::TAX_GENRE);
					if (!$term) {
						$term = wp_insert_term($genre_name, self::TAX_GENRE);
					}
					if (!is_wp_error($term)) {
						$genre_ids[] = is_array($term) ? (int)$term['term_id'] : (int)$term;
					}
				}
				if (!empty($genre_ids)) {
					wp_set_object_terms($post_id, $genre_ids, self::TAX_GENRE);
				}
			}
			
			// Fetch and set poster as featured image (always update to get country-specific poster)
			if (!empty($data['poster_path'])) {
				$poster_id = self::fetch_tmdb_poster($tmdb_id, $data['poster_path'], $post_id, $bearer_token, $api_key);
				if ($poster_id) {
					set_post_thumbnail($post_id, $poster_id);
				}
			}
			
			$fetched++;
		}

		$redirect_to = add_query_arg([
			'lh_tmdb_fetched' => $fetched,
			'lh_tmdb_skipped' => $skipped,
			'lh_tmdb_errors' => $errors,
		], $redirect_to);

		return $redirect_to;
	}

	/**
	 * Show admin notice after bulk TMDB fetch
	 */
	public static function bulk_action_admin_notice() {
		if (!empty($_REQUEST['lh_tmdb_error'])) {
			echo '<div class="notice notice-error is-dismissible"><p>';
			echo 'TMDB API key not configured. Please set it in LH Streaming Settings.';
			echo '</p></div>';
		}

		if (!empty($_REQUEST['lh_tmdb_fetched']) || !empty($_REQUEST['lh_tmdb_skipped']) || !empty($_REQUEST['lh_tmdb_errors'])) {
			$fetched = intval($_REQUEST['lh_tmdb_fetched'] ?? 0);
			$skipped = intval($_REQUEST['lh_tmdb_skipped'] ?? 0);
			$errors = intval($_REQUEST['lh_tmdb_errors'] ?? 0);
			
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo sprintf(
				'TMDB Data Fetch: <strong>%d fetched</strong>, %d skipped (no TMDB ID), %d errors.',
				$fetched,
				$skipped,
				$errors
			);
			echo '</p></div>';
		}
	}

	public static function ajax_stripe_checkout() {
		$sk = get_option('lh_streaming_stripe_sk', '');
		if (empty($sk)) {
			wp_send_json_error('Stripe not configured');
		}

		$price_id = isset($_POST['price_id']) ? sanitize_text_field($_POST['price_id']) : '';
		if (empty($price_id)) {
			wp_send_json_error('Missing price ID');
		}

		$user_id = get_current_user_id();
		$customer_email = $user_id ? get_userdata($user_id)->user_email : null;
		
		// Get visitor country and currency
		$country = self::get_visitor_country();
		$currency = self::get_currency_for_country($country);

		$body = [
			'mode' => 'subscription',
			'line_items[0][price]' => $price_id,
			'line_items[0][quantity]' => 1,
			'success_url' => home_url('/subscribe/success/?session_id={CHECKOUT_SESSION_ID}'),
			'cancel_url' => home_url('/subscribe/'),
			'currency' => $currency,
		];

		if ($customer_email) {
			$body['customer_email'] = $customer_email;
		}
		if ($user_id) {
			$body['metadata[user_id]'] = $user_id;
		}
		
		// Store country for billing address pre-fill
		$body['billing_address_collection'] = 'auto';

		$response = wp_remote_post('https://api.stripe.com/v1/checkout/sessions', [
			'headers' => [
				'Authorization' => 'Bearer ' . $sk,
			],
			'body' => $body,
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			wp_send_json_error($response->get_error_message());
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			wp_send_json_error($data['error']['message']);
		}

		wp_send_json_success(['session_id' => $data['id'], 'currency' => $currency, 'country' => $country]);
	}

	public static function register_stripe_webhook() {
		register_rest_route('lh-streaming/v1', '/stripe-webhook', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'handle_stripe_webhook'],
			'permission_callback' => '__return_true',
		]);
	}

	public static function handle_stripe_webhook($request) {
		$sk = get_option('lh_streaming_stripe_sk', '');
		$webhook_secret = get_option('lh_streaming_stripe_webhook_secret', '');
		$payload = $request->get_body();
		$sig_header = $request->get_header('stripe-signature');

		if ($webhook_secret && $sig_header) {
			$elements = [];
			foreach (explode(',', $sig_header) as $part) {
				list($key, $value) = explode('=', $part, 2);
				$elements[trim($key)] = trim($value);
			}
			$timestamp = isset($elements['t']) ? $elements['t'] : '';
			$signature = isset($elements['v1']) ? $elements['v1'] : '';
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
		$object = isset($event['data']['object']) ? $event['data']['object'] : [];

		if ($type === 'checkout.session.completed') {
			$user_id = isset($object['metadata']['user_id']) ? intval($object['metadata']['user_id']) : 0;
			$subscription_id = isset($object['subscription']) ? $object['subscription'] : '';
			$customer_id = isset($object['customer']) ? $object['customer'] : '';

			if ($user_id && $subscription_id) {
				update_user_meta($user_id, '_lh_stripe_subscription_id', $subscription_id);
				update_user_meta($user_id, '_lh_stripe_customer_id', $customer_id);
				update_user_meta($user_id, '_lh_subscription_status', 'active');
			}
		}

		if ($type === 'customer.subscription.updated' || $type === 'customer.subscription.deleted') {
			$subscription_id = isset($object['id']) ? $object['id'] : '';
			$status = isset($object['status']) ? $object['status'] : '';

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

		return new WP_REST_Response(['received' => true], 200);
	}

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

	public static function stripe_paywall_check($can_view, $post_id) {
		$paywall = get_post_meta($post_id, self::META_PAYWALL, true);
		if ($paywall === 'subscribers_only') {
			return self::user_has_active_subscription();
		}
		return $can_view;
	}

	public static function ajax_stripe_cancel_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error(__('Please log in', 'lh-streaming'));
		}

		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error(__('No active subscription found', 'lh-streaming'));
		}

		$sk = get_option('lh_streaming_stripe_sk', '');
		if (empty($sk)) {
			wp_send_json_error(__('Stripe not configured', 'lh-streaming'));
		}

		$response = wp_remote_post('https://api.stripe.com/v1/subscriptions/' . $subscription_id, [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'body' => ['cancel_at_period_end' => 'true'],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			wp_send_json_error($response->get_error_message());
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			wp_send_json_error($data['error']['message']);
		}

		update_user_meta($user_id, '_lh_subscription_cancel_at_period_end', true);
		wp_send_json_success(['message' => __('Subscription will be cancelled at the end of the billing period', 'lh-streaming')]);
	}

	public static function ajax_stripe_pause_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error(__('Please log in', 'lh-streaming'));
		}

		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error(__('No active subscription found', 'lh-streaming'));
		}

		$sk = get_option('lh_streaming_stripe_sk', '');
		if (empty($sk)) {
			wp_send_json_error(__('Stripe not configured', 'lh-streaming'));
		}

		$response = wp_remote_post('https://api.stripe.com/v1/subscriptions/' . $subscription_id, [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'body' => ['pause_collection' => ['behavior' => 'void']],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			wp_send_json_error($response->get_error_message());
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			wp_send_json_error($data['error']['message']);
		}

		update_user_meta($user_id, '_lh_subscription_status', 'paused');
		wp_send_json_success(['message' => __('Subscription paused successfully', 'lh-streaming')]);
	}

	public static function ajax_stripe_resume_subscription() {
		if (!is_user_logged_in()) {
			wp_send_json_error(__('Please log in', 'lh-streaming'));
		}

		$user_id = get_current_user_id();
		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		
		if (empty($subscription_id)) {
			wp_send_json_error(__('No active subscription found', 'lh-streaming'));
		}

		$sk = get_option('lh_streaming_stripe_sk', '');
		if (empty($sk)) {
			wp_send_json_error(__('Stripe not configured', 'lh-streaming'));
		}

		$response = wp_remote_post('https://api.stripe.com/v1/subscriptions/' . $subscription_id, [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'body' => ['pause_collection' => ''],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			wp_send_json_error($response->get_error_message());
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			wp_send_json_error($data['error']['message']);
		}

		update_user_meta($user_id, '_lh_subscription_status', 'active');
		wp_send_json_success(['message' => __('Subscription resumed successfully', 'lh-streaming')]);
	}

	public static function get_subscription_details($user_id = null) {
		if ($user_id === null) {
			$user_id = get_current_user_id();
		}
		if (!$user_id) {
			return null;
		}

		$subscription_id = get_user_meta($user_id, '_lh_stripe_subscription_id', true);
		if (empty($subscription_id)) {
			return null;
		}

		$sk = get_option('lh_streaming_stripe_sk', '');
		if (empty($sk)) {
			return null;
		}

		$response = wp_remote_get('https://api.stripe.com/v1/subscriptions/' . $subscription_id, [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			return null;
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			return null;
		}

		return $data;
	}

	public static function get_subscription_plans() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_subscription_plans';
		return $wpdb->get_results("SELECT * FROM {$table} WHERE is_active = 1 ORDER BY sort_order ASC");
	}

	/**
	 * Get currency based on visitor's country (not language)
	 * Uses geo-IP detection to determine the visitor's country
	 */
	public static function get_currency_for_language($lang = null) {
		// Get visitor's country and return the appropriate currency
		$country = self::get_visitor_country();
		return self::get_currency_for_country($country);
	}

	public static function shortcode_subscribe($atts) {
		global $wpdb;
		
		$plans = self::get_subscription_plans();
		$user_currency = self::get_currency_for_language();
		$logo_url = self::get_site_logo_url();
		$site_name = get_bloginfo('name');
		
		if (empty($plans)) {
			$plans = [
				(object)['plan_key' => 'monthly', 'plan_name' => 'Monthly', 'interval_type' => 'monthly', 'base_price' => 4.99, 'is_featured' => 0, 'features' => 'Unlimited streaming|All devices|Cancel anytime'],
				(object)['plan_key' => 'yearly', 'plan_name' => 'Yearly', 'interval_type' => 'yearly', 'base_price' => 49.99, 'is_featured' => 1, 'features' => 'Unlimited streaming|All devices|Cancel anytime|2 months free'],
			];
		}
		
		$monthly_plan = null;
		$yearly_plan = null;
		foreach ($plans as $plan) {
			if ($plan->interval_type === 'monthly') $monthly_plan = $plan;
			if ($plan->interval_type === 'yearly') $yearly_plan = $plan;
		}
		
		$monthly_converted = $monthly_plan ? self::convert_price($monthly_plan->base_price, $user_currency) : null;
		$yearly_converted = $yearly_plan ? self::convert_price($yearly_plan->base_price, $user_currency) : null;
		
		ob_start();
		?>
		<style>
		.lh-subscribe-page {
			min-height: 100vh;
			background: linear-gradient(135deg, #0a0a0a 0%, #1a1a2e 50%, #16213e 100%);
			padding: 2rem 1rem;
			display: flex;
			flex-direction: column;
			align-items: center;
			justify-content: center;
		}
		.lh-subscribe-page__header {
			text-align: center;
			margin-bottom: 3rem;
		}
		.lh-subscribe-page__logo {
			max-width: 180px;
			height: auto;
			margin-bottom: 1.5rem;
		}
		.lh-subscribe-page__site-name {
			font-size: 2.5rem;
			font-weight: 700;
			color: #fff;
			margin: 0 0 1rem;
		}
		.lh-subscribe-page__title {
			font-size: 2rem;
			font-weight: 600;
			color: #fff;
			margin: 0 0 0.5rem;
		}
		.lh-subscribe-page__subtitle {
			font-size: 1.1rem;
			color: rgba(255,255,255,0.7);
			margin: 0;
		}
		.lh-subscribe-page__plans {
			display: flex;
			gap: 1.5rem;
			flex-wrap: wrap;
			justify-content: center;
			max-width: 900px;
			margin: 0 auto 2rem;
		}
		.lh-subscribe-page__plan {
			background: rgba(255,255,255,0.05);
			backdrop-filter: blur(20px);
			border: 1px solid rgba(255,255,255,0.1);
			border-radius: 20px;
			padding: 2rem;
			width: 100%;
			max-width: 380px;
			position: relative;
			transition: all 0.3s ease;
			overflow: hidden;
		}
		.lh-subscribe-page__plan:hover {
			transform: translateY(-5px);
			border-color: rgba(255,255,255,0.2);
			box-shadow: 0 20px 40px rgba(0,0,0,0.3);
		}
		.lh-subscribe-page__plan--featured {
			background: linear-gradient(135deg, rgba(229,9,20,0.15) 0%, rgba(229,9,20,0.05) 100%);
			border-color: rgba(229,9,20,0.4);
		}
		.lh-subscribe-page__plan--featured:hover {
			border-color: rgba(229,9,20,0.6);
		}
		.lh-subscribe-page__plan-badge {
			position: absolute;
			top: 0;
			right: 0;
			background: linear-gradient(135deg, #e50914 0%, #b20710 100%);
			color: #fff;
			font-size: 0.75rem;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.5px;
			padding: 0.5rem 1.5rem;
			border-radius: 0 20px 0 20px;
		}
		.lh-subscribe-page__plan-icon {
			width: 60px;
			height: 60px;
			background: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0.05) 100%);
			border-radius: 16px;
			display: flex;
			align-items: center;
			justify-content: center;
			margin-bottom: 1.5rem;
			font-size: 1.8rem;
		}
		.lh-subscribe-page__plan--featured .lh-subscribe-page__plan-icon {
			background: linear-gradient(135deg, rgba(229,9,20,0.2) 0%, rgba(229,9,20,0.1) 100%);
		}
		.lh-subscribe-page__plan-name {
			font-size: 1.5rem;
			font-weight: 600;
			color: #fff;
			margin: 0 0 0.5rem;
		}
		.lh-subscribe-page__plan-desc {
			font-size: 0.9rem;
			color: rgba(255,255,255,0.6);
			margin: 0 0 1.5rem;
		}
		.lh-subscribe-page__plan-price {
			display: flex;
			align-items: baseline;
			gap: 0.5rem;
			margin-bottom: 0.5rem;
		}
		.lh-subscribe-page__plan-amount {
			font-size: 3rem;
			font-weight: 700;
			color: #fff;
			line-height: 1;
		}
		.lh-subscribe-page__plan-period {
			font-size: 1rem;
			color: rgba(255,255,255,0.6);
		}
		.lh-subscribe-page__plan-savings {
			display: inline-block;
			background: rgba(34,197,94,0.15);
			color: #22c55e;
			font-size: 0.85rem;
			font-weight: 500;
			padding: 0.4rem 0.8rem;
			border-radius: 20px;
			margin-bottom: 1.5rem;
		}
		.lh-subscribe-page__plan-features {
			list-style: none;
			padding: 0;
			margin: 0 0 2rem;
		}
		.lh-subscribe-page__plan-features li {
			display: flex;
			align-items: center;
			gap: 0.75rem;
			padding: 0.6rem 0;
			color: rgba(255,255,255,0.85);
			font-size: 0.95rem;
			border-bottom: 1px solid rgba(255,255,255,0.05);
		}
		.lh-subscribe-page__plan-features li:last-child {
			border-bottom: none;
		}
		.lh-subscribe-page__plan-features li svg {
			width: 20px;
			height: 20px;
			color: #22c55e;
			flex-shrink: 0;
		}
		.lh-subscribe-page__btn {
			width: 100%;
			padding: 1rem 2rem;
			font-size: 1rem;
			font-weight: 600;
			border: none;
			border-radius: 12px;
			cursor: pointer;
			transition: all 0.3s ease;
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.5rem;
		}
		.lh-subscribe-page__btn--primary {
			background: linear-gradient(135deg, #e50914 0%, #b20710 100%);
			color: #fff;
		}
		.lh-subscribe-page__btn--primary:hover {
			background: linear-gradient(135deg, #ff1a1a 0%, #e50914 100%);
			transform: scale(1.02);
			box-shadow: 0 10px 30px rgba(229,9,20,0.3);
		}
		.lh-subscribe-page__btn--secondary {
			background: rgba(255,255,255,0.1);
			color: #fff;
			border: 1px solid rgba(255,255,255,0.2);
		}
		.lh-subscribe-page__btn--secondary:hover {
			background: rgba(255,255,255,0.15);
			border-color: rgba(255,255,255,0.3);
		}
		.lh-subscribe-page__btn:disabled {
			opacity: 0.6;
			cursor: not-allowed;
		}
		.lh-subscribe-page__btn .spinner {
			width: 20px;
			height: 20px;
			border: 2px solid rgba(255,255,255,0.3);
			border-top-color: #fff;
			border-radius: 50%;
			animation: spin 0.8s linear infinite;
		}
		@keyframes spin {
			to { transform: rotate(360deg); }
		}
		.lh-subscribe-page__features {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
			gap: 1.5rem;
			max-width: 900px;
			margin: 2rem auto 0;
			padding: 2rem;
			background: rgba(255,255,255,0.03);
			border-radius: 20px;
			border: 1px solid rgba(255,255,255,0.05);
		}
		.lh-subscribe-page__feature {
			display: flex;
			align-items: center;
			gap: 1rem;
		}
		.lh-subscribe-page__feature-icon {
			width: 48px;
			height: 48px;
			background: rgba(255,255,255,0.05);
			border-radius: 12px;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 1.5rem;
			flex-shrink: 0;
		}
		.lh-subscribe-page__feature-text h4 {
			font-size: 1rem;
			font-weight: 600;
			color: #fff;
			margin: 0 0 0.25rem;
		}
		.lh-subscribe-page__feature-text p {
			font-size: 0.85rem;
			color: rgba(255,255,255,0.6);
			margin: 0;
		}
		.lh-subscribe-page__footer {
			text-align: center;
			margin-top: 2rem;
			color: rgba(255,255,255,0.5);
			font-size: 0.85rem;
		}
		.lh-subscribe-page__footer a {
			color: rgba(255,255,255,0.7);
			text-decoration: none;
		}
		.lh-subscribe-page__footer a:hover {
			color: #fff;
		}
		.lh-subscribe-page__guarantee {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.5rem;
			margin-top: 1rem;
			color: rgba(255,255,255,0.6);
			font-size: 0.9rem;
		}
		.lh-subscribe-page__guarantee svg {
			width: 18px;
			height: 18px;
			color: #22c55e;
		}
		@media (max-width: 768px) {
			.lh-subscribe-page__plans {
				flex-direction: column;
				align-items: center;
			}
			.lh-subscribe-page__plan {
				max-width: 100%;
			}
			.lh-subscribe-page__plan-amount {
				font-size: 2.5rem;
			}
			.lh-subscribe-page__title {
				font-size: 1.5rem;
			}
		}
		</style>
		
		<div class="lh-subscribe-page">
			<div class="lh-subscribe-page__header">
				<?php if ($logo_url): ?>
				<img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" class="lh-subscribe-page__logo">
				<?php else: ?>
				<h1 class="lh-subscribe-page__site-name"><?php echo esc_html($site_name); ?></h1>
				<?php endif; ?>
				<h2 class="lh-subscribe-page__title"><?php echo esc_html(self::t('choose_plan')); ?></h2>
				<p class="lh-subscribe-page__subtitle"><?php echo esc_html(self::t('start_streaming')); ?></p>
			</div>
			
			<div class="lh-subscribe-page__plans">
				<?php foreach ($plans as $plan): 
					$converted = self::convert_price($plan->base_price, $user_currency);
					$is_featured = (bool)$plan->is_featured;
					$period_key = $plan->interval_type === 'monthly' ? 'per_month' : 'per_year';
					$name_key = $plan->interval_type;
					$is_monthly = $plan->interval_type === 'monthly';
					
					// Translate features
					$feature_map = [
						'Unlimited streaming' => self::t('unlimited_streaming'),
						'All devices' => self::t('all_devices'),
						'Cancel anytime' => self::t('cancel_anytime'),
						'2 months free' => self::t('two_months_free'),
					];
					$features_raw = explode('|', $plan->features);
					$features = array_map(function($f) use ($feature_map) {
						return $feature_map[trim($f)] ?? $f;
					}, $features_raw);
				?>
				<div class="lh-subscribe-page__plan<?php echo $is_featured ? ' lh-subscribe-page__plan--featured' : ''; ?>">
					<?php if ($is_featured): ?>
					<div class="lh-subscribe-page__plan-badge"><?php echo esc_html(self::t('best_value')); ?></div>
					<?php endif; ?>
					
					<div class="lh-subscribe-page__plan-icon">
						<?php echo $is_monthly ? '📅' : '⭐'; ?>
					</div>
					
					<h3 class="lh-subscribe-page__plan-name"><?php echo esc_html(self::t($name_key)); ?></h3>
					<p class="lh-subscribe-page__plan-desc">
						<?php echo $is_monthly ? esc_html(self::t('flexible_monthly')) : esc_html(self::t('best_yearly')); ?>
					</p>
					
					<div class="lh-subscribe-page__plan-price">
						<span class="lh-subscribe-page__plan-amount"><?php echo esc_html($converted['symbol'] . self::format_price($converted['price'], $converted['currency'])); ?></span>
						<span class="lh-subscribe-page__plan-period"><?php echo esc_html(self::t($period_key)); ?></span>
					</div>
					
					<?php if ($is_featured && $monthly_converted && $yearly_converted): 
						$monthly_yearly = $monthly_converted['price'] * 12;
						$savings = $monthly_yearly - $yearly_converted['price'];
						if ($savings > 0):
					?>
					<div class="lh-subscribe-page__plan-savings">
						🎉 <?php printf(esc_html(self::t('save_per_year')), $converted['symbol'] . self::format_price($savings, $converted['currency'])); ?>
					</div>
					<?php endif; endif; ?>
					
					<ul class="lh-subscribe-page__plan-features">
						<?php foreach ($features as $feature): ?>
						<li>
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="20 6 9 17 4 12"></polyline>
							</svg>
							<?php echo esc_html($feature); ?>
						</li>
						<?php endforeach; ?>
					</ul>
					
					<button type="button" class="lh-subscribe-page__btn <?php echo $is_featured ? 'lh-subscribe-page__btn--primary' : 'lh-subscribe-page__btn--secondary'; ?>" 
						data-plan="<?php echo esc_attr($plan->plan_key); ?>" 
						data-price="<?php echo esc_attr($converted['price']); ?>"
						data-currency="<?php echo esc_attr($converted['currency']); ?>">
						<span class="btn-text"><?php echo esc_html(self::t('subscribe_now')); ?></span>
					</button>
				</div>
				<?php endforeach; ?>
			</div>
			
			<div class="lh-subscribe-page__guarantee">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
					<polyline points="9 12 11 14 15 10"></polyline>
				</svg>
				<?php echo esc_html(self::t('secure_payment')); ?>
			</div>
			
			<div class="lh-subscribe-page__features">
				<div class="lh-subscribe-page__feature">
					<div class="lh-subscribe-page__feature-icon">📺</div>
					<div class="lh-subscribe-page__feature-text">
						<h4><?php echo esc_html(self::t('about_feature_streaming')); ?></h4>
						<p><?php echo esc_html(self::t('about_feature_streaming_desc')); ?></p>
					</div>
				</div>
				<div class="lh-subscribe-page__feature">
					<div class="lh-subscribe-page__feature-icon">📱</div>
					<div class="lh-subscribe-page__feature-text">
						<h4><?php echo esc_html(self::t('about_feature_devices')); ?></h4>
						<p><?php echo esc_html(self::t('about_feature_devices_desc')); ?></p>
					</div>
				</div>
				<div class="lh-subscribe-page__feature">
					<div class="lh-subscribe-page__feature-icon">🎬</div>
					<div class="lh-subscribe-page__feature-text">
						<h4><?php echo esc_html(self::t('about_feature_content')); ?></h4>
						<p><?php echo esc_html(self::t('about_feature_content_desc')); ?></p>
					</div>
				</div>
			</div>
			
			<div class="lh-subscribe-page__footer">
				<p><?php echo esc_html(self::t('cancel_anytime')); ?> · <a href="<?php echo esc_url(home_url('/terms/')); ?>"><?php echo esc_html(self::t('terms')); ?></a> · <a href="<?php echo esc_url(home_url('/privacy/')); ?>"><?php echo esc_html(self::t('privacy')); ?></a></p>
			</div>
		</div>
		
		<script>
		(function() {
			document.querySelectorAll('.lh-subscribe-page__btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var plan = this.dataset.plan;
					var currency = this.dataset.currency;
					var btnText = this.querySelector('.btn-text');
					var originalText = btnText.textContent;
					
					// Show loading state
					btnText.innerHTML = '<span class="spinner"></span>';
					this.disabled = true;
					
					fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
						method: 'POST',
						headers: {'Content-Type': 'application/x-www-form-urlencoded'},
						body: 'action=lh_stripe_checkout&plan=' + plan + '&currency=' + currency
					})
					.then(function(response) { return response.json(); })
					.then(function(data) {
						if (data.success && data.data.url) {
							window.location.href = data.data.url;
						} else {
							btnText.textContent = originalText;
							btn.disabled = false;
							alert(data.data.message || 'Error creating checkout session');
						}
					})
					.catch(function(err) {
						console.error(err);
						btnText.textContent = originalText;
						btn.disabled = false;
						alert('Error connecting to payment system');
					});
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Custom branded login page shortcode
	 */
	public static function shortcode_login($atts) {
		// If logged in, show redirect message instead of redirect (to avoid header issues)
		if (is_user_logged_in()) {
			return '<script>window.location.href = "' . esc_url(home_url('/account/')) . '";</script>
				<p style="text-align:center;padding:2rem;">Redirecting to your account...</p>';
		}
		
		$redirect = isset($_GET['redirect_to']) ? esc_url($_GET['redirect_to']) : home_url('/');
		$error = isset($_GET['login_error']) ? sanitize_text_field($_GET['login_error']) : '';
		$logo_url = self::get_site_logo_url();
		$site_name = get_bloginfo('name');
		
		// Social login settings - check both enabled AND has API key
		$google_enabled = get_option('lh_streaming_google_enabled', '0') === '1' && !empty(get_option('lh_streaming_google_client_id', ''));
		$facebook_enabled = get_option('lh_streaming_facebook_enabled', '0') === '1' && !empty(get_option('lh_streaming_facebook_app_id', ''));
		$apple_enabled = get_option('lh_streaming_apple_enabled', '0') === '1' && !empty(get_option('lh_streaming_apple_client_id', ''));
		$passkey_enabled = get_option('lh_streaming_passkey_enabled', '0') === '1';
		$has_social_login = $google_enabled || $facebook_enabled || $apple_enabled;
		
		ob_start();
		?>
		<style>
		.lh-login-page {
			min-height: 100vh;
			background: linear-gradient(135deg, #0a0a0a 0%, #1a1a2e 50%, #16213e 100%);
			padding: 2rem 1rem;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		.lh-login-page__container {
			width: 100%;
			max-width: 480px;
			background: rgba(255,255,255,0.03);
			backdrop-filter: blur(20px);
			border: 1px solid rgba(255,255,255,0.1);
			border-radius: 24px;
			padding: 3rem;
			box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
		}
		.lh-login-page__header {
			text-align: center;
			margin-bottom: 2.5rem;
		}
		.lh-login-page__logo {
			max-width: 200px;
			max-height: 70px;
			margin-bottom: 1.5rem;
		}
		.lh-login-page__site-name {
			font-size: 2rem;
			font-weight: 700;
			color: #fff;
			margin: 0 0 1rem;
		}
		.lh-login-page__title {
			font-size: 1.75rem;
			font-weight: 600;
			color: #fff;
			margin: 0 0 0.5rem;
		}
		.lh-login-page__subtitle {
			color: rgba(255,255,255,0.6);
			margin: 0;
			font-size: 1rem;
		}
		.lh-login-page__error {
			display: flex;
			align-items: center;
			gap: 0.75rem;
			padding: 1rem 1.25rem;
			background: rgba(239,68,68,0.1);
			border: 1px solid rgba(239,68,68,0.3);
			border-radius: 12px;
			color: #ef4444;
			margin-bottom: 1.5rem;
			font-size: 0.9rem;
		}
		.lh-login-page__social {
			display: flex;
			flex-direction: column;
			gap: 0.75rem;
			margin-bottom: 1.5rem;
		}
		.lh-login-page__social-btn {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.75rem;
			width: 100%;
			padding: 1rem;
			border: 1px solid rgba(255,255,255,0.15);
			border-radius: 12px;
			background: rgba(255,255,255,0.05);
			color: #fff;
			font-size: 1rem;
			font-weight: 500;
			cursor: pointer;
			transition: all 0.2s ease;
		}
		.lh-login-page__social-btn:hover {
			background: rgba(255,255,255,0.1);
			border-color: rgba(255,255,255,0.25);
			transform: translateY(-2px);
		}
		.lh-login-page__social-btn--google:hover { border-color: #4285F4; }
		.lh-login-page__social-btn--facebook:hover { border-color: #1877F2; }
		.lh-login-page__social-btn--apple:hover { border-color: #fff; }
		.lh-login-page__divider {
			display: flex;
			align-items: center;
			margin: 1.5rem 0;
			color: rgba(255,255,255,0.4);
			font-size: 0.9rem;
		}
		.lh-login-page__divider::before,
		.lh-login-page__divider::after {
			content: '';
			flex: 1;
			height: 1px;
			background: rgba(255,255,255,0.1);
		}
		.lh-login-page__divider span {
			padding: 0 1rem;
		}
		.lh-login-page__form {
			display: flex;
			flex-direction: column;
			gap: 1.25rem;
		}
		.lh-login-page__field label {
			display: flex;
			justify-content: space-between;
			align-items: center;
			font-size: 0.9rem;
			font-weight: 500;
			color: rgba(255,255,255,0.9);
			margin-bottom: 0.5rem;
		}
		.lh-login-page__forgot {
			font-size: 0.85rem;
			color: #e50914;
			text-decoration: none;
		}
		.lh-login-page__forgot:hover {
			text-decoration: underline;
		}
		.lh-login-page__field input[type="email"],
		.lh-login-page__field input[type="password"],
		.lh-login-page__field input[type="text"] {
			width: 100%;
			padding: 1rem 1.25rem;
			background: rgba(255,255,255,0.05);
			border: 1px solid rgba(255,255,255,0.15);
			border-radius: 12px;
			color: #fff;
			font-size: 1rem;
			transition: all 0.2s ease;
			box-sizing: border-box;
		}
		.lh-login-page__field input:focus {
			outline: none;
			border-color: #e50914;
			background: rgba(255,255,255,0.08);
			box-shadow: 0 0 0 3px rgba(229,9,20,0.15);
		}
		.lh-login-page__field input::placeholder {
			color: rgba(255,255,255,0.3);
		}
		.lh-login-page__password-wrapper {
			position: relative;
		}
		.lh-login-page__password-wrapper input {
			padding-right: 3.5rem;
		}
		.lh-login-page__password-toggle {
			position: absolute;
			right: 1rem;
			top: 50%;
			transform: translateY(-50%);
			background: none;
			border: none;
			color: rgba(255,255,255,0.5);
			cursor: pointer;
			padding: 0.25rem;
		}
		.lh-login-page__password-toggle:hover {
			color: rgba(255,255,255,0.8);
		}
		.lh-login-page__checkbox {
			display: flex;
			align-items: center;
			gap: 0.75rem;
			cursor: pointer;
			font-size: 0.9rem;
			color: rgba(255,255,255,0.8);
		}
		.lh-login-page__checkbox input {
			width: 1.25rem;
			height: 1.25rem;
			accent-color: #e50914;
		}
		.lh-login-page__submit {
			width: 100%;
			padding: 1rem 2rem;
			font-size: 1.1rem;
			font-weight: 600;
			border: none;
			border-radius: 12px;
			cursor: pointer;
			transition: all 0.3s ease;
			background: linear-gradient(135deg, #e50914 0%, #b20710 100%);
			color: #fff;
			margin-top: 0.5rem;
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.5rem;
		}
		.lh-login-page__submit:hover:not(:disabled) {
			background: linear-gradient(135deg, #ff1a1a 0%, #e50914 100%);
			transform: translateY(-2px);
			box-shadow: 0 10px 30px rgba(229,9,20,0.3);
		}
		.lh-login-page__submit:disabled {
			opacity: 0.7;
			cursor: not-allowed;
		}
		.lh-login-page__submit .spinner {
			width: 20px;
			height: 20px;
			border: 2px solid rgba(255,255,255,0.3);
			border-top-color: #fff;
			border-radius: 50%;
			animation: lh-login-spin 0.8s linear infinite;
		}
		@keyframes lh-login-spin {
			to { transform: rotate(360deg); }
		}
		.lh-login-page__passkey {
			margin-top: 1rem;
		}
		.lh-login-page__passkey-btn {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.5rem;
			width: 100%;
			padding: 1rem;
			background: transparent;
			border: 1px dashed rgba(255,255,255,0.2);
			border-radius: 12px;
			color: rgba(255,255,255,0.7);
			font-size: 0.95rem;
			cursor: pointer;
			transition: all 0.2s;
		}
		.lh-login-page__passkey-btn:hover {
			border-color: rgba(255,255,255,0.4);
			color: #fff;
		}
		.lh-login-page__footer {
			text-align: center;
			margin-top: 2rem;
			padding-top: 1.5rem;
			border-top: 1px solid rgba(255,255,255,0.1);
		}
		.lh-login-page__footer p {
			color: rgba(255,255,255,0.6);
			margin: 0;
			font-size: 0.95rem;
		}
		.lh-login-page__footer a {
			color: #e50914;
			text-decoration: none;
			font-weight: 500;
		}
		.lh-login-page__footer a:hover {
			text-decoration: underline;
		}
		@media (max-width: 520px) {
			.lh-login-page__container {
				padding: 2rem 1.5rem;
				margin: 1rem;
			}
			.lh-login-page__title {
				font-size: 1.5rem;
			}
		}
		</style>
		
		<div class="lh-login-page">
			<div class="lh-login-page__container">
				<div class="lh-login-page__header">
					<?php if ($logo_url): ?>
					<img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" class="lh-login-page__logo">
					<?php else: ?>
					<h1 class="lh-login-page__site-name"><?php echo esc_html($site_name); ?></h1>
					<?php endif; ?>
					<h2 class="lh-login-page__title"><?php echo esc_html(self::t('sign_in')); ?></h2>
					<p class="lh-login-page__subtitle"><?php echo esc_html(self::t('welcome_back')); ?></p>
				</div>
				
				<?php if ($error): ?>
				<div class="lh-login-page__error">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
						<circle cx="12" cy="12" r="10"/>
						<path d="M12 8v4M12 16h.01"/>
					</svg>
					<?php echo esc_html($error); ?>
				</div>
				<?php endif; ?>
				
				<?php if ($has_social_login): ?>
				<div class="lh-login-page__social">
					<?php if ($google_enabled): ?>
					<button type="button" class="lh-login-page__social-btn lh-login-page__social-btn--google" data-provider="google">
						<svg width="20" height="20" viewBox="0 0 24 24"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
						<?php echo esc_html(self::t('continue_with_google')); ?>
					</button>
					<?php endif; ?>
					
					<?php if ($facebook_enabled): ?>
					<button type="button" class="lh-login-page__social-btn lh-login-page__social-btn--facebook" data-provider="facebook">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="#1877F2"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
						<?php echo esc_html(self::t('continue_with_facebook')); ?>
					</button>
					<?php endif; ?>
					
					<?php if ($apple_enabled): ?>
					<button type="button" class="lh-login-page__social-btn lh-login-page__social-btn--apple" data-provider="apple" style="display:none" data-apple-only="true">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M17.05 20.28c-.98.95-2.05.8-3.08.35-1.09-.46-2.09-.48-3.24 0-1.44.62-2.2.44-3.06-.35C2.79 15.25 3.51 7.59 9.05 7.31c1.35.07 2.29.74 3.08.8 1.18-.24 2.31-.93 3.57-.84 1.51.12 2.65.72 3.4 1.8-3.12 1.87-2.38 5.98.48 7.13-.57 1.5-1.31 2.99-2.54 4.09l.01-.01zM12.03 7.25c-.15-2.23 1.66-4.07 3.74-4.25.29 2.58-2.34 4.5-3.74 4.25z"/></svg>
						<?php echo esc_html(self::t('continue_with_apple')); ?>
					</button>
					<?php endif; ?>
				</div>
				
				<div class="lh-login-page__divider">
					<span><?php echo esc_html(self::t('or')); ?></span>
				</div>
				<?php endif; ?>
				
				<form class="lh-login-page__form" id="lh-login-form">
					<input type="hidden" name="action" value="lh_ajax_login">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>">
					<?php wp_nonce_field('lh_login_nonce', 'lh_login_nonce'); ?>
					
					<div class="lh-login-page__field">
						<label for="lh-login-email"><?php echo esc_html(self::t('email')); ?></label>
						<input type="email" id="lh-login-email" name="email" required autocomplete="email" placeholder="name@beispiel.de">
					</div>
					
					<div class="lh-login-page__field">
						<label for="lh-login-password">
							<?php echo esc_html(self::t('password')); ?>
							<a href="<?php echo esc_url(wp_lostpassword_url()); ?>" class="lh-login-page__forgot"><?php echo esc_html(self::t('forgot_password')); ?></a>
						</label>
						<div class="lh-login-page__password-wrapper">
							<input type="password" id="lh-login-password" name="password" required autocomplete="current-password" placeholder="••••••••">
							<button type="button" class="lh-login-page__password-toggle" aria-label="Show password">
								<svg class="eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
								<svg class="eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
							</button>
						</div>
					</div>
					
					<div class="lh-login-page__field">
						<label class="lh-login-page__checkbox">
							<input type="checkbox" name="remember" value="1">
							<?php echo esc_html(self::t('remember_me')); ?>
						</label>
					</div>
					
					<button type="submit" class="lh-login-page__submit">
						<span class="btn-text"><?php echo esc_html(self::t('sign_in')); ?></span>
					</button>
				</form>
				
				<?php if ($passkey_enabled): ?>
				<div class="lh-login-page__passkey" id="lh-passkey-section" style="display:none">
					<button type="button" class="lh-login-page__passkey-btn" id="lh-passkey-login">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
						<?php echo esc_html(self::t('sign_in_with_passkey')); ?>
					</button>
				</div>
				<?php endif; ?>
				
				<div class="lh-login-page__footer">
					<p><?php echo esc_html(self::t('no_account')); ?> <a href="<?php echo esc_url(home_url('/register/')); ?>"><?php echo esc_html(self::t('create_account')); ?></a></p>
				</div>
			</div>
		</div>
		
		<script>
		(function() {
			// Password toggle
			document.querySelectorAll('.lh-login-page__password-toggle').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var input = this.parentElement.querySelector('input');
					var eyeOpen = this.querySelector('.eye-open');
					var eyeClosed = this.querySelector('.eye-closed');
					if (input.type === 'password') {
						input.type = 'text';
						eyeOpen.style.display = 'none';
						eyeClosed.style.display = 'block';
					} else {
						input.type = 'password';
						eyeOpen.style.display = 'block';
						eyeClosed.style.display = 'none';
					}
				});
			});
			
			// Login form
			var form = document.getElementById('lh-login-form');
			if (form) {
				form.addEventListener('submit', function(e) {
					e.preventDefault();
					var btn = form.querySelector('.lh-login-page__submit');
					var btnText = btn.querySelector('.btn-text');
					var originalText = btnText.textContent;
					
					btn.disabled = true;
					btnText.innerHTML = '<span class="spinner"></span>';
					
					var formData = new FormData(form);
					
					fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
						method: 'POST',
						body: formData
					})
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (data.success) {
							window.location.href = data.data.redirect || '<?php echo esc_url($redirect); ?>';
						} else {
							btn.disabled = false;
							btnText.textContent = originalText;
							alert(data.data || 'Login failed');
						}
					})
					.catch(function() {
						btn.disabled = false;
						btnText.textContent = originalText;
						alert('Connection error');
					});
				});
			}
			
			// Apple device detection - show Apple login only on Apple devices
			var isAppleDevice = /Mac|iPhone|iPad|iPod/.test(navigator.userAgent) || 
				(navigator.platform && /Mac|iPhone|iPad|iPod/.test(navigator.platform));
			document.querySelectorAll('[data-apple-only="true"]').forEach(function(el) {
				if (isAppleDevice) {
					el.style.display = 'flex';
				}
			});
			
			// Social login
			document.querySelectorAll('.lh-login-page__social-btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var provider = this.dataset.provider;
					window.location.href = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>?action=lh_social_auth&provider=' + provider + '&redirect_to=' + encodeURIComponent('<?php echo esc_url($redirect); ?>');
				});
			});
			
			// Passkey support check - show only if browser supports WebAuthn
			var passkeySection = document.getElementById('lh-passkey-section');
			if (passkeySection && window.PublicKeyCredential) {
				passkeySection.style.display = 'block';
			}
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Custom branded register page shortcode
	 */
	public static function shortcode_register($atts) {
		// If logged in, show redirect message instead of redirect (to avoid header issues)
		if (is_user_logged_in()) {
			return '<script>window.location.href = "' . esc_url(home_url('/subscribe/')) . '";</script>
				<p style="text-align:center;padding:2rem;">Redirecting to subscription...</p>';
		}
		
		$redirect = isset($_GET['redirect_to']) ? esc_url($_GET['redirect_to']) : home_url('/subscribe/');
		$error = isset($_GET['register_error']) ? sanitize_text_field($_GET['register_error']) : '';
		$logo_url = self::get_site_logo_url();
		$site_name = get_bloginfo('name');
		
		// Social login settings - check both enabled AND has API key
		$google_enabled = get_option('lh_streaming_google_enabled', '0') === '1' && !empty(get_option('lh_streaming_google_client_id', ''));
		$facebook_enabled = get_option('lh_streaming_facebook_enabled', '0') === '1' && !empty(get_option('lh_streaming_facebook_app_id', ''));
		$apple_enabled = get_option('lh_streaming_apple_enabled', '0') === '1' && !empty(get_option('lh_streaming_apple_client_id', ''));
		$has_social_login = $google_enabled || $facebook_enabled || $apple_enabled;
		
		ob_start();
		?>
		<style>
		.lh-register-page {
			min-height: 100vh;
			background: linear-gradient(135deg, #0a0a0a 0%, #1a1a2e 50%, #16213e 100%);
			padding: 2rem 1rem;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		.lh-register-page__container {
			width: 100%;
			max-width: 480px;
			background: rgba(255,255,255,0.03);
			backdrop-filter: blur(20px);
			border: 1px solid rgba(255,255,255,0.1);
			border-radius: 24px;
			padding: 3rem;
			box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
		}
		.lh-register-page__header {
			text-align: center;
			margin-bottom: 2.5rem;
		}
		.lh-register-page__logo {
			max-width: 200px;
			max-height: 70px;
			margin-bottom: 1.5rem;
		}
		.lh-register-page__site-name {
			font-size: 2rem;
			font-weight: 700;
			color: #fff;
			margin: 0 0 1rem;
		}
		.lh-register-page__title {
			font-size: 1.75rem;
			font-weight: 600;
			color: #fff;
			margin: 0 0 0.5rem;
		}
		.lh-register-page__subtitle {
			color: rgba(255,255,255,0.6);
			margin: 0;
			font-size: 1rem;
		}
		.lh-register-page__error {
			display: flex;
			align-items: center;
			gap: 0.75rem;
			padding: 1rem 1.25rem;
			background: rgba(239,68,68,0.1);
			border: 1px solid rgba(239,68,68,0.3);
			border-radius: 12px;
			color: #ef4444;
			margin-bottom: 1.5rem;
			font-size: 0.9rem;
		}
		.lh-register-page__social {
			display: flex;
			flex-direction: column;
			gap: 0.75rem;
			margin-bottom: 1.5rem;
		}
		.lh-register-page__social-btn {
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.75rem;
			width: 100%;
			padding: 1rem;
			border: 1px solid rgba(255,255,255,0.15);
			border-radius: 12px;
			background: rgba(255,255,255,0.05);
			color: #fff;
			font-size: 1rem;
			font-weight: 500;
			cursor: pointer;
			transition: all 0.2s ease;
		}
		.lh-register-page__social-btn:hover {
			background: rgba(255,255,255,0.1);
			border-color: rgba(255,255,255,0.25);
			transform: translateY(-2px);
		}
		.lh-register-page__social-btn--google:hover { border-color: #4285F4; }
		.lh-register-page__social-btn--facebook:hover { border-color: #1877F2; }
		.lh-register-page__social-btn--apple:hover { border-color: #fff; }
		.lh-register-page__divider {
			display: flex;
			align-items: center;
			margin: 1.5rem 0;
			color: rgba(255,255,255,0.4);
			font-size: 0.9rem;
		}
		.lh-register-page__divider::before,
		.lh-register-page__divider::after {
			content: '';
			flex: 1;
			height: 1px;
			background: rgba(255,255,255,0.1);
		}
		.lh-register-page__divider span {
			padding: 0 1rem;
		}
		.lh-register-page__form {
			display: flex;
			flex-direction: column;
			gap: 1.25rem;
		}
		.lh-register-page__field label {
			display: block;
			font-size: 0.9rem;
			font-weight: 500;
			color: rgba(255,255,255,0.9);
			margin-bottom: 0.5rem;
		}
		.lh-register-page__field input[type="email"],
		.lh-register-page__field input[type="password"],
		.lh-register-page__field input[type="text"] {
			width: 100%;
			padding: 1rem 1.25rem;
			background: rgba(255,255,255,0.05);
			border: 1px solid rgba(255,255,255,0.15);
			border-radius: 12px;
			color: #fff;
			font-size: 1rem;
			transition: all 0.2s ease;
			box-sizing: border-box;
		}
		.lh-register-page__field input:focus {
			outline: none;
			border-color: #e50914;
			background: rgba(255,255,255,0.08);
			box-shadow: 0 0 0 3px rgba(229,9,20,0.15);
		}
		.lh-register-page__field input::placeholder {
			color: rgba(255,255,255,0.3);
		}
		.lh-register-page__password-wrapper {
			position: relative;
		}
		.lh-register-page__password-wrapper input {
			padding-right: 3.5rem;
		}
		.lh-register-page__password-toggle {
			position: absolute;
			right: 1rem;
			top: 50%;
			transform: translateY(-50%);
			background: none;
			border: none;
			color: rgba(255,255,255,0.5);
			cursor: pointer;
			padding: 0.25rem;
		}
		.lh-register-page__password-toggle:hover {
			color: rgba(255,255,255,0.8);
		}
		.lh-register-page__hint {
			font-size: 0.8rem;
			color: rgba(255,255,255,0.5);
			margin-top: 0.5rem;
		}
		.lh-register-page__checkbox {
			display: flex;
			align-items: flex-start;
			gap: 0.75rem;
			cursor: pointer;
			font-size: 0.9rem;
			color: rgba(255,255,255,0.8);
			line-height: 1.4;
		}
		.lh-register-page__checkbox input {
			width: 1.25rem;
			height: 1.25rem;
			margin-top: 0.1rem;
			accent-color: #e50914;
			flex-shrink: 0;
		}
		.lh-register-page__checkbox a {
			color: #e50914;
			text-decoration: none;
		}
		.lh-register-page__checkbox a:hover {
			text-decoration: underline;
		}
		.lh-register-page__submit {
			width: 100%;
			padding: 1rem 2rem;
			font-size: 1.1rem;
			font-weight: 600;
			border: none;
			border-radius: 12px;
			cursor: pointer;
			transition: all 0.3s ease;
			background: linear-gradient(135deg, #e50914 0%, #b20710 100%);
			color: #fff;
			margin-top: 0.5rem;
			display: flex;
			align-items: center;
			justify-content: center;
			gap: 0.5rem;
		}
		.lh-register-page__submit:hover:not(:disabled) {
			background: linear-gradient(135deg, #ff1a1a 0%, #e50914 100%);
			transform: translateY(-2px);
			box-shadow: 0 10px 30px rgba(229,9,20,0.3);
		}
		.lh-register-page__submit:disabled {
			opacity: 0.7;
			cursor: not-allowed;
		}
		.lh-register-page__submit .spinner {
			width: 20px;
			height: 20px;
			border: 2px solid rgba(255,255,255,0.3);
			border-top-color: #fff;
			border-radius: 50%;
			animation: lh-spin 0.8s linear infinite;
		}
		@keyframes lh-spin {
			to { transform: rotate(360deg); }
		}
		.lh-register-page__footer {
			text-align: center;
			margin-top: 2rem;
			padding-top: 1.5rem;
			border-top: 1px solid rgba(255,255,255,0.1);
		}
		.lh-register-page__footer p {
			color: rgba(255,255,255,0.6);
			margin: 0;
			font-size: 0.95rem;
		}
		.lh-register-page__footer a {
			color: #e50914;
			text-decoration: none;
			font-weight: 500;
		}
		.lh-register-page__footer a:hover {
			text-decoration: underline;
		}
		.lh-register-page__features {
			display: flex;
			justify-content: center;
			gap: 2rem;
			margin-top: 2rem;
			padding-top: 1.5rem;
			border-top: 1px solid rgba(255,255,255,0.05);
		}
		.lh-register-page__feature {
			display: flex;
			align-items: center;
			gap: 0.5rem;
			color: rgba(255,255,255,0.5);
			font-size: 0.85rem;
		}
		.lh-register-page__feature svg {
			width: 18px;
			height: 18px;
			color: #22c55e;
		}
		@media (max-width: 520px) {
			.lh-register-page__container {
				padding: 2rem 1.5rem;
				margin: 1rem;
			}
			.lh-register-page__title {
				font-size: 1.5rem;
			}
			.lh-register-page__features {
				flex-direction: column;
				gap: 0.75rem;
				align-items: center;
			}
		}
		</style>
		
		<div class="lh-register-page">
			<div class="lh-register-page__container">
				<div class="lh-register-page__header">
					<?php if ($logo_url): ?>
					<img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" class="lh-register-page__logo">
					<?php else: ?>
					<h1 class="lh-register-page__site-name"><?php echo esc_html($site_name); ?></h1>
					<?php endif; ?>
					<h2 class="lh-register-page__title"><?php echo esc_html(self::t('create_account')); ?></h2>
					<p class="lh-register-page__subtitle"><?php echo esc_html(self::t('start_streaming')); ?></p>
				</div>
				
				<?php if ($error): ?>
				<div class="lh-register-page__error">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
						<circle cx="12" cy="12" r="10"/>
						<path d="M12 8v4M12 16h.01"/>
					</svg>
					<?php echo esc_html($error); ?>
				</div>
				<?php endif; ?>
				
				<?php if ($has_social_login): ?>
				<div class="lh-register-page__social">
					<?php if ($google_enabled): ?>
					<button type="button" class="lh-register-page__social-btn lh-register-page__social-btn--google" data-provider="google">
						<svg width="20" height="20" viewBox="0 0 24 24"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
						<?php echo esc_html(self::t('continue_with_google')); ?>
					</button>
					<?php endif; ?>
					
					<?php if ($facebook_enabled): ?>
					<button type="button" class="lh-register-page__social-btn lh-register-page__social-btn--facebook" data-provider="facebook">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="#1877F2"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
						<?php echo esc_html(self::t('continue_with_facebook')); ?>
					</button>
					<?php endif; ?>
					
					<?php if ($apple_enabled): ?>
					<button type="button" class="lh-register-page__social-btn lh-register-page__social-btn--apple" data-provider="apple" style="display:none" data-apple-only="true">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M17.05 20.28c-.98.95-2.05.8-3.08.35-1.09-.46-2.09-.48-3.24 0-1.44.62-2.2.44-3.06-.35C2.79 15.25 3.51 7.59 9.05 7.31c1.35.07 2.29.74 3.08.8 1.18-.24 2.31-.93 3.57-.84 1.51.12 2.65.72 3.4 1.8-3.12 1.87-2.38 5.98.48 7.13-.57 1.5-1.31 2.99-2.54 4.09l.01-.01zM12.03 7.25c-.15-2.23 1.66-4.07 3.74-4.25.29 2.58-2.34 4.5-3.74 4.25z"/></svg>
						<?php echo esc_html(self::t('continue_with_apple')); ?>
					</button>
					<?php endif; ?>
				</div>
				
				<div class="lh-register-page__divider">
					<span><?php echo esc_html(self::t('or')); ?></span>
				</div>
				<?php endif; ?>
				
				<form class="lh-register-page__form" id="lh-register-form">
					<input type="hidden" name="action" value="lh_ajax_register">
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>">
					<?php wp_nonce_field('lh_register_nonce', 'lh_register_nonce'); ?>
					
					<div class="lh-register-page__field">
						<label for="lh-register-name"><?php echo esc_html(self::t('full_name')); ?></label>
						<input type="text" id="lh-register-name" name="name" required autocomplete="name" placeholder="Max Mustermann">
					</div>
					
					<div class="lh-register-page__field">
						<label for="lh-register-email"><?php echo esc_html(self::t('email')); ?></label>
						<input type="email" id="lh-register-email" name="email" required autocomplete="email" placeholder="name@beispiel.de">
					</div>
					
					<div class="lh-register-page__field">
						<label for="lh-register-password"><?php echo esc_html(self::t('password')); ?></label>
						<div class="lh-register-page__password-wrapper">
							<input type="password" id="lh-register-password" name="password" required autocomplete="new-password" minlength="8" placeholder="••••••••">
							<button type="button" class="lh-register-page__password-toggle" aria-label="Show password">
								<svg class="eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
								<svg class="eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
							</button>
						</div>
						<p class="lh-register-page__hint"><?php echo esc_html(self::t('password_hint')); ?></p>
					</div>
					
					<div class="lh-register-page__field">
						<label class="lh-register-page__checkbox">
							<input type="checkbox" name="terms" value="1" required>
							<span><?php printf(self::t('agree_terms'), '<a href="' . esc_url(home_url('/terms/')) . '" target="_blank">' . esc_html(self::t('terms_of_service')) . '</a>', '<a href="' . esc_url(home_url('/privacy/')) . '" target="_blank">' . esc_html(self::t('privacy')) . '</a>'); ?></span>
						</label>
					</div>
					
					<button type="submit" class="lh-register-page__submit">
						<span class="btn-text"><?php echo esc_html(self::t('create_account')); ?></span>
					</button>
				</form>
				
				<div class="lh-register-page__footer">
					<p><?php echo esc_html(self::t('have_account')); ?> <a href="<?php echo esc_url(home_url('/login/')); ?>"><?php echo esc_html(self::t('sign_in')); ?></a></p>
				</div>
				
				<div class="lh-register-page__features">
					<div class="lh-register-page__feature">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							<polyline points="9 12 11 14 15 10"/>
						</svg>
						<?php echo esc_html(self::t('secure_payment')); ?>
					</div>
					<div class="lh-register-page__feature">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
							<polyline points="20 6 9 17 4 12"/>
						</svg>
						<?php echo esc_html(self::t('cancel_anytime')); ?>
					</div>
				</div>
			</div>
		</div>
		
		<script>
		(function() {
			// Password toggle
			document.querySelectorAll('.lh-register-page__password-toggle').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var input = this.parentElement.querySelector('input');
					var eyeOpen = this.querySelector('.eye-open');
					var eyeClosed = this.querySelector('.eye-closed');
					if (input.type === 'password') {
						input.type = 'text';
						eyeOpen.style.display = 'none';
						eyeClosed.style.display = 'block';
					} else {
						input.type = 'password';
						eyeOpen.style.display = 'block';
						eyeClosed.style.display = 'none';
					}
				});
			});
			
			// Register form
			var form = document.getElementById('lh-register-form');
			if (form) {
				form.addEventListener('submit', function(e) {
					e.preventDefault();
					var btn = form.querySelector('.lh-register-page__submit');
					var btnText = btn.querySelector('.btn-text');
					var originalText = btnText.textContent;
					
					btn.disabled = true;
					btnText.innerHTML = '<span class="spinner"></span>';
					
					var formData = new FormData(form);
					
					fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
						method: 'POST',
						body: formData
					})
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (data.success) {
							window.location.href = data.data.redirect || '<?php echo esc_url($redirect); ?>';
						} else {
							btn.disabled = false;
							btnText.textContent = originalText;
							alert(data.data || 'Registration failed');
						}
					})
					.catch(function() {
						btn.disabled = false;
						btnText.textContent = originalText;
						alert('Connection error');
					});
				});
			}
			
			// Apple device detection - show Apple login only on Apple devices
			var isAppleDevice = /Mac|iPhone|iPad|iPod/.test(navigator.userAgent) || 
				(navigator.platform && /Mac|iPhone|iPad|iPod/.test(navigator.platform));
			document.querySelectorAll('[data-apple-only="true"]').forEach(function(el) {
				if (isAppleDevice) {
					el.style.display = 'flex';
				}
			});
			
			// Social login
			document.querySelectorAll('.lh-register-page__social-btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var provider = this.dataset.provider;
					window.location.href = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>?action=lh_social_auth&provider=' + provider + '&redirect_to=' + encodeURIComponent('<?php echo esc_url($redirect); ?>');
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get site logo URL
	 */
	public static function get_site_logo_url() {
		$custom_logo_id = get_theme_mod('custom_logo');
		if ($custom_logo_id) {
			$logo = wp_get_attachment_image_src($custom_logo_id, 'full');
			if ($logo) {
				return $logo[0];
			}
		}
		// Fallback to option
		return get_option('lh_streaming_logo_url', '');
	}

	/**
	 * AJAX Login handler
	 */
	public static function ajax_login() {
		if (!wp_verify_nonce($_POST['lh_login_nonce'], 'lh_login_nonce')) {
			wp_send_json_error(self::t('security_error'));
		}
		
		$email = sanitize_email($_POST['email']);
		$password = $_POST['password'];
		$remember = isset($_POST['remember']) && $_POST['remember'] === '1';
		$redirect = isset($_POST['redirect_to']) ? esc_url_raw($_POST['redirect_to']) : home_url('/');
		
		if (empty($email) || empty($password)) {
			wp_send_json_error(self::t('fill_all_fields'));
		}
		
		// Try to get user by email
		$user = get_user_by('email', $email);
		if (!$user) {
			// Try username
			$user = get_user_by('login', $email);
		}
		
		if (!$user) {
			wp_send_json_error(self::t('invalid_credentials'));
		}
		
		$creds = [
			'user_login' => $user->user_login,
			'user_password' => $password,
			'remember' => $remember
		];
		
		$result = wp_signon($creds, is_ssl());
		
		if (is_wp_error($result)) {
			wp_send_json_error(self::t('invalid_credentials'));
		}
		
		wp_send_json_success(['redirect' => $redirect]);
	}

	/**
	 * AJAX Register handler
	 */
	public static function ajax_register() {
		if (!wp_verify_nonce($_POST['lh_register_nonce'], 'lh_register_nonce')) {
			wp_send_json_error(self::t('security_error'));
		}
		
		$name = sanitize_text_field($_POST['name']);
		$email = sanitize_email($_POST['email']);
		$password = $_POST['password'];
		$redirect = isset($_POST['redirect_to']) ? esc_url_raw($_POST['redirect_to']) : home_url('/subscribe/');
		
		if (empty($name) || empty($email) || empty($password)) {
			wp_send_json_error(self::t('fill_all_fields'));
		}
		
		if (!is_email($email)) {
			wp_send_json_error(self::t('invalid_email'));
		}
		
		if (strlen($password) < 8) {
			wp_send_json_error(self::t('password_too_short'));
		}
		
		if (email_exists($email)) {
			wp_send_json_error(self::t('email_exists'));
		}
		
		// Generate username from email
		$username = sanitize_user(current(explode('@', $email)), true);
		$base_username = $username;
		$i = 1;
		while (username_exists($username)) {
			$username = $base_username . $i;
			$i++;
		}
		
		$user_id = wp_create_user($username, $password, $email);
		
		if (is_wp_error($user_id)) {
			wp_send_json_error($user_id->get_error_message());
		}
		
		// Update display name
		wp_update_user([
			'ID' => $user_id,
			'display_name' => $name,
			'first_name' => explode(' ', $name)[0],
			'last_name' => implode(' ', array_slice(explode(' ', $name), 1))
		]);
		
		// Auto login
		wp_set_current_user($user_id);
		wp_set_auth_cookie($user_id, true);
		
		// Send welcome email
		do_action('lh_user_registered', $user_id);
		
		wp_send_json_success(['redirect' => $redirect]);
	}

	/**
	 * Social Auth handler (OAuth redirect)
	 */
	public static function ajax_social_auth() {
		$provider = isset($_GET['provider']) ? sanitize_text_field($_GET['provider']) : '';
		$redirect = isset($_GET['redirect_to']) ? esc_url_raw($_GET['redirect_to']) : home_url('/');
		
		// Store redirect in session/transient
		set_transient('lh_social_redirect_' . session_id(), $redirect, 600);
		
		switch ($provider) {
			case 'google':
				$client_id = get_option('lh_streaming_google_client_id', '');
				$redirect_uri = home_url('/wp-json/lh-streaming/v1/auth/google/callback');
				$auth_url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
					'client_id' => $client_id,
					'redirect_uri' => $redirect_uri,
					'response_type' => 'code',
					'scope' => 'email profile',
					'access_type' => 'online',
					'state' => wp_create_nonce('google_auth')
				]);
				wp_redirect($auth_url);
				exit;
				
			case 'facebook':
				$app_id = get_option('lh_streaming_facebook_app_id', '');
				$redirect_uri = home_url('/wp-json/lh-streaming/v1/auth/facebook/callback');
				$auth_url = 'https://www.facebook.com/v18.0/dialog/oauth?' . http_build_query([
					'client_id' => $app_id,
					'redirect_uri' => $redirect_uri,
					'scope' => 'email,public_profile',
					'state' => wp_create_nonce('facebook_auth')
				]);
				wp_redirect($auth_url);
				exit;
				
			case 'apple':
				$client_id = get_option('lh_streaming_apple_client_id', '');
				$redirect_uri = home_url('/wp-json/lh-streaming/v1/auth/apple/callback');
				$auth_url = 'https://appleid.apple.com/auth/authorize?' . http_build_query([
					'client_id' => $client_id,
					'redirect_uri' => $redirect_uri,
					'response_type' => 'code id_token',
					'scope' => 'name email',
					'response_mode' => 'form_post',
					'state' => wp_create_nonce('apple_auth')
				]);
				wp_redirect($auth_url);
				exit;
				
			default:
				wp_die('Invalid provider');
		}
	}

	/**
	 * Redirect WordPress login page to custom login
	 */
	public static function redirect_login_page() {
		// Only redirect if custom login page exists
		$login_page = get_page_by_path('login');
		if (!$login_page) {
			return; // Don't redirect if page doesn't exist yet
		}
		
		$page_viewed = basename($_SERVER['REQUEST_URI']);
		
		// Don't redirect logout, lostpassword, or admin actions
		if (isset($_GET['action']) && in_array($_GET['action'], ['logout', 'lostpassword', 'rp', 'resetpass', 'postpass'])) {
			return;
		}
		
		// Don't redirect if already logged in
		if (is_user_logged_in()) {
			return;
		}
		
		// Redirect login page
		if (strpos($page_viewed, 'wp-login.php') !== false && !isset($_GET['action'])) {
			$redirect_to = isset($_GET['redirect_to']) ? $_GET['redirect_to'] : '';
			wp_redirect(home_url('/login/' . ($redirect_to ? '?redirect_to=' . urlencode($redirect_to) : '')));
			exit;
		}
	}

	/**
	 * Custom login URL filter
	 */
	public static function custom_login_url($login_url, $redirect, $force_reauth) {
		$login_page = home_url('/login/');
		if (!empty($redirect)) {
			$login_page = add_query_arg('redirect_to', urlencode($redirect), $login_page);
		}
		return $login_page;
	}

	/**
	 * Custom register URL filter
	 */
	public static function custom_register_url($register_url) {
		return home_url('/register/');
	}

	public static function shortcode_account($atts) {
		// Check for tab parameter - redirect to appropriate shortcode
		$tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : '';
		
		if ($tab === 'list') {
			return self::shortcode_favorites($atts);
		}
		
		if ($tab === 'history') {
			return self::shortcode_history($atts);
		}
		
		if (!is_user_logged_in()) {
			return '<div class="lh-account lh-account--login-required">
				<p>' . esc_html(self::t('login_required')) . '</p>
				<a href="' . esc_url(wp_login_url(get_permalink())) . '" class="lh-btn lh-btn--primary">' . esc_html(self::t('sign_in')) . '</a>
			</div>';
		}

		$user = wp_get_current_user();
		$user_id = $user->ID;
		$avatar_url = get_avatar_url($user_id, ['size' => 80]);
		$subscription = self::get_subscription_details($user_id);
		$status = get_user_meta($user_id, '_lh_subscription_status', true);
		$cancel_at_period_end = get_user_meta($user_id, '_lh_subscription_cancel_at_period_end', true);

		ob_start();
		?>
		<div class="lh-account">
			<div class="lh-account__header">
				<img src="<?php echo esc_url($avatar_url); ?>" alt="" class="lh-account__avatar">
				<div class="lh-account__info">
					<h2 class="lh-account__name"><?php echo esc_html($user->display_name); ?></h2>
					<p class="lh-account__email"><?php echo esc_html($user->user_email); ?></p>
				</div>
			</div>

			<div class="lh-account__section">
				<h3 class="lh-account__section-title"><?php echo esc_html(self::t('subscription')); ?></h3>
				
				<?php if ($subscription): ?>
					<div class="lh-account__subscription">
						<div class="lh-account__sub-status lh-account__sub-status--<?php echo esc_attr($subscription['status']); ?>">
							<?php
							$status_labels = [
								'active' => self::t('active'),
								'paused' => self::t('paused'),
								'canceled' => self::t('cancelled'),
								'past_due' => self::t('past_due'),
								'trialing' => self::t('trial'),
							];
							echo esc_html($status_labels[$subscription['status']] ?? ucfirst($subscription['status']));
							?>
						</div>
						
						<?php if (!empty($subscription['current_period_end'])): ?>
							<p class="lh-account__sub-period">
								<?php if ($cancel_at_period_end): ?>
									<?php printf(esc_html(self::t('access_until')), date_i18n(get_option('date_format'), $subscription['current_period_end'])); ?>
								<?php else: ?>
									<?php printf(esc_html(self::t('next_billing')), date_i18n(get_option('date_format'), $subscription['current_period_end'])); ?>
								<?php endif; ?>
							</p>
						<?php endif; ?>

						<div class="lh-account__actions">
							<?php if ($subscription['status'] === 'active' && !$cancel_at_period_end): ?>
								<button type="button" class="lh-btn lh-btn--secondary" id="lh-pause-subscription">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="6" y="4" width="4" height="16" rx="1" fill="currentColor"/><rect x="14" y="4" width="4" height="16" rx="1" fill="currentColor"/></svg>
									<?php echo esc_html(self::t('pause_subscription')); ?>
								</button>
								<button type="button" class="lh-btn lh-btn--danger" id="lh-cancel-subscription">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
									<?php echo esc_html(self::t('cancel_subscription')); ?>
								</button>
							<?php elseif ($subscription['status'] === 'paused' || (isset($subscription['pause_collection']) && $subscription['pause_collection'])): ?>
								<button type="button" class="lh-btn lh-btn--primary" id="lh-resume-subscription">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 3L19 12L5 21V3Z" fill="currentColor"/></svg>
									<?php echo esc_html(self::t('resume_subscription')); ?>
								</button>
							<?php elseif ($cancel_at_period_end): ?>
								<p class="lh-account__notice lh-account__notice--warning">
									<?php echo esc_html(self::t('subscription_ends')); ?>
								</p>
							<?php endif; ?>
						</div>
					</div>
				<?php else: ?>
					<div class="lh-account__no-subscription">
						<p><?php echo esc_html(self::t('no_subscription')); ?></p>
						<a href="<?php echo esc_url(home_url('/subscribe/')); ?>" class="lh-btn lh-btn--primary">
							<?php echo esc_html(self::t('subscribe_now')); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>
		</div>

		<script>
		(function() {
			var ajaxUrl = '<?php echo esc_url(admin_url('admin-ajax.php')); ?>';
			
			function showMessage(msg, type) {
				var el = document.createElement('div');
				el.className = 'lh-account__message lh-account__message--' + type;
				el.textContent = msg;
				document.querySelector('.lh-account').prepend(el);
				setTimeout(function() { el.remove(); }, 5000);
			}

			var cancelBtn = document.getElementById('lh-cancel-subscription');
			if (cancelBtn) {
				cancelBtn.addEventListener('click', function() {
					if (!confirm('<?php echo esc_js(__('Are you sure you want to cancel your subscription? You will retain access until the end of your billing period.', 'lh-streaming')); ?>')) return;
					
					cancelBtn.disabled = true;
					fetch(ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: 'action=lh_stripe_cancel_subscription'
					})
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (data.success) {
							showMessage(data.data.message, 'success');
							setTimeout(function() { location.reload(); }, 2000);
						} else {
							showMessage(data.data, 'error');
							cancelBtn.disabled = false;
						}
					});
				});
			}

			var pauseBtn = document.getElementById('lh-pause-subscription');
			if (pauseBtn) {
				pauseBtn.addEventListener('click', function() {
					if (!confirm('<?php echo esc_js(__('Are you sure you want to pause your subscription?', 'lh-streaming')); ?>')) return;
					
					pauseBtn.disabled = true;
					fetch(ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: 'action=lh_stripe_pause_subscription'
					})
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (data.success) {
							showMessage(data.data.message, 'success');
							setTimeout(function() { location.reload(); }, 2000);
						} else {
							showMessage(data.data, 'error');
							pauseBtn.disabled = false;
						}
					});
				});
			}

			var resumeBtn = document.getElementById('lh-resume-subscription');
			if (resumeBtn) {
				resumeBtn.addEventListener('click', function() {
					resumeBtn.disabled = true;
					fetch(ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: 'action=lh_stripe_resume_subscription'
					})
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (data.success) {
							showMessage(data.data.message, 'success');
							setTimeout(function() { location.reload(); }, 2000);
						} else {
							showMessage(data.data, 'error');
							resumeBtn.disabled = false;
						}
					});
				});
			}
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	public static function ajax_tmdb_search() {
		LH_TMDB::ajax_search();
	}

	public static function ajax_tmdb_get() {
		LH_TMDB::ajax_get();
	}

	public static function save_tmdb_meta($post_id) {
		LH_TMDB::save_meta($post_id);
	}

	public static function ajax_youtube_get_metadata() {
		LH_YouTube::ajax_get_metadata();
	}

	public static function get_language_name($code) {
		return LH_Translations::get_language_name($code);
	}

	public static function register_app_api() {
		$namespace = 'lh-streaming/v1';

		register_rest_route($namespace, '/auth/login', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'api_login'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/auth/register', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'api_register'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/auth/me', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_me'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/videos', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_videos'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/videos/(?P<id>\d+)', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_video_single'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/videos/(?P<id>\d+)/stream', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_video_stream'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/genres', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_genres'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/genres/(?P<slug>[a-z0-9-]+)/videos', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_genre_videos'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/subscription/status', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_subscription_status'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/subscription/checkout', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'api_subscription_checkout'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		// Favorites/Watchlist
		register_rest_route($namespace, '/favorites', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_favorites_list'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/favorites/(?P<video_id>\d+)', [
			'methods' => 'POST',
			'callback' => ['LH_Streaming_App_API', 'api_favorites_add'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/favorites/(?P<video_id>\d+)', [
			'methods' => 'DELETE',
			'callback' => ['LH_Streaming_App_API', 'api_favorites_remove'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		// Watch History
		register_rest_route($namespace, '/history', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_history_list'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/history/(?P<video_id>\d+)', [
			'methods' => 'POST',
			'callback' => ['LH_Streaming_App_API', 'api_history_update'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		register_rest_route($namespace, '/history/(?P<video_id>\d+)', [
			'methods' => 'DELETE',
			'callback' => ['LH_Streaming_App_API', 'api_history_remove'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		// Search
		register_rest_route($namespace, '/search', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_search'],
			'permission_callback' => '__return_true',
		]);

		// Featured/Home
		register_rest_route($namespace, '/home', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_home'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route($namespace, '/featured', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_featured'],
			'permission_callback' => '__return_true',
		]);

		// Continue Watching
		register_rest_route($namespace, '/continue-watching', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_continue_watching'],
			'permission_callback' => [__CLASS__, 'api_auth_check'],
		]);

		// Translations for App
		register_rest_route($namespace, '/translations', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_translations'],
			'permission_callback' => '__return_true',
		]);

		// App Config
		register_rest_route($namespace, '/config', [
			'methods' => 'GET',
			'callback' => ['LH_Streaming_App_API', 'api_config'],
			'permission_callback' => '__return_true',
		]);

		// Language Config (sorted languages, current language, etc.)
		register_rest_route($namespace, '/languages', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'api_languages'],
			'permission_callback' => '__return_true',
		]);

		// Set Language
		register_rest_route($namespace, '/languages/set', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'api_set_language'],
			'permission_callback' => '__return_true',
		]);
	}

	public static function api_auth_check($request) {
		$auth = $request->get_header('Authorization');
		if (!$auth || strpos($auth, 'Bearer ') !== 0) {
			return false;
		}
		$token = substr($auth, 7);
		$user_id = self::verify_api_token($token);
		return $user_id > 0;
	}

	private static function generate_api_token($user_id) {
		$secret = defined('AUTH_KEY') ? AUTH_KEY : 'lh-streaming-secret';
		$payload = [
			'user_id' => $user_id,
			'exp' => time() + (30 * DAY_IN_SECONDS),
			'iat' => time(),
		];
		$header = base64_encode(wp_json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$payload_enc = base64_encode(wp_json_encode($payload));
		$signature = hash_hmac('sha256', "$header.$payload_enc", $secret, true);
		$signature_enc = base64_encode($signature);
		return "$header.$payload_enc.$signature_enc";
	}

	private static function verify_api_token($token) {
		$parts = explode('.', $token);
		if (count($parts) !== 3) return 0;

		$secret = defined('AUTH_KEY') ? AUTH_KEY : 'lh-streaming-secret';
		$expected_sig = base64_encode(hash_hmac('sha256', "{$parts[0]}.{$parts[1]}", $secret, true));

		if (!hash_equals($expected_sig, $parts[2])) return 0;

		$payload = json_decode(base64_decode($parts[1]), true);
		if (!$payload || !isset($payload['user_id']) || !isset($payload['exp'])) return 0;
		if ($payload['exp'] < time()) return 0;

		return intval($payload['user_id']);
	}

	private static function get_user_from_request($request) {
		$auth = $request->get_header('Authorization');
		if (!$auth || strpos($auth, 'Bearer ') !== 0) return null;
		$token = substr($auth, 7);
		$user_id = self::verify_api_token($token);
		return $user_id ? get_user_by('ID', $user_id) : null;
	}

	public static function get_user_from_request_static($request) {
		return self::get_user_from_request($request);
	}

	/**
	 * REST API: Get language configuration
	 * Endpoint: GET /wp-json/lh-streaming/v1/languages
	 * Optional param: ?lang=xx to get sorted list for specific language
	 */
	public static function api_languages($request) {
		$lang = $request->get_param('lang');
		
		// Validate language if provided
		if ($lang && !in_array($lang, self::get_supported_languages())) {
			$lang = null;
		}
		
		$current_lang = $lang ?? self::get_current_language();
		
		return new WP_REST_Response([
			'current_language' => $current_lang,
			'default_language' => self::DEFAULT_LANGUAGE,
			'supported_languages' => self::get_supported_languages(),
			'top_languages' => ['en', 'de', 'es', 'fr', 'zh'],
			'sorted_languages' => self::get_sorted_languages($current_lang),
		], 200);
	}

	/**
	 * REST API: Set language preference
	 * Endpoint: POST /wp-json/lh-streaming/v1/languages/set
	 * Body: { "lang": "de" }
	 */
	public static function api_set_language($request) {
		$lang = $request->get_param('lang');
		
		if (!$lang || !in_array($lang, self::get_supported_languages())) {
			return new WP_REST_Response([
				'error' => 'Invalid language code',
				'supported' => self::get_supported_languages(),
			], 400);
		}
		
		// Set cookie for web
		setcookie('lh_language', $lang, time() + YEAR_IN_SECONDS, '/');
		
		return new WP_REST_Response([
			'success' => true,
			'language' => $lang,
			'sorted_languages' => self::get_sorted_languages($lang),
			'translations' => self::get_translations()[$lang],
		], 200);
	}

	public static function api_login($request) {
		$username = $request->get_param('username');
		$password = $request->get_param('password');

		if (!$username || !$password) {
			return new WP_REST_Response(['error' => 'Missing credentials'], 400);
		}

		$user = wp_authenticate($username, $password);
		if (is_wp_error($user)) {
			return new WP_REST_Response(['error' => 'Invalid credentials'], 401);
		}

		$token = self::generate_api_token($user->ID);
		return new WP_REST_Response([
			'token' => $token,
			'user' => [
				'id' => $user->ID,
				'email' => $user->user_email,
				'name' => $user->display_name,
				'subscription_active' => self::user_has_active_subscription($user->ID),
			],
		]);
	}

	public static function api_register($request) {
		$email = sanitize_email($request->get_param('email'));
		$password = $request->get_param('password');
		$name = sanitize_text_field($request->get_param('name'));

		if (!$email || !$password) {
			return new WP_REST_Response(['error' => 'Missing email or password'], 400);
		}

		if (email_exists($email)) {
			return new WP_REST_Response(['error' => 'Email already registered'], 400);
		}

		$user_id = wp_create_user($email, $password, $email);
		if (is_wp_error($user_id)) {
			return new WP_REST_Response(['error' => $user_id->get_error_message()], 400);
		}

		if ($name) {
			wp_update_user(['ID' => $user_id, 'display_name' => $name]);
		}

		$token = self::generate_api_token($user_id);
		return new WP_REST_Response([
			'token' => $token,
			'user' => [
				'id' => $user_id,
				'email' => $email,
				'name' => $name ?: $email,
				'subscription_active' => false,
			],
		], 201);
	}

	public static function api_me($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		return new WP_REST_Response([
			'id' => $user->ID,
			'email' => $user->user_email,
			'name' => $user->display_name,
			'subscription_active' => self::user_has_active_subscription($user->ID),
			'subscription_id' => get_user_meta($user->ID, '_lh_stripe_subscription_id', true),
		]);
	}

	public static function api_videos($request) {
		$page = max(1, intval($request->get_param('page') ?: 1));
		$per_page = min(50, max(1, intval($request->get_param('per_page') ?: 20)));
		$genre = sanitize_text_field($request->get_param('genre'));
		$search = sanitize_text_field($request->get_param('search'));

		$args = [
			'post_type' => self::CPT,
			'post_status' => 'publish',
			'posts_per_page' => $per_page,
			'paged' => $page,
		];

		if ($genre) {
			$args['tax_query'] = [[
				'taxonomy' => self::TAX_GENRE,
				'field' => 'slug',
				'terms' => $genre,
			]];
		}

		if ($search) {
			$args['s'] = $search;
		}

		$query = new WP_Query($args);
		$videos = [];

		foreach ($query->posts as $post) {
			$videos[] = self::format_video_for_api($post);
		}

		return new WP_REST_Response([
			'videos' => $videos,
			'total' => $query->found_posts,
			'pages' => $query->max_num_pages,
			'page' => $page,
		]);
	}

	public static function api_video_single($request) {
		$id = intval($request->get_param('id'));
		$post = get_post($id);

		if (!$post || $post->post_type !== self::CPT || $post->post_status !== 'publish') {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}

		$video = self::format_video_for_api($post, true);
		return new WP_REST_Response($video);
	}

	public static function api_video_stream($request) {
		$user = self::get_user_from_request($request);
		$id = intval($request->get_param('id'));
		$lang = sanitize_text_field($request->get_param('lang'));

		$post = get_post($id);
		if (!$post || $post->post_type !== self::CPT) {
			return new WP_REST_Response(['error' => 'Video not found'], 404);
		}

		$paywall = get_post_meta($id, self::META_PAYWALL, true);
		if ($paywall === 'subscribers_only' && !self::user_has_active_subscription($user ? $user->ID : 0)) {
			return new WP_REST_Response(['error' => 'Subscription required', 'requires_subscription' => true], 403);
		}
		if ($paywall === 'members_only' && !$user) {
			return new WP_REST_Response(['error' => 'Login required'], 401);
		}

		$sources = self::get_sources($id);
		if (empty($sources)) {
			return new WP_REST_Response(['error' => 'No sources available'], 404);
		}

		$selected = $sources[0];
		if ($lang) {
			foreach ($sources as $src) {
				if (isset($src['language']) && $src['language'] === $lang) {
					$selected = $src;
					break;
				}
			}
		}

		return new WP_REST_Response([
			'provider' => $selected['provider'],
			'url' => $selected['value'],
			'language' => $selected['language'] ?? '',
			'label' => $selected['label'] ?? '',
			'available_languages' => array_map(function($s) {
				return ['code' => $s['language'] ?? '', 'label' => $s['label'] ?? ''];
			}, $sources),
		]);
	}

	public static function api_genres($request) {
		$terms = get_terms([
			'taxonomy' => self::TAX_GENRE,
			'hide_empty' => true,
		]);

		if (is_wp_error($terms)) {
			return new WP_REST_Response(['genres' => []]);
		}

		$genres = array_map(function($term) {
			return [
				'id' => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
				'count' => $term->count,
			];
		}, $terms);

		return new WP_REST_Response(['genres' => $genres]);
	}

	public static function api_genre_videos($request) {
		$slug = sanitize_text_field($request->get_param('slug'));
		$request->set_param('genre', $slug);
		return self::api_videos($request);
	}

	public static function api_subscription_status($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$active = self::user_has_active_subscription($user->ID);
		$sub_id = get_user_meta($user->ID, '_lh_stripe_subscription_id', true);
		$customer_id = get_user_meta($user->ID, '_lh_stripe_customer_id', true);

		return new WP_REST_Response([
			'active' => $active,
			'subscription_id' => $sub_id ?: null,
			'customer_id' => $customer_id ?: null,
		]);
	}

	public static function api_subscription_checkout($request) {
		$user = self::get_user_from_request($request);
		if (!$user) {
			return new WP_REST_Response(['error' => 'Unauthorized'], 401);
		}

		$price_id = sanitize_text_field($request->get_param('price_id'));
		$success_url = sanitize_url($request->get_param('success_url')) ?: home_url('/');
		$cancel_url = sanitize_url($request->get_param('cancel_url')) ?: home_url('/');

		if (!$price_id) {
			$price_id = get_option('lh_streaming_stripe_price_monthly', '');
		}

		if (!$price_id) {
			return new WP_REST_Response(['error' => 'No price configured'], 400);
		}

		$sk = get_option('lh_streaming_stripe_sk', '');
		if (!$sk) {
			return new WP_REST_Response(['error' => 'Stripe not configured'], 500);
		}

		$response = wp_remote_post('https://api.stripe.com/v1/checkout/sessions', [
			'headers' => ['Authorization' => 'Bearer ' . $sk],
			'body' => [
				'mode' => 'subscription',
				'line_items[0][price]' => $price_id,
				'line_items[0][quantity]' => 1,
				'success_url' => $success_url,
				'cancel_url' => $cancel_url,
				'customer_email' => $user->user_email,
				'metadata[user_id]' => $user->ID,
			],
			'timeout' => 30,
		]);

		if (is_wp_error($response)) {
			return new WP_REST_Response(['error' => $response->get_error_message()], 500);
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);
		if (isset($data['error'])) {
			return new WP_REST_Response(['error' => $data['error']['message']], 400);
		}

		return new WP_REST_Response([
			'checkout_url' => $data['url'],
			'session_id' => $data['id'],
		]);
	}

	public static function get_localized_video_data($post_id) {
		$lang = self::get_current_language();
		$translations = json_decode(get_post_meta($post_id, '_lh_translations', true), true) ?: [];
		$tmdb_data = json_decode(get_post_meta($post_id, '_lh_tmdb_data', true), true) ?: [];
		
		$title = null;
		$overview = null;
		
		// Try current language first, then English fallback
		if (isset($translations[$lang])) {
			$title = $translations[$lang]['title'] ?: null;
			$overview = $translations[$lang]['overview'] ?: null;
		}
		if (!$title && isset($translations['en'])) {
			$title = $translations['en']['title'] ?: null;
		}
		if (!$overview && isset($translations['en'])) {
			$overview = $translations['en']['overview'] ?: null;
		}
		
		// Final fallback to TMDB data
		if (!$title) {
			$title = $tmdb_data['title'] ?? null;
		}
		if (!$overview) {
			$overview = $tmdb_data['overview'] ?? null;
		}
		
		return [
			'title' => $title,
			'overview' => $overview,
			'original_title' => $tmdb_data['original_title'] ?? null,
		];
	}
	
	/**
	 * Get language-specific poster URL for a video
	 * Returns TMDB poster URL based on current language, with fallbacks
	 */
	public static function get_localized_poster_url($post_id, $size = 'w500') {
		// Get stored posters by language from TMDB
		$posters = json_decode(get_post_meta($post_id, '_lh_tmdb_posters', true), true) ?: [];
		$tmdb_data = json_decode(get_post_meta($post_id, '_lh_tmdb_data', true), true) ?: [];
		
		$lang = self::get_current_language();
		$poster_path = null;
		
		// If we have language-specific posters stored, use them
		if (!empty($posters)) {
			// Priority: current language, then English, then textless (xx), then any available
			$priority_langs = [$lang, 'en', 'xx', null, ''];
			foreach ($priority_langs as $try_lang) {
				if (isset($posters[$try_lang]) && !empty($posters[$try_lang])) {
					$poster_path = $posters[$try_lang][0];
					break;
				}
			}
		}
		
		// If we found a language-specific poster path, return TMDB URL
		if ($poster_path) {
			return 'https://image.tmdb.org/t/p/' . $size . $poster_path;
		}
		
		// Fallback: check for local featured image
		$local_poster = get_the_post_thumbnail_url($post_id, 'large');
		if ($local_poster) {
			return $local_poster;
		}
		
		// Final fallback to default poster_path from TMDB data
		if (!empty($tmdb_data['poster_path'])) {
			return 'https://image.tmdb.org/t/p/' . $size . $tmdb_data['poster_path'];
		}
		
		return null;
	}

	private static function format_video_for_api($post, $full = false) {
		$id = $post->ID;
		$tmdb_data = json_decode(get_post_meta($id, '_lh_tmdb_data', true), true) ?: [];
		$genres = get_the_terms($id, self::TAX_GENRE);
		$paywall = get_post_meta($id, self::META_PAYWALL, true);
		
		// Get localized title and overview
		$localized = self::get_localized_video_data($id);
		$title = $localized['title'] ?: $post->post_title;
		$overview = $localized['overview'] ?: get_the_excerpt($post);

		$video = [
			'id' => $id,
			'title' => $title,
			'original_title' => $localized['original_title'],
			'slug' => $post->post_name,
			'excerpt' => $overview,
			'thumbnail' => self::get_localized_poster_url($id, 'w300') ?: null,
			'poster' => self::get_localized_poster_url($id, 'w500') ?: null,
			'backdrop' => isset($tmdb_data['backdrop_path']) ? 'https://image.tmdb.org/t/p/w1280' . $tmdb_data['backdrop_path'] : null,
			'genres' => is_array($genres) ? array_map(function($t) { return ['id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug]; }, $genres) : [],
			'requires_subscription' => $paywall === 'subscribers_only',
			'requires_login' => $paywall === 'members_only',
			'year' => isset($tmdb_data['release_date']) ? substr($tmdb_data['release_date'], 0, 4) : null,
		];

		if ($full) {
			$video['content'] = apply_filters('the_content', $post->post_content);
			$video['runtime'] = $tmdb_data['runtime'] ?? null;
			$video['director'] = $tmdb_data['director'] ?? null;
			$video['cast'] = $tmdb_data['cast'] ?? [];
			$video['tmdb_id'] = get_post_meta($id, '_lh_tmdb_id', true) ?: null;
			$video['translations'] = json_decode(get_post_meta($id, '_lh_translations', true), true) ?: [];

			$sources = self::get_sources($id);
			$video['available_languages'] = array_map(function($s) {
				return ['code' => $s['language'] ?? '', 'label' => $s['label'] ?? ''];
			}, $sources);
		}

		return $video;
	}

	public static function shortcode_search($atts) {
		$atts = shortcode_atts(['placeholder' => __('Search videos...', 'lh-streaming'), 'extended' => 'false'], $atts);
		$is_extended = $atts['extended'] === 'true';
		ob_start();
		?>
		<div class="lh-search <?php echo $is_extended ? 'lh-search--extended' : ''; ?>">
			<div class="lh-search__main">
				<input type="text" class="lh-search__input" placeholder="<?php echo esc_attr($atts['placeholder']); ?>" autocomplete="off" />
				<?php if ($is_extended) : ?>
				<button type="button" class="lh-search__toggle-filters" title="<?php esc_attr_e('Toggle Filters', 'lh-streaming'); ?>">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
				</button>
				<?php endif; ?>
			</div>
			<?php if ($is_extended) : ?>
			<div class="lh-search__filters" style="display:none;">
				<div class="lh-search__filter">
					<label><?php esc_html_e('Resolution', 'lh-streaming'); ?></label>
					<select class="lh-search__filter-resolution">
						<option value=""><?php esc_html_e('Any', 'lh-streaming'); ?></option>
						<option value="4K UHD">4K UHD</option>
						<option value="1080p">1080p</option>
						<option value="720p">720p</option>
						<option value="480p">480p</option>
					</select>
				</div>
				<div class="lh-search__filter">
					<label><?php esc_html_e('Audio Language', 'lh-streaming'); ?></label>
					<input type="text" class="lh-search__filter-audio" placeholder="<?php esc_attr_e('e.g. German', 'lh-streaming'); ?>" />
				</div>
				<div class="lh-search__filter">
					<label><?php esc_html_e('Subtitles', 'lh-streaming'); ?></label>
					<input type="text" class="lh-search__filter-subtitles" placeholder="<?php esc_attr_e('e.g. English', 'lh-streaming'); ?>" />
				</div>
				<div class="lh-search__filter">
					<label><?php esc_html_e('Country', 'lh-streaming'); ?></label>
					<input type="text" class="lh-search__filter-country" placeholder="<?php esc_attr_e('e.g. USA', 'lh-streaming'); ?>" />
				</div>
				<div class="lh-search__filter">
					<label><?php esc_html_e('Genre', 'lh-streaming'); ?></label>
					<select class="lh-search__filter-genre">
						<option value=""><?php esc_html_e('Any', 'lh-streaming'); ?></option>
						<?php
						$genres = get_terms(['taxonomy' => self::TAX_GENRE, 'hide_empty' => true]);
						if ($genres && !is_wp_error($genres)) :
							foreach ($genres as $genre) :
						?>
						<option value="<?php echo esc_attr($genre->slug); ?>"><?php echo esc_html($genre->name); ?></option>
						<?php endforeach; endif; ?>
					</select>
				</div>
				<button type="button" class="lh-search__apply-filters"><?php esc_html_e('Apply Filters', 'lh-streaming'); ?></button>
			</div>
			<?php endif; ?>
			<div class="lh-search__results"></div>
		</div>
		<script>
		(function() {
			var container = document.querySelector('.lh-search<?php echo $is_extended ? '.lh-search--extended' : ''; ?>');
			var input = container.querySelector('.lh-search__input');
			var results = container.querySelector('.lh-search__results');
			var timeout;
			var isExtended = <?php echo $is_extended ? 'true' : 'false'; ?>;
			
			<?php if ($is_extended) : ?>
			var toggleBtn = container.querySelector('.lh-search__toggle-filters');
			var filtersPanel = container.querySelector('.lh-search__filters');
			var applyBtn = container.querySelector('.lh-search__apply-filters');
			
			toggleBtn.addEventListener('click', function() {
				filtersPanel.style.display = filtersPanel.style.display === 'none' ? 'flex' : 'none';
				toggleBtn.classList.toggle('active');
			});
			
			applyBtn.addEventListener('click', doSearch);
			<?php endif; ?>
			
			function doSearch() {
				clearTimeout(timeout);
				var q = input.value.trim();
				var params = 'action=lh_search_autocomplete&q=' + encodeURIComponent(q);
				
				<?php if ($is_extended) : ?>
				var resolution = container.querySelector('.lh-search__filter-resolution').value;
				var audio = container.querySelector('.lh-search__filter-audio').value.trim();
				var subtitles = container.querySelector('.lh-search__filter-subtitles').value.trim();
				var country = container.querySelector('.lh-search__filter-country').value.trim();
				var genre = container.querySelector('.lh-search__filter-genre').value;
				
				if (resolution) params += '&resolution=' + encodeURIComponent(resolution);
				if (audio) params += '&audio=' + encodeURIComponent(audio);
				if (subtitles) params += '&subtitles=' + encodeURIComponent(subtitles);
				if (country) params += '&country=' + encodeURIComponent(country);
				if (genre) params += '&genre=' + encodeURIComponent(genre);
				<?php endif; ?>
				
				if (q.length < 2 && !isExtended) { results.innerHTML = ''; return; }
				
				timeout = setTimeout(function() {
					fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>?' + params)
					.then(function(r) { return r.json(); })
					.then(function(data) {
						if (!data.success) { results.innerHTML = ''; return; }
						var html = '';
						data.data.forEach(function(v) {
							html += '<a class="lh-search__item" href="' + v.url + '">';
							if (v.thumb) html += '<img src="' + v.thumb + '" />';
							html += '<div class="lh-search__item-info"><span class="lh-search__item-title">' + v.title + '</span>';
							if (v.meta) html += '<span class="lh-search__item-meta">' + v.meta + '</span>';
							html += '</div></a>';
						});
						if (data.data.length === 0) html = '<div class="lh-search__no-results"><?php echo esc_js(__('No results found', 'lh-streaming')); ?></div>';
						results.innerHTML = html;
					});
				}, 300);
			}
			
			if (!input) return;
			input.addEventListener('input', doSearch);
			input.addEventListener('keypress', function(e) {
				if (e.key === 'Enter') doSearch();
			});
			document.addEventListener('click', function(e) {
				if (!e.target.closest('.lh-search')) results.innerHTML = '';
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	public static function ajax_search_autocomplete() {
		$q = isset($_GET['q']) ? sanitize_text_field($_GET['q']) : '';
		$resolution = isset($_GET['resolution']) ? sanitize_text_field($_GET['resolution']) : '';
		$audio = isset($_GET['audio']) ? sanitize_text_field($_GET['audio']) : '';
		$subtitles = isset($_GET['subtitles']) ? sanitize_text_field($_GET['subtitles']) : '';
		$country = isset($_GET['country']) ? sanitize_text_field($_GET['country']) : '';
		$genre = isset($_GET['genre']) ? sanitize_text_field($_GET['genre']) : '';
		
		// Check if any filter is set (extended search)
		$has_filters = $resolution || $audio || $subtitles || $country || $genre;
		
		// For normal search, require at least 2 characters
		if (strlen($q) < 2 && !$has_filters) {
			wp_send_json_success([]);
		}

		$args = [
			'post_type' => self::CPT,
			'post_status' => 'publish',
			'posts_per_page' => $has_filters ? 20 : 8,
		];
		
		if ($q) {
			$args['s'] = $q;
		}
		
		// Add genre filter
		if ($genre) {
			$args['tax_query'] = [[
				'taxonomy' => self::TAX_GENRE,
				'field' => 'slug',
				'terms' => $genre,
			]];
		}
		
		$query = new WP_Query($args);
		$results = [];
		
		foreach ($query->posts as $post) {
			// Get video details for filtering
			$details_raw = get_post_meta($post->ID, '_lh_video_details', true);
			$details = $details_raw ? json_decode($details_raw, true) : [];
			
			// Apply filters
			if ($resolution && (!isset($details['resolution']) || $details['resolution'] !== $resolution)) {
				continue;
			}
			if ($audio && (!isset($details['audio_tracks']) || stripos($details['audio_tracks'], $audio) === false)) {
				continue;
			}
			if ($subtitles && (!isset($details['subtitle_tracks']) || stripos($details['subtitle_tracks'], $subtitles) === false)) {
				continue;
			}
			if ($country && (!isset($details['country']) || stripos($details['country'], $country) === false)) {
				continue;
			}
			
			// Build meta info string
			$meta_parts = [];
			if (!empty($details['resolution'])) $meta_parts[] = $details['resolution'];
			if (!empty($details['country'])) $meta_parts[] = $details['country'];
			
			$results[] = [
				'id' => $post->ID,
				'title' => $post->post_title,
				'url' => get_permalink($post->ID),
				'thumb' => self::get_localized_poster_url($post->ID, 'w185') ?: null,
				'meta' => implode(' • ', $meta_parts),
			];
		}
		wp_send_json_success($results);
	}

	public static function shortcode_related($atts) {
		$atts = shortcode_atts(['id' => 0, 'count' => 6], $atts);
		$post_id = intval($atts['id']) ?: get_the_ID();
		if (!$post_id) return '';

		$genres = wp_get_post_terms($post_id, self::TAX_GENRE, ['fields' => 'ids']);
		if (empty($genres)) return '';

		$query = new WP_Query([
			'post_type' => self::CPT,
			'post_status' => 'publish',
			'posts_per_page' => intval($atts['count']),
			'post__not_in' => [$post_id],
			'tax_query' => [[
				'taxonomy' => self::TAX_GENRE,
				'field' => 'term_id',
				'terms' => $genres,
			]],
		]);

		if (!$query->have_posts()) return '';

		ob_start();
		echo '<div class="lh-related"><h3>' . esc_html__('Related Videos', 'lh-streaming') . '</h3><div class="lh-catalog">';
		while ($query->have_posts()) {
			$query->the_post();
			$id = get_the_ID();
			$thumb = self::get_localized_poster_url($id, 'w300') ?: '';
			$localized = self::get_localized_video_data($id);
			$title = $localized['title'] ?: get_the_title();
			echo '<a class="lh-card" href="' . esc_url(get_permalink()) . '">';
			echo '<div class="lh-card__img" style="background-image:url(' . esc_url($thumb) . ')"></div>';
			echo '<div class="lh-card__title">' . esc_html($title) . '</div>';
			echo '</a>';
		}
		wp_reset_postdata();
		echo '</div></div>';
		return ob_get_clean();
	}

	public static function shortcode_recommendations($atts) {
		$user_id = get_current_user_id();
		if (!$user_id) return '';

		$atts = shortcode_atts(['count' => 6, 'rows' => 2], $atts);
		$count = intval($atts['count']);
		$rows = intval($atts['rows']);

		$history = get_user_meta($user_id, '_lh_watch_history', true);
		if (!is_array($history) || empty($history)) return '';

		usort($history, function($a, $b) { return $b['timestamp'] <=> $a['timestamp']; });
		$recent_videos = array_slice(array_column($history, 'video_id'), 0, 5);

		$genre_counts = [];
		$source_videos = [];
		foreach ($recent_videos as $vid) {
			$genres = wp_get_post_terms($vid, self::TAX_GENRE, ['fields' => 'ids']);
			if ($genres && !is_wp_error($genres)) {
				foreach ($genres as $gid) {
					if (!isset($genre_counts[$gid])) $genre_counts[$gid] = ['count' => 0, 'source' => $vid];
					$genre_counts[$gid]['count']++;
					if (!isset($source_videos[$gid])) $source_videos[$gid] = $vid;
				}
			}
		}

		if (empty($genre_counts)) return '';

		uasort($genre_counts, function($a, $b) { return $b['count'] <=> $a['count']; });
		$top_genres = array_slice(array_keys($genre_counts), 0, $rows, true);

		ob_start();
		echo '<div class="lh-recommendations">';

		foreach ($top_genres as $genre_id) {
			$source_vid = $source_videos[$genre_id];
			$source_title = get_the_title($source_vid);
			$genre = get_term($genre_id, self::TAX_GENRE);

			$query = new WP_Query([
				'post_type' => self::CPT,
				'post_status' => 'publish',
				'posts_per_page' => $count,
				'post__not_in' => $recent_videos,
				'tax_query' => [[
					'taxonomy' => self::TAX_GENRE,
					'field' => 'term_id',
					'terms' => [$genre_id],
				]],
				'orderby' => 'rand',
			]);

			if (!$query->have_posts()) continue;

			echo '<div class="lh-recommendations__row">';
			echo '<h3 class="lh-recommendations__title">' . sprintf(esc_html(self::t('because_you_watched')), '<span>' . esc_html($source_title) . '</span>') . '</h3>';
			echo '<div class="lh-catalog">';

			while ($query->have_posts()) {
				$query->the_post();
				$id = get_the_ID();
				$thumb = self::get_localized_poster_url($id, 'w300') ?: '';
				$localized = self::get_localized_video_data($id);
				$title = $localized['title'] ?: get_the_title();
				echo '<a class="lh-card" href="' . esc_url(get_permalink()) . '">';
				echo '<div class="lh-card__img" style="background-image:url(' . esc_url($thumb) . ')"></div>';
				echo '<div class="lh-card__title">' . esc_html($title) . '</div>';
				echo '</a>';
			}
			wp_reset_postdata();

			echo '</div></div>';
		}

		echo '</div>';
		return ob_get_clean();
	}

	public static function ajax_rate_video() {
		$user_id = get_current_user_id();
		if (!$user_id) wp_send_json_error('Login required');

		$video_id = intval($_POST['video_id'] ?? 0);
		$rating = intval($_POST['rating'] ?? 0);
		if (!$video_id || $rating < 1 || $rating > 5) wp_send_json_error('Invalid data');

		$ratings = get_post_meta($video_id, '_lh_ratings', true) ?: [];
		$ratings[$user_id] = $rating;
		update_post_meta($video_id, '_lh_ratings', $ratings);

		$avg = array_sum($ratings) / count($ratings);
		update_post_meta($video_id, '_lh_rating_avg', round($avg, 1));
		update_post_meta($video_id, '_lh_rating_count', count($ratings));

		wp_send_json_success(['average' => round($avg, 1), 'count' => count($ratings), 'user_rating' => $rating]);
	}

	public static function ajax_toggle_favorite() {
		$user_id = get_current_user_id();
		if (!$user_id) wp_send_json_error('Login required');

		$video_id = intval($_POST['video_id'] ?? 0);
		if (!$video_id) wp_send_json_error('Invalid video');

		$favorites = get_user_meta($user_id, '_lh_favorites', true) ?: [];
		$key = array_search($video_id, $favorites);

		if ($key !== false) {
			unset($favorites[$key]);
			$favorites = array_values($favorites);
			$is_favorite = false;
		} else {
			$favorites[] = $video_id;
			$is_favorite = true;
		}

		update_user_meta($user_id, '_lh_favorites', $favorites);
		wp_send_json_success(['is_favorite' => $is_favorite]);
	}

	public static function ajax_update_watch_progress() {
		$user_id = get_current_user_id();
		if (!$user_id) wp_send_json_error('Login required');

		$video_id = intval($_POST['video_id'] ?? 0);
		$progress = floatval($_POST['progress'] ?? 0);
		$duration = floatval($_POST['duration'] ?? 0);
		if (!$video_id) wp_send_json_error('Invalid video');

		$history = get_user_meta($user_id, '_lh_watch_history', true) ?: [];
		$history[$video_id] = [
			'progress' => $progress,
			'duration' => $duration,
			'percent' => $duration > 0 ? round(($progress / $duration) * 100) : 0,
			'updated' => time(),
		];

		uasort($history, function($a, $b) { return $b['updated'] - $a['updated']; });
		$history = array_slice($history, 0, 50, true);

		update_user_meta($user_id, '_lh_watch_history', $history);
		wp_send_json_success(['saved' => true]);
	}

	public static function shortcode_favorites($atts) {
		$user_id = get_current_user_id();
		if (!$user_id) {
			return '<div class="lh-account-page lh-account-page--login">
				<div class="lh-account-page__icon"><svg width="48" height="48" viewBox="0 0 24 24" fill="none"><path d="M19 21L12 16L5 21V5C5 4.46957 5.21071 3.96086 5.58579 3.58579C5.96086 3.21071 6.46957 3 7 3H17C17.5304 3 18.0391 3.21071 18.4142 3.58579C18.7893 3.96086 19 4.46957 19 5V21Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
				<p class="lh-account-page__message">' . esc_html(self::t('login_required')) . '</p>
				<a href="' . esc_url(wp_login_url(get_permalink())) . '" class="lh-btn lh-btn--primary">' . esc_html(self::t('sign_in')) . '</a>
			</div>';
		}

		$favorites = get_user_meta($user_id, '_lh_favorites', true) ?: [];
		
		ob_start();
		?>
		<div class="lh-account-page">
			<div class="lh-account-page__header">
				<div class="lh-account-page__icon"><svg width="32" height="32" viewBox="0 0 24 24" fill="none"><path d="M19 21L12 16L5 21V5C5 4.46957 5.21071 3.96086 5.58579 3.58579C5.96086 3.21071 6.46957 3 7 3H17C17.5304 3 18.0391 3.21071 18.4142 3.58579C18.7893 3.96086 19 4.46957 19 5V21Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
				<h2 class="lh-account-page__title"><?php echo esc_html(self::t('my_list')); ?></h2>
			</div>
			
			<?php if (empty($favorites)): ?>
				<div class="lh-account-page__empty">
					<p><?php echo esc_html(self::t('no_favorites')); ?></p>
				</div>
			<?php else: 
				$query = new WP_Query([
					'post_type' => self::CPT,
					'post__in' => $favorites,
					'orderby' => 'post__in',
					'posts_per_page' => -1,
				]);
			?>
				<div class="lh-account-page__grid">
					<?php while ($query->have_posts()): $query->the_post(); 
						$vid_id = get_the_ID();
						$thumb = self::get_localized_poster_url($vid_id, 'w300') ?: '';
						$loc = self::get_localized_video_data($vid_id);
						$vid_title = $loc['title'] ?: get_the_title();
					?>
					<a class="lh-video-card" href="<?php echo esc_url(get_permalink()); ?>">
						<div class="lh-video-card__poster">
							<?php if ($thumb): ?>
								<img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($vid_title); ?>">
							<?php else: ?>
								<div class="lh-video-card__placeholder"></div>
							<?php endif; ?>
						</div>
						<h3 class="lh-video-card__title"><?php echo esc_html($vid_title); ?></h3>
					</a>
					<?php endwhile; wp_reset_postdata(); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_history($atts) {
		$user_id = get_current_user_id();
		if (!$user_id) {
			return '<div class="lh-account-page lh-account-page--login">
				<div class="lh-account-page__icon"><svg width="48" height="48" viewBox="0 0 24 24" fill="none"><path d="M12 8V12L15 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/></svg></div>
				<p class="lh-account-page__message">' . esc_html(self::t('login_required')) . '</p>
				<a href="' . esc_url(wp_login_url(get_permalink())) . '" class="lh-btn lh-btn--primary">' . esc_html(self::t('sign_in')) . '</a>
			</div>';
		}

		$history = get_user_meta($user_id, '_lh_watch_history', true) ?: [];
		
		ob_start();
		?>
		<div class="lh-account-page">
			<div class="lh-account-page__header">
				<div class="lh-account-page__icon"><svg width="32" height="32" viewBox="0 0 24 24" fill="none"><path d="M12 8V12L15 15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/></svg></div>
				<h2 class="lh-account-page__title"><?php echo esc_html(self::t('watch_history')); ?></h2>
			</div>
			
			<?php if (empty($history)): ?>
				<div class="lh-account-page__empty">
					<p><?php echo esc_html(self::t('no_history')); ?></p>
				</div>
			<?php else: 
				$video_ids = array_keys($history);
				$query = new WP_Query([
					'post_type' => self::CPT,
					'post__in' => $video_ids,
					'orderby' => 'post__in',
					'posts_per_page' => 20,
				]);
			?>
				<div class="lh-account-page__grid">
					<?php while ($query->have_posts()): $query->the_post(); 
						$id = get_the_ID();
						$thumb = self::get_localized_poster_url($id, 'w300') ?: '';
						$loc = self::get_localized_video_data($id);
						$vid_title = $loc['title'] ?: get_the_title();
						$percent = isset($history[$id]['percent']) ? $history[$id]['percent'] : 0;
					?>
					<a class="lh-video-card" href="<?php echo esc_url(get_permalink()); ?>">
						<div class="lh-video-card__poster">
							<?php if ($thumb): ?>
								<img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($vid_title); ?>">
							<?php else: ?>
								<div class="lh-video-card__placeholder"></div>
							<?php endif; ?>
							<div class="lh-video-card__progress-bar">
								<div class="lh-video-card__progress" style="width:<?php echo intval($percent); ?>%"></div>
							</div>
						</div>
						<h3 class="lh-video-card__title"><?php echo esc_html($vid_title); ?></h3>
					</a>
					<?php endwhile; wp_reset_postdata(); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_help($atts) {
		$support_email = get_option('lh_streaming_support_email', get_option('admin_email'));
		
		ob_start();
		?>
		<div class="lh-help">
			<h1 class="lh-help__title"><?php echo esc_html(self::t('help_title')); ?></h1>
			<p class="lh-help__intro"><?php echo esc_html(self::t('help_intro')); ?></p>

			<div class="lh-help__sections">
				<section class="lh-help__section">
					<h2 class="lh-help__section-title"><?php echo esc_html(self::t('faq_getting_started')); ?></h2>
					<div class="lh-help__faq">
						<details class="lh-help__item">
							<summary class="lh-help__question"><?php echo esc_html(self::t('faq_how_to_watch')); ?></summary>
							<p class="lh-help__answer"><?php echo esc_html(self::t('faq_how_to_watch_answer')); ?></p>
						</details>
						<details class="lh-help__item">
							<summary class="lh-help__question"><?php echo esc_html(self::t('faq_create_account')); ?></summary>
							<p class="lh-help__answer"><?php echo esc_html(self::t('faq_create_account_answer')); ?></p>
						</details>
					</div>
				</section>

				<section class="lh-help__section">
					<h2 class="lh-help__section-title"><?php echo esc_html(self::t('faq_subscription')); ?></h2>
					<div class="lh-help__faq">
						<details class="lh-help__item">
							<summary class="lh-help__question"><?php echo esc_html(self::t('faq_cancel')); ?></summary>
							<p class="lh-help__answer"><?php echo esc_html(self::t('faq_cancel_answer')); ?></p>
						</details>
						<details class="lh-help__item">
							<summary class="lh-help__question"><?php echo esc_html(self::t('faq_payment')); ?></summary>
							<p class="lh-help__answer"><?php echo esc_html(self::t('faq_payment_answer')); ?></p>
						</details>
					</div>
				</section>

				<section class="lh-help__section">
					<h2 class="lh-help__section-title"><?php echo esc_html(self::t('faq_technical')); ?></h2>
					<div class="lh-help__faq">
						<details class="lh-help__item">
							<summary class="lh-help__question"><?php echo esc_html(self::t('faq_video_not_playing')); ?></summary>
							<p class="lh-help__answer"><?php echo esc_html(self::t('faq_video_not_playing_answer')); ?></p>
						</details>
					</div>
				</section>

				<section class="lh-help__section lh-help__section--contact">
					<h2 class="lh-help__section-title"><?php echo esc_html(self::t('faq_contact')); ?></h2>
					<p class="lh-help__contact-text"><?php echo esc_html(self::t('faq_contact_answer')); ?></p>
					<p class="lh-help__contact-email">
						<a href="mailto:<?php echo esc_attr($support_email); ?>" class="lh-btn lh-btn--primary">
							<?php echo esc_html($support_email); ?>
						</a>
					</p>
				</section>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_contact($atts) {
		$support_email = get_option('lh_streaming_support_email', get_option('admin_email'));
		$contact_email = get_option('lh_streaming_contact_email', get_option('admin_email'));
		$billing_email = get_option('lh_streaming_billing_email', get_option('admin_email'));
		
		ob_start();
		?>
		<div class="lh-contact">
			<h1 class="lh-contact__title"><?php echo esc_html(self::t('contact_title')); ?></h1>
			<p class="lh-contact__intro"><?php echo esc_html(self::t('contact_intro')); ?></p>

			<div class="lh-contact__container">
				<form class="lh-contact__form" id="lh-contact-form" method="post" data-contact-email="<?php echo esc_attr($contact_email); ?>">
					<?php wp_nonce_field('lh_contact_form', 'lh_contact_nonce'); ?>
					<input type="hidden" name="lh_contact_time" value="<?php echo esc_attr(time()); ?>">
					
					<!-- Honeypot field - hidden from users, bots will fill it -->
					<div class="lh-contact__hp" aria-hidden="true">
						<label for="contact-website">Website</label>
						<input type="text" id="contact-website" name="contact_website" tabindex="-1" autocomplete="off">
					</div>
					
					<div class="lh-contact__field">
						<label for="contact-name" class="lh-contact__label"><?php echo esc_html(self::t('contact_name')); ?> *</label>
						<input type="text" id="contact-name" name="contact_name" class="lh-contact__input" required minlength="2" maxlength="100" pattern="[A-Za-zÀ-ÿ\s\-']+" title="<?php echo esc_attr(self::t('contact_name_hint') ?: 'Letters, spaces, hyphens only'); ?>">
					</div>

					<div class="lh-contact__field">
						<label for="contact-email" class="lh-contact__label"><?php echo esc_html(self::t('contact_email')); ?> *</label>
						<input type="email" id="contact-email" name="contact_email" class="lh-contact__input" required pattern="[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}" title="<?php echo esc_attr(self::t('contact_email_hint') ?: 'Please enter a valid email address'); ?>">
					</div>

					<div class="lh-contact__field">
						<label for="contact-subject" class="lh-contact__label"><?php echo esc_html(self::t('contact_subject')); ?> *</label>
						<select id="contact-subject" name="contact_subject" class="lh-contact__select" required>
							<option value=""><?php echo esc_html(self::t('contact_subject_select') ?: '-- Please select --'); ?></option>
							<option value="general"><?php echo esc_html(self::t('contact_subject_general') ?: 'General Inquiry'); ?></option>
							<option value="technical"><?php echo esc_html(self::t('contact_subject_technical') ?: 'Technical Support'); ?></option>
							<option value="billing"><?php echo esc_html(self::t('contact_subject_billing') ?: 'Billing Question'); ?></option>
							<option value="subscription"><?php echo esc_html(self::t('contact_subject_subscription') ?: 'Subscription Help'); ?></option>
							<option value="feedback"><?php echo esc_html(self::t('contact_subject_feedback') ?: 'Feedback / Suggestion'); ?></option>
							<option value="partnership"><?php echo esc_html(self::t('contact_subject_partnership') ?: 'Partnership / Business'); ?></option>
							<option value="other"><?php echo esc_html(self::t('contact_subject_other') ?: 'Other'); ?></option>
						</select>
					</div>

					<div class="lh-contact__field">
						<label for="contact-message" class="lh-contact__label"><?php echo esc_html(self::t('contact_message')); ?> *</label>
						<textarea id="contact-message" name="contact_message" class="lh-contact__textarea" rows="6" required minlength="10" maxlength="5000" placeholder="<?php echo esc_attr(self::t('contact_message_placeholder') ?: 'Please describe your question or issue...'); ?>"></textarea>
						<span class="lh-contact__char-count"><span id="contact-char-count">0</span>/5000</span>
					</div>

					<div class="lh-contact__field lh-contact__field--checkbox">
						<label class="lh-contact__checkbox-label">
							<input type="checkbox" name="contact_privacy" required>
							<span><?php echo sprintf(esc_html(self::t('contact_privacy_agree') ?: 'I agree to the %s'), '<a href="/privacy/" target="_blank">' . esc_html(self::t('privacy_policy') ?: 'Privacy Policy') . '</a>'); ?></span>
						</label>
					</div>

					<button type="submit" class="lh-contact__submit lh-btn lh-btn--primary">
						<span class="lh-contact__submit-text"><?php echo esc_html(self::t('contact_send')); ?></span>
						<span class="lh-contact__submit-loading" style="display:none;">
							<svg class="lh-spinner" width="20" height="20" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-dasharray="31.4 31.4" stroke-linecap="round"><animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur="1s" repeatCount="indefinite"/></circle></svg>
						</span>
					</button>
					<div class="lh-contact__message" id="lh-contact-message" style="display:none;"></div>
				</form>

				<div class="lh-contact__info">
					<h2 class="lh-contact__info-title"><?php echo esc_html(self::t('contact_info_title')); ?></h2>
					<div class="lh-contact__info-item">
						<span class="lh-contact__info-label"><?php echo esc_html(self::t('contact_email_label')); ?>:</span>
						<a href="mailto:<?php echo esc_attr($support_email); ?>" class="lh-contact__info-link"><?php echo esc_html($support_email); ?></a>
					</div>
					<?php if ($billing_email !== $support_email): ?>
					<div class="lh-contact__info-item">
						<span class="lh-contact__info-label">Billing:</span>
						<a href="mailto:<?php echo esc_attr($billing_email); ?>" class="lh-contact__info-link"><?php echo esc_html($billing_email); ?></a>
					</div>
					<?php endif; ?>
					<p class="lh-contact__response-time"><?php echo esc_html(self::t('contact_response_time')); ?></p>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_privacy($atts) {
		// Ensure table exists
		self::create_legal_pages_table();
		
		$page = self::get_legal_page('privacy');
		if (!$page) {
			return '<p>Privacy Policy not found.</p>';
		}
		
		ob_start();
		?>
		<div class="lh-legal">
			<h1 class="lh-legal__title"><?php echo esc_html($page->title); ?></h1>
			<p class="lh-legal__updated"><?php echo esc_html(self::t('last_updated')); ?>: <?php echo date_i18n(get_option('date_format'), strtotime($page->updated_at)); ?></p>
			<div class="lh-legal__content">
				<?php echo wp_kses_post($page->content); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_terms($atts) {
		// Ensure table exists
		self::create_legal_pages_table();
		
		$page = self::get_legal_page('terms');
		if (!$page) {
			return '<p>Terms of Service not found.</p>';
		}
		
		ob_start();
		?>
		<div class="lh-legal">
			<h1 class="lh-legal__title"><?php echo esc_html($page->title); ?></h1>
			<p class="lh-legal__updated"><?php echo esc_html(self::t('last_updated')); ?>: <?php echo date_i18n(get_option('date_format'), strtotime($page->updated_at)); ?></p>
			<div class="lh-legal__content">
				<?php echo wp_kses_post($page->content); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function shortcode_about($atts) {
		// Ensure table exists
		self::create_legal_pages_table();
		
		$page = self::get_legal_page('about');
		$company_name = get_option('lh_streaming_company_name', 'IMH Group, Inc.');
		$company_address = get_option('lh_streaming_company_address', '8 The Green Ste B, Dover, DE 19901, USA');
		
		ob_start();
		?>
		<div class="lh-legal lh-about">
			<h1 class="lh-legal__title"><?php echo $page ? esc_html($page->title) : esc_html(self::t('about')); ?></h1>

			<section class="lh-legal__section lh-about__company">
				<p class="lh-about__company-name"><strong><?php echo esc_html($company_name); ?></strong></p>
				<p class="lh-about__company-address"><?php echo nl2br(esc_html($company_address)); ?></p>
			</section>

			<?php if ($page) : ?>
			<div class="lh-legal__content">
				<?php echo wp_kses_post($page->content); ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function create_analytics_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_analytics';
		if (get_option('lh_analytics_table_version') === '1.0') return;

		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS $table (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			video_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED DEFAULT 0,
			event_type VARCHAR(50) NOT NULL,
			watch_time INT DEFAULT 0,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			ip_hash VARCHAR(64),
			user_agent VARCHAR(255),
			INDEX idx_video (video_id),
			INDEX idx_date (created_at)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
		update_option('lh_analytics_table_version', '1.0');
		
		// Create currency rates table
		self::create_currency_rates_table();
		
		// Create legal pages table
		self::create_legal_pages_table();
		
		// Create WordPress pages for footer
		self::create_footer_pages();
	}
	
	/**
	 * Create legal pages table with multilingual content
	 */
	public static function create_legal_pages_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_legal_pages';
		if (get_option('lh_legal_pages_version') === '2.8') return;
		
		$charset = $wpdb->get_charset_collate();
		$wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
			id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			page_key VARCHAR(50) NOT NULL,
			language VARCHAR(5) NOT NULL,
			title VARCHAR(255) NOT NULL,
			content LONGTEXT NOT NULL,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			UNIQUE KEY page_lang (page_key, language),
			INDEX idx_key (page_key),
			INDEX idx_lang (language)
		) {$charset}");
		
		// Insert default content for all pages and languages
		self::insert_default_legal_pages();
		
		update_option('lh_legal_pages_version', '2.8');
	}
	
	/**
	 * Insert default legal page content
	 * 
	 * Loads seed data from includes/legal-pages-seed.php and includes/contact-pages.php
	 */
	public static function insert_default_legal_pages() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_legal_pages';
		$site_name = get_bloginfo('name');
		$company_name = get_option('lh_streaming_company_name', 'IMH Group, Inc.');
		$company_address = get_option('lh_streaming_company_address', '8 The Green Ste B, Dover, DE 19901, USA');
		$support_email = get_option('lh_streaming_support_email', get_option('admin_email'));
		
		// Load seed data from separate file
		require_once LH_STREAMING_PLUGIN_DIR . 'includes/legal-pages-seed.php';
		$pages = lh_get_legal_pages_seed($site_name, $company_name, $company_address, $support_email);
		
		// Add contact pages from separate file
		require_once LH_STREAMING_PLUGIN_DIR . 'includes/contact-pages.php';
		$contact_pages = lh_get_contact_pages($support_email, $company_name, $company_address);
		$pages = array_merge($pages, $contact_pages);
		
		foreach ($pages as $page) {
			$wpdb->query($wpdb->prepare(
				"INSERT INTO {$table} (page_key, language, title, content) 
				VALUES (%s, %s, %s, %s) 
				ON DUPLICATE KEY UPDATE title = VALUES(title), content = VALUES(content)",
				$page[0], $page[1], $page[2], $page[3]
			));
		}
	}

	/**
	 * LEGACY: Original seed data moved to includes/legal-pages-seed.php
	 * The following large array has been removed to reduce file size.
	 * See git history for original content if needed.
	 */

	// =========================================================================
	// REMOVED ~4300 lines of hardcoded legal page content
	// Now loaded dynamically from includes/legal-pages-seed.php
	// =========================================================================

	/**
	 * Placeholder to maintain line references - DO NOT REMOVE
	 * This comment block replaces the removed seed data array.
	 */
	private static function _legacy_seed_data_removed() {
		// Terms, Privacy, About pages for 50+ languages were here
		// Now in includes/legal-pages-seed.php
		return null;
	}

	// LEGACY CONTENT REMOVED - START MARKER
	// The following content was removed during refactoring:
	// - Terms of Service in 50+ languages
	// - Privacy Policy in 50+ languages  
	// - About Us in 50+ languages
	// Total: ~4300 lines moved to includes/legal-pages-seed.php
	// LEGACY CONTENT REMOVED - END MARKER

	/**
	 * Get legal page content from database
	 * 
	 * @deprecated Use LH_Legal_Pages::get_page() instead
	 */
	public static function get_legal_page($page_key, $lang = null) {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_legal_pages';
		
		if ($lang === null) {
			$lang = self::get_current_language();
		}
		
		// Try requested language first
		$page = $wpdb->get_row($wpdb->prepare(
			"SELECT * FROM {$table} WHERE page_key = %s AND language = %s",
			$page_key, $lang
		));
		
		// Fallback to English
		if (!$page && $lang !== 'en') {
			$page = $wpdb->get_row($wpdb->prepare(
				"SELECT * FROM {$table} WHERE page_key = %s AND language = 'en'",
				$page_key
			));
		}
		
		return $page;
	}

	// SKIP TO: create_footer_pages (next function after removed content)
	// Line numbers will shift after this edit

	/**
	 * Temporary: Keep old array structure reference
	 * @internal For backwards compatibility during transition
	 */
	private static $_seed_data_migrated = true;

	// END OF REFACTORED SECTION
	// Original content from lines 9756-14088 has been moved
	// New location: includes/legal-pages-seed.php

	/**
	 * IMPORTANT: The next function (create_footer_pages) follows
	 * DO NOT add code between this marker and create_footer_pages
	 */

	// === REFACTORING MARKER: SEED DATA ENDS HERE ===

	/**
	 * Placeholder for removed content - maintains structure
	 */
	private static function __placeholder_for_removed_seed_data() {
		// This function exists only to maintain file structure
		// The actual seed data is now in includes/legal-pages-seed.php
		// Approximately 4300 lines of content were removed
		//
		// Languages included:
		// en, de, fr, es, it, pt, ja, zh, zh-TW, ru, hi, nl, pl, ko, id,
		// ar, he, ms, af, th, sv, fil, no, fi, da, tr, el, bn, vi, uk,
		// ca, ro, cs, hu, fa, sw, ta, sr, hr, et, lt, lv, sk, sl, bg,
		// am, ha, mr, te, ur, pa, lb
		//
		// Page types: terms, privacy, about
		return null;
	}

	// =========================================================================
	// END OF REMOVED SEED DATA SECTION
	// The create_footer_pages function should follow immediately
	// =========================================================================

	/**
	 * NEXT FUNCTION: create_footer_pages
	 * If you see duplicate function errors, the edit did not complete properly
	 */

	// Marker for sed/grep operations during future refactoring
	// SEED_DATA_SECTION_END

	/**
	 * Create WordPress pages for footer links
	 */
	public static function create_footer_pages() {
		// Version 1.4 - force recreate login/register pages
		if (get_option('lh_footer_pages_created') === '1.4') return;
		
		$pages = [
			['about', 'About Us', '[lh_about]'],
			['privacy', 'Privacy Policy', '[lh_privacy]'],
			['terms', 'Terms of Service', '[lh_terms]'],
			['contact', 'Contact', '[lh_contact]'],
			['help', 'Help Center', '[lh_help]'],
			['login', 'Sign In', '[lh_login]'],
			['register', 'Create Account', '[lh_register]'],
		];
		
		foreach ($pages as $page_data) {
			$existing = get_page_by_path($page_data[0]);
			if (!$existing) {
				$post_id = wp_insert_post([
					'post_title' => $page_data[1],
					'post_name' => $page_data[0],
					'post_content' => $page_data[2],
					'post_status' => 'publish',
					'post_type' => 'page',
					'post_author' => 1,
				]);
				if (is_wp_error($post_id)) {
					error_log('LH Streaming: Failed to create page ' . $page_data[0] . ': ' . $post_id->get_error_message());
				}
			}
		}
		
		// Flush rewrite rules to make new pages accessible
		flush_rewrite_rules();
		
		update_option('lh_footer_pages_created', '1.4');
	}
	
	public static function create_currency_rates_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_currency_rates';
		// Version 1.5 adds marketing price columns
		$current_version = get_option('lh_currency_rates_version', '0');
		
		// Add marketing price columns if upgrading from older version
		if (version_compare($current_version, '1.5', '<') && version_compare($current_version, '1.0', '>=')) {
			$wpdb->query("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS price_monthly DECIMAL(10,2) NULL AFTER exchange_rate");
			$wpdb->query("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS price_yearly DECIMAL(10,2) NULL AFTER price_monthly");
			self::insert_marketing_prices();
			update_option('lh_currency_rates_version', '1.5');
			return;
		}
		
		if (version_compare($current_version, '1.5', '>=')) return;

		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE IF NOT EXISTS $table (
			id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			currency_code VARCHAR(3) NOT NULL UNIQUE,
			currency_name VARCHAR(50) NOT NULL,
			exchange_rate DECIMAL(12,6) NOT NULL DEFAULT 1.000000,
			price_monthly DECIMAL(10,2) NULL,
			price_yearly DECIMAL(10,2) NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			INDEX idx_code (currency_code),
			INDEX idx_active (is_active)
		) $charset;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta($sql);
		
		// Insert default rates (approximate, should be updated regularly)
		// All Wise-supported currencies with exchange rates to EUR
		$default_rates = [
			// Major currencies
			['EUR', 'Euro', 1.00],
			['USD', 'US Dollar', 1.08],
			['GBP', 'British Pound', 0.86],
			['JPY', 'Japanese Yen', 162.00],
			['CNY', 'Chinese Yuan', 7.80],
			['AUD', 'Australian Dollar', 1.65],
			['CAD', 'Canadian Dollar', 1.47],
			['CHF', 'Swiss Franc', 0.94],
			
			// European currencies
			['SEK', 'Swedish Krona', 11.50],
			['NOK', 'Norwegian Krone', 11.80],
			['DKK', 'Danish Krone', 7.46],
			['PLN', 'Polish Zloty', 4.32],
			['CZK', 'Czech Koruna', 25.20],
			['HUF', 'Hungarian Forint', 395.00],
			['RON', 'Romanian Leu', 4.97],
			['BGN', 'Bulgarian Lev', 1.96],
			['UAH', 'Ukrainian Hryvnia', 40.00],
			['TRY', 'Turkish Lira', 35.00],
			
			// Asia-Pacific currencies
			['HKD', 'Hong Kong Dollar', 8.45],
			['SGD', 'Singapore Dollar', 1.45],
			['NZD', 'New Zealand Dollar', 1.78],
			['KRW', 'South Korean Won', 1450.00],
			['TWD', 'Taiwan Dollar', 34.50],
			['THB', 'Thai Baht', 38.00],
			['MYR', 'Malaysian Ringgit', 4.80],
			['IDR', 'Indonesian Rupiah', 17000.00],
			['PHP', 'Philippine Peso', 60.00],
			['VND', 'Vietnamese Dong', 26500.00],
			['INR', 'Indian Rupee', 90.00],
			['PKR', 'Pakistani Rupee', 300.00],
			['BDT', 'Bangladeshi Taka', 118.00],
			['LKR', 'Sri Lankan Rupee', 350.00],
			['NPR', 'Nepalese Rupee', 144.00],
			
			// Middle East currencies
			['AED', 'UAE Dirham', 3.97],
			['SAR', 'Saudi Riyal', 4.05],
			['ILS', 'Israeli Shekel', 4.00],
			['QAR', 'Qatari Riyal', 3.93],
			['KWD', 'Kuwaiti Dinar', 0.33],
			['BHD', 'Bahraini Dinar', 0.41],
			['OMR', 'Omani Rial', 0.42],
			['JOD', 'Jordanian Dinar', 0.77],
			['EGP', 'Egyptian Pound', 33.50],
			
			// African currencies
			['ZAR', 'South African Rand', 19.50],
			['NGN', 'Nigerian Naira', 870.00],
			['KES', 'Kenyan Shilling', 165.00],
			['GHS', 'Ghanaian Cedi', 13.50],
			['TZS', 'Tanzanian Shilling', 2700.00],
			['UGX', 'Ugandan Shilling', 4100.00],
			['MAD', 'Moroccan Dirham', 10.80],
			['TND', 'Tunisian Dinar', 3.35],
			
			// South American currencies
			['BRL', 'Brazilian Real', 5.40],
			['MXN', 'Mexican Peso', 18.50],
			['ARS', 'Argentine Peso', 900.00],
			['CLP', 'Chilean Peso', 980.00],
			['COP', 'Colombian Peso', 4300.00],
			['PEN', 'Peruvian Sol', 4.00],
			['UYU', 'Uruguayan Peso', 42.00],
			
			// Other currencies
			['RUB', 'Russian Ruble', 98.00],
			['KZT', 'Kazakhstani Tenge', 490.00],
			['GEL', 'Georgian Lari', 2.90],
		];
		
		foreach ($default_rates as $rate) {
			$wpdb->query($wpdb->prepare(
				"INSERT INTO {$table} (currency_code, currency_name, exchange_rate, is_active) 
				VALUES (%s, %s, %f, 1) 
				ON DUPLICATE KEY UPDATE currency_name = VALUES(currency_name), exchange_rate = VALUES(exchange_rate)",
				$rate[0], $rate[1], $rate[2]
			));
		}
		
		update_option('lh_currency_rates_version', '1.5');
		
		// Insert marketing prices
		self::insert_marketing_prices();
	}
	
	/**
	 * Insert marketing prices for all currencies
	 * These are psychologically optimized prices, not calculated by exchange rate
	 */
	public static function insert_marketing_prices() {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_currency_rates';
		
		$marketing_prices = [
			// Major currencies
			'EUR' => [4.99, 49.99],
			'USD' => [5.99, 59.99],
			'GBP' => [4.49, 44.99],
			'CHF' => [5.49, 54.99],
			'CAD' => [7.99, 79.99],
			'AUD' => [8.99, 89.99],
			'NZD' => [9.99, 99.99],
			
			// Nordics
			'SEK' => [59, 599],
			'NOK' => [59, 599],
			'DKK' => [39, 399],
			
			// Eastern Europe
			'PLN' => [24.99, 249],
			'CZK' => [129, 1299],
			'HUF' => [1999, 19999],
			'RON' => [24.99, 249],
			
			// Asia
			'JPY' => [799, 7999],
			'CNY' => [39.99, 399],
			'HKD' => [49.99, 499],
			'SGD' => [7.99, 79.99],
			'TWD' => [179, 1799],
			'KRW' => [6999, 69999],
			'THB' => [199, 1999],
			'MYR' => [24.99, 249],
			'IDR' => [89999, 899999],
			'PHP' => [299, 2999],
			'VND' => [149000, 1490000],
			'INR' => [449, 4499],
			
			// Middle East
			'AED' => [24.99, 249],
			'SAR' => [24.99, 249],
			'ILS' => [19.99, 199],
			'QAR' => [24.99, 249],
			'KWD' => [1.99, 19.99],
			
			// Latin America
			'MXN' => [99, 999],
			'BRL' => [29.99, 299],
			'ARS' => [4999, 49999],
			'CLP' => [4999, 49999],
			'COP' => [24999, 249999],
			'PEN' => [24.99, 249],
			
			// Africa
			'ZAR' => [99, 999],
			'NGN' => [4999, 49999],
			'KES' => [799, 7999],
			'EGP' => [199, 1999],
			'MAD' => [59, 599],
			
			// Other
			'TRY' => [179, 1799],
			'UAH' => [249, 2499],
			'RUB' => [499, 4999],
		];
		
		foreach ($marketing_prices as $code => $prices) {
			$wpdb->update(
				$table,
				[
					'price_monthly' => $prices[0],
					'price_yearly' => $prices[1],
				],
				['currency_code' => $code],
				['%f', '%f'],
				['%s']
			);
		}
	}

	public static function ajax_track_view() {
		global $wpdb;
		$video_id = intval($_POST['video_id'] ?? 0);
		$event = sanitize_text_field($_POST['event'] ?? 'view');
		$watch_time = intval($_POST['watch_time'] ?? 0);

		if (!$video_id) wp_send_json_error('Invalid video');

		$table = $wpdb->prefix . 'lh_analytics';
		$wpdb->insert($table, [
			'video_id' => $video_id,
			'user_id' => get_current_user_id(),
			'event_type' => $event,
			'watch_time' => $watch_time,
			'ip_hash' => hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''),
			'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
		]);

		wp_send_json_success(['tracked' => true]);
	}

	public static function get_video_stats($video_id) {
		global $wpdb;
		$table = $wpdb->prefix . 'lh_analytics';

		$views = $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM $table WHERE video_id = %d AND event_type = 'view'",
			$video_id
		));

		$watch_time = $wpdb->get_var($wpdb->prepare(
			"SELECT SUM(watch_time) FROM $table WHERE video_id = %d",
			$video_id
		));

		return [
			'views' => intval($views),
			'watch_time' => intval($watch_time),
			'rating_avg' => floatval(get_post_meta($video_id, '_lh_rating_avg', true) ?: 0),
			'rating_count' => intval(get_post_meta($video_id, '_lh_rating_count', true) ?: 0),
		];
	}

	public static function render_analytics_widget($video_id) {
		$stats = self::get_video_stats($video_id);
		$user_id = get_current_user_id();
		$is_favorite = false;
		$user_rating = 0;

		if ($user_id) {
			$favorites = get_user_meta($user_id, '_lh_favorites', true) ?: [];
			$is_favorite = in_array($video_id, $favorites);
			$ratings = get_post_meta($video_id, '_lh_ratings', true) ?: [];
			$user_rating = $ratings[$user_id] ?? 0;
		}

		ob_start();
		?>
		<div class="lh-video-actions" data-video-id="<?php echo esc_attr($video_id); ?>">
			<div class="lh-rating">
				<span class="lh-rating__avg"><?php echo esc_html($stats['rating_avg']); ?></span>
				<span class="lh-rating__stars">
					<?php for ($i = 1; $i <= 5; $i++) : ?>
					<button class="lh-star <?php echo $i <= $user_rating ? 'active' : ''; ?>" data-rating="<?php echo $i; ?>">★</button>
					<?php endfor; ?>
				</span>
				<span class="lh-rating__count">(<?php echo esc_html($stats['rating_count']); ?>)</span>
			</div>
			<button class="lh-favorite <?php echo $is_favorite ? 'active' : ''; ?>">
				<?php echo $is_favorite ? '❤️' : '🤍'; ?> <span><?php esc_html_e('Favorite', 'lh-streaming'); ?></span>
			</button>
			<span class="lh-views"><?php echo esc_html(number_format($stats['views'])); ?> <?php esc_html_e('views', 'lh-streaming'); ?></span>
		</div>
		<?php
		return ob_get_clean();
	}
}

add_filter('lh_streaming_can_view', ['LH_Streaming_Plugin', 'stripe_paywall_check'], 20, 2);
add_action('save_post_lh_video', ['LH_Streaming_Plugin', 'save_tmdb_meta']);

LH_Streaming_Plugin::init();

// Plugin activation hook - flush rewrite rules for video sitemap
register_activation_hook(__FILE__, function() {
	// Register post types and taxonomies first
	LH_Streaming_Plugin::register_post_type();
	LH_Streaming_Plugin::register_taxonomy();
	
	// Add sitemap rewrite rules
	LH_Video_Sitemap::add_rewrite_rules();
	
	// Flush rewrite rules
	flush_rewrite_rules();
	
	// Create database tables if needed
	LH_Streaming_Plugin::create_analytics_table();
});

// Plugin deactivation hook
register_deactivation_hook(__FILE__, function() {
	flush_rewrite_rules();
});

// Legacy compatibility - classes are now in separate files:
// - LH_Streaming_SEO -> includes/class-lh-seo.php
// - LH_Streaming_Emails -> includes/class-lh-emails.php  
// - LH_Streaming_App_API -> includes/class-lh-app-api.php

// END OF FILE - Old inline classes removed and moved to includes/
