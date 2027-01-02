<?php
/**
 * The Atlas page: creating it, recognising it, and rendering it.
 *
 * The plugin owns exactly one page per site. This is the design, not a simplified version of a
 * block-based one: four of the nine surveyed client sites build pages with Elementor, WPBakery or
 * Beaver Builder, where a Gutenberg block never appears.
 * Owning the page means no block to place, no page builder to fight, one widget per page by
 * design, and one clear target for the path router.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/** The template slug, used by both the block-theme and classic-theme paths. */
define( 'SAHAJ_ATLAS_TEMPLATE', 'sahaj-atlas-page' );

/**
 * @return int The Atlas page's id, or 0 when no page exists yet.
 */
function sahaj_atlas_page_id() {
	return (int) get_option( SAHAJ_ATLAS_OPTION_PAGE, 0 );
}

/**
 * Each atlas page with the language its translation plugin names it in, the Atlas page first.
 *
 * A site translated with Polylang or WPML has one copy of the page per language, each a post of its
 * own at an address of its own (`/fr/trouver-un-cours/`). Each is the atlas in its language: it
 * routes under its own path and tells the widget so as `base`, and SahajCloud learns it as that
 * language's page (sydevs/SahajAtlasWeb#667). Neither plugin installed, this is the Atlas page
 * alone, with no language to name.
 *
 * ⚠ Both translation APIs are read through what each documents for other plugins — Polylang's
 * `pll_get_post_translations()`, WPML's `wpml_element_trid` and `wpml_get_element_translations`
 * filters — so a site running neither pays one `function_exists()` and two filters nobody hooks.
 * One reader, however many callers: `sahaj_atlas_page_ids()` is this function's keys.
 *
 * ⚠ Each source is asked for the language the way that plugin itself spells one for `hreflang`,
 * which is not the same field twice. `determine_locale()` answers for neither: it describes the
 * request, not a page.
 *
 * @return array<int, string> Page id → its language, or an empty string where no source named one.
 */
function sahaj_atlas_page_translations() {
	$id = sahaj_atlas_page_id();

	if ( 0 === $id ) {
		return array();
	}

	$found = array();

	if ( function_exists( 'pll_get_post_translations' ) ) {
		// ⚠ The locale, not the map's key, which is the slug a volunteer edits on the Languages
		// screen. Renamed to another language's code — `uk` for British English — the key files
		// that page under that language. The locale is what Polylang's own `hreflang` rows carry.
		foreach ( (array) pll_get_post_translations( $id ) as $translation ) {
			$found[ (int) $translation ] = (string) pll_get_post_language( $translation, 'locale' );
		}
	}

	$trid = apply_filters( 'wpml_element_trid', null, $id, 'post_page' );

	if ( $trid ) {
		// The key here is WPML's own language code, which no screen renames.
		foreach ( (array) apply_filters( 'wpml_get_element_translations', null, $trid, 'post_page' ) as $language => $translation ) {
			if ( is_object( $translation ) && isset( $translation->element_id ) ) {
				$found[ (int) $translation->element_id ] = (string) $language;
			}
		}
	}

	$out = array( $id => isset( $found[ $id ] ) ? $found[ $id ] : '' );

	unset( $found[ $id ] );

	foreach ( $found as $translation => $language ) {
		if ( $translation > 0 && 'page' === get_post_type( $translation ) && 'publish' === get_post_status( $translation ) ) {
			$out[ $translation ] = $language;
		}
	}

	return $out;
}

/**
 * The Atlas page and each published translation of it, the Atlas page first.
 *
 * @return int[]
 */
function sahaj_atlas_page_ids() {
	return array_keys( sahaj_atlas_page_translations() );
}

/**
 * Is this request the Atlas page, or a translation of it?
 *
 * ⚠ This compares the id, not the template. A volunteer who duplicates the page creates a second
 * post with the same template meta. Only one of them is the real Atlas page, and the duplicate
 * must not enqueue a second widget. Diagnostics reports duplicates on its own. A translation made
 * with Polylang or WPML is not a duplicate: it is the atlas in another language
 * (`sahaj_atlas_page_ids()`).
 *
 * @param int|null $post_id Optional post to test instead of the current one.
 * @return bool
 */
