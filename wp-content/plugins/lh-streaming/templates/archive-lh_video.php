<?php
/**
 * Archive template for lh_video post type
 */

if (!defined('ABSPATH')) exit;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<?php wp_head(); ?>
</head>
<body <?php body_class('lh-streaming-archive'); ?>>
<?php wp_body_open(); ?>

<?php LH_Streaming_Plugin::render_site_header(); ?>

<main class="lh-archive">
	<div class="lh-archive__container">
		<h1 class="lh-archive__title"><?php echo esc_html(LH_Streaming_Plugin::t('videos')); ?></h1>
		
		<?php if (have_posts()): ?>
			<div class="lh-video-grid">
				<?php while (have_posts()): the_post(); 
					$video_id = get_the_ID();
					$tmdb_data = get_post_meta($video_id, '_lh_tmdb_data', true);
					$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
					$poster = LH_Streaming_Plugin::get_localized_poster_url($video_id, 'w500');
					$localized = LH_Streaming_Plugin::get_localized_video_data($video_id);
					$title = $localized['title'] ?: get_the_title();
					$year = !empty($tmdb['release_date']) ? substr($tmdb['release_date'], 0, 4) : '';
					$rating = !empty($tmdb['vote_average']) ? round($tmdb['vote_average'], 1) : '';
				?>
				<a href="<?php the_permalink(); ?>" class="lh-video-card">
					<div class="lh-video-card__thumbnail">
						<?php if ($poster): ?>
							<img src="<?php echo esc_url($poster); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" loading="lazy">
						<?php else: ?>
							<div class="lh-video-card__placeholder">
								<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
									<polygon points="5 3 19 12 5 21 5 3"></polygon>
								</svg>
							</div>
						<?php endif; ?>
						<div class="lh-video-card__overlay">
							<svg class="lh-video-card__play" width="50" height="50" viewBox="0 0 24 24" fill="white">
								<polygon points="5 3 19 12 5 21 5 3"></polygon>
							</svg>
						</div>
					</div>
					<div class="lh-video-card__info">
						<h3 class="lh-video-card__title"><?php echo esc_html($title); ?></h3>
						<div class="lh-video-card__meta">
							<?php if ($year): ?>
								<span class="lh-video-card__year"><?php echo esc_html($year); ?></span>
							<?php endif; ?>
							<?php if ($rating): ?>
								<span class="lh-video-card__rating">★ <?php echo esc_html($rating); ?></span>
							<?php endif; ?>
						</div>
					</div>
				</a>
				<?php endwhile; ?>
			</div>
			
			<div class="lh-archive__pagination">
				<?php
				the_posts_pagination([
					'mid_size' => 2,
					'prev_text' => '← ' . LH_Streaming_Plugin::t('previous'),
					'next_text' => LH_Streaming_Plugin::t('next') . ' →',
				]);
				?>
			</div>
		<?php else: ?>
			<p class="lh-archive__empty"><?php echo esc_html(LH_Streaming_Plugin::t('no_videos')); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php LH_Streaming_Plugin::render_site_footer(); ?>

<?php wp_footer(); ?>
</body>
</html>
