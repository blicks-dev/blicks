<?php
/**
 * Template: Blicks full width. The theme's header and footer around the page content alone — no
 * page title, sidebar or comments; the blocks carry the design.
 *
 * Loaded through `template_include` by {@see \Blicks\Core\FullWidth::include()}.
 *
 * @package Blicks
 * @since 2.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="site-main <?php echo esc_attr( \Blicks\Core\FullWidth::WRAPPER ); ?>">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</main>
<?php
get_footer();
