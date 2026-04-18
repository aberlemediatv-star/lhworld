<?php
/**
 * LH Streaming TMDB Local Cache
 * 
 * Caches TMDB images and metadata locally to reduce external requests
 * and improve page load times. Optional Bunny CDN integration.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_TMDB_Cache {
	
	const CACHE_DIR = 'lh-tmdb-cache';
	const IMAGE_SIZES = ['w185', 'w342', 'w500', 'w780', 'w1280', 'original'];
	const POSTER_SIZES = ['w185', 'w342', 'w500', 'w780'];
	const BACKDROP_SIZES = ['w780', 'w1280', 'original'];
	
	// Bunny CDN Settings
	const OPTION_BUNNY_ENABLED = 'lh_bunny_cdn_enabled';
	const OPTION_BUNNY_ZONE = 'lh_bunny_cdn_zone';
	const OPTION_BUNNY_API_KEY = 'lh_bunny_cdn_api_key';
	const OPTION_BUNNY_STORAGE_ZONE = 'lh_bunny_storage_zone';
	const OPTION_BUNNY_STORAGE_KEY = 'lh_bunny_storage_key';
	const OPTION_BUNNY_REGION = 'lh_bunny_storage_region';
	
	private static $upload_dir = null;
	private static $cache_url = null;
	private static $bunny_settings = null;
	
	/**
	 * Initialize the cache system
	 */
	public static function init() {
		// Create cache directory
		self::ensure_cache_dir();
		
		// Hook into video save to cache images
		add_action('save_post_lh_video', [__CLASS__, 'cache_video_images'], 20, 3);
		
		// Add admin menu for cache management
		add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
		
		// AJAX handlers
		add_action('wp_ajax_lh_cache_all_images', [__CLASS__, 'ajax_cache_all_images']);
		add_action('wp_ajax_lh_clear_image_cache', [__CLASS__, 'ajax_clear_cache']);
		add_action('wp_ajax_lh_cache_status', [__CLASS__, 'ajax_cache_status']);
		
		// Filter to use local images
		add_filter('lh_poster_url', [__CLASS__, 'get_local_poster_url'], 10, 3);
		add_filter('lh_backdrop_url', [__CLASS__, 'get_local_backdrop_url'], 10, 3);
		
		// Bunny CDN settings
		add_action('admin_init', [__CLASS__, 'register_bunny_settings']);
		add_action('wp_ajax_lh_bunny_sync', [__CLASS__, 'ajax_bunny_sync']);
		add_action('wp_ajax_lh_bunny_test', [__CLASS__, 'ajax_bunny_test']);
	}
	
	/**
	 * Get Bunny CDN settings
	 */
	private static function get_bunny_settings() {
		if (self::$bunny_settings === null) {
			self::$bunny_settings = [
				'enabled' => get_option(self::OPTION_BUNNY_ENABLED, false),
				'zone' => get_option(self::OPTION_BUNNY_ZONE, ''),
				'api_key' => get_option(self::OPTION_BUNNY_API_KEY, ''),
				'storage_zone' => get_option(self::OPTION_BUNNY_STORAGE_ZONE, ''),
				'storage_key' => get_option(self::OPTION_BUNNY_STORAGE_KEY, ''),
				'region' => get_option(self::OPTION_BUNNY_REGION, 'de'),
			];
		}
		return self::$bunny_settings;
	}
	
	/**
	 * Check if Bunny CDN is enabled and configured
	 */
	public static function is_bunny_enabled() {
		$settings = self::get_bunny_settings();
		return $settings['enabled'] && !empty($settings['zone']) && !empty($settings['storage_zone']);
	}
	
	/**
	 * Get Bunny CDN URL for an image
	 */
	public static function get_bunny_url($path) {
		$settings = self::get_bunny_settings();
		if (!self::is_bunny_enabled()) {
			return false;
		}
		return 'https://' . $settings['zone'] . '.b-cdn.net/' . ltrim($path, '/');
	}
	
	/**
	 * Get Bunny Storage API endpoint
	 */
	private static function get_bunny_storage_endpoint() {
		$settings = self::get_bunny_settings();
		$regions = [
			'de' => 'storage.bunnycdn.com',
			'ny' => 'ny.storage.bunnycdn.com',
			'la' => 'la.storage.bunnycdn.com',
			'sg' => 'sg.storage.bunnycdn.com',
			'syd' => 'syd.storage.bunnycdn.com',
			'uk' => 'uk.storage.bunnycdn.com',
			'se' => 'se.storage.bunnycdn.com',
			'br' => 'br.storage.bunnycdn.com',
			'jh' => 'jh.storage.bunnycdn.com',
		];
		return $regions[$settings['region']] ?? 'storage.bunnycdn.com';
	}
	
	/**
	 * Upload file to Bunny Storage
	 */
	public static function upload_to_bunny($local_path, $remote_path) {
		$settings = self::get_bunny_settings();
		
		if (empty($settings['storage_key']) || empty($settings['storage_zone'])) {
			return false;
		}
		
		if (!file_exists($local_path)) {
			return false;
		}
		
		$endpoint = self::get_bunny_storage_endpoint();
		$url = 'https://' . $endpoint . '/' . $settings['storage_zone'] . '/' . ltrim($remote_path, '/');
		
		$file_content = file_get_contents($local_path);
		
		$response = wp_remote_request($url, [
			'method' => 'PUT',
			'timeout' => 60,
			'headers' => [
				'AccessKey' => $settings['storage_key'],
				'Content-Type' => mime_content_type($local_path),
			],
			'body' => $file_content,
		]);
		
		if (is_wp_error($response)) {
			return false;
		}
		
		$code = wp_remote_retrieve_response_code($response);
		return $code >= 200 && $code < 300;
	}
	
	/**
	 * Delete file from Bunny Storage
	 */
	public static function delete_from_bunny($remote_path) {
		$settings = self::get_bunny_settings();
		
		if (empty($settings['storage_key']) || empty($settings['storage_zone'])) {
			return false;
		}
		
		$endpoint = self::get_bunny_storage_endpoint();
		$url = 'https://' . $endpoint . '/' . $settings['storage_zone'] . '/' . ltrim($remote_path, '/');
		
		$response = wp_remote_request($url, [
			'method' => 'DELETE',
			'timeout' => 30,
			'headers' => [
				'AccessKey' => $settings['storage_key'],
			],
		]);
		
		return !is_wp_error($response);
	}
	
	/**
	 * Register Bunny CDN settings
	 */
	public static function register_bunny_settings() {
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_ENABLED);
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_ZONE);
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_API_KEY);
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_STORAGE_ZONE);
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_STORAGE_KEY);
		register_setting('lh_tmdb_cache', self::OPTION_BUNNY_REGION);
	}
	
	/**
	 * Get upload directory info
	 */
	private static function get_upload_dir() {
		if (self::$upload_dir === null) {
			$upload = wp_upload_dir();
			self::$upload_dir = $upload['basedir'] . '/' . self::CACHE_DIR;
			self::$cache_url = $upload['baseurl'] . '/' . self::CACHE_DIR;
		}
		return self::$upload_dir;
	}
	
	/**
	 * Get cache URL
	 */
	private static function get_cache_url() {
		if (self::$cache_url === null) {
			self::get_upload_dir();
		}
		return self::$cache_url;
	}
	
	/**
	 * Ensure cache directory exists
	 */
	private static function ensure_cache_dir() {
		$dir = self::get_upload_dir();
		
		if (!file_exists($dir)) {
			wp_mkdir_p($dir);
			
			// Add index.php for security
			file_put_contents($dir . '/index.php', '<?php // Silence is golden');
			
			// Add .htaccess for caching
			$htaccess = "# LH TMDB Cache\n";
			$htaccess .= "<IfModule mod_expires.c>\n";
			$htaccess .= "ExpiresActive On\n";
			$htaccess .= "ExpiresByType image/jpeg \"access plus 1 year\"\n";
			$htaccess .= "ExpiresByType image/png \"access plus 1 year\"\n";
			$htaccess .= "ExpiresByType image/webp \"access plus 1 year\"\n";
			$htaccess .= "</IfModule>\n";
			$htaccess .= "<IfModule mod_headers.c>\n";
			$htaccess .= "Header set Cache-Control \"public, max-age=31536000, immutable\"\n";
			$htaccess .= "</IfModule>\n";
			file_put_contents($dir . '/.htaccess', $htaccess);
		}
		
		// Create subdirectories for sizes
		foreach (['posters', 'backdrops'] as $type) {
			$type_dir = $dir . '/' . $type;
			if (!file_exists($type_dir)) {
				wp_mkdir_p($type_dir);
			}
		}
	}
	
	/**
	 * Cache images when a video is saved
	 */
	public static function cache_video_images($post_id, $post = null, $update = false) {
		// Don't cache on autosave
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}
		
		$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
		if (empty($tmdb_data)) {
			return;
		}
		
		$tmdb = json_decode($tmdb_data, true);
		if (empty($tmdb)) {
			return;
		}
		
		// Cache poster
		if (!empty($tmdb['poster_path'])) {
			self::cache_image($tmdb['poster_path'], 'poster', $post_id);
		}
		
		// Cache backdrop
		if (!empty($tmdb['backdrop_path'])) {
			self::cache_image($tmdb['backdrop_path'], 'backdrop', $post_id);
		}
	}
	
	/**
	 * Cache a single image in multiple sizes
	 */
	public static function cache_image($path, $type = 'poster', $post_id = 0) {
		if (empty($path)) {
			return false;
		}
		
		$sizes = ($type === 'poster') ? self::POSTER_SIZES : self::BACKDROP_SIZES;
		$subdir = ($type === 'poster') ? 'posters' : 'backdrops';
		$base_url = 'https://image.tmdb.org/t/p/';
		$dir = self::get_upload_dir() . '/' . $subdir;
		
		// Extract filename from path
		$filename = basename($path);
		$cached_sizes = [];
		
		foreach ($sizes as $size) {
			$local_path = $dir . '/' . $size . '_' . $filename;
			
			// Skip if already cached
			if (file_exists($local_path)) {
				$cached_sizes[$size] = true;
				continue;
			}
			
			// Download image
			$remote_url = $base_url . $size . $path;
			$response = wp_remote_get($remote_url, [
				'timeout' => 30,
				'sslverify' => false,
			]);
			
			if (is_wp_error($response)) {
				continue;
			}
			
			$body = wp_remote_retrieve_body($response);
			if (empty($body)) {
				continue;
			}
			
			// Save locally
			file_put_contents($local_path, $body);
			$cached_sizes[$size] = true;
			
			// Convert to WebP if GD available
			if (function_exists('imagecreatefromjpeg')) {
				self::convert_to_webp($local_path);
			}
		}
		
		// Store cache info in post meta
		if ($post_id > 0 && !empty($cached_sizes)) {
			$cache_meta = get_post_meta($post_id, '_lh_tmdb_cache', true) ?: [];
			$cache_meta[$type] = [
				'path' => $path,
				'filename' => $filename,
				'sizes' => array_keys($cached_sizes),
				'cached_at' => time(),
			];
			update_post_meta($post_id, '_lh_tmdb_cache', $cache_meta);
		}
		
		return !empty($cached_sizes);
	}
	
	/**
	 * Convert image to WebP format
	 */
	private static function convert_to_webp($source_path) {
		if (!file_exists($source_path)) {
			return false;
		}
		
		$webp_path = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $source_path);
		
		// Skip if WebP already exists
		if (file_exists($webp_path)) {
			return true;
		}
		
		$info = getimagesize($source_path);
		if (!$info) {
			return false;
		}
		
		switch ($info['mime']) {
			case 'image/jpeg':
				$image = imagecreatefromjpeg($source_path);
				break;
			case 'image/png':
				$image = imagecreatefrompng($source_path);
				break;
			default:
				return false;
		}
		
		if (!$image) {
			return false;
		}
		
		// Save as WebP with 85% quality
		$result = imagewebp($image, $webp_path, 85);
		imagedestroy($image);
		
		return $result;
	}
	
	/**
	 * Get local poster URL (filter callback)
	 */
	public static function get_local_poster_url($url, $post_id, $size = 'w500') {
		return self::get_local_image_url($post_id, 'poster', $size, $url);
	}
	
	/**
	 * Get local backdrop URL (filter callback)
	 */
	public static function get_local_backdrop_url($url, $post_id, $size = 'w1280') {
		return self::get_local_image_url($post_id, 'backdrop', $size, $url);
	}
	
	/**
	 * Get local image URL if cached (with Bunny CDN support)
	 */
	public static function get_local_image_url($post_id, $type = 'poster', $size = 'w500', $fallback = '') {
		$cache_meta = get_post_meta($post_id, '_lh_tmdb_cache', true);
		
		if (empty($cache_meta[$type]['filename'])) {
			return $fallback;
		}
		
		$filename = $cache_meta[$type]['filename'];
		$subdir = ($type === 'poster') ? 'posters' : 'backdrops';
		$local_file = self::get_upload_dir() . '/' . $subdir . '/' . $size . '_' . $filename;
		
		// Check for WebP version first
		$webp_file = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $local_file);
		$webp_filename = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $filename);
		$use_webp = file_exists($webp_file);
		
		$final_filename = $use_webp ? $webp_filename : $filename;
		$final_path = $subdir . '/' . $size . '_' . $final_filename;
		
		// Use Bunny CDN if enabled and synced
		if (self::is_bunny_enabled()) {
			$bunny_synced = !empty($cache_meta[$type]['bunny_synced']);
			if ($bunny_synced) {
				return self::get_bunny_url($final_path);
			}
		}
		
		// Fallback to local
		if ($use_webp || file_exists($local_file)) {
			return self::get_cache_url() . '/' . $final_path;
		}
		
		return $fallback;
	}
	
	/**
	 * Get cached poster with srcset
	 */
	public static function get_poster_srcset($post_id) {
		$cache_meta = get_post_meta($post_id, '_lh_tmdb_cache', true);
		
		if (empty($cache_meta['poster']['filename'])) {
			return '';
		}
		
		$filename = $cache_meta['poster']['filename'];
		$srcset = [];
		
		foreach (self::POSTER_SIZES as $size) {
			$width = intval(substr($size, 1));
			$url = self::get_local_image_url($post_id, 'poster', $size);
			if ($url) {
				$srcset[] = $url . ' ' . $width . 'w';
			}
		}
		
		return implode(', ', $srcset);
	}
	
	/**
	 * Add admin menu
	 */
	public static function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=lh_video',
			'TMDB Cache',
			'TMDB Cache',
			'manage_options',
			'lh-tmdb-cache',
			[__CLASS__, 'render_admin_page']
		);
	}
	
	/**
	 * Render admin page
	 */
	public static function render_admin_page() {
		$stats = self::get_cache_stats();
		?>
		<div class="wrap">
			<h1>TMDB Image Cache</h1>
			
			<div class="card" style="max-width:600px;padding:20px;">
				<h2>Cache Status</h2>
				<table class="widefat" style="margin-bottom:20px;">
					<tr>
						<td><strong>Cached Posters</strong></td>
						<td><?php echo esc_html($stats['posters']); ?></td>
					</tr>
					<tr>
						<td><strong>Cached Backdrops</strong></td>
						<td><?php echo esc_html($stats['backdrops']); ?></td>
					</tr>
					<tr>
						<td><strong>Total Size</strong></td>
						<td><?php echo esc_html(size_format($stats['total_size'])); ?></td>
					</tr>
					<tr>
						<td><strong>Videos without Cache</strong></td>
						<td><?php echo esc_html($stats['uncached']); ?></td>
					</tr>
				</table>
				
				<p>
					<button type="button" class="button button-primary" id="lh-cache-all">
						Cache All Missing Images
					</button>
					<button type="button" class="button" id="lh-clear-cache">
						Clear All Cache
					</button>
				</p>
				
				<div id="lh-cache-progress" style="display:none;margin-top:20px;">
					<div class="progress-bar" style="background:#ddd;height:20px;border-radius:4px;">
						<div class="progress-fill" style="background:#0073aa;height:100%;width:0%;border-radius:4px;transition:width 0.3s;"></div>
					</div>
					<p class="progress-text" style="margin-top:10px;">Processing...</p>
				</div>
			</div>
			
			<div class="card" style="max-width:600px;padding:20px;margin-top:20px;">
				<h2>Bunny CDN Integration</h2>
				<?php 
				$bunny = self::get_bunny_settings();
				if (isset($_POST['lh_save_bunny']) && check_admin_referer('lh_bunny_settings')) {
					update_option(self::OPTION_BUNNY_ENABLED, !empty($_POST['bunny_enabled']));
					update_option(self::OPTION_BUNNY_ZONE, sanitize_text_field($_POST['bunny_zone'] ?? ''));
					update_option(self::OPTION_BUNNY_STORAGE_ZONE, sanitize_text_field($_POST['bunny_storage_zone'] ?? ''));
					update_option(self::OPTION_BUNNY_STORAGE_KEY, sanitize_text_field($_POST['bunny_storage_key'] ?? ''));
					update_option(self::OPTION_BUNNY_REGION, sanitize_text_field($_POST['bunny_region'] ?? 'de'));
					self::$bunny_settings = null;
					$bunny = self::get_bunny_settings();
					echo '<div class="notice notice-success"><p>Bunny CDN settings saved!</p></div>';
				}
				?>
				<form method="post">
					<?php wp_nonce_field('lh_bunny_settings'); ?>
					<table class="form-table">
						<tr>
							<th><label for="bunny_enabled">Enable Bunny CDN</label></th>
							<td>
								<input type="checkbox" name="bunny_enabled" id="bunny_enabled" value="1" <?php checked($bunny['enabled']); ?>>
								<p class="description">Serve images via Bunny CDN for faster global delivery</p>
							</td>
						</tr>
						<tr>
							<th><label for="bunny_zone">Pull Zone Name</label></th>
							<td>
								<input type="text" name="bunny_zone" id="bunny_zone" value="<?php echo esc_attr($bunny['zone']); ?>" class="regular-text" placeholder="your-zone-name">
								<p class="description">Your Bunny CDN pull zone name (e.g., "mysite" → mysite.b-cdn.net)</p>
							</td>
						</tr>
						<tr>
							<th><label for="bunny_storage_zone">Storage Zone Name</label></th>
							<td>
								<input type="text" name="bunny_storage_zone" id="bunny_storage_zone" value="<?php echo esc_attr($bunny['storage_zone']); ?>" class="regular-text" placeholder="your-storage-zone">
								<p class="description">Bunny Storage zone name for uploading files</p>
							</td>
						</tr>
						<tr>
							<th><label for="bunny_storage_key">Storage API Key</label></th>
							<td>
								<input type="password" name="bunny_storage_key" id="bunny_storage_key" value="<?php echo esc_attr($bunny['storage_key']); ?>" class="regular-text">
								<p class="description">Found in Bunny Dashboard → Storage → FTP & API Access</p>
							</td>
						</tr>
						<tr>
							<th><label for="bunny_region">Storage Region</label></th>
							<td>
								<select name="bunny_region" id="bunny_region">
									<option value="de" <?php selected($bunny['region'], 'de'); ?>>Germany (Falkenstein)</option>
									<option value="ny" <?php selected($bunny['region'], 'ny'); ?>>New York</option>
									<option value="la" <?php selected($bunny['region'], 'la'); ?>>Los Angeles</option>
									<option value="sg" <?php selected($bunny['region'], 'sg'); ?>>Singapore</option>
									<option value="syd" <?php selected($bunny['region'], 'syd'); ?>>Sydney</option>
									<option value="uk" <?php selected($bunny['region'], 'uk'); ?>>London</option>
									<option value="se" <?php selected($bunny['region'], 'se'); ?>>Stockholm</option>
									<option value="br" <?php selected($bunny['region'], 'br'); ?>>São Paulo</option>
									<option value="jh" <?php selected($bunny['region'], 'jh'); ?>>Johannesburg</option>
								</select>
							</td>
						</tr>
					</table>
					<p>
						<input type="submit" name="lh_save_bunny" class="button button-primary" value="Save Bunny Settings">
						<button type="button" class="button" id="lh-bunny-test">Test Connection</button>
						<?php if (self::is_bunny_enabled()): ?>
						<button type="button" class="button" id="lh-bunny-sync">Sync All to Bunny</button>
						<?php endif; ?>
					</p>
				</form>
				<div id="lh-bunny-status" style="margin-top:15px;"></div>
			</div>
			
			<div class="card" style="max-width:600px;padding:20px;margin-top:20px;">
				<h2>Benefits</h2>
				<ul style="list-style:disc;margin-left:20px;">
					<li><strong>Faster Loading:</strong> Images served from your server or Bunny CDN</li>
					<li><strong>No External Requests:</strong> Reduces TMDB API dependency</li>
					<li><strong>WebP Conversion:</strong> Smaller file sizes (~30% savings)</li>
					<li><strong>Global CDN:</strong> Bunny CDN has 100+ edge locations</li>
					<li><strong>Browser Caching:</strong> 1 year cache headers</li>
				</ul>
			</div>
		</div>
		
		<script>
		jQuery(function($) {
			$('#lh-cache-all').on('click', function() {
				var $btn = $(this).prop('disabled', true);
				var $progress = $('#lh-cache-progress').show();
				var $fill = $progress.find('.progress-fill');
				var $text = $progress.find('.progress-text');
				
				function processNext(offset) {
					$.post(ajaxurl, {
						action: 'lh_cache_all_images',
						offset: offset,
						_wpnonce: '<?php echo wp_create_nonce('lh_cache_images'); ?>'
					}, function(response) {
						if (response.success) {
							var percent = Math.round((response.data.processed / response.data.total) * 100);
							$fill.css('width', percent + '%');
							$text.text('Processed ' + response.data.processed + ' of ' + response.data.total + ' videos');
							
							if (response.data.processed < response.data.total) {
								processNext(response.data.processed);
							} else {
								$text.text('Complete! Cached ' + response.data.cached + ' images.');
								$btn.prop('disabled', false);
								setTimeout(function() { location.reload(); }, 2000);
							}
						}
					});
				}
				
				processNext(0);
			});
			
			$('#lh-clear-cache').on('click', function() {
				if (!confirm('Are you sure you want to clear all cached images?')) return;
				
				$(this).prop('disabled', true);
				$.post(ajaxurl, {
					action: 'lh_clear_image_cache',
					_wpnonce: '<?php echo wp_create_nonce('lh_cache_images'); ?>'
				}, function(response) {
					if (response.success) {
						alert('Cache cleared! ' + response.data.deleted + ' files removed.');
						location.reload();
					}
				});
			});
			
			// Bunny CDN Test
			$('#lh-bunny-test').on('click', function() {
				var $btn = $(this).prop('disabled', true);
				var $status = $('#lh-bunny-status').html('<p>Testing connection...</p>');
				
				$.post(ajaxurl, {
					action: 'lh_bunny_test',
					_wpnonce: '<?php echo wp_create_nonce('lh_cache_images'); ?>'
				}, function(response) {
					$btn.prop('disabled', false);
					if (response.success) {
						$status.html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>');
					} else {
						$status.html('<div class="notice notice-error"><p>' + response.data + '</p></div>');
					}
				});
			});
			
			// Bunny CDN Sync
			$('#lh-bunny-sync').on('click', function() {
				if (!confirm('This will upload all cached images to Bunny CDN. Continue?')) return;
				
				var $btn = $(this).prop('disabled', true);
				var $status = $('#lh-bunny-status').html('<p>Syncing to Bunny CDN...</p>');
				
				function syncNext(offset) {
					$.post(ajaxurl, {
						action: 'lh_bunny_sync',
						offset: offset,
						_wpnonce: '<?php echo wp_create_nonce('lh_cache_images'); ?>'
					}, function(response) {
						if (response.success) {
							$status.html('<p>Synced ' + response.data.processed + ' of ' + response.data.total + ' videos...</p>');
							
							if (response.data.processed < response.data.total) {
								syncNext(response.data.processed);
							} else {
								$status.html('<div class="notice notice-success"><p>Sync complete! ' + response.data.uploaded + ' files uploaded to Bunny CDN.</p></div>');
								$btn.prop('disabled', false);
							}
						} else {
							$status.html('<div class="notice notice-error"><p>' + response.data + '</p></div>');
							$btn.prop('disabled', false);
						}
					});
				}
				
				syncNext(0);
			});
		});
		</script>
		<?php
	}
	
	/**
	 * Get cache statistics
	 */
	public static function get_cache_stats() {
		$dir = self::get_upload_dir();
		$stats = [
			'posters' => 0,
			'backdrops' => 0,
			'total_size' => 0,
			'uncached' => 0,
		];
		
		// Count files
		if (file_exists($dir . '/posters')) {
			$files = glob($dir . '/posters/*');
			$stats['posters'] = count($files);
			foreach ($files as $file) {
				$stats['total_size'] += filesize($file);
			}
		}
		
		if (file_exists($dir . '/backdrops')) {
			$files = glob($dir . '/backdrops/*');
			$stats['backdrops'] = count($files);
			foreach ($files as $file) {
				$stats['total_size'] += filesize($file);
			}
		}
		
		// Count uncached videos
		global $wpdb;
		$total_videos = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'lh_video' AND post_status = 'publish'");
		$cached_videos = $wpdb->get_var("SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_lh_tmdb_cache'");
		$stats['uncached'] = max(0, $total_videos - $cached_videos);
		
		return $stats;
	}
	
	/**
	 * AJAX: Cache all images
	 */
	public static function ajax_cache_all_images() {
		check_ajax_referer('lh_cache_images');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$offset = intval($_POST['offset'] ?? 0);
		$batch_size = 5;
		
		global $wpdb;
		$total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'lh_video' AND post_status = 'publish'");
		
		$videos = get_posts([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $batch_size,
			'offset' => $offset,
			'fields' => 'ids',
		]);
		
		$cached = 0;
		foreach ($videos as $post_id) {
			$result = self::cache_video_images($post_id);
			if ($result !== false) {
				$cached++;
			}
		}
		
		wp_send_json_success([
			'processed' => min($offset + $batch_size, $total),
			'total' => $total,
			'cached' => $cached,
		]);
	}
	
	/**
	 * AJAX: Clear cache
	 */
	public static function ajax_clear_cache() {
		check_ajax_referer('lh_cache_images');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$dir = self::get_upload_dir();
		$deleted = 0;
		
		foreach (['posters', 'backdrops'] as $subdir) {
			$path = $dir . '/' . $subdir;
			if (file_exists($path)) {
				$files = glob($path . '/*');
				foreach ($files as $file) {
					if (is_file($file)) {
						unlink($file);
						$deleted++;
					}
				}
			}
		}
		
		// Clear meta
		global $wpdb;
		$wpdb->delete($wpdb->postmeta, ['meta_key' => '_lh_tmdb_cache']);
		
		wp_send_json_success(['deleted' => $deleted]);
	}
	
	/**
	 * AJAX: Get cache status
	 */
	public static function ajax_cache_status() {
		check_ajax_referer('lh_cache_images');
		wp_send_json_success(self::get_cache_stats());
	}
	
	/**
	 * Helper: Check if image is cached
	 */
	public static function is_cached($post_id, $type = 'poster') {
		$cache_meta = get_post_meta($post_id, '_lh_tmdb_cache', true);
		return !empty($cache_meta[$type]['filename']);
	}
	
	/**
	 * AJAX: Test Bunny CDN connection
	 */
	public static function ajax_bunny_test() {
		check_ajax_referer('lh_cache_images');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$settings = self::get_bunny_settings();
		
		if (empty($settings['storage_zone']) || empty($settings['storage_key'])) {
			wp_send_json_error('Please configure Storage Zone and API Key first');
		}
		
		$endpoint = self::get_bunny_storage_endpoint();
		$url = 'https://' . $endpoint . '/' . $settings['storage_zone'] . '/';
		
		$response = wp_remote_get($url, [
			'timeout' => 15,
			'headers' => [
				'AccessKey' => $settings['storage_key'],
			],
		]);
		
		if (is_wp_error($response)) {
			wp_send_json_error('Connection failed: ' . $response->get_error_message());
		}
		
		$code = wp_remote_retrieve_response_code($response);
		
		if ($code === 200) {
			wp_send_json_success(['message' => 'Connection successful! Bunny Storage is accessible.']);
		} elseif ($code === 401) {
			wp_send_json_error('Authentication failed. Check your API key.');
		} elseif ($code === 404) {
			wp_send_json_error('Storage zone not found. Check the zone name.');
		} else {
			wp_send_json_error('Unexpected response: HTTP ' . $code);
		}
	}
	
	/**
	 * AJAX: Sync images to Bunny CDN
	 */
	public static function ajax_bunny_sync() {
		check_ajax_referer('lh_cache_images');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		if (!self::is_bunny_enabled()) {
			wp_send_json_error('Bunny CDN is not enabled');
		}
		
		$offset = intval($_POST['offset'] ?? 0);
		$batch_size = 3;
		
		global $wpdb;
		$total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'lh_video' AND post_status = 'publish'");
		
		$videos = get_posts([
			'post_type' => 'lh_video',
			'post_status' => 'publish',
			'posts_per_page' => $batch_size,
			'offset' => $offset,
			'fields' => 'ids',
		]);
		
		$uploaded = 0;
		$dir = self::get_upload_dir();
		
		foreach ($videos as $post_id) {
			$cache_meta = get_post_meta($post_id, '_lh_tmdb_cache', true);
			if (empty($cache_meta)) continue;
			
			foreach (['poster', 'backdrop'] as $type) {
				if (empty($cache_meta[$type]['filename'])) continue;
				if (!empty($cache_meta[$type]['bunny_synced'])) continue;
				
				$filename = $cache_meta[$type]['filename'];
				$subdir = ($type === 'poster') ? 'posters' : 'backdrops';
				$sizes = ($type === 'poster') ? self::POSTER_SIZES : self::BACKDROP_SIZES;
				
				$synced = true;
				foreach ($sizes as $size) {
					// Try WebP first
					$webp_filename = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $filename);
					$webp_local = $dir . '/' . $subdir . '/' . $size . '_' . $webp_filename;
					$local_file = $dir . '/' . $subdir . '/' . $size . '_' . $filename;
					
					if (file_exists($webp_local)) {
						$remote_path = $subdir . '/' . $size . '_' . $webp_filename;
						if (self::upload_to_bunny($webp_local, $remote_path)) {
							$uploaded++;
						} else {
							$synced = false;
						}
					} elseif (file_exists($local_file)) {
						$remote_path = $subdir . '/' . $size . '_' . $filename;
						if (self::upload_to_bunny($local_file, $remote_path)) {
							$uploaded++;
						} else {
							$synced = false;
						}
					}
				}
				
				if ($synced) {
					$cache_meta[$type]['bunny_synced'] = time();
					update_post_meta($post_id, '_lh_tmdb_cache', $cache_meta);
				}
			}
		}
		
		wp_send_json_success([
			'processed' => min($offset + $batch_size, $total),
			'total' => $total,
			'uploaded' => $uploaded,
		]);
	}
	
	/**
	 * Sync single video to Bunny on cache
	 */
	public static function sync_to_bunny_on_cache($post_id, $type, $filename) {
		if (!self::is_bunny_enabled()) {
			return false;
		}
		
		$dir = self::get_upload_dir();
		$subdir = ($type === 'poster') ? 'posters' : 'backdrops';
		$sizes = ($type === 'poster') ? self::POSTER_SIZES : self::BACKDROP_SIZES;
		
		$success = true;
		foreach ($sizes as $size) {
			$webp_filename = preg_replace('/\.(jpg|jpeg|png)$/i', '.webp', $filename);
			$webp_local = $dir . '/' . $subdir . '/' . $size . '_' . $webp_filename;
			$local_file = $dir . '/' . $subdir . '/' . $size . '_' . $filename;
			
			if (file_exists($webp_local)) {
				$remote_path = $subdir . '/' . $size . '_' . $webp_filename;
				if (!self::upload_to_bunny($webp_local, $remote_path)) {
					$success = false;
				}
			} elseif (file_exists($local_file)) {
				$remote_path = $subdir . '/' . $size . '_' . $filename;
				if (!self::upload_to_bunny($local_file, $remote_path)) {
					$success = false;
				}
			}
		}
		
		return $success;
	}
}

// Initialize
add_action('plugins_loaded', ['LH_TMDB_Cache', 'init']);
