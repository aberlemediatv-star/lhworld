<?php
/**
 * LH Streaming Frontend
 * 
 * Handles frontend rendering: header, footer, cookie banner.
 * 
 * @package LH_Streaming
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Frontend {
	
	/**
	 * Initialize frontend hooks
	 */
	public static function init() {
		add_action('wp_body_open', [__CLASS__, 'render_header']);
		add_action('wp_footer', [__CLASS__, 'render_footer']);
		add_action('wp_footer', [__CLASS__, 'render_cookie_banner']);
	}
	
	/**
	 * Render site header
	 */
	public static function render_header() {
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
		echo '<a href="' . esc_url(home_url('/')) . '">' . esc_html(LH_Streaming_Plugin::t('home')) . '</a>';
		echo '<a href="' . esc_url(get_post_type_archive_link(LH_Streaming_Plugin::CPT)) . '">' . esc_html(LH_Streaming_Plugin::t('videos')) . '</a>';
		echo '<a href="#">' . esc_html(LH_Streaming_Plugin::t('new_popular')) . '</a>';
		if ($is_logged_in) {
			echo '<a href="#">' . esc_html(LH_Streaming_Plugin::t('my_list')) . '</a>';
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
			self::render_user_menu();
		} else {
			echo '<a href="' . esc_url(wp_login_url()) . '" class="lh-btn lh-btn--ghost">' . esc_html(LH_Streaming_Plugin::t('sign_in')) . '</a>';
			echo '<a href="' . esc_url(wp_registration_url()) . '" class="lh-btn lh-btn--primary">' . esc_html(LH_Streaming_Plugin::t('subscribe')) . '</a>';
		}
		echo '</div>';
		echo '</div>';
		
		echo '</header>';
	}
	
	/**
	 * Render user menu dropdown
	 */
	private static function render_user_menu() {
		$current_user = wp_get_current_user();
		$avatar_url = get_avatar_url($current_user->ID, ['size' => 32]);
		$display_name = $current_user->display_name ?: $current_user->user_login;
		
		// Notifications icon
		echo '<a href="#" class="lh-header__icon" title="' . esc_attr__('Notifications', 'lh-streaming') . '">';
		echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M18 8C18 6.4087 17.3679 4.88258 16.2426 3.75736C15.1174 2.63214 13.5913 2 12 2C10.4087 2 8.88258 2.63214 7.75736 3.75736C6.63214 4.88258 6 6.4087 6 8C6 15 3 17 3 17H21C21 17 18 15 18 8Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M13.73 21C13.5542 21.3031 13.3019 21.5547 12.9982 21.7295C12.6946 21.9044 12.3504 21.9965 12 21.9965C11.6496 21.9965 11.3054 21.9044 11.0018 21.7295C10.6982 21.5547 10.4458 21.3031 10.27 21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '</a>';
		
		// User dropdown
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
		echo '<a href="' . esc_url(home_url('/account/?tab=profile')) . '" class="lh-user-menu__item">' . esc_html(LH_Streaming_Plugin::t('my_profile')) . '</a>';
		echo '<a href="' . esc_url(home_url('/account/?tab=list')) . '" class="lh-user-menu__item">' . esc_html(LH_Streaming_Plugin::t('my_list')) . '</a>';
		echo '<a href="' . esc_url(home_url('/account/?tab=history')) . '" class="lh-user-menu__item">' . esc_html(LH_Streaming_Plugin::t('watch_history')) . '</a>';
		echo '<a href="' . esc_url(home_url('/account/?tab=settings')) . '" class="lh-user-menu__item">' . esc_html(LH_Streaming_Plugin::t('settings')) . '</a>';
		echo '<div class="lh-user-menu__divider"></div>';
		echo '<a href="' . esc_url(wp_logout_url(home_url('/'))) . '" class="lh-user-menu__item lh-user-menu__item--logout">' . esc_html(LH_Streaming_Plugin::t('sign_out')) . '</a>';
		echo '</div>';
		echo '</div>';
	}
	
	/**
	 * Render site footer
	 */
	public static function render_footer() {
		if (is_admin()) {
			return;
		}
		
		$site_name = get_bloginfo('name');
		$current_lang = LH_Streaming_Plugin::get_current_language();
		$translations = LH_Streaming_Plugin::get_translations();
		$year = date('Y');
		
		echo '<footer class="lh-footer">';
		echo '<div class="lh-footer__container">';
		
		// Footer columns
		echo '<div class="lh-footer__grid">';
		
		// Column 1: Company
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">' . esc_html($site_name) . '</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/about/')) . '">' . esc_html(LH_Streaming_Plugin::t('about')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/contact/')) . '">' . esc_html(LH_Streaming_Plugin::t('contact')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/help/')) . '">' . esc_html(LH_Streaming_Plugin::t('faq')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 2: Legal
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Legal</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/terms/')) . '">' . esc_html(LH_Streaming_Plugin::t('terms')) . '</a></li>';
		echo '<li><a href="' . esc_url(home_url('/privacy/')) . '">' . esc_html(LH_Streaming_Plugin::t('privacy')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 3: Support
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Support</h4>';
		echo '<ul class="lh-footer__links">';
		echo '<li><a href="' . esc_url(home_url('/help/')) . '">' . esc_html(LH_Streaming_Plugin::t('help')) . '</a></li>';
		echo '</ul>';
		echo '</div>';
		
		// Column 4: Social
		echo '<div class="lh-footer__col">';
		echo '<h4 class="lh-footer__title">Social</h4>';
		echo '<div class="lh-footer__social">';
		$facebook = get_option('lh_social_facebook', '');
		$twitter = get_option('lh_social_twitter', '');
		$instagram = get_option('lh_social_instagram', '');
		$youtube = get_option('lh_social_youtube', '');
		if ($facebook) echo '<a href="' . esc_url($facebook) . '" aria-label="Facebook" target="_blank"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg></a>';
		if ($twitter) echo '<a href="' . esc_url($twitter) . '" aria-label="Twitter" target="_blank"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M23 3a10.9 10.9 0 0 1-3.14 1.53 4.48 4.48 0 0 0-7.86 3v1A10.66 10.66 0 0 1 3 4s-4 9 5 13a11.64 11.64 0 0 1-7 2c9 5 20 0 20-11.5a4.5 4.5 0 0 0-.08-.83A7.72 7.72 0 0 0 23 3z"/></svg></a>';
		if ($instagram) echo '<a href="' . esc_url($instagram) . '" aria-label="Instagram" target="_blank"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg></a>';
		if ($youtube) echo '<a href="' . esc_url($youtube) . '" aria-label="YouTube" target="_blank"><svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"/><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02" fill="#141414"/></svg></a>';
		echo '</div>';
		echo '</div>';
		
		echo '</div>'; // grid
		
		// Footer bottom
		echo '<div class="lh-footer__bottom">';
		
		// Language selector
		self::render_language_selector($current_lang, $translations);
		
		// Copyright
		echo '<div class="lh-footer__copyright">';
		echo esc_html(sprintf(LH_Streaming_Plugin::t('copyright'), $year));
		echo '</div>';
		
		echo '</div>'; // bottom
		echo '</div>'; // container
		echo '</footer>';
		
		// Language switcher JS
		self::render_language_js();
	}
	
	/**
	 * Render language selector
	 */
	private static function render_language_selector($current_lang, $translations) {
		echo '<div class="lh-footer__language">';
		echo '<button class="lh-footer__lang-btn" id="lh-lang-toggle">';
		echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';
		echo '<span>' . esc_html($translations[$current_lang]['name'] ?? strtoupper($current_lang)) . '</span>';
		echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>';
		echo '</button>';
		echo '<div class="lh-footer__lang-dropdown" id="lh-lang-dropdown">';
		
		$sorted_languages = LH_Streaming_Plugin::get_sorted_languages($current_lang);
		foreach ($sorted_languages as $lang_data) {
			$active = $lang_data['is_current'] ? ' class="active"' : '';
			echo '<a href="?lang=' . esc_attr($lang_data['code']) . '"' . $active . '>' . esc_html($lang_data['flag'] . ' ' . $lang_data['name']) . '</a>';
		}
		echo '</div>';
		echo '</div>';
	}
	
	/**
	 * Render language switcher JavaScript
	 */
	private static function render_language_js() {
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
	
	/**
	 * Render cookie consent banner
	 */
	public static function render_cookie_banner() {
		if (is_admin()) {
			return;
		}
		?>
		<div class="lh-cookie-banner" id="lh-cookie-banner" style="display:none;">
			<div class="lh-cookie-banner__content">
				<div class="lh-cookie-banner__text">
					<h3 class="lh-cookie-banner__title"><?php echo esc_html(LH_Streaming_Plugin::t('cookie_title')); ?></h3>
					<p class="lh-cookie-banner__desc"><?php echo esc_html(LH_Streaming_Plugin::t('cookie_text')); ?></p>
				</div>
				<div class="lh-cookie-banner__actions">
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--settings" id="lh-cookie-settings-btn"><?php echo esc_html(LH_Streaming_Plugin::t('cookie_settings')); ?></button>
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--necessary" id="lh-cookie-necessary-btn"><?php echo esc_html(LH_Streaming_Plugin::t('cookie_accept_necessary')); ?></button>
					<button class="lh-cookie-banner__btn lh-cookie-banner__btn--accept" id="lh-cookie-accept-btn"><?php echo esc_html(LH_Streaming_Plugin::t('cookie_accept_all')); ?></button>
				</div>
			</div>
		</div>
		
		<script>
		(function() {
			var banner = document.getElementById('lh-cookie-banner');
			var acceptBtn = document.getElementById('lh-cookie-accept-btn');
			var necessaryBtn = document.getElementById('lh-cookie-necessary-btn');
			
			if (!localStorage.getItem('lh_cookie_consent')) {
				banner.style.display = 'block';
			}
			
			if (acceptBtn) {
				acceptBtn.addEventListener('click', function() {
					localStorage.setItem('lh_cookie_consent', 'all');
					banner.style.display = 'none';
				});
			}
			
			if (necessaryBtn) {
				necessaryBtn.addEventListener('click', function() {
					localStorage.setItem('lh_cookie_consent', 'necessary');
					banner.style.display = 'none';
				});
			}
		})();
		</script>
		<?php
	}
}

// NOTE: LH_Frontend is NOT auto-initialized to avoid duplicate hooks.
// The main LH_Streaming_Plugin class still handles these hooks.
// This class is available for future refactoring when hooks are moved here.
