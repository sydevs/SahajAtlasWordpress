<?php
/**
 * The one embed on a page: which one wins, what its script URL is, and where its element goes.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/**
 * The embed chosen for this request, or null. Shape: array{map:bool, home:string, locale:string, source:string}.
 *
 * @var array|null
 */
$GLOBALS['sahaj_atlas_active'] = null;

/** Whether the `<sahaj-atlas>` element has already been printed for this request. */
$GLOBALS['sahaj_atlas_printed'] = false;

/**
 * Decide the page's one embed and enqueue the widget for it.
 *
 * ⚠ This runs once, server-side, on `template_redirect`. The widget refuses a second copy
 * (`resolveElement()` in the loader), so two embeds on one page means one of them silently does
 * nothing. Deciding here, before `wp_head` and before any render callback runs, means the choice
 * comes from the whole post, not from whichever block happens to render first.
 */
function sahaj_atlas_resolve_and_enqueue() {
	// ⚠ `is_feed()` too. A feed request is singular and reaches this far, and the element belongs
	// in a page body — `sahaj_atlas_content_element()` would otherwise spend the one print on a
	// feed item and leave the page itself empty.
	if ( is_admin() || is_feed() || ! is_singular() ) {
		return;
	}

	$key = sahaj_atlas_api_key();

	if ( '' === $key ) {
		return;
	}

	$active = sahaj_atlas_resolve_embed();

	if ( null === $active ) {
		return;
	}

	/*
	 * ⚠ An editor canvas gets the static placeholder instead, and leaving this global null is what
	 * withholds the element the widget would otherwise mount — see
	 * `sahaj_atlas_editor_placeholder()`. The Atlas page is excluded on purpose: the widget there is
	 * the page, and that behaviour predates this guard.
	 */
	if ( 'page' !== $active['source'] && sahaj_atlas_bb_editing() ) {
		return;
	}

	sahaj_atlas_activate( $active );
}

/**
 * Make `$embed` this request's one embed, and enqueue the widget for it.
 *
 * @param array $embed A normalized embed.
 */
function sahaj_atlas_activate( $embed ) {
	$GLOBALS['sahaj_atlas_active'] = $embed;

	/*
	 * ⚠ Use `wp_enqueue_script_module`, never `wp_enqueue_script`. Core prints a script module on
	 * its own hooks — `wp_footer` on a classic theme, `wp_head` on a block theme — and every print
	 * decision in this file is written against that timing. `'strategy' => 'defer'` is no slower,
	 * so page speed does not separate the two; the print order does. `auto.js` itself has run as a
	 * classic script or as a module since SahajAtlasWeb#409, so syntax does not separate them either.
	 *
	 * The version argument is `null` on purpose. `false` would make core append `?ver=<wp version>`
	 * to a URL whose query string is the widget's whole configuration. The widget origin already
	 * serves these files `must-revalidate`, so cache-busting is handled there.
	 */
	wp_enqueue_script_module( 'sahaj-atlas', sahaj_atlas_script_url( $embed ), array(), null );
}

/**
 * Let an in-content embed claim the page as it renders, when nothing claimed it on
 * `template_redirect`.
 *
 * ⚠ The resolve above reads `post_content` and our own Beaver Builder module, and nothing else. A
 * shortcode in a page builder's text module, a widget, or a theme-builder template still renders
 * through `do_shortcode()`, but never reached the scan — so no embed was active, the element was
 * refused, and an editor was told another atlas "came first" on a page that had none. Deciding
 * early still wins whenever it can: this only fills a request that resolved nothing.
 *
 * ⚠ The script must still have a print ahead of it. Core prints script modules at `wp_footer` on a
 * classic theme, and at `wp_head` on a block theme before 6.9 — a block theme renders its template
 * before `wp_head`, so its content is still in time. An element with no loader is an empty box.
 *
 * @param array $embed The embed rendering now.
 */
function sahaj_atlas_claim_embed( $embed ) {
	if ( null !== $GLOBALS['sahaj_atlas_active'] || $GLOBALS['sahaj_atlas_printed'] ) {
		return;
	}

	if ( is_admin() || is_feed() || ! is_singular() ) {
		return;
	}

	if ( did_action( 'wp_footer' ) || ( wp_is_block_theme() && did_action( 'wp_head' ) ) ) {
		return;
	}

	sahaj_atlas_activate( $embed );
}

/**
 * Which embed this page has, in priority order: the Atlas page, a Beaver Builder layout, a block,
 * then a shortcode.
 *
 * @return array|null
 */