function sahaj_atlas_is_atlas_page( $post_id = null ) {
	if ( null === $post_id ) {
		if ( ! is_page() ) {
			return false;
		}

		$post_id = get_queried_object_id();
	}

	return in_array( (int) $post_id, sahaj_atlas_page_ids(), true );
}

/**
 * The atlas page this request is on: the translation being served, else the Atlas page itself.
 *
 * Off any atlas page — a cron run, the settings screen, the sitemap — the Atlas page answers, so
 * every caller describing "the page" without a request to go by keeps describing the one it always did.
 *
 * @return int The page id, or 0 when no Atlas page exists.
 */
function sahaj_atlas_current_page_id() {
	// ⚠ The query first: a conditional tag with no `$wp_query` yet is a `_doing_it_wrong()`.
	if ( isset( $GLOBALS['wp_query'] ) && ! is_admin() && sahaj_atlas_is_atlas_page() ) {
		return (int) get_queried_object_id();
	}

	return sahaj_atlas_page_id();
}

/**
 * Is the Atlas page present and publicly viewable?
 *
 * @return bool
 */
function sahaj_atlas_page_is_healthy() {
	$id = sahaj_atlas_page_id();

	if ( 0 === $id ) {
		return false;
	}

	$post = get_post( $id );

	return $post instanceof WP_Post && 'page' === $post->post_type && 'publish' === $post->post_status;
}

/**
 * Register the page template with whichever of core's two systems the theme uses.
 *
 * Runs on `init` because `register_block_template()` takes a translated title.
 */
function sahaj_atlas_register_page_template() {
	if ( wp_is_block_theme() && function_exists( 'register_block_template' ) ) {
		/*
		 * Block themes (WP 6.7+). Core renders this through `template-canvas.php`, which already
		 * emits the doctype and calls `wp_head()`, `wp_body_open()` and `wp_footer()`. So listing
		 * the header part, the atlas and the footer part is the whole page — every hook stays
		 * intact, with no hand-written HTML.
		 *
		 * The atlas opens inline, as tall as what it shows (SahajAtlasWeb#466), so the page keeps
		 * the site's header and footer like any other (owner, 2026-12-02). A theme with no `header`
		 * or `footer` part renders nothing for it.
		 */
		register_block_template(
			'sahaj-atlas//' . SAHAJ_ATLAS_TEMPLATE,
			array(
				'title'       => __( 'Sahaj Atlas', 'sahaj-atlas' ),
				'description' => __( 'The site header, the atlas, then the site footer.', 'sahaj-atlas' ),
				'post_types'  => array( 'page' ),
				'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
					. '<!-- wp:sahaj-atlas/page /-->'
					. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			)
		);

		return;
	}

	add_filter( 'theme_page_templates', 'sahaj_atlas_offer_page_template' );
}

/**
 * Offer the template in the classic page-attributes dropdown.
 *
 * @param array $templates Existing templates.
 * @return array
 */
function sahaj_atlas_offer_page_template( $templates ) {
	$templates[ SAHAJ_ATLAS_TEMPLATE . '.php' ] = __( 'Sahaj Atlas', 'sahaj-atlas' );

	return $templates;
}

/**
 * Swap in the plugin's template for the Atlas page on a classic theme.
 *
 * `locate_template()` will not find our file in the theme, so core falls through to `page.php`.
 * This function replaces that. Block themes are handled by `register_block_template()` above, and
 * pass through here untouched.
 *
 * @param string $template The template core resolved.
 * @return string
 */
function sahaj_atlas_template_include( $template ) {
	if ( ! sahaj_atlas_is_atlas_page() ) {
		return $template;
	}

	if ( wp_is_block_theme() && function_exists( 'register_block_template' ) ) {
		return $template;
	}

	return SAHAJ_ATLAS_DIR . 'templates/atlas-page.php';
}

/**
 * Switch a theme's decorative band off on the Atlas page, through the theme's own switch.
 *
 * Only a page-title strip goes, and only where the theme itself lets a page turn it off. Branding
 * and navigation never do.
 *
 * ⚠ A theme's banner image is branding, and stays (owner, 2026-12-01). Hiding it answered the
 * compact card (#35, #58), and SahajAtlasWeb#466 removed the card.
 *
 * ⚠ A hook the theme publishes, never a CSS rule of ours over the theme's own: the rest of the
 * header is laid out around whatever the theme decided to print, so hiding one piece of it leaves
 * the others misplaced.
 *
 * ⚠ Not gated on the active theme. A filter nobody applies costs nothing, and a gate is one more
 * list to drift. Every name below is read from that theme's source, and `pnpm test:browser`
 * measures the free editions. A paid edition is covered only where it kept the filter.
 */
