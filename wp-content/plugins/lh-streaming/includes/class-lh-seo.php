<?php
/**
 * LH Streaming SEO Class
 * 
 * @package LH_Streaming
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class LH_Streaming_SEO {

	public static function output_seo_meta() {
		if (!is_singular('lh_video')) {
			return;
		}

		$post_id = get_the_ID();
		$post = get_post($post_id);
		$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
		$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];

		$title = get_the_title($post_id);
		$description = '';
		if (!empty($tmdb['overview'])) {
			$description = wp_trim_words($tmdb['overview'], 30, '...');
		} elseif (has_excerpt($post_id)) {
			$description = get_the_excerpt($post_id);
		} else {
			$description = wp_trim_words(strip_tags($post->post_content), 30, '...');
		}
		$description = esc_attr($description);

		$poster = LH_Streaming_Plugin::get_localized_poster_url($post_id, 'w500');

		$url = get_permalink($post_id);
		$site_name = get_bloginfo('name');

		$year = !empty($tmdb['release_date']) ? substr($tmdb['release_date'], 0, 4) : '';
		$runtime = !empty($tmdb['runtime']) ? $tmdb['runtime'] : '';
		$rating = !empty($tmdb['vote_average']) ? $tmdb['vote_average'] : '';

		$genres = get_the_terms($post_id, 'lh_genre');
		$genre_names = [];
		if ($genres && !is_wp_error($genres)) {
			$genre_names = wp_list_pluck($genres, 'name');
		}

		echo "\n<!-- LH Streaming SEO -->\n";

		echo '<meta name="description" content="' . $description . '" />' . "\n";
		echo '<link rel="canonical" href="' . esc_url($url) . '" />' . "\n";

		if ($genre_names) {
			echo '<meta name="keywords" content="' . esc_attr(implode(', ', $genre_names)) . ', ' . esc_attr($title) . ', Video, Stream" />' . "\n";
		}

		echo '<meta property="og:type" content="video.movie" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
		echo '<meta property="og:description" content="' . $description . '" />' . "\n";
		echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '" />' . "\n";
		if ($poster) {
			echo '<meta property="og:image" content="' . esc_url($poster) . '" />' . "\n";
			echo '<meta property="og:image:width" content="500" />' . "\n";
			echo '<meta property="og:image:height" content="750" />' . "\n";
		}
		if ($year) {
			echo '<meta property="video:release_date" content="' . esc_attr($tmdb['release_date']) . '" />' . "\n";
		}
		if ($runtime) {
			echo '<meta property="video:duration" content="' . esc_attr($runtime * 60) . '" />' . "\n";
		}
		foreach ($genre_names as $genre) {
			echo '<meta property="video:tag" content="' . esc_attr($genre) . '" />' . "\n";
		}

		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
		echo '<meta name="twitter:description" content="' . $description . '" />' . "\n";
		if ($poster) {
			echo '<meta name="twitter:image" content="' . esc_url($poster) . '" />' . "\n";
		}

		$directors = [];
		$actors = [];
		if (!empty($tmdb['credits']['crew'])) {
			foreach ($tmdb['credits']['crew'] as $crew) {
				if ($crew['job'] === 'Director') {
					$directors[] = $crew['name'];
				}
			}
		}
		if (!empty($tmdb['credits']['cast'])) {
			$actors = array_slice(array_column($tmdb['credits']['cast'], 'name'), 0, 5);
		}

		$schema = [
			'@context' => 'https://schema.org',
			'@type' => 'Movie',
			'name' => $title,
			'description' => strip_tags($description),
			'url' => $url,
		];

		if ($poster) {
			$schema['image'] = $poster;
			$schema['thumbnailUrl'] = $poster;
		}

		if ($year) {
			$schema['datePublished'] = $tmdb['release_date'];
		}

		if ($runtime) {
			$schema['duration'] = 'PT' . $runtime . 'M';
		}

		if ($genre_names) {
			$schema['genre'] = $genre_names;
		}

		if ($directors) {
			$schema['director'] = array_map(function($name) {
				return ['@type' => 'Person', 'name' => $name];
			}, $directors);
		}

		if ($actors) {
			$schema['actor'] = array_map(function($name) {
				return ['@type' => 'Person', 'name' => $name];
			}, $actors);
		}

		if ($rating) {
			$schema['aggregateRating'] = [
				'@type' => 'AggregateRating',
				'ratingValue' => $rating,
				'bestRating' => 10,
				'worstRating' => 0,
				'ratingCount' => !empty($tmdb['vote_count']) ? $tmdb['vote_count'] : 1,
			];
		}

		$sources = LH_Streaming_Plugin::get_sources($post_id);
		if (!empty($sources)) {
			$schema['potentialAction'] = [
				'@type' => 'WatchAction',
				'target' => $url,
			];
		}

		echo '<script type="application/ld+json">' . "\n";
		echo wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
		echo "\n</script>\n";

		$breadcrumb = [
			'@context' => 'https://schema.org',
			'@type' => 'BreadcrumbList',
			'itemListElement' => [
				[
					'@type' => 'ListItem',
					'position' => 1,
					'name' => __('Home', 'lh-streaming'),
					'item' => home_url('/'),
				],
				[
					'@type' => 'ListItem',
					'position' => 2,
					'name' => __('Videos', 'lh-streaming'),
					'item' => get_post_type_archive_link('lh_video'),
				],
				[
					'@type' => 'ListItem',
					'position' => 3,
					'name' => $title,
					'item' => $url,
				],
			],
		];

		echo '<script type="application/ld+json">' . "\n";
		echo wp_json_encode($breadcrumb, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
		echo "\n</script>\n";

		echo "<!-- /LH Streaming SEO -->\n\n";
	}

	public static function filter_document_title($title_parts) {
		if (is_singular('lh_video')) {
			$post_id = get_the_ID();
			$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
			$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];

			$video_title = get_the_title($post_id);
			$year = !empty($tmdb['release_date']) ? ' (' . substr($tmdb['release_date'], 0, 4) . ')' : '';

			$title_parts['title'] = $video_title . $year . ' - ' . __('Watch Online', 'lh-streaming');
		}
		return $title_parts;
	}

	public static function filter_pre_document_title($title) {
		if (is_singular('lh_video') && empty($title)) {
			$post_id = get_the_ID();
			$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
			$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];

			$video_title = get_the_title($post_id);
			$year = !empty($tmdb['release_date']) ? ' (' . substr($tmdb['release_date'], 0, 4) . ')' : '';
			$site_name = get_bloginfo('name');

			return $video_title . $year . ' - ' . __('Watch Online', 'lh-streaming') . ' | ' . $site_name;
		}
		return $title;
	}
	
	public static function output_global_seo() {
		$site_name = get_bloginfo('name');
		$site_desc = get_bloginfo('description');
		$site_url = home_url('/');
		$lang = LH_Streaming_Plugin::get_current_language();
		
		echo "\n<!-- LH Global SEO -->\n";
		
		echo '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0" />' . "\n";
		echo '<meta http-equiv="content-language" content="' . esc_attr($lang) . '" />' . "\n";
		echo '<meta property="og:locale" content="' . esc_attr($lang) . '" />' . "\n";
		
		$supported_langs = LH_Translations::SUPPORTED_LANGUAGES;
		$current_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');
		
		foreach ($supported_langs as $supported_lang) {
			$lang_url = add_query_arg('lang', $supported_lang, $current_url);
			echo '<link rel="alternate" hreflang="' . esc_attr($supported_lang) . '" href="' . esc_url($lang_url) . '" />' . "\n";
		}
		echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($current_url) . '" />' . "\n";
		
		$google_verification = get_option('lh_google_verification', '');
		$bing_verification = get_option('lh_bing_verification', '');
		$yandex_verification = get_option('lh_yandex_verification', '');
		if ($google_verification) {
			echo '<meta name="google-site-verification" content="' . esc_attr($google_verification) . '" />' . "\n";
		}
		if ($bing_verification) {
			echo '<meta name="msvalidate.01" content="' . esc_attr($bing_verification) . '" />' . "\n";
		}
		if ($yandex_verification) {
			echo '<meta name="yandex-verification" content="' . esc_attr($yandex_verification) . '" />' . "\n";
		}
		
		if (!is_singular('lh_video')) {
			echo '<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1" />' . "\n";
		}
		
		if (is_front_page() || is_home()) {
			$org_schema = [
				'@context' => 'https://schema.org',
				'@type' => 'Organization',
				'name' => $site_name,
				'url' => $site_url,
				'description' => $site_desc,
				'sameAs' => array_filter([
					get_option('lh_social_facebook', ''),
					get_option('lh_social_twitter', ''),
					get_option('lh_social_instagram', ''),
					get_option('lh_social_youtube', ''),
				]),
			];
			
			$logo = get_option('lh_streaming_site_logo', '');
			if ($logo) {
				$org_schema['logo'] = [
					'@type' => 'ImageObject',
					'url' => $logo,
				];
			}
			
			echo '<script type="application/ld+json">' . "\n";
			echo wp_json_encode($org_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
			echo "\n</script>\n";
			
			$website_schema = [
				'@context' => 'https://schema.org',
				'@type' => 'WebSite',
				'name' => $site_name,
				'url' => $site_url,
				'description' => $site_desc,
				'inLanguage' => $lang,
				'potentialAction' => [
					'@type' => 'SearchAction',
					'target' => [
						'@type' => 'EntryPoint',
						'urlTemplate' => $site_url . '?s={search_term_string}&post_type=lh_video',
					],
					'query-input' => 'required name=search_term_string',
				],
			];
			
			echo '<script type="application/ld+json">' . "\n";
			echo wp_json_encode($website_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
			echo "\n</script>\n";
			
			$videos = new WP_Query([
				'post_type' => 'lh_video',
				'posts_per_page' => 10,
				'post_status' => 'publish',
			]);
			
			if ($videos->have_posts()) {
				$items = [];
				$position = 1;
				while ($videos->have_posts()) {
					$videos->the_post();
					$vid_id = get_the_ID();
					$vid_tmdb = get_post_meta($vid_id, '_lh_tmdb_data', true);
					$vid_data = $vid_tmdb ? json_decode($vid_tmdb, true) : [];
					$vid_poster = LH_Streaming_Plugin::get_localized_poster_url($vid_id, 'w500');
					
					$items[] = [
						'@type' => 'ListItem',
						'position' => $position++,
						'item' => [
							'@type' => 'Movie',
							'name' => get_the_title(),
							'url' => get_permalink(),
							'image' => $vid_poster ?: '',
							'datePublished' => !empty($vid_data['release_date']) ? $vid_data['release_date'] : '',
						],
					];
				}
				wp_reset_postdata();
				
				$itemlist_schema = [
					'@context' => 'https://schema.org',
					'@type' => 'ItemList',
					'name' => $site_name . ' - Featured Videos',
					'itemListElement' => $items,
				];
				
				echo '<script type="application/ld+json">' . "\n";
				echo wp_json_encode($itemlist_schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
				echo "\n</script>\n";
			}
		}
		
		echo "<!-- /LH Global SEO -->\n";
	}
	
	public static function output_performance_hints() {
		echo "\n<!-- LH Performance Hints -->\n";
		
		echo '<link rel="dns-prefetch" href="//image.tmdb.org" />' . "\n";
		echo '<link rel="dns-prefetch" href="//fonts.googleapis.com" />' . "\n";
		echo '<link rel="dns-prefetch" href="//fonts.gstatic.com" />' . "\n";
		echo '<link rel="dns-prefetch" href="//www.google-analytics.com" />' . "\n";
		echo '<link rel="dns-prefetch" href="//vz-cdn.net" />' . "\n";
		
		echo '<link rel="preconnect" href="https://image.tmdb.org" crossorigin />' . "\n";
		echo '<link rel="preconnect" href="https://fonts.googleapis.com" crossorigin />' . "\n";
		echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />' . "\n";
		
		$css_url = LH_STREAMING_PLUGIN_URL . 'assets/lh-streaming.css';
		echo '<link rel="preload" href="' . esc_url($css_url) . '" as="style" />' . "\n";
		
		if (is_singular('lh_video')) {
			$poster = LH_Streaming_Plugin::get_localized_poster_url(get_the_ID(), 'w500');
			if ($poster) {
				echo '<link rel="preload" href="' . esc_url($poster) . '" as="image" />' . "\n";
			}
		}
		
		echo "<!-- /LH Performance Hints -->\n";
	}
	
	public static function register_sitemap() {
		add_rewrite_rule('^video-sitemap\.xml$', 'index.php?lh_video_sitemap=1', 'top');
		add_filter('query_vars', function($vars) {
			$vars[] = 'lh_video_sitemap';
			return $vars;
		});
		add_action('template_redirect', [__CLASS__, 'render_sitemap']);
	}
	
	public static function render_sitemap() {
		if (!get_query_var('lh_video_sitemap')) {
			return;
		}
		
		header('Content-Type: application/xml; charset=UTF-8');
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
		echo '        xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"' . "\n";
		echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
		
		$videos = new WP_Query([
			'post_type' => 'lh_video',
			'posts_per_page' => -1,
			'post_status' => 'publish',
		]);
		
		while ($videos->have_posts()) {
			$videos->the_post();
			$post_id = get_the_ID();
			$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
			$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
			
			$title = get_the_title();
			$url = get_permalink();
			$modified = get_the_modified_date('c');
			$poster = LH_Streaming_Plugin::get_localized_poster_url($post_id, 'w500');
			$description = !empty($tmdb['overview']) ? wp_trim_words($tmdb['overview'], 50, '...') : '';
			$description = html_entity_decode($description, ENT_QUOTES | ENT_XML1, 'UTF-8');
			$duration = !empty($tmdb['runtime']) ? $tmdb['runtime'] * 60 : 0;
			$release_date = !empty($tmdb['release_date']) ? $tmdb['release_date'] : '';
			
			echo "  <url>\n";
			echo "    <loc>" . esc_url($url) . "</loc>\n";
			echo "    <lastmod>" . esc_html($modified) . "</lastmod>\n";
			echo "    <changefreq>monthly</changefreq>\n";
			echo "    <priority>0.8</priority>\n";
			
			if ($poster || $description) {
				echo "    <video:video>\n";
				if ($poster) {
					echo "      <video:thumbnail_loc>" . esc_url($poster) . "</video:thumbnail_loc>\n";
				}
				echo "      <video:title>" . esc_html($title) . "</video:title>\n";
				if ($description) {
					echo "      <video:description>" . esc_html($description) . "</video:description>\n";
				}
				echo "      <video:player_loc>" . esc_url($url) . "</video:player_loc>\n";
				if ($duration > 0) {
					echo "      <video:duration>" . intval($duration) . "</video:duration>\n";
				}
				if ($release_date) {
					echo "      <video:publication_date>" . esc_html($release_date) . "</video:publication_date>\n";
				}
				echo "      <video:family_friendly>yes</video:family_friendly>\n";
				echo "      <video:live>no</video:live>\n";
				echo "    </video:video>\n";
			}
			
			if ($poster) {
				echo "    <image:image>\n";
				echo "      <image:loc>" . esc_url($poster) . "</image:loc>\n";
				echo "      <image:title>" . esc_html($title) . "</image:title>\n";
				echo "    </image:image>\n";
			}
			
			echo "  </url>\n";
		}
		wp_reset_postdata();
		
		echo "</urlset>\n";
		exit;
	}
	
	public static function custom_robots_txt($output, $public) {
		if (!$public) {
			return $output;
		}
		
		$site_url = home_url('/');
		
		$output .= "\n# LH Streaming SEO Optimization\n";
		$output .= "User-agent: *\n";
		$output .= "Allow: /\n";
		$output .= "Allow: /video/\n";
		$output .= "Disallow: /wp-admin/\n";
		$output .= "Disallow: /wp-includes/\n";
		$output .= "Disallow: /*?s=\n";
		$output .= "Disallow: /*?p=\n";
		$output .= "Disallow: /cart/\n";
		$output .= "Disallow: /checkout/\n";
		$output .= "Disallow: /my-account/\n";
		$output .= "\n# Crawl-delay for polite crawling\n";
		$output .= "Crawl-delay: 1\n";
		$output .= "\n# Sitemaps\n";
		$output .= "Sitemap: " . $site_url . "wp-sitemap.xml\n";
		$output .= "Sitemap: " . $site_url . "video-sitemap.xml\n";
		
		return $output;
	}
	
	public static function init() {
		add_action('wp_head', [__CLASS__, 'output_seo_meta'], 1);
		add_action('wp_head', [__CLASS__, 'output_global_seo'], 2);
		add_action('wp_head', [__CLASS__, 'output_performance_hints'], 3);
		add_filter('document_title_parts', [__CLASS__, 'filter_document_title']);
		add_filter('pre_get_document_title', [__CLASS__, 'filter_pre_document_title']);
		add_action('init', [__CLASS__, 'register_sitemap']);
		add_filter('robots_txt', [__CLASS__, 'custom_robots_txt'], 10, 2);
	}
}

LH_Streaming_SEO::init();