function sahaj_atlas_resolve_embed() {
	if ( sahaj_atlas_is_atlas_page() ) {
		/*
		 * ⚠ `locale` is empty here, and load-bearing. The widget opens in the first language the
		 * script lists, so only an empty list leaves `sahaj_atlas_script_locale()` leading with the
		 * page's own — the language `sahaj_atlas_seo_fetch()` writes the head in. A list of ours
		 * would describe a language the map is not showing, with a full `<head>` and a 200 either way.
		 */
		return array(
			'map'    => true,
			'home'   => sahaj_atlas_start_route(),
			'locale' => '',
			'source' => 'page',
		);
	}

	$post = get_post();

	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	/*
	 * ⚠ Ahead of both `post_content` scans, and decisive either way. `FLBuilder::render_content()`
	 * replaces `the_content` wholesale on a builder-enabled post, so a block or shortcode a
	 * conversion left behind is markup the page never serves. Resolving one would enqueue `auto.js`
	 * for an element nothing prints, and the visitor would get the script and no map.
	 */
	if ( sahaj_atlas_bb_enabled( $post ) ) {
		return sahaj_atlas_bb_embed( $post );
	}

	if ( has_block( 'sahaj-atlas/embed', $post ) ) {
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			$found = sahaj_atlas_find_block( $block );

			if ( null !== $found ) {
				return $found;
			}
		}
	}

	if ( has_shortcode( (string) $post->post_content, 'sahaj_atlas' ) ) {
		// The attributes are read again when the shortcode renders. This only confirms that one
		// exists, so the script is enqueued before `wp_head`.
		return sahaj_atlas_embed_from_shortcode( (string) $post->post_content );
	}

	return null;
}

/**
 * Depth-first search for our block, so one nested in a group or column still counts.
 *
 * @param array $block A parsed block.
 * @return array|null
 */
function sahaj_atlas_find_block( $block ) {
	if ( isset( $block['blockName'] ) && 'sahaj-atlas/embed' === $block['blockName'] ) {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		return sahaj_atlas_normalize_attrs( $attrs, 'block' );
	}

	if ( ! empty( $block['innerBlocks'] ) ) {
		foreach ( $block['innerBlocks'] as $inner ) {
			$found = sahaj_atlas_find_block( $inner );

			if ( null !== $found ) {
				return $found;
			}
		}
	}

	return null;
}

/**
 * Pull the first `[sahaj_atlas]`'s attributes out of post content.
 *
 * @param string $content Post content.
 * @return array|null
 */
function sahaj_atlas_embed_from_shortcode( $content ) {
	$pattern = get_shortcode_regex( array( 'sahaj_atlas' ) );

	if ( ! preg_match( '/' . $pattern . '/s', $content, $match ) ) {
		return null;
	}

	$attrs = shortcode_parse_atts( isset( $match[3] ) ? $match[3] : '' );

	return sahaj_atlas_normalize_attrs( is_array( $attrs ) ? $attrs : array(), 'shortcode' );
}

/**
 * One shape for block attributes and shortcode attributes alike.
 *
 * @param array  $attrs  Raw attributes.
 * @param string $source Where they came from.
 * @return array
 */
