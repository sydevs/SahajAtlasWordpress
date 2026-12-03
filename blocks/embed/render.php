<?php
/**
 * This file renders the block's front-end output. It shares `sahaj_atlas_render_embed()` with the
 * shortcode.
 *
 * `block.json` references this file as `"render": "file:./render.php"` (WP 6.1+). This is why the
 * block needs no `render_callback`.
 *
 * @package SahajAtlas
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$sahaj_atlas_embed = sahaj_atlas_normalize_attrs(
	isset( $attributes ) && is_array( $attributes ) ? $attributes : array(),
	'block'
);

$sahaj_atlas_markup = sahaj_atlas_render_embed( $sahaj_atlas_embed );

if ( '' === $sahaj_atlas_markup ) {
	return;
}

/*
 * ⚠ This markup does NOT pass through `wp_kses`. Passing it through once broke the block silently:
 * `safecss_filter_attr()`'s allowlist has no `display` property, so it stripped `display:block`
 * from the element's style, and the shortcode, which does not sanitize, stayed correct. The element
 * carries no style now, but `wp_kses`'s allowlist has no `<sahaj-atlas>` either, and drops the tag.
 *
 * Sanitizing here buys nothing anyway. `sahaj_atlas_element_markup()` builds a fixed string. No
 * attribute value comes from a caller. The route rides on the script URL, not on
 * the element. `wp_kses` belongs on content someone else authored.
 */
printf(
	'<div %s>%s</div>',
	// `get_block_wrapper_attributes()` applies alignment and theme block styles.
	wp_kses_data( get_block_wrapper_attributes() ),
	$sahaj_atlas_markup // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sahaj_atlas_element_markup() builds this string. See the comment above.
);
