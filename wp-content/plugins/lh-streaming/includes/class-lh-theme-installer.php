<?php
/**
 * LH Theme Installer
 * 
 * Automatically installs the LH Streaming theme when the plugin is activated.
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Theme_Installer {
	
	const THEME_SLUG = 'lh-streaming';
	const THEME_ZIP = 'bundled/lh-streaming-theme.zip';
	
	/**
	 * Install the bundled theme if not already installed
	 */
	public static function maybe_install_theme() {
		// Check if theme already exists
		$theme = wp_get_theme(self::THEME_SLUG);
		if ($theme->exists()) {
			return true;
		}
		
		// Check if we have the bundled theme
		$zip_path = LH_STREAMING_PLUGIN_DIR . self::THEME_ZIP;
		if (!file_exists($zip_path)) {
			return false;
		}
		
		// Install the theme
		return self::install_theme($zip_path);
	}
	
	/**
	 * Install theme from ZIP file
	 */
	private static function install_theme($zip_path) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		
		WP_Filesystem();
		
		$themes_dir = get_theme_root();
		$result = unzip_file($zip_path, $themes_dir);
		
		if (is_wp_error($result)) {
			error_log('LH Streaming: Failed to install theme - ' . $result->get_error_message());
			return false;
		}
		
		return true;
	}
	
	/**
	 * Show admin notice if theme installation failed
	 */
	public static function admin_notice_theme_missing() {
		$theme = wp_get_theme(self::THEME_SLUG);
		if ($theme->exists()) {
			return;
		}
		
		?>
		<div class="notice notice-warning is-dismissible">
			<p><strong>LH Streaming:</strong> Das LH Streaming Theme konnte nicht automatisch installiert werden. 
			Bitte installiere es manuell über <a href="<?php echo admin_url('theme-install.php'); ?>">Design → Themes</a>.</p>
		</div>
		<?php
	}
	
	/**
	 * Activate the theme after installation
	 */
	public static function maybe_activate_theme() {
		$theme = wp_get_theme(self::THEME_SLUG);
		if ($theme->exists()) {
			switch_theme(self::THEME_SLUG);
			return true;
		}
		return false;
	}
}
