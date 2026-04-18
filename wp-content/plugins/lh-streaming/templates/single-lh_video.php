<?php
// Custom header without theme's default header
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class('lh-streaming-page'); ?>>
<?php wp_body_open(); ?>

<?php
// Render the site header/menu
LH_Streaming_Plugin::render_site_header();

while (have_posts()) :
	the_post();
	$post_id = get_the_ID();
	$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
	$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
	
	// Get video details (resolution, audio tracks, subtitle tracks, country)
	$video_details_raw = get_post_meta($post_id, '_lh_video_details', true);
	$video_details = $video_details_raw ? json_decode($video_details_raw, true) : [];
	
	// Get localized title and overview
	$localized = LH_Streaming_Plugin::get_localized_video_data($post_id);
	$localized_title = $localized['title'] ?: get_the_title();
	$localized_overview = $localized['overview'] ?: '';
	
	$poster = LH_Streaming_Plugin::get_localized_poster_url($post_id, 'w500');
	$backdrop = isset($tmdb['backdrop_path']) ? 'https://image.tmdb.org/t/p/w1280' . $tmdb['backdrop_path'] : '';
	$year = isset($tmdb['release_date']) ? substr($tmdb['release_date'], 0, 4) : '';
	$rating = isset($tmdb['vote_average']) ? number_format($tmdb['vote_average'], 1) : '';
	$runtime = isset($tmdb['runtime']) ? $tmdb['runtime'] : '';