function sahaj_atlas_quiet_theme_bands() {
	if ( ! sahaj_atlas_is_atlas_page() ) {
		return;
	}

	// OceanWP's page-title strip. The theme gates it on this filter for its own distraction-free
	// modes, so a page without the strip is a shape OceanWP already ships.
	add_filter( 'ocean_display_page_header', '__return_false' );

	// Seva Lite's page-title strip, breadcrumbs included.
	add_filter( 'seva_lite_page_title', '__return_false' );
}

/**
 * Mark the Atlas page, for `assets/atlas-page.css` and for the loopback probe.
 *
 * ⚠ Gated on the page, not on the template, and that is what keeps the header offset on a template
 * this plugin did not supply (#39). `sahaj_atlas_read_page()` reads the class back to tell an Atlas
 * page that rendered without its element from an address something else answered entirely.
 *
 * @param array $classes Body classes.
 * @return array
 */
function sahaj_atlas_body_class( $classes ) {
	if ( ! sahaj_atlas_is_atlas_page() ) {
		return $classes;
	}

	$classes[] = 'sahaj-atlas-page';

	return $classes;
}

/**
 * Create the Atlas page, from the settings screen's button.
 *
 * ⚠ Never create this page on activation. Two reasons apply. First, a hard rule: activation runs
 * before `init`, and WordPress 6.7 raises `_doing_it_wrong` for a translated string produced that
 * early, so a page with a translated title cannot be created there at all. Second, manners: a
 * plugin that silently creates content on activation leaves the admin something to find and undo.
 *
 * @return int|WP_Error The page id.
 */
function sahaj_atlas_create_page() {
	if ( sahaj_atlas_page_is_healthy() ) {
		return sahaj_atlas_page_id();
	}

	$id = wp_insert_post(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => __( 'Find a meditation class', 'sahaj-atlas' ),
			'post_name'      => sanitize_title( __( 'find-a-class', 'sahaj-atlas' ) ),
			'post_content'   => '',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		),
		true
	);

	if ( is_wp_error( $id ) ) {
		return $id;
	}

	/*
	 * ⚠ One meta value serves both theme kinds, though it reads like it should not. A classic theme
	 * needs the `.php` filename, which is what `theme_page_templates` offers. A block theme matches
	 * by template slug, which has no suffix. Core reconciles the two: `resolve_block_template()`
	 * runs every candidate through `_strip_template_file_suffix()` before comparing, so
	 * `sahaj-atlas-page.php` matches the registered `sahaj-atlas//sahaj-atlas-page`. This is
	 * verified in the core source, and end to end on both WordPress 6.7 (the fleet's floor) and the
	 * current version — see `tests/render.mjs`, which asserts the block run renders one document,
	 * not the classic file's second, theme-compat one. Storing the suffix-less slug instead would break
	 * classic themes. Do not branch to "fix" this.
	 */
	update_post_meta( $id, '_wp_page_template', SAHAJ_ATLAS_TEMPLATE . '.php' );
	update_option( SAHAJ_ATLAS_OPTION_PAGE, (int) $id );

	return (int) $id;
}

/**
 * Pages carrying our template that are not the Atlas page.
 *
 * A duplicated page renders the template and would enqueue a second widget on its own URL. That is
 * not fatal — each page has one widget — but it is two atlases on one site fighting for the same
 * canonical, so the settings screen reports them.
 *
 * @return int[]
 */
function sahaj_atlas_stray_pages() {
	$found = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'numberposts'      => 20,
			'fields'           => 'ids',
			'suppress_filters' => false,
			'meta_query'       => array(
				array(
					'key'   => '_wp_page_template',
					'value' => SAHAJ_ATLAS_TEMPLATE . '.php',
				),
			),
		)
	);

	return array_values( array_diff( array_map( 'intval', $found ), sahaj_atlas_page_ids() ) );
}