function sahaj_atlas_normalize_attrs( $attrs, $source ) {
	// The map by default, for a shortcode and a block alike. `map="false"` asks for the list alone.
	$map = isset( $attrs['map'] ) ? $attrs['map'] : true;

	if ( is_string( $map ) ) {
		$map = ! in_array( strtolower( trim( $map ) ), array( '', '0', 'false', 'no' ), true );
	}

	// ⚠ `atlas` is the deprecated spelling of `home`, kept so a shortcode, block or builder module
	// saved before the rename still opens where it did. `home` wins when both are set.
	$home = sahaj_atlas_route_from_input( sahaj_atlas_attr_string( $attrs, 'home' ) );

	if ( '' === $home ) {
		$home = sahaj_atlas_route_from_input( sahaj_atlas_attr_string( $attrs, 'atlas' ) );
	}

	// Anything that cannot be in a language tag separates two: a comma, a space, an Arabic comma.
	// `pt_BR` is WordPress's own spelling of `pt-BR`, and a word that is no tag is dropped. The widget
	// skips a language SahajCloud does not publish, so nothing here checks for one.
	$tags = preg_split( '/[^a-z0-9-]+/i', str_replace( '_', '-', sahaj_atlas_attr_string( $attrs, 'locale' ) ) );
	$tags = array_map( 'sahaj_atlas_canonical_tag', preg_grep( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i', $tags ) );

	return array(
		'map'    => (bool) $map,
		'home'   => $home,
		'locale' => implode( ',', array_unique( $tags ) ),
		'source' => $source,
	);
}

/**
 * One attribute as a string, empty where it is absent or is no scalar.
 *
 * ⚠ `sahaj_atlas_find_block()` reads a block's attributes straight out of `parse_blocks()`,
 * before core's schema coerces anything, so a hand-edited block comment can hand this an array.
 * Casting one raises an "Array to string conversion" warning on a visitor's page.
 *
 * @param array  $attrs Raw attributes.
 * @param string $name  Which attribute.
 * @return string
 */
function sahaj_atlas_attr_string( $attrs, $name ) {
	return isset( $attrs[ $name ] ) && is_scalar( $attrs[ $name ] ) ? (string) $attrs[ $name ] : '';
}

/**
 * A route the widget will accept, or an empty string.
 *
 * The widget refuses anything that is not site-relative. Its own `safePath` rejects
 * protocol-relative `//evil.com`, and the tab, LF and CR forms the URL parser strips before
 * parsing. This function rejects the same shapes, so a bad value in a shortcode never reaches an
 * attribute at all.
 *
 * @param string $route Candidate route.
 * @return string
 */
function sahaj_atlas_clean_route( $route ) {
	$route = trim( $route );

	if ( '' === $route ) {
		return '';
	}

	// Strip the characters the WHATWG URL parser removes before parsing, so `/\tevil` cannot
	// become `//evil` downstream.
	$route = str_replace( array( "\t", "\n", "\r" ), '', $route );

	if ( 0 !== strpos( $route, '/' ) ) {
		return '';
	}

	if ( 0 === strpos( $route, '//' ) || 0 === strpos( $route, '/\\' ) ) {
		return '';
	}

	return $route;
}

/**
 * A route from what a volunteer typed or pasted, or an empty string.
 *
 * The README tells volunteers to open their country on sahajatlas.com and paste the address, so
 * that address has to work. So do the same view's address on their own Atlas page, in either
 * routing shape, and a bare `gb/london`. Any other site's address names nothing here, and is
 * refused rather than read as a path.
 *
 * @param string $value A route, a slug path, or an address.
 * @return string
 */
function sahaj_atlas_route_from_input( $value ) {
	$value = trim( $value );

	if ( '' === $value ) {
		return '';
	}

	if ( preg_match( '#^https?://#i', $value ) ) {
		parse_str( (string) wp_parse_url( $value, PHP_URL_QUERY ), $args );

		if ( isset( $args[ SAHAJ_ATLAS_ROUTE_PARAM ] ) && is_string( $args[ SAHAJ_ATLAS_ROUTE_PARAM ] ) ) {
			return sahaj_atlas_clean_route( $args[ SAHAJ_ATLAS_ROUTE_PARAM ] );
		}

		$host = strtolower( (string) wp_parse_url( $value, PHP_URL_HOST ) );
		$path = untrailingslashit( (string) wp_parse_url( $value, PHP_URL_PATH ) );

		if ( strtolower( (string) wp_parse_url( SAHAJ_ATLAS_WIDGET_ORIGIN, PHP_URL_HOST ) ) === $host ) {
			return sahaj_atlas_clean_route( sahaj_atlas_decode_route_path( $path ) );
		}

		$page = sahaj_atlas_mount_url();

		// ⚠ Both sides are decoded before they are compared, as `sahaj_atlas_parse_request()`
		// does. `$page` spells a non-ASCII slug in the hex `utf8_uri_encode()` chose, while a
		// pasted address may carry it raw or in the other hex case, and a byte-wise `strpos()`
		// then misses — silently storing no route for an Atlas page at `/карта`.
		$base    = sahaj_atlas_page_base();
		$decoded = sahaj_atlas_decode_route_path( $path );

		// ⚠ The host is matched against its www-or-bare twin pair, not byte for byte. A volunteer
		// pastes the spelling their browser showed them, which is the twin of `home_url()` on
		// every site served at both (#112). A byte-wise compare stores no route and says nothing.
		$hosts = $page ? sahaj_atlas_site_hosts( (string) wp_parse_url( $page, PHP_URL_HOST ) ) : array();

		if ( '' !== $base && '' !== $decoded && in_array( sahaj_atlas_normalize_host( $host ), $hosts, true ) && 0 === strpos( $decoded . '/', $base . '/' ) ) {
			return sahaj_atlas_clean_route( (string) substr( $decoded, strlen( $base ) ) );
		}

		return '';
	}

	if ( 0 !== strpos( $value, '/' ) ) {
		$value = '/' . $value;
	}

	// A pasted address path arrives percent-encoded; a route is held decoded, like `?atlas=`.
	return sahaj_atlas_clean_route( '/' === $value ? '' : sahaj_atlas_decode_route_path( untrailingslashit( $value ) ) );
}

/**
 * Whether the atlas shows its line on how to use it. Off unless an admin ticked it.
 *
 * @return bool
 */
function sahaj_atlas_intro_shown() {
	return sahaj_atlas_option_ticked( SAHAJ_ATLAS_OPTION_INTRO );
}

/**
 * Whether the atlas starts long lists short, with "Show more". Off unless an admin ticked it.
 *
 * @return bool
 */
function sahaj_atlas_collapse_lists() {
	return sahaj_atlas_option_ticked( SAHAJ_ATLAS_OPTION_COLLAPSE );
}

/**
 * The embed's home view H, as the volunteer set it: the view the bare Atlas page shows, or an empty
 * string for the widget's own default — the client record's home region when SahajCloud has one, the
 * world list otherwise.
 *
 * ⚠ It is sent as the script's `home` parameter (owner, 2026-12-09), never as `atlas`: the widget's
 * `atlas` is a deprecated alias for it, and the page's own address only says where the visitor is.
 * It is a default and never an override. And it follows the home region's rule: the route is shown at the Atlas page's own address with no rewrite, so the page's metadata and
 * sitemap row are the start route's, with the page as canonical, and the route's spelled-out
 * address 301s to the page. SahajCloud composes all of that once it is sent as `home` (see
 * `sahaj_atlas_client_args()`); this plugin only redirects (`sahaj_atlas_home_redirect_target()`).
 * The world list is then `/world`.
 *
 * @return string
 */
function sahaj_atlas_start_route() {
	return sahaj_atlas_clean_route( (string) get_option( SAHAJ_ATLAS_OPTION_START_ROUTE, '' ) );
}

/**
 * The widget's script URL, which is its entire configuration surface.
 *
 * @param array $embed The resolved embed.
 * @return string
 */
function sahaj_atlas_script_url( $embed ) {
	$args = array( 'key' => sahaj_atlas_api_key() );

	/*
	 * ⚠ Send `map=false`, never `map=true`. The widget's spelling rule turns a boolean off only for
	 * the exact strings `false` or `0`. Any other value, including a missing parameter, leaves it
	 * on. Sending the default back only adds noise to a URL a host can read.
	 */
	if ( empty( $embed['map'] ) ) {
		$args['map'] = 'false';
	}

	// ⚠ `home`, never `atlas`: the widget's `atlas` is a deprecated alias for it, and the page's own
	// address (`?atlas=`, or the path below the page) only says where the visitor is.
	if ( '' !== $embed['home'] ) {
		$args['home'] = $embed['home'];
	}

	// `intro=true`, never `intro=false`: the line is off unless asked for, so off sends nothing.
	if ( sahaj_atlas_intro_shown() ) {
		$args['intro'] = 'true';
	}

	// The same for `collapse`: off unless asked for, so off sends nothing.
	if ( sahaj_atlas_collapse_lists() ) {
		$args['collapse'] = 'true';
	}

	/*
	 * ⚠ No `gestures` parameter: the widget's inline map is a still picture that a tap expands
	 * (SahajAtlasWeb#466, shipped in #592), so the page scrolls past it and the parameter does
	 * nothing. An older widget honoured it, and without it an in-content map took one finger and the
	 * wheel and the page stopped scrolling over it (SahajAtlasWeb#251).
	 */

	// ⚠ `base` goes with `routing=path`, always: it is the one place the widget learns where this
	// page's routes start, each translation its own (sydevs/SahajAtlasWeb#667). A widget sent
	// `routing=path` with no `base` falls back to the client record's one page, and so to query
	// routing on every translation.
	if ( 'page' === $embed['source'] && sahaj_atlas_path_routing_viable() ) {
		$base = sahaj_atlas_page_base();

		if ( '' !== $base ) {
			$args['routing'] = 'path';
			$args['base']    = $base;
		}
	}

	/*
	 * ⚠ Send a language rather than leave the widget to read `<html lang>`, which a theme may
	 * hard-code or omit while the SEO tags above the map follow `sahaj_atlas_locale()`. The widget
	 * lets a `?locale=` in the page's URL outrank this only when it names a listed language.
	 */
	$locale = sahaj_atlas_script_locale( $embed );

	if ( '' !== $locale ) {
		$args['locale'] = $locale;
	}

	/*
	 * ⚠ `alternates` names this site's own map pages in its other languages, so SahajCloud finds
	 * each before a visitor opens it (sydevs/SahajAtlasWeb#691). The translation plugin is the only
	 * source here that knows a page that early, and the widget reports what it is given.
	 *
	 * ⚠ Every pair it has goes, under no cap of ours (owner, 2027-01-02). The widget slices to its
	 * own bound only after dropping what it cannot use, so a cap here would spend a slot on a pair
	 * the widget then drops and cut a publishable page out of the list.
	 *
	 * ⚠ The head's `hreflang` rows are no substitute, and not always absent either. This plugin's
	 * own rows are SahajCloud's answer, naming only pages it already knows; nothing here suppresses
	 * Polylang's or WPML's, which name the same pages from the same source. The widget dedupes by
	 * path, so the overlap costs nothing where both arrive.
	 *
	 * ⚠ The separators go in raw: `add_query_arg()` adds no encoding of its own, so
	 * `rawurlencode_deep()` below is the one encode they take and `|` reaches the widget as `%7C`.
	 * Encoding a pair here would ship it as `%257C`.
	 */
	if ( 'page' === $embed['source'] ) {
		$mount      = sahaj_atlas_current_page_id();
		$alternates = array();

		// ⚠ The one page that list does not filter is the Atlas page, which stays in it whatever its
		// status so `sahaj_atlas_is_atlas_page()` keeps answering for it. Naming an unpublished one
		// would nominate an address a crawler is served a 404 for, and
		// `sahaj_atlas_page_is_healthy()` is where it is reported instead.
		$unpublished = sahaj_atlas_page_is_healthy() ? 0 : sahaj_atlas_page_id();

		foreach ( sahaj_atlas_page_translations() as $page_id => $language ) {
			// The page being rendered is the mount the report already names, not an alternate of
			// itself.
			if ( $page_id === $mount || $page_id === $unpublished ) {
				continue;
			}

			$tag = sahaj_atlas_locale_tag( $language );

			// A language that spells no tag drops its own pair and no other.
			if ( '' === $tag ) {
				continue;
			}

			// ⚠ The permalink as that page will report itself, trailing slash and all, never
			// `sahaj_atlas_page_url()`'s bare spelling: `POST /api/clients/report` keys a trailing
			// slash as another page, and outside path routing the widget passes a named page's path
			// through while the page itself files `window.location.pathname`.
			$alternates[] = $tag . '|' . sahaj_atlas_encode_url( sahaj_atlas_mount_url( $page_id ) );
		}

		if ( $alternates ) {
			$args['alternates'] = implode( ' ', $alternates );
		}
	}

	return add_query_arg( rawurlencode_deep( $args ), SAHAJ_ATLAS_WIDGET_ORIGIN . '/auto.js' );
}

/**
 * The script's `locale`: the embed's own languages, else the page's, with English after it when the
 * site offers that. The widget shows a language button when the list names two it speaks.
 *
 * ⚠ The page's own language leads, as the Atlas page's SEO head is written in it. The widget opens in
 * `<html lang>` when the list names it, and in the first listed otherwise.
 *
 * @param array $embed The resolved embed.
 * @return string Empty when there is no language to send, and `<html lang>` then decides.
 */
function sahaj_atlas_script_locale( $embed ) {
	if ( ! empty( $embed['locale'] ) ) {
		return $embed['locale'];
	}

	$own = sahaj_atlas_locale();

	if ( '' === $own || 'en' === explode( '-', $own )[0] || ! sahaj_atlas_option_ticked( SAHAJ_ATLAS_OPTION_ENGLISH ) ) {
		return $own;
	}

	// shortcut: a theme that hard-codes `lang="en"` on a page in another language opens its atlas in
	// English. Have the widget take the page's language apart from the list once a site has one.
	return $own . ',en';
}

/**
 * A WordPress locale, or a translation plugin's language, as the BCP 47 tag the widget and
 * SahajCloud both read.
 *
 * WordPress writes locales as `en_US` or `pt_BR`, and also as `de_DE_formal` or `ckb`; Polylang
 * names a language by its locale and WPML by its code, `fr` or `pt-br`. SahajCloud writes them as
 * `en-AU` or `pt-BR`. No reader needs an exact match: the widget narrows a tag to the nearest
 * language it offers — `preferredLocale()` for `locale=`, `matchLocale()` for an `alternates` pair
 * — and `sahaj_atlas_seo_fetch()` retries a refused tag without its region.
 *
 * ⚠ Refuse a value with no language subtag to read — `default`, `x` — rather than split it. The
 * SEO fetch would spend a round trip on it, and the widget would pin English over the page's
 * `<html lang>`. The trailing `(?:-|$)` keeps a two-letter variant out of the region group, so
 * `be_tarask` asks for `be`, not `be-TA` (#80).
 *
 * @param string $locale A WordPress locale, or a language a translation plugin named.
 * @return string
 */
function sahaj_atlas_locale_tag( $locale ) {
	$locale = str_replace( '_', '-', (string) $locale );

	if ( ! preg_match( '/^([a-z]{2,3})(?:-([A-Za-z]{2}))?(?:-|$)/', $locale, $parts ) ) {
		return '';
	}

	// A regional tag is sent as-is, so `pt-BR` and `en-AU` match exactly.
	return sahaj_atlas_canonical_tag( isset( $parts[2] ) ? $parts[1] . '-' . $parts[2] : $parts[1] );
}

/**
 * A language tag in the one spelling both readers match on: a lowercase language, an uppercase
 * two-letter region.
 *
 * ⚠ One owner for the casing, because the tag now has two sources. A volunteer types `DE` or
 * `pt-br` into an embed's `locale`, while the widget matches the list against `<html lang>` and
 * SahajCloud against its own `pt-BR`. Two spellings of one tag are two languages to both, and
 * `array_unique()` keeps a repeat only when both spellings agree.
 *
 * @param string $tag A language tag, in any casing.
 * @return string
 */
function sahaj_atlas_canonical_tag( $tag ) {
	$parts = explode( '-', strtolower( $tag ) );

	if ( isset( $parts[1] ) && 2 === strlen( $parts[1] ) && ctype_alpha( $parts[1] ) ) {
		$parts[1] = strtoupper( $parts[1] );
	}

	return implode( '-', $parts );
}

/**
 * The language this request renders in, as that same tag.
 *
 * ⚠ `determine_locale()`, not `get_locale()`: WPML, Polylang and TranslatePress switch it per
 * request, and core's own `<html lang>` falls back to it.
 *
 * @return string
 */
function sahaj_atlas_locale() {
	return sahaj_atlas_locale_tag( determine_locale() );
}

/**
 * Print the element in the content area, for a template this plugin did not supply.
 *
 * A page builder's canvas template, a theme-builder layout, a maintenance-mode plugin, or a
 * volunteer switching the page's template all replace the plugin's template with one that renders
 * header, content and footer. The Atlas page's content is empty, so this is where the element
 * belongs: inside the page, above the theme's own footer, which stays.
 *
 * ⚠ Refuse every caller that is not rendering the page body. `wp_trim_excerpt()` runs the content
 * through this same filter, and an SEO plugin asks for an excerpt while `<head>` is being built —
 * either one would spend the single print on a string nobody renders, leaving the page with no
 * element at all and the `wp_footer` fallback no-opping behind it.
 *
 * ⚠ Late priority, after `wpautop()`. At the default priority `wpautop()` wraps the element in a
 * `<p>`, and the browser closes that `<p>`, and the element with it, at the first heading inside.
 *
 * @param string $content The post content.
 * @return string
 */
function sahaj_atlas_content_element( $content ) {
	if ( doing_filter( 'get_the_excerpt' ) || doing_action( 'wp_head' ) ) {
		return $content;
	}

	if ( ! sahaj_atlas_is_atlas_page() || (int) get_the_ID() !== sahaj_atlas_current_page_id() ) {
		return $content;
	}

	return $content . sahaj_atlas_page_element_markup( 'content' );
}

/**
 * Print the element at `wp_footer`, when no earlier print happened.
 *
 * ⚠ This lands after the theme's footer, out of the page's flow. It is the last resort, for a
 * template that runs neither this plugin's template nor `the_content`, and the loopback check in
 * `includes/diagnostics.php` turns red on it rather than letting it pass as healthy.
 */
function sahaj_atlas_render_element_fallback() {
	echo sahaj_atlas_page_element_markup( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built below; children escaped in includes/seo.php.
}

/**
 * Render the Atlas page's element as a block, for the block-theme template.
 *
 * ⚠ This block is registered in PHP, with no `block.json` and no editor script, so it never
 * appears in the inserter. It is an implementation detail of the registered page template, not
 * something a volunteer places. It exists because the template markup must go through
 * `sahaj_atlas_page_element_markup()`, not a literal `<sahaj-atlas></sahaj-atlas>` tag. The SEO
 * takeover renders crawlable content as the element's children, and static template markup cannot
 * carry that. A literal element would also miss the printed-once flag, and let the `wp_footer`
 * fallback print a second element, which the widget refuses.
 *
 * @return string
 */
function sahaj_atlas_render_page_block() {
	return sahaj_atlas_page_element_markup( 'template' );
}

/**
 * The Atlas page's element, once per request.
 *
 * ⚠ Printing an explicit element stops the placement of core's script tag from mattering. Core
 * prints script modules at `wp_footer` on a classic theme, and in `<head>` on a block theme
 * (`WP_Script_Modules::add_hooks()`), and the loader refuses `<head>` outright — it logs "could
 * not find a place to render" instead of guessing. An element that already exists gets adopted
 * wherever it sits.
 *
 * ⚠ Element placement is load-bearing, and it is the caller's: the atlas opens inline, where its
 * element sits (SahajAtlasWeb#466). `templates/atlas-page.php` echoes this after the theme's
 * header, and the block template renders `wp:sahaj-atlas/page`, whose callback is
 * `sahaj_atlas_render_page_block()`.
 *
 * ⚠ Neither of those templates runs when something else claims the page, which is the common case
 * on this fleet rather than the exotic one. `sahaj_atlas_content_element()` and
 * `sahaj_atlas_render_element_fallback()` are the other two prints, in that order of preference.
 *
 * ⚠ No print sizes the element. The widget sets its height itself, as tall as what it shows, and
 * overrides any height a page gives it (SahajAtlasWeb#466).
 *
 * @param string $render Which of the three prints is asking: `template`, `content` or `footer`.
 * @return string Empty after the first call, or when this page's embed is not the Atlas page's.
 */
function sahaj_atlas_page_element_markup( $render ) {
	$active = $GLOBALS['sahaj_atlas_active'];

	if ( null === $active || 'page' !== $active['source'] || $GLOBALS['sahaj_atlas_printed'] ) {
		return '';
	}

	$GLOBALS['sahaj_atlas_printed'] = true;

	/*
	 * ⚠ `data-sahaj-atlas-render` is read back by the loopback check in `includes/diagnostics.php`,
	 * which is the only way the admin learns that the footer fallback is carrying the page. Nothing
	 * in the page can be derived from instead: a theme's footer markup varies too much to locate,
	 * and the plugin knows which print ran only while it is rendering. The widget ignores it.
	 */
	return '<sahaj-atlas data-sahaj-atlas-render="' . esc_attr( $render ) . '">'
		. sahaj_atlas_element_children() . '</sahaj-atlas>';
}

/**
 * The crawlable content rendered inside the element, or an empty string.
 *
 * The widget replaces its own children the moment it boots. So this is what a crawler sees, and
 * what a visitor with no JavaScript sees, and nothing else ever renders it. This is a filter, not
 * a direct call, because Phase 1 ships without one: an install with no SEO takeover prints an
 * empty element, exactly as before.
 *
 * ⚠ Everything the filter returns is markup that never passes through `wp_kses`. Escaping is the
 * producer's job. `includes/seo.php` escapes each value itself, and nothing here can check that.
 *
 * @return string
 */
function sahaj_atlas_element_children() {
	return (string) apply_filters( 'sahaj_atlas_element_children', '' );
}

/**
 * The element for an in-content embed, printed where the block or shortcode sits.
 *
 * @param array $embed The embed being rendered.
 * @return string
 */
function sahaj_atlas_element_markup( $embed ) {
	$active = $GLOBALS['sahaj_atlas_active'];

	// Print nothing if this is not the embed that won, or one is already rendered. The widget
	// would refuse a second element anyway, and an empty box confuses people less than a broken one.
	if ( null === $active || $GLOBALS['sahaj_atlas_printed'] || $active['source'] !== $embed['source'] ) {
		return '';
	}

	$GLOBALS['sahaj_atlas_printed'] = true;

	return '<sahaj-atlas>' . sahaj_atlas_element_children() . '</sahaj-atlas>';
}

/**
 * Load the Atlas page's layout on that page alone, and the placeholder's on a Beaver Builder canvas,
 * where a module can be dragged onto a page that has no atlas yet.
 */
function sahaj_atlas_enqueue_page_assets() {
	if ( sahaj_atlas_bb_editing() ) {
		wp_enqueue_style( 'sahaj-atlas-editor-style' );
	}

	if ( ! sahaj_atlas_is_atlas_page() ) {
		return;
	}

	// ⚠ Below the gate, and only there. The script moves the element clear of a header the theme
	// takes out of flow, and an in-content embed sits in the theme's own content, which clears it
	// already.
	wp_enqueue_style( 'sahaj-atlas-page', SAHAJ_ATLAS_URL . 'assets/atlas-page.css', array(), SAHAJ_ATLAS_VERSION );
	/*
	 * ⚠ The footer, never `<head>`. The script measures `<sahaj-atlas>` and observes `document.body`,
	 * and `<head>` has neither yet, so its first measure finds nothing and its observer never attaches
	 * (#41). Nothing here needs to run before the first paint — the stylesheet's `0px` fallback is
	 * what covers that.
	 */
	wp_enqueue_script( 'sahaj-atlas-page', SAHAJ_ATLAS_URL . 'assets/atlas-page.js', array(), SAHAJ_ATLAS_VERSION, true );
}

function sahaj_atlas_api_key() {
	return trim( (string) get_option( SAHAJ_ATLAS_OPTION_KEY, '' ) );
}

/**
 * One authenticated read of SahajCloud, decoded.
 *
 * ⚠ Three readers share this — the client record, the SEO head and the sitemap — so the key header
 * and what counts as a transport failure are settled in one place. A transport failure answers
 * status 0, and says nothing about the key: a caller that caches a refusal must not cache that one.
 *
 * @param string $url     The URL to read, query and all.
 * @param int    $timeout Seconds to wait.
 * @return array{status:int, body:mixed, error:string} Status 0 is a transport failure, `error` its message.
 */
function sahaj_atlas_api_get( $url, $timeout = 5 ) {
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => $timeout,
			'headers' => array(
				'Authorization' => 'clients API-Key ' . sahaj_atlas_api_key(),
				'Accept'        => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'status' => 0,
			'body'   => null,
			'error'  => $response->get_error_message(),
		);
	}

	return array(
		'status' => (int) wp_remote_retrieve_response_code( $response ),
		'body'   => json_decode( (string) wp_remote_retrieve_body( $response ), true ),
		'error'  => '',
	);
}

/**
 * Register the block, and the editor assets it names.
 *
 * ⚠ `block.json` references the script by handle, not by a `file:` path. The script itself is
 * registered here, in PHP. With a `file:` path, core looks for an `index.asset.php` dependency
 * manifest — the file a webpack build normally produces. When that file is missing, core silently
 * registers the script with no dependencies, so the editor script can run before `wp-blocks`
 * exists. Naming a handle we registered ourselves lets this plugin ship with no build step, and
 * still declare what it needs.
 */
function sahaj_atlas_register_block() {
	wp_register_script(
		'sahaj-atlas-editor',
		SAHAJ_ATLAS_URL . 'blocks/embed/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		SAHAJ_ATLAS_VERSION,
		true
	);

	/*
	 * ⚠ A `.mo` never reaches JavaScript. `wp.i18n.__()` reads a `.json` file, which core requests
	 * only for a handle that was named here. Without this call `blocks/embed/editor.js` renders
	 * English whatever translation is installed. `.github/scripts/i18n.sh` builds the `.json` files
	 * from the same `.po` the PHP side loads.
	 */
	wp_set_script_translations( 'sahaj-atlas-editor', 'sahaj-atlas', SAHAJ_ATLAS_DIR . 'languages' );

	wp_register_style(
		'sahaj-atlas-editor-style',
		SAHAJ_ATLAS_URL . 'blocks/embed/editor.css',
		array(),
		SAHAJ_ATLAS_VERSION
	);

	register_block_type( SAHAJ_ATLAS_DIR . 'blocks/embed' );

	// The template-only element block. See `sahaj_atlas_render_page_block()` for why it exists and
	// why it is invisible to the editor.
	register_block_type(
		'sahaj-atlas/page',
		array(
			'render_callback' => 'sahaj_atlas_render_page_block',
			'supports'        => array( 'inserter' => false ),
		)
	);
}
