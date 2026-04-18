<?php
/**
 * LH Admin Render
 * 
 * Handles rendering of admin pages.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Admin_Render {
	
	/**
	 * Render Settings Page
	 */
	public static function settings_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		?>
		<style>
		.lh-password-field {
			display: flex;
			align-items: center;
			gap: 5px;
		}
		.lh-password-field input.regular-text {
			flex: 1;
			max-width: 400px;
		}
		.lh-toggle-password {
			padding: 4px 8px !important;
			min-height: 30px;
			display: flex;
			align-items: center;
		}
		.lh-toggle-password .dashicons {
			font-size: 18px;
			width: 18px;
			height: 18px;
		}
		</style>
		<div class="wrap">
			<h1>LH Streaming Settings</h1>
			<form method="post" action="options.php">
				<?php
				settings_fields('lh_streaming_settings');
				do_settings_sections('lh-streaming');
				submit_button();
				?>
			</form>
		</div>
		<script>
		jQuery(function($) {
			$('.lh-toggle-password').on('click', function() {
				var targetId = $(this).data('target');
				var input = $('#' + targetId);
				var icon = $(this).find('.dashicons');
				if (input.attr('type') === 'password') {
					input.attr('type', 'text');
					icon.removeClass('dashicons-visibility').addClass('dashicons-hidden');
				} else {
					input.attr('type', 'password');
					icon.removeClass('dashicons-hidden').addClass('dashicons-visibility');
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * Render Bunny Page
	 */
	public static function bunny_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$api_key = get_option('lh_streaming_bunny_api_key', '');
		$library_id = get_option('lh_streaming_bunny_library_id', '');
		?>
		<div class="wrap">
			<h1>Bunny Stream Library</h1>
			<?php if (empty($api_key) || empty($library_id)) : ?>
				<div class="notice notice-warning">
					<p>Please configure your Bunny Stream API Key and Library ID in <a href="<?php echo esc_url(admin_url('admin.php?page=lh-streaming')); ?>">Settings</a> first.</p>
				</div>
			<?php else : ?>
				<div id="lh-bunny-app">
					<p>Loading Bunny Stream videos...</p>
				</div>
				<script>
				jQuery(function($) {
					$.post(ajaxurl, { action: 'lh_bunny_list' }, function(res) {
						if (res.success && res.data.videos) {
							var html = '<table class="wp-list-table widefat striped"><thead><tr><th>Thumbnail</th><th>Title</th><th>Status</th><th>HLS URL</th></tr></thead><tbody>';
							res.data.videos.forEach(function(v) {
								var hlsUrl = res.data.cdn ? 'https://' + res.data.cdn + '/' + v.guid + '/playlist.m3u8' : '';
								html += '<tr>';
								html += '<td><img src="https://vz-' + res.data.library_id + '.b-cdn.net/' + v.guid + '/thumbnail.jpg" style="width:120px;border-radius:4px" /></td>';
								html += '<td>' + v.title + '</td>';
								html += '<td>' + (v.status === 4 ? '✅ Ready' : '⏳ Processing') + '</td>';
								html += '<td><input type="text" value="' + hlsUrl + '" readonly style="width:100%" onclick="this.select()" /></td>';
								html += '</tr>';
							});
							html += '</tbody></table>';
							$('#lh-bunny-app').html(html);
						} else {
							$('#lh-bunny-app').html('<div class="notice notice-error"><p>Error: ' + (res.data || 'Unknown error') + '</p></div>');
						}
					});
				});
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Vimeo Page
	 */
	public static function vimeo_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$access_token = get_option('lh_streaming_vimeo_access_token', '');
		?>
		<div class="wrap">
			<h1>Vimeo Library</h1>
			<?php if (empty($access_token)) : ?>
				<div class="notice notice-warning">
					<p>Please configure your Vimeo Access Token in <a href="<?php echo esc_url(admin_url('admin.php?page=lh-streaming')); ?>">Settings</a> first.</p>
				</div>
			<?php else : ?>
				<div id="lh-vimeo-app">
					<p>Loading Vimeo videos...</p>
				</div>
				<script>
				jQuery(function($) {
					$.post(ajaxurl, { action: 'lh_vimeo_list' }, function(res) {
						if (res.success && res.data.videos) {
							var html = '<table class="wp-list-table widefat striped"><thead><tr><th>Thumbnail</th><th>Title</th><th>Duration</th><th>Video ID</th></tr></thead><tbody>';
							res.data.videos.forEach(function(v) {
								var thumb = v.pictures && v.pictures.sizes ? v.pictures.sizes[2].link : '';
								var duration = Math.floor(v.duration / 60) + ':' + ('0' + (v.duration % 60)).slice(-2);
								var videoId = v.uri.split('/').pop();
								html += '<tr>';
								html += '<td><img src="' + thumb + '" style="width:120px;border-radius:4px" /></td>';
								html += '<td>' + v.name + '</td>';
								html += '<td>' + duration + '</td>';
								html += '<td><input type="text" value="' + videoId + '" readonly style="width:150px" onclick="this.select()" /></td>';
								html += '</tr>';
							});
							html += '</tbody></table>';
							$('#lh-vimeo-app').html(html);
						} else {
							$('#lh-vimeo-app').html('<div class="notice notice-error"><p>Error: ' + (res.data || 'Unknown error') + '</p></div>');
						}
					});
				});
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Help Page
	 */
	public static function help_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		?>
		<div class="wrap">
			<h1>LH Streaming Help</h1>
			
			<div class="card" style="max-width:800px;margin-bottom:20px">
				<h2>Getting Started</h2>
				<ol>
					<li><strong>Configure API Keys</strong> - Go to Settings and add your TMDB, Bunny Stream, or Vimeo credentials.</li>
					<li><strong>Add Videos</strong> - Create new video posts and add sources (Bunny HLS, Vimeo, YouTube, or direct URLs).</li>
					<li><strong>Set Up Genres</strong> - Organize your videos by creating and assigning genres.</li>
					<li><strong>Configure Paywall</strong> - Set up Stripe for subscription payments.</li>
				</ol>
			</div>
			
			<div class="card" style="max-width:800px;margin-bottom:20px">
				<h2>Shortcodes</h2>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr><th>Shortcode</th><th>Description</th></tr>
					</thead>
					<tbody>
						<tr><td><code>[lh_catalog]</code></td><td>Display video catalog grid</td></tr>
						<tr><td><code>[lh_netflix]</code></td><td>Netflix-style genre rows</td></tr>
						<tr><td><code>[lh_player id="123"]</code></td><td>Embed video player</td></tr>
						<tr><td><code>[lh_subscribe]</code></td><td>Subscription page</td></tr>
						<tr><td><code>[lh_login]</code></td><td>Login form</td></tr>
						<tr><td><code>[lh_register]</code></td><td>Registration form</td></tr>
						<tr><td><code>[lh_account]</code></td><td>User account page</td></tr>
						<tr><td><code>[lh_search]</code></td><td>Search page</td></tr>
						<tr><td><code>[lh_favorites]</code></td><td>User favorites</td></tr>
						<tr><td><code>[lh_history]</code></td><td>Watch history</td></tr>
					</tbody>
				</table>
			</div>
			
			<div class="card" style="max-width:800px;margin-bottom:20px">
				<h2>Video Sources</h2>
				<p>Supported video providers:</p>
				<ul>
					<li><strong>Bunny Stream</strong> - HLS streaming with CDN</li>
					<li><strong>Vimeo</strong> - Token-based private videos</li>
					<li><strong>YouTube</strong> - Public or unlisted videos</li>
					<li><strong>Direct URL</strong> - MP4 or HLS URLs</li>
				</ul>
			</div>
			
			<div class="card" style="max-width:800px">
				<h2>Support</h2>
				<p>For support, please contact: <a href="mailto:support@cintel.tv">support@cintel.tv</a></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render API Docs Page
	 */
	public static function api_docs_page() {
		if (!current_user_can('manage_options')) {
			return;
		}
		$base_url = rest_url('lh-streaming/v1');
		?>
		<div class="wrap">
			<h1>REST API Documentation</h1>
			
			<div class="card" style="max-width:900px;margin-bottom:20px">
				<h2>Base URL</h2>
				<code><?php echo esc_html($base_url); ?></code>
			</div>
			
			<div class="card" style="max-width:900px;margin-bottom:20px">
				<h2>Authentication</h2>
				<p>Use Bearer token authentication:</p>
				<pre>Authorization: Bearer YOUR_TOKEN</pre>
				<p>Get a token via <code>POST /auth/login</code></p>
			</div>
			
			<div class="card" style="max-width:900px;margin-bottom:20px">
				<h2>Endpoints</h2>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr><th>Method</th><th>Endpoint</th><th>Auth</th><th>Description</th></tr>
					</thead>
					<tbody>
						<tr><td>POST</td><td>/auth/login</td><td>No</td><td>User login</td></tr>
						<tr><td>POST</td><td>/auth/register</td><td>No</td><td>User registration</td></tr>
						<tr><td>GET</td><td>/auth/me</td><td>Yes</td><td>Get current user</td></tr>
						<tr><td>GET</td><td>/videos</td><td>No</td><td>List videos</td></tr>
						<tr><td>GET</td><td>/videos/{id}</td><td>No</td><td>Get video details</td></tr>
						<tr><td>GET</td><td>/videos/{id}/stream</td><td>Yes</td><td>Get stream URL</td></tr>
						<tr><td>GET</td><td>/genres</td><td>No</td><td>List genres</td></tr>
						<tr><td>GET</td><td>/search?q=term</td><td>No</td><td>Search videos</td></tr>
						<tr><td>GET</td><td>/favorites</td><td>Yes</td><td>Get favorites</td></tr>
						<tr><td>POST</td><td>/favorites/{id}</td><td>Yes</td><td>Add favorite</td></tr>
						<tr><td>DELETE</td><td>/favorites/{id}</td><td>Yes</td><td>Remove favorite</td></tr>
						<tr><td>GET</td><td>/history</td><td>Yes</td><td>Get watch history</td></tr>
						<tr><td>GET</td><td>/subscription/status</td><td>Yes</td><td>Subscription status</td></tr>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}
