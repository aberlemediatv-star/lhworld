<?php
/**
 * LH Plugin Installer
 * 
 * Automatically installs the LH Streaming plugin when the theme is activated.
 * 
 * @package LH_Streaming_Theme
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Plugin_Installer {
	
	const PLUGIN_SLUG = 'lh-streaming';
	const PLUGIN_FILE = 'lh-streaming/lh-streaming.php';
	const PLUGIN_ZIP = 'bundled/lh-streaming-plugin.zip';
	
	/**
	 * Install the bundled plugin if not already installed
	 */
	public static function maybe_install_plugin() {
		// Check if plugin already exists
		if (file_exists(WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE)) {
			// Plugin exists, just activate it
			if (!is_plugin_active(self::PLUGIN_FILE)) {
				activate_plugin(self::PLUGIN_FILE);
			}
			return true;
		}
		
		// Check if we have the bundled plugin
		$zip_path = get_stylesheet_directory() . '/' . self::PLUGIN_ZIP;
		if (!file_exists($zip_path)) {
			return false;
		}
		
		// Install the plugin
		$installed = self::install_plugin($zip_path);
		
		if ($installed) {
			// Activate the plugin
			activate_plugin(self::PLUGIN_FILE);
		}
		
		return $installed;
	}
	
	/**
	 * Install plugin from ZIP file
	 */
	private static function install_plugin($zip_path) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		
		WP_Filesystem();
		
		$result = unzip_file($zip_path, WP_PLUGIN_DIR);
		
		if (is_wp_error($result)) {
			error_log('LH Streaming Theme: Failed to install plugin - ' . $result->get_error_message());
			return false;
		}
		
		return true;
	}
	
	/**
	 * Show admin notice if plugin installation failed
	 */
	public static function admin_notice_plugin_missing() {
		if (is_plugin_active(self::PLUGIN_FILE)) {
			return;
		}
		
		?>
		<div class="notice notice-error">
			<p><strong>LH Streaming Theme:</strong> Das LH Streaming Plugin ist erforderlich aber nicht installiert. 
			Bitte installiere es manuell über <a href="<?php echo admin_url('plugin-install.php'); ?>">Plugins → Installieren</a>.</p>
		</div>
		<?php
	}
}
