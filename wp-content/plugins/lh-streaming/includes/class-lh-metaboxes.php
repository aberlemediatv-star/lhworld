<?php
/**
 * LH Metaboxes
 * 
 * Handles video post metaboxes for sources, options, details, and TMDB data.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Metaboxes {
	
	const CPT = 'lh_video';
	const META_SOURCES = '_lh_streaming_sources';
	const META_VIDEO_TYPE = '_lh_streaming_video_type';
	const META_AVOD = '_lh_streaming_avod';
	const META_PAYWALL = '_lh_streaming_paywall';
	
	/**
	 * Video providers
	 */
	private static $providers = [
		'bunny_hls' => 'Bunny HLS (.m3u8)',
		'vimeo_token' => 'Vimeo (token/URL embed)',
		'youtube' => 'YouTube (embed)',
	];
	
	/**
	 * Initialize metabox hooks
	 */
	public static function init() {
		add_action('add_meta_boxes', [__CLASS__, 'register']);
		add_action('save_post_' . self::CPT, [__CLASS__, 'save'], 10, 3);
		add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
	}
	
	/**
	 * Register all metaboxes
	 */
	public static function register() {
		add_meta_box(
			'lh_streaming_sources',
			'Video Sources / Dubs',
			[__CLASS__, 'render_sources'],
			self::CPT,
			'normal',
			'high'
		);
		
		add_meta_box(
			'lh_streaming_options',
			'Video Options (AVOD / Paywall)',
			[__CLASS__, 'render_options'],
			self::CPT,
			'side',
			'default'
		);
		
		add_meta_box(
			'lh_streaming_tmdb',
			'TMDB Data Enrichment',
			[__CLASS__, 'render_tmdb'],
			self::CPT,
			'normal',
			'high'
		);
		
		add_meta_box(
			'lh_streaming_details',
			'Video Details (Cast, Country, Resolution, Languages)',
			[__CLASS__, 'render_details'],
			self::CPT,
			'normal',
			'default'
		);
	}
	
	/**
	 * Enqueue admin assets for metaboxes
	 */
	public static function enqueue_assets($hook) {
		global $post_type;
		if (($hook === 'post.php' || $hook === 'post-new.php') && $post_type === self::CPT) {
			wp_enqueue_script('lh-streaming-admin', plugins_url('assets/lh-admin.js', dirname(__FILE__)), ['jquery'], '0.1.0', true);
			wp_localize_script('lh-streaming-admin', 'LHAdmin', [
				'ajaxurl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('lh_tmdb_nonce'),
				'youtube_nonce' => wp_create_nonce('lh_youtube_nonce'),
			]);
		}
	}
	
	/**
	 * Get video sources
	 */
	public static function get_sources($post_id) {
		$raw = get_post_meta($post_id, self::META_SOURCES, true);
		if (!is_string($raw) || $raw === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : [];
	}
	
	/**
	 * Render sources metabox
	 */
	public static function render_sources($post) {
		wp_nonce_field('lh_streaming_save_sources', 'lh_streaming_sources_nonce');
		$sources = self::get_sources($post->ID);
		if (!is_array($sources)) {
			$sources = [];
		}
		
		if (count($sources) === 0) {
			$sources[] = ['language' => 'de', 'label' => 'Deutsch', 'provider' => 'bunny_hls', 'value' => '', 'brand' => ''];
		}
		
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
			foreach (self::$providers as $key => $name) {
				$selected = selected($provider, $key, false);
				echo '<option value="' . esc_attr($key) . '" ' . $selected . '>' . esc_html($name) . '</option>';
			}
			echo '</select></td>';
			echo '<td><input style="width: 100%" type="text" name="lh_streaming_sources[' . intval($idx) . '][value]" value="' . $value . '" placeholder="https://...m3u8 OR vimeo url/id OR youtube id" /></td>';
			echo '<td><input type="text" name="lh_streaming_sources[' . intval($idx) . '][brand]" value="' . esc_attr($brand) . '" placeholder="Powered by YouTube" /></td>';
			echo '</tr>';
		}
		
		echo '</tbody></table>';
		echo '<p><button type="button" class="button" id="lh-streaming-add-source">Add source</button></p>';
		echo '</div>';
		
		// Row template for JS
		$tpl_row = '<tr>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][language]" value="" placeholder="de" /></td>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][label]" value="" placeholder="Deutsch (Dub)" /></td>'
			. '<td><select name="lh_streaming_sources[__i__][provider]">'
			. implode('', array_map(function ($key) {
				return '<option value="' . esc_attr($key) . '">' . esc_html(self::$providers[$key]) . '</option>';
			}, array_keys(self::$providers)))
			. '</select></td>'
			. '<td><input style="width: 100%" type="text" name="lh_streaming_sources[__i__][value]" value="" placeholder="https://...m3u8 OR vimeo url/id OR youtube id" /></td>'
			. '<td><input type="text" name="lh_streaming_sources[__i__][brand]" value="" placeholder="Powered by YouTube" /></td>'
			. '</tr>';
		
		echo '<script type="text/javascript">window.LH_STREAMING_ROW_TPL = ' . wp_json_encode($tpl_row) . ';</script>';
	}
	
	/**
	 * Render options metabox
	 */
	public static function render_options($post) {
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
	
	/**
	 * Render details metabox
	 */
	public static function render_details($post) {
		$details = get_post_meta($post->ID, '_lh_video_details', true);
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
				</td>
			</tr>
			<tr>
				<th><label for="lh_audio_tracks">Audio Tracks</label></th>
				<td>
					<input type="text" name="lh_video_details[audio_tracks]" id="lh_audio_tracks" value="<?php echo esc_attr($audio_tracks); ?>" class="regular-text" placeholder="e.g. German, English, Japanese" />
				</td>
			</tr>
			<tr>
				<th><label for="lh_subtitle_tracks">Subtitle Tracks</label></th>
				<td>
					<input type="text" name="lh_video_details[subtitle_tracks]" id="lh_subtitle_tracks" value="<?php echo esc_attr($subtitle_tracks); ?>" class="regular-text" placeholder="e.g. German, English, French" />
				</td>
			</tr>
			<tr>
				<th><label for="lh_country">Country</label></th>
				<td>
					<input type="text" name="lh_video_details[country]" id="lh_country" value="<?php echo esc_attr($country); ?>" class="regular-text" placeholder="e.g. USA, Japan" />
				</td>
			</tr>
		</table>
		<?php
	}
	
	/**
	 * Render TMDB metabox
	 */
	public static function render_tmdb($post) {
		// Delegate to main plugin for now (complex with JS integration)
		if (method_exists('LH_Streaming_Plugin', 'render_tmdb_metabox')) {
			LH_Streaming_Plugin::render_tmdb_metabox($post);
		}
	}
	
	/**
	 * Save metabox data
	 */
	public static function save($post_id, $post, $update) {
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}
		
		if (!current_user_can('edit_post', $post_id)) {
			return;
		}
		
		// Save sources
		if (isset($_POST['lh_streaming_sources_nonce']) && wp_verify_nonce($_POST['lh_streaming_sources_nonce'], 'lh_streaming_save_sources')) {
			self::save_sources($post_id);
		}
		
		// Save options
		self::save_options($post_id);
		
		// Save details
		self::save_details($post_id);
	}
	
	/**
	 * Save sources
	 */
	private static function save_sources($post_id) {
		$sources = [];
		if (isset($_POST['lh_streaming_sources']) && is_array($_POST['lh_streaming_sources'])) {
			foreach ($_POST['lh_streaming_sources'] as $src) {
				if (!empty($src['value'])) {
					$sources[] = [
						'language' => sanitize_text_field($src['language'] ?? ''),
						'label' => sanitize_text_field($src['label'] ?? ''),
						'provider' => sanitize_text_field($src['provider'] ?? 'bunny_hls'),
						'value' => esc_url_raw($src['value'] ?? ''),
						'brand' => sanitize_text_field($src['brand'] ?? ''),
					];
				}
			}
		}
		update_post_meta($post_id, self::META_SOURCES, wp_json_encode($sources));
	}
	
	/**
	 * Save options
	 */
	private static function save_options($post_id) {
		if (isset($_POST['lh_streaming_video_type'])) {
			update_post_meta($post_id, self::META_VIDEO_TYPE, sanitize_text_field($_POST['lh_streaming_video_type']));
		}
		
		$avod = isset($_POST['lh_streaming_avod']) ? 'enabled' : '';
		update_post_meta($post_id, self::META_AVOD, $avod);
		
		if (isset($_POST['lh_streaming_paywall'])) {
			update_post_meta($post_id, self::META_PAYWALL, sanitize_text_field($_POST['lh_streaming_paywall']));
		}
	}
	
	/**
	 * Save details
	 */
	private static function save_details($post_id) {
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
}
