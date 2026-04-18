<?php
// Custom template for genre archive - without theme header/footer
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class('lh-streaming-page lh-genre-archive'); ?>>
<?php wp_body_open(); ?>

<?php
// Render the site header/menu
LH_Streaming_Plugin::render_site_header();

$term = get_queried_object();
$genre_name = $term ? $term->name : '';
$genre_description = $term ? $term->description : '';
?>

<div class="lh-genre-archive">
	<div class="lh-genre-archive__header">
		<h1 class="lh-genre-archive__title"><?php echo esc_html($genre_name); ?></h1>
		<?php if ($genre_description) : ?>
		<p class="lh-genre-archive__description"><?php echo esc_html($genre_description); ?></p>
		<?php endif; ?>
	</div>

	<div class="lh-genre-archive__grid">
		<?php if (have_posts()) : ?>
			<?php while (have_posts()) : the_post(); 
				$post_id = get_the_ID();
				$tmdb_data = get_post_meta($post_id, '_lh_tmdb_data', true);
				$tmdb = $tmdb_data ? json_decode($tmdb_data, true) : [];
				
				// Get localized title
				$localized = LH_Streaming_Plugin::get_localized_video_data($post_id);
				$title = $localized['title'] ?: get_the_title();
				
				$thumbnail = LH_Streaming_Plugin::get_localized_poster_url($post_id, 'w500');
				$year = isset($tmdb['release_date']) ? substr($tmdb['release_date'], 0, 4) : '';
			?>
			<a href="<?php the_permalink(); ?>" class="lh-video-card">
				<div class="lh-video-card__poster">
					<?php if ($thumbnail) : ?>
					<img src="<?php echo esc_url($thumbnail); ?>" alt="<?php echo esc_attr($title); ?>" loading="lazy" />
					<?php else : ?>
					<div class="lh-video-card__placeholder"></div>
					<?php endif; ?>
				</div>
				<div class="lh-video-card__info">
					<h3 class="lh-video-card__title"><?php echo esc_html($title); ?></h3>
					<?php if ($year) : ?>
					<span class="lh-video-card__year"><?php echo esc_html($year); ?></span>
					<?php endif; ?>
				</div>
			</a>
			<?php endwhile; ?>
		<?php else : ?>
			<p class="lh-genre-archive__empty"><?php esc_html_e('No videos found in this genre.', 'lh-streaming'); ?></p>
		<?php endif; ?>
	</div>

	<?php
	// Pagination
	the_posts_pagination([
		'mid_size' => 2,
		'prev_text' => '&laquo;',
		'next_text' => '&raquo;',
		'class' => 'lh-pagination',
	]);
	?>
</div>

<?php
// Footer is rendered automatically via wp_footer hook
wp_footer();
?>
</body>
</html>
