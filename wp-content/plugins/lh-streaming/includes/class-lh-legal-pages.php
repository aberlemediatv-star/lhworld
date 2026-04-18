<?php
/**
 * LH Streaming Legal Pages Manager
 * 
 * Handles legal pages (Terms, Privacy, About, Contact) with multilingual support.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Legal_Pages {
	
	const TABLE_NAME = 'lh_legal_pages';
	const VERSION_OPTION = 'lh_legal_pages_version';
	const CURRENT_VERSION = '2.8';
	
	const PAGE_TYPES = ['terms', 'privacy', 'about', 'contact'];
	
	/**
	 * Initialize legal pages
	 */
	public static function init() {
		// Register shortcodes
		add_shortcode('lh_terms', [__CLASS__, 'shortcode_terms']);
		add_shortcode('lh_privacy', [__CLASS__, 'shortcode_privacy']);
		add_shortcode('lh_about', [__CLASS__, 'shortcode_about']);
		add_shortcode('lh_contact', [__CLASS__, 'shortcode_contact']);
		
		// Admin page for editing legal content
		add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
		
		// AJAX handlers
		add_action('wp_ajax_lh_save_legal_page', [__CLASS__, 'ajax_save_legal_page']);
	}
	
	/**
	 * Get table name with prefix
	 */
	private static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}
	
	/**
	 * Create or update legal pages table
	 */
	public static function create_table() {
		global $wpdb;
		$table = self::get_table_name();
		
		if (get_option(self::VERSION_OPTION) === self::CURRENT_VERSION) {
			return;
		}
		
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
		
		update_option(self::VERSION_OPTION, self::CURRENT_VERSION);
	}
	
	/**
	 * Get a legal page by key and language
	 */
	public static function get_page($page_key, $language = null) {
		global $wpdb;
		$table = self::get_table_name();
		
		if ($language === null) {
			$language = class_exists('LH_Translations') 
				? LH_Translations::get_current_language() 
				: 'en';
		}
		
		// Try requested language first
		$page = $wpdb->get_row($wpdb->prepare(
			"SELECT * FROM {$table} WHERE page_key = %s AND language = %s",
			$page_key, $language
		));
		
		// Fallback to English
		if (!$page && $language !== 'en') {
			$page = $wpdb->get_row($wpdb->prepare(
				"SELECT * FROM {$table} WHERE page_key = %s AND language = 'en'",
				$page_key
			));
		}
		
		return $page;
	}
	
	/**
	 * Get all pages for a specific key (all languages)
	 */
	public static function get_all_translations($page_key) {
		global $wpdb;
		$table = self::get_table_name();
		
		return $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM {$table} WHERE page_key = %s ORDER BY language",
			$page_key
		));
	}
	
	/**
	 * Save or update a legal page
	 */
	public static function save_page($page_key, $language, $title, $content) {
		global $wpdb;
		$table = self::get_table_name();
		
		$exists = $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$table} WHERE page_key = %s AND language = %s",
			$page_key, $language
		));
		
		if ($exists) {
			return $wpdb->update(
				$table,
				[
					'title' => $title,
					'content' => $content,
					'updated_at' => current_time('mysql'),
				],
				[
					'page_key' => $page_key,
					'language' => $language,
				],
				['%s', '%s', '%s'],
				['%s', '%s']
			);
		} else {
			return $wpdb->insert(
				$table,
				[
					'page_key' => $page_key,
					'language' => $language,
					'title' => $title,
					'content' => $content,
				],
				['%s', '%s', '%s', '%s']
			);
		}
	}
	
	/**
	 * Replace placeholders in content
	 */
	private static function replace_placeholders($content) {
		$site_name = get_bloginfo('name');
		$company_name = get_option('lh_streaming_company_name', 'IMH Group, Inc.');
		$company_address = get_option('lh_streaming_company_address', '8 The Green Ste B, Dover, DE 19901, USA');
		$support_email = get_option('lh_streaming_support_email', get_option('admin_email'));
		
		$replacements = [
			'{site_name}' => $site_name,
			'{company_name}' => $company_name,
			'{company_address}' => nl2br($company_address),
			'{support_email}' => $support_email,
			'{current_year}' => date('Y'),
		];
		
		return str_replace(array_keys($replacements), array_values($replacements), $content);
	}
	
	/**
	 * Render legal page wrapper
	 */
	private static function render_page($page_key, $fallback_title = '') {
		$page = self::get_page($page_key);
		
		if (!$page) {
			return '<p>' . esc_html($fallback_title) . ' not found.</p>';
		}
		
		$content = self::replace_placeholders($page->content);
		$t = class_exists('LH_Translations') ? [LH_Translations::class, 't'] : function($k) { return $k; };
		
		ob_start();
		?>
		<div class="lh-legal">
			<h1 class="lh-legal__title"><?php echo esc_html($page->title); ?></h1>
			<p class="lh-legal__updated">
				<?php echo esc_html(call_user_func($t, 'last_updated')); ?>: 
				<?php echo date_i18n(get_option('date_format'), strtotime($page->updated_at)); ?>
			</p>
			<div class="lh-legal__content">
				<?php echo wp_kses_post($content); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
	
	/**
	 * Shortcode: Terms of Service
	 */
	public static function shortcode_terms($atts) {
		return self::render_page('terms', 'Terms of Service');
	}
	
	/**
	 * Shortcode: Privacy Policy
	 */
	public static function shortcode_privacy($atts) {
		return self::render_page('privacy', 'Privacy Policy');
	}
	
	/**
	 * Shortcode: About
	 */
	public static function shortcode_about($atts) {
		$page = self::get_page('about');
		$company_name = get_option('lh_streaming_company_name', 'IMH Group, Inc.');
		$company_address = get_option('lh_streaming_company_address', '8 The Green Ste B, Dover, DE 19901, USA');
		$t = class_exists('LH_Translations') ? [LH_Translations::class, 't'] : function($k) { return $k; };
		
		ob_start();
		?>
		<div class="lh-legal lh-about">
			<h1 class="lh-legal__title"><?php echo $page ? esc_html($page->title) : esc_html(call_user_func($t, 'about')); ?></h1>

			<section class="lh-legal__section lh-about__company">
				<p class="lh-about__company-name"><strong><?php echo esc_html($company_name); ?></strong></p>
				<p class="lh-about__company-address"><?php echo nl2br(esc_html($company_address)); ?></p>
			</section>

			<?php if ($page) : ?>
			<div class="lh-legal__content">
				<?php echo wp_kses_post(self::replace_placeholders($page->content)); ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
	
	/**
	 * Shortcode: Contact
	 */
	public static function shortcode_contact($atts) {
		return self::render_page('contact', 'Contact');
	}
	
	/**
	 * Add admin menu
	 */
	public static function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=lh_video',
			'Legal Pages',
			'Legal Pages',
			'manage_options',
			'lh-legal-pages',
			[__CLASS__, 'render_admin_page']
		);
	}
	
	/**
	 * Render admin page
	 */
	public static function render_admin_page() {
		$page_key = isset($_GET['page_key']) ? sanitize_text_field($_GET['page_key']) : 'terms';
		$language = isset($_GET['lang']) ? sanitize_text_field($_GET['lang']) : 'en';
		
		$supported_languages = class_exists('LH_Translations') 
			? LH_Translations::SUPPORTED_LANGUAGES 
			: ['en'];
		
		$page = self::get_page($page_key, $language);
		?>
		<div class="wrap">
			<h1>Legal Pages Editor</h1>
			
			<div style="margin-bottom:20px;">
				<strong>Page:</strong>
				<?php foreach (self::PAGE_TYPES as $type): ?>
					<a href="<?php echo admin_url('edit.php?post_type=lh_video&page=lh-legal-pages&page_key=' . $type . '&lang=' . $language); ?>" 
					   class="button <?php echo $page_key === $type ? 'button-primary' : ''; ?>">
						<?php echo ucfirst($type); ?>
					</a>
				<?php endforeach; ?>
			</div>
			
			<div style="margin-bottom:20px;">
				<strong>Language:</strong>
				<select id="lh-legal-lang" onchange="location.href='<?php echo admin_url('edit.php?post_type=lh_video&page=lh-legal-pages&page_key=' . $page_key); ?>&lang='+this.value">
					<?php foreach ($supported_languages as $lang): ?>
						<option value="<?php echo esc_attr($lang); ?>" <?php selected($language, $lang); ?>>
							<?php echo esc_html(strtoupper($lang)); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			
			<form id="lh-legal-form" method="post">
				<?php wp_nonce_field('lh_legal_page_save', 'lh_legal_nonce'); ?>
				<input type="hidden" name="page_key" value="<?php echo esc_attr($page_key); ?>">
				<input type="hidden" name="language" value="<?php echo esc_attr($language); ?>">
				
				<table class="form-table">
					<tr>
						<th><label for="title">Title</label></th>
						<td>
							<input type="text" name="title" id="title" class="large-text" 
								   value="<?php echo $page ? esc_attr($page->title) : ''; ?>">
						</td>
					</tr>
					<tr>
						<th><label for="content">Content</label></th>
						<td>
							<?php 
							wp_editor(
								$page ? $page->content : '', 
								'legal_content',
								[
									'textarea_name' => 'content',
									'textarea_rows' => 20,
									'media_buttons' => false,
								]
							);
							?>
							<p class="description">
								Available placeholders: <code>{site_name}</code>, <code>{company_name}</code>, 
								<code>{company_address}</code>, <code>{support_email}</code>, <code>{current_year}</code>
							</p>
						</td>
					</tr>
				</table>
				
				<p class="submit">
					<button type="submit" class="button button-primary" id="lh-save-legal">Save Page</button>
					<span id="lh-save-status" style="margin-left:10px;"></span>
				</p>
			</form>
		</div>
		
		<script>
		jQuery(function($) {
			$('#lh-legal-form').on('submit', function(e) {
				e.preventDefault();
				
				// Get content from TinyMCE
				if (typeof tinyMCE !== 'undefined' && tinyMCE.get('legal_content')) {
					tinyMCE.get('legal_content').save();
				}
				
				var $btn = $('#lh-save-legal').prop('disabled', true);
				var $status = $('#lh-save-status').text('Saving...');
				
				$.post(ajaxurl, {
					action: 'lh_save_legal_page',
					page_key: $('input[name="page_key"]').val(),
					language: $('input[name="language"]').val(),
					title: $('#title').val(),
					content: $('#legal_content').val(),
					_wpnonce: $('#lh_legal_nonce').val()
				}, function(response) {
					$btn.prop('disabled', false);
					if (response.success) {
						$status.html('<span style="color:green;">✓ Saved</span>');
					} else {
						$status.html('<span style="color:red;">Error: ' + response.data + '</span>');
					}
				});
			});
		});
		</script>
		<?php
	}
	
	/**
	 * AJAX: Save legal page
	 */
	public static function ajax_save_legal_page() {
		check_ajax_referer('lh_legal_page_save', '_wpnonce');
		
		if (!current_user_can('manage_options')) {
			wp_send_json_error('Permission denied');
		}
		
		$page_key = sanitize_text_field($_POST['page_key'] ?? '');
		$language = sanitize_text_field($_POST['language'] ?? '');
		$title = sanitize_text_field($_POST['title'] ?? '');
		$content = wp_kses_post($_POST['content'] ?? '');
		
		if (!in_array($page_key, self::PAGE_TYPES)) {
			wp_send_json_error('Invalid page type');
		}
		
		$result = self::save_page($page_key, $language, $title, $content);
		
		if ($result !== false) {
			wp_send_json_success('Page saved');
		} else {
			wp_send_json_error('Failed to save page');
		}
	}
	
	/**
	 * Get statistics
	 */
	public static function get_stats() {
		global $wpdb;
		$table = self::get_table_name();
		
		return [
			'total_pages' => $wpdb->get_var("SELECT COUNT(*) FROM {$table}"),
			'languages' => $wpdb->get_var("SELECT COUNT(DISTINCT language) FROM {$table}"),
			'page_types' => $wpdb->get_var("SELECT COUNT(DISTINCT page_key) FROM {$table}"),
		];
	}
}

// Initialize
add_action('plugins_loaded', ['LH_Legal_Pages', 'init']);
