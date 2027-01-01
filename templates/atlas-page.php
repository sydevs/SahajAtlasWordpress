<?php
/**
 * The Atlas page, for a classic theme.
 *
 * This prints the site header, then the atlas, then the site footer (owner, 2026-12-02). The atlas
 * is as tall as what it shows (SahajAtlasWeb#466), so the page ends the way the site's others do.
 *
 * ⚠ `wp_footer()` fires on every path. It prints the admin bar, other plugins' scripts, and — on a
 * classic theme — the widget's own script module, so skipping it stops the atlas from loading at
 * all. The theme's `footer.php` fires it. Where the theme has none, this page fires it itself.
 *
 * ⚠ This file never runs on a block theme: `sahaj_atlas_template_include()` returns early there.
 * That guard keeps `get_header()` away from a block theme. A block theme has no `header.php`.
 * `get_header()` would then fall through to `wp-includes/theme-compat/header.php`. It would print
 * a second, 2010-era `<!DOCTYPE html>`. That failure is silent, not loud. `tests/render.mjs`
 * counts doctypes to catch it.
 *
 * ⚠ The theme's `header.php` opens wrappers that its `footer.php` closes, so the atlas sits inside
 * them as any page's content does. A `transform`, `filter` or `contain` on one of them confines the
 * widget's expanded map to that wrapper (SahajAtlasWeb#466's `docs/embedding.md`, "The expanded
 * map").
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/*
 * ⚠ A classic theme with no `header.php` or `footer.php` would hit the same theme-compat fallback
 * as a block theme. This page then prints its own minimal document, or its end, instead. This case
 * is rare. Its failure mode is a malformed page, not an error anyone would notice.
 *
 * ⚠ Look in the theme's own directories, never through `locate_template()`. That function falls
 * through to theme-compat itself, so it always finds one. `tests/render.mjs` renders a theme with
 * neither file, and one with a header and no footer.
 */
$sahaj_atlas_has_part = function ( $file ) {
	return file_exists( get_stylesheet_directory() . '/' . $file )
		|| file_exists( get_template_directory() . '/' . $file );
};

$sahaj_atlas_theme_chrome = $sahaj_atlas_has_part( 'header.php' );

if ( $sahaj_atlas_theme_chrome ) {
	get_header();
} else {
	?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php
	wp_body_open();
}

// ⚠ After the theme's own header, never at `wp_body_open`: the atlas opens inline, where its
// element sits (SahajAtlasWeb#466), so printing it earlier would put the atlas above the header.
echo sahaj_atlas_page_element_markup( 'template' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built in includes/embed.php; children escaped in includes/seo.php.

// ⚠ Only after the theme's own header. Its `footer.php` closes the wrappers that `header.php` opened,
// so after this page's minimal document it would close wrappers nothing opened.
if ( $sahaj_atlas_theme_chrome && $sahaj_atlas_has_part( 'footer.php' ) ) {
	get_footer();
} else {
	wp_footer();
	?>
</body>
</html>
	<?php
}