?>
<div class="lh-single-video" <?php if ($backdrop) : ?>style="--backdrop: url('<?php echo esc_url($backdrop); ?>')"<?php endif; ?>>
	
	<?php if ($backdrop) : ?>
	<div class="lh-single-video__backdrop"></div>
	<?php endif; ?>

	<div class="lh-single-video__hero">
		<?php if ($poster) : ?>
		<div class="lh-single-video__poster">
			<img src="<?php echo esc_url($poster); ?>" alt="<?php echo esc_attr($localized_title); ?>" />
		</div>
		<?php endif; ?>

		<div class="lh-single-video__meta">
			<h1 class="lh-single-video__title"><?php echo esc_html($localized_title); ?></h1>

			<div class="lh-single-video__details">
				<?php 
				// Get country for display in details line (translated to current language)
				$country_display = '';
				if (!empty($video_details['country'])) {
					$country_display = LH_Streaming_Plugin::translate_countries($video_details['country']);
				} elseif (!empty($tmdb['countries'])) {
					$country_display = LH_Streaming_Plugin::translate_countries($tmdb['countries']);
				}
				if ($country_display) : ?>
					<span class="lh-detail"><?php echo esc_html($country_display); ?></span>
				<?php endif; ?>
				<?php if ($year) : ?>
					<span class="lh-detail"><?php echo esc_html($year); ?></span>
				<?php endif; ?>
				<?php if ($runtime) : ?>
					<span class="lh-detail"><?php echo esc_html($runtime); ?> min</span>
				<?php endif; ?>
				<?php if ($rating) : ?>
					<span class="lh-detail lh-detail--rating">★ <?php echo esc_html($rating); ?></span>
				<?php endif; ?>
			</div>

			<?php
			$genres = get_the_terms($post_id, 'lh_genre');
			if ($genres && !is_wp_error($genres)) :
			?>
			<div class="lh-single-video__genres">
				<?php foreach ($genres as $genre) : ?>
					<a href="<?php echo esc_url(get_term_link($genre)); ?>" class="lh-genre-tag"><?php echo esc_html($genre->name); ?></a>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<?php if ($localized_overview || has_excerpt()) : ?>
			<div class="lh-single-video__overview">
				<?php 
				if ($localized_overview) {
					echo '<p>' . esc_html($localized_overview) . '</p>';
				} elseif (has_excerpt()) {
					the_excerpt();
				}
				?>
			</div>
			<?php endif; ?>

			<?php if (!empty($tmdb['cast'])) : ?>
			<div class="lh-single-video__cast">
				<strong><?php esc_html_e('Cast:', 'lh-streaming'); ?></strong>
				<?php 
				$cast = array_slice($tmdb['cast'], 0, 5);
				echo esc_html(implode(', ', $cast));
				?>
			</div>
			<?php endif; ?>

			<?php if (!empty($tmdb['director'])) : ?>
			<div class="lh-single-video__director">
				<strong><?php esc_html_e('Director:', 'lh-streaming'); ?></strong>
				<?php echo esc_html($tmdb['director']); ?>
			</div>
			<?php endif; ?>

			<?php if (!empty($video_details['resolution']) || !empty($video_details['audio_tracks']) || !empty($video_details['subtitle_tracks'])) : ?>
			<div class="lh-single-video__tech-details">
				<?php if (!empty($video_details['resolution'])) : ?>
				<div class="lh-tech-detail">
					<span class="lh-tech-detail__icon">📺</span>
					<span class="lh-tech-detail__label"><?php esc_html_e('Resolution:', 'lh-streaming'); ?></span>
					<span class="lh-tech-detail__value"><?php echo esc_html($video_details['resolution']); ?></span>
				</div>
				<?php endif; ?>
				<?php if (!empty($video_details['audio_tracks'])) : ?>
				<div class="lh-tech-detail">
					<span class="lh-tech-detail__icon">🔊</span>
					<span class="lh-tech-detail__label"><?php esc_html_e('Audio:', 'lh-streaming'); ?></span>
					<span class="lh-tech-detail__value"><?php echo esc_html($video_details['audio_tracks']); ?></span>
				</div>
				<?php endif; ?>
				<?php if (!empty($video_details['subtitle_tracks'])) : ?>
				<div class="lh-tech-detail">
					<span class="lh-tech-detail__icon">💬</span>
					<span class="lh-tech-detail__label"><?php esc_html_e('Subtitles:', 'lh-streaming'); ?></span>
					<span class="lh-tech-detail__value"><?php echo esc_html($video_details['subtitle_tracks']); ?></span>
				</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<div class="lh-single-video__share">
				<span class="lh-share__label"><?php echo esc_html(LH_Streaming_Plugin::t('share')); ?>:</span>
				<div class="lh-share__buttons">
					<button type="button" class="lh-share__btn lh-share__btn--copy" data-url="<?php echo esc_url(get_permalink()); ?>" title="<?php echo esc_attr(LH_Streaming_Plugin::t('copy_link')); ?>">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
					</button>
					<a href="https://wa.me/?text=<?php echo urlencode($localized_title . ' - ' . get_permalink()); ?>" target="_blank" rel="noopener" class="lh-share__btn lh-share__btn--whatsapp" title="WhatsApp">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
					</a>
					<a href="https://twitter.com/intent/tweet?text=<?php echo urlencode($localized_title); ?>&url=<?php echo urlencode(get_permalink()); ?>" target="_blank" rel="noopener" class="lh-share__btn lh-share__btn--twitter" title="X/Twitter">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
					</a>
					<a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode(get_permalink()); ?>" target="_blank" rel="noopener" class="lh-share__btn lh-share__btn--facebook" title="Facebook">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
					</a>
				</div>
			</div>
		</div>
	</div>

	<div class="lh-single-video__player">
		<?php echo LH_Streaming_Plugin::render_player_with_paywall($post_id); ?>
	</div>

	<div class="lh-single-video__related">
		<?php echo do_shortcode('[lh_related id="' . $post_id . '" count="6"]'); ?>
	</div>
</div>
<?php
endwhile;

// Footer is rendered automatically via wp_footer hook
wp_footer();
?>
<script>
document.querySelectorAll('.lh-share__btn--copy').forEach(function(btn) {
	btn.addEventListener('click', function() {
		var url = this.dataset.url;
		navigator.clipboard.writeText(url).then(function() {
			btn.classList.add('copied');
			setTimeout(function() { btn.classList.remove('copied'); }, 2000);
		});
	});
});
</script>
</body>
</html>
