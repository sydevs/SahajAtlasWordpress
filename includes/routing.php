<?php
/**
 * Routing: reading the atlas route a request carries, in either shape.
 *
 * With `routing=path`, the widget puts its route in the pathname — `/find-a-class/gb/london`, not
 * `/find-a-class/?atlas=/gb/london`. A click inside the widget uses `pushState` and never reaches
 * the server. But a reload, a bookmark, or a shared link does reach the server, and that URL must
 * return the Atlas page.
 *
 * With `routing=query` the server has nothing to match — WordPress already served the page — so
 * this file only reads the parameter back. Both shapes end at `sahaj_atlas_current_route()`.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/**
 * Let `get_query_var()` see our route.
 */
function sahaj_atlas_register_route_var() {
	add_filter(
		'query_vars',
		function ( $vars ) {
			$vars[] = SAHAJ_ATLAS_ROUTE_VAR;

			return $vars;
		}
	);
}

/**
 * Route `/{atlas page}/anything/below` to the Atlas page.
 *
 * ⚠ This deliberately avoids `add_rewrite_rule()`. A rewrite rule bakes the page's slug into a
 * serialised blob in `wp_options`, so it needs flushing on activation, on a slug change, on
 * re-parenting, and on a permalink-structure change. Between those moments it is stale, and a
 * stale rule appears as a 404 on every deep link. Reading `get_page_uri()` on each request
 * removes this problem, rather than managing it. The audience is non-technical volunteers, who
 * rename a page with no reason to know that "re-save your permalinks" is a thing.
 *
 * ⚠ This matches on `$wp->request`, not the `pagename` query var. Under `/%postname%/`
 * permalinks, WordPress uses verbose page rules. It fails `get_page_by_path()` on a deep atlas
 * URL, and falls through to a post rule instead — so the query var present is `name`, not
 * `pagename`. Matching on `$wp->request` works the same way on every permalink structure.
 *
 * @param WP $wp The request, by reference.
 */
function sahaj_atlas_parse_request( $wp ) {
	/*
	 * ⚠ This runs before everything else, including the healthy-page check that reads the same
	 * request. The sitemap lives at the site root, not under the Atlas page, so rules about the
	 * atlas subtree must not filter it. `sahaj_atlas_maybe_serve_sitemap()` sends its own response
	 * and returns true. Nothing is left for WordPress to route.
	 */
	if ( sahaj_atlas_maybe_serve_sitemap( $wp ) ) {
		exit;
	}

	if ( ! sahaj_atlas_page_is_healthy() ) {
		return;
	}

	// Plain permalinks (`?p=123`) have no path to route into. `sahaj_atlas_path_routing_viable()`
	// tells the widget not to try. This is the matching half of that rule.
	if ( ! get_option( 'permalink_structure' ) ) {
		return;
	}

	if ( sahaj_atlas_page_is_front_page() ) {
		return;
	}

	$path         = trim( (string) $wp->request, '/' );
	$decoded_path = sahaj_atlas_decode_route_path( $path );

	if ( '' === $decoded_path ) {
		return;
	}

	// ⚠ Each translation of the page routes under its own address (`sahaj_atlas_page_ids()`), and a
	// translation's address carries its language's folder (`fr/trouver-un-cours`), which its
	// `get_page_uri()` does not. Both spellings are tried, so the page with no translations matches
	// exactly as it always did.
	foreach ( sahaj_atlas_page_ids() as $page_id ) {
		foreach ( sahaj_atlas_request_bases( $page_id ) as $base ) {
			/*
			 * ⚠ `$wp->request` is the percent-encoded path, exactly as the browser sent it, while a slug
			 * keeps its native letters (`/bg/софия`, not `/bg/%D1%81...`). Both sides go through the
			 * same helper, so a page whose own slug is non-ASCII, and a client that writes its hex in the
			 * other case, still match — and what a segment may hold is spelled once.
			 * `get_page_by_path()` below takes the path as received, since core decodes and re-encodes it
			 * itself.
			 *
			 * ⚠ A refusal here is a 404, never a pass-through: an empty segment (`/nl//amsterdam`),
			 * invalid UTF-8, or a `%2F`, `%3F`, `%23`, `%5C` or control byte that would turn into path
			 * syntax once decoded. The shared URL contract never publishes such a URL — a blank region
			 * slug is a known data defect upstream. Claiming one would serve the atlas at an address
			 * nothing points at, under a route the widget cannot resolve, and the rest of the system
			 * already assumes the 404.
			 */
			$decoded_base = sahaj_atlas_decode_route_path( $base );

			// WordPress serves the page itself as usual. Only what is below it belongs to this plugin.
			if ( '' === $decoded_base || 0 !== strpos( $decoded_path, $decoded_base . '/' ) ) {
				continue;
			}

			// A real page beneath the Atlas page belongs to whoever made it, not to us.
			if ( get_page_by_path( $path ) ) {
				return;
			}

			$route = (string) substr( $decoded_path, strlen( $decoded_base ) );

			// The translation plugin's own language var stays, so the page renders in its language.
			$vars = array(
				'page_id'             => $page_id,
				SAHAJ_ATLAS_ROUTE_VAR => $route,
			);

			if ( isset( $wp->query_vars['lang'] ) ) {
				$vars['lang'] = $wp->query_vars['lang'];
			}

			$wp->query_vars = $vars;

			return;
		}
	}
}

/**
 * The spellings of one atlas page's address that `$wp->request` can carry, longest first: its
 * permalink's path below the site's own, and its page path.
 *
 * @param int $page_id An atlas page.
 * @return string[] Paths with no leading or trailing slash.
 */
function sahaj_atlas_request_bases( $page_id ) {
	$home      = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$permalink = trim( (string) wp_parse_url( (string) get_permalink( $page_id ), PHP_URL_PATH ), '/' );

	if ( '' !== $home && 0 === strpos( $permalink . '/', $home . '/' ) ) {
		$permalink = trim( (string) substr( $permalink, strlen( $home ) ), '/' );
	}

	// An `index.php` permalink structure spells it into the page's address; `$wp->request` does not.
	if ( 0 === strpos( $permalink . '/', 'index.php/' ) ) {
		$permalink = trim( (string) substr( $permalink, strlen( 'index.php' ) ), '/' );
	}

	$uri = get_page_uri( $page_id );

	// Longest first by construction: the permalink is the page path plus any language folder, so it
	// is never the shorter of the two, and `array_unique()` collapses one spelling.
	return array_filter( array_unique( array( $permalink, is_string( $uri ) ? trim( $uri, '/' ) : '' ) ), 'strlen' );
}

/**
 * Decode a percent-encoded request path below the Atlas page into a route, or refuse it.
 *
 * Slugs keep their native letters, so the route is raw Unicode (`/bg/софия`) while the request
 * carries it encoded (`/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F`). Decoding is per segment, which is what
 * the shared URL contract asks of a parser. A segment that is empty, is not valid UTF-8, or decodes
 * to a control character, `/`, `\`, `?` or `#` refuses the whole path, and the answer is an empty
 * string. Nothing here encodes: `sahaj_atlas_seo_request()` encodes the route once, on the way out.
 *
 * @param string $path Encoded path, e.g. `bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F`.
 * @return string The route with a leading slash, or an empty string.
 */
function sahaj_atlas_decode_route_path( $path ) {
	$segments = array();

	// Exactly one leading slash is optional. A second one is an empty segment, and refuses.
	if ( 0 === strpos( $path, '/' ) ) {
		$path = (string) substr( $path, 1 );
	}

	foreach ( explode( '/', $path ) as $segment ) {
		$segment = rawurldecode( $segment );

		// `preg_match()` with `/u` returns false on invalid UTF-8, so only an exact 0 passes.
		if ( '' === $segment || 0 !== preg_match( '/[\x00-\x1f\x7f\/\\\\?#]/u', $segment ) ) {
			return '';
		}

		$segments[] = $segment;
	}

	return '/' . implode( '/', $segments );
}

/**
 * Percent-encode the non-ASCII bytes below a URL's authority, and nothing else.
 *
 * A canonical, an alternate or a sitemap `<loc>` must be the encoded form a crawler can compare
 * (`/bg/%D1%81...`), never raw letters.
 *
 * ⚠ Not every answer arrives that way, so this is not dead weight. A document's `webUrl` is
 * `base . encodeURI(path)`, but the **root** view's canonical is not a `webUrl`: SahajCloud
 * composes it as `origin . mount` straight from the client record, in `canonicalMountUrl()`, with
 * no `encodeURI`. An Atlas page at `/карта` therefore answers with raw letters in its canonical,
 * its hreflang rows and its `og:url`, and `esc_url()` passes bytes ≥ 0x80 through untouched.
 *
 * ⚠ The authority is left alone. A non-ASCII host is an IDN, whose only valid wire form is
 * punycode — percent-encoding its bytes would publish an address no resolver can use.
 *
 * `%` is ASCII and is left alone, which is what keeps a second pass from double-encoding. This is
 * a guard against an answer that arrives raw, never a second composer of the URL.
 *
 * @param string $url A URL.
 * @return string
 */
function sahaj_atlas_encode_url( $url ) {
	$mark  = strpos( $url, '://' );
	$start = false === $mark ? 0 : (int) strpos( $url . '/', '/', $mark + 3 );

	return substr( $url, 0, $start ) . (string) preg_replace_callback(
		'/[\x80-\xff]+/',
		function ( $match ) {
			return rawurlencode( $match[0] );
		},
		(string) substr( $url, $start )
	);
}

/**
 * Stop WordPress redirecting a deep atlas URL back to the page root.
 *
 * ⚠ Without this, path routing looks like it works, then fails. `redirect_canonical()` sees
 * `is_page()` with a URL that is not the page's permalink, and issues a 301 back to the permalink.
 * So every shared deep link lands on the root view instead. This costs one filter, and stays
 * invisible until somebody follows a link.
 *
 * ⚠ This asks for the path route alone, never `sahaj_atlas_current_route()`. On a query-routed URL
 * core's redirect is the one we want. The shared contract publishes `/?p=42&atlas=…` and
 * `/index.php?page_id=7&atlas=…` mounts, and `redirect_canonical()` 301s each to the page's pretty
 * permalink with `?atlas=` intact — `atlas` is no registered query var, so core does not consume it.
 * Widening this filter would strand those visitors on the non-canonical mount.
 *
 * ⚠ The reason is that mount shape, not a site-wide cost. Widening this filter would not disable
 * the redirect across the site: `sahaj_atlas_query_route()` refuses off the Atlas page, so an
 * ordinary page load carrying `?atlas=` never reaches a non-empty route. `tests/seo.php` pins both
 * directions. Do not restate the wider claim — it reads plausible and is wrong.
 *
 * @param string|false $redirect The URL core wants to redirect to.
 * @return string|false
 */
function sahaj_atlas_suppress_canonical_redirect( $redirect ) {
	return sahaj_atlas_path_route() ? false : $redirect;
}

/**
 * The atlas page's own address, which is also the address of the route it opens on: the
 * translation this request is on, else the Atlas page (`sahaj_atlas_current_page_id()`).
 *
 * @return string An absolute URL, or an empty string with no Atlas page.
 */
function sahaj_atlas_mount_url() {
	$id = sahaj_atlas_current_page_id();

	return $id ? (string) get_permalink( $id ) : '';
}

/**
 * The script's `base`: the path the widget's routes sit under on this page — the page's own
 * address, with no trailing slash, decoded to the letters a route is spelled in.
 *
 * ⚠ It is the host's declaration, and the widget reads no other (sydevs/SahajAtlasWeb#667). The
 * widget used to take the prefix from the client record's one page, which named no translation
 * and no staging copy, and fell back to query routing everywhere else.
 *
 * @return string The path, or an empty string when the page has none to route under.
 */
function sahaj_atlas_page_base() {
	$path = untrailingslashit( (string) wp_parse_url( sahaj_atlas_mount_url(), PHP_URL_PATH ) );

	return '' === $path ? '' : sahaj_atlas_decode_route_path( $path );
}

/**
 * The page's own bare address, as the SEO request names it (`page`): the origin and `base` under
 * path routing, the page's address under query routing. Never a route.
 *
 * SahajCloud reads which of its pages is asking from it, and so which view this page's bare address
 * shows (sydevs/SahajAtlasWeb#667, 3A).
 *
 * @return string An absolute URL, or an empty string with no Atlas page.
 */
function sahaj_atlas_page_url() {
	$mount = sahaj_atlas_mount_url();

	if ( '' === $mount || ! sahaj_atlas_path_routing_viable() ) {
		return $mount;
	}

	return sahaj_atlas_encode_url( untrailingslashit( $mount ) );
}

/**
 * A URL reduced to what makes it the same page: the host as written, the decoded path with no
 * trailing slash, and the query's arguments in a fixed order. The scheme is ignored.
 *
 * ⚠ Both sides of a compare go through this. A canonical arrives with whatever spelling SahajCloud
 * composed — a mount with or without its trailing slash, raw or percent-encoded letters — while
 * `get_permalink()` spells its own, so a byte compare misses with nothing to show for it. The path
 * is decoded through `sahaj_atlas_decode_route_path()` like every other (trap 29), and one it
 * refuses names no page of ours.
 *
 * ⚠ The host is never folded with its www twin. `sahaj_atlas_is_local_url()` does not either, and
 * an address this plugin would call foreign must not be called the mount page by a second rule.
 *
 * @param string $url An absolute URL.
 * @return string The key, or an empty string for a value naming no page.
 */
function sahaj_atlas_url_key( $url ) {
	$parts = wp_parse_url( (string) $url );

	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return '';
	}

	$raw  = isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '';
	$path = '' === $raw ? '' : sahaj_atlas_decode_route_path( $raw );

	if ( '' !== $raw && '' === $path ) {
		return '';
	}

	parse_str( isset( $parts['query'] ) ? (string) $parts['query'] : '', $args );
	ksort( $args );

	return strtolower( (string) $parts['host'] ) . $path . '?' . http_build_query( $args );
}

/**
 * Is this address the Atlas page itself?
 *
 * @param string $url An absolute URL, such as a canonical.
 * @return bool
 */
function sahaj_atlas_is_mount_url( $url ) {
	$mount = sahaj_atlas_url_key( sahaj_atlas_mount_url() );

	return '' !== $mount && sahaj_atlas_url_key( $url ) === $mount;
}

/**
 * The address a route is spelled out at on this site: `{mount}{route}` in path routing,
 * `{mount}?atlas={route}` in query routing.
 *
 * ⚠ A mount that carries a query (`/?page_id=7`) cannot be extended by a path, whatever the
 * permalink structure allows, so it spells both shapes the query way.
 *
 * @param string      $route   A route, with its leading slash.
 * @param string|null $routing `path` or `query` to ask for one shape, null for the one this site
 *                             serves.
 * @return string An absolute URL, or an empty string with no Atlas page.
 */
function sahaj_atlas_spelled_out_url( $route, $routing = null ) {
	$mount = sahaj_atlas_mount_url();

	if ( '' === $mount ) {
		return '';
	}

	$path = null === $routing ? sahaj_atlas_path_routing_viable() : 'path' === $routing;

	return ( $path && false === strpos( $mount, '?' ) )
		? untrailingslashit( $mount ) . $route
		: add_query_arg( SAHAJ_ATLAS_ROUTE_PARAM, $route, $mount );
}

/**
 * The `sahaj_atlas_url_key()`s of both addresses a route is spelled out at on this site.
 *
 * ⚠ Both shapes, never only the one this site serves. SahajCloud composes a canonical from its own
 * routing probe's verdict (`src/lib/atlas/canonicalUrl.ts`), which can say `path` where
 * `sahaj_atlas_path_routing_viable()` refuses it — a front-page atlas above all.
 *
 * @param string $route A route, with its leading slash.
 * @return string[]
 */
function sahaj_atlas_spelled_out_keys( $route ) {
	$urls = array_filter(
		array_unique(
			array(
				sahaj_atlas_spelled_out_url( $route, 'query' ),
				sahaj_atlas_spelled_out_url( $route, 'path' ),
			)
		),
		'strlen'
	);

	// ⚠ An empty key names no page, and must not stay in the list: a canonical this plugin cannot
	// parse also keys to an empty string, and would then match as this page's own address.
	return array_filter( array_map( 'sahaj_atlas_url_key', $urls ), 'strlen' );
}

/**
 * Is this route the one the Atlas page opens on, so that the mount page is its address?
 *
 * ⚠ The owner's rule (2026-12-09): the home view L is shown at the mount page with no rewrite,
 * and the spelled-out address of L 301s there. L is known two ways:
 *
 * - (a) the route is this site's start route. SahajCloud does not know it, so only we can say so.
 * - (b) with no start route, SahajCloud's answer for the route has `canonical` equal to the mount
 *   page. That is the client's home region. It is the cached answer `sahaj_atlas_seo_boot()` reads
 *   for the same route a moment later, so it costs no second request.
 *
 * ⚠ (b) takes only `sahaj_atlas_seo_route_document()`, which is never a root document and always
 * describes exactly the route asked: a bare view route (`/search`) is answered with the root
 * document, and a wrong "yes" would 301 a view away. With a start route (b) is off — L is the
 * start route and nothing else, whatever SahajCloud says of the home region. A failed or absent
 * answer is no answer: never a redirect. The world list is never a home view.
 *
 * @param string $route A cleaned route.
 * @return bool
 */
function sahaj_atlas_route_is_home( $route ) {
	if ( '' === $route || '/' === $route || SAHAJ_ATLAS_WORLD_ROUTE === $route ) {
		return false;
	}

	$start = sahaj_atlas_start_route();

	if ( '' !== $start ) {
		return $start === $route;
	}

	$answer = sahaj_atlas_seo_route_document( $route );

	return null !== $answer && sahaj_atlas_is_mount_url( sahaj_atlas_seo_get( $answer, 'canonical' ) );
}

/**
 * Where a request for the home view's spelled-out address goes, or an empty string.
 *
 * The target is the bare mount page with the host's other query arguments kept. It carries no
 * route in either spelling, so the request it becomes is never a home-view request: this cannot loop.
 *
 * ⚠ The route has three spellings a request can carry — the path, `?atlas=`, and the public
 * `sahaj_atlas_route` query var that core fills from the query string on any page. All three are
 * dropped. Leaving the last in would send `?sahaj_atlas_route=/nl` back to itself for good, and
 * browsers keep a 301.
 *
 * ⚠ A query-routed value carrying the widget's own view state (`?atlas=/nl%3Fcenter=…`) is left
 * alone. Only the plain address is the old spelled-out URL, and redirecting the other would throw the
 * visitor's view away.
 *
 * @return string
 */
function sahaj_atlas_home_redirect_target() {
	if ( is_admin() || ! sahaj_atlas_is_atlas_page() ) {
		return '';
	}

	$route  = sahaj_atlas_current_route();
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared against two constants.

	// The cheap refusals first: the last of them may ask SahajCloud. A page with no key shows no map,
	// and browsers keep a 301 for good, so nothing is redirected until the page can work.
	if ( '' === $route || ! in_array( $method, array( 'GET', 'HEAD' ), true ) || '' === sahaj_atlas_api_key() || ! sahaj_atlas_page_is_healthy() || ! sahaj_atlas_route_is_home( $route ) ) {
		return '';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only request arguments, encoded again below.
	$args = wp_unslash( $_GET );

	// A query route is the plain address only when its value IS the route, with nothing nested in it.
	if ( '' === sahaj_atlas_path_route() && ( ! isset( $args[ SAHAJ_ATLAS_ROUTE_PARAM ] ) || $args[ SAHAJ_ATLAS_ROUTE_PARAM ] !== $route ) ) {
		return '';
	}

	// The mount's own address already says which page it is, so core's identifiers would only make a
	// second hop, or repeat the `page_id` a plain permalink carries.
	unset( $args[ SAHAJ_ATLAS_ROUTE_PARAM ], $args[ SAHAJ_ATLAS_ROUTE_VAR ], $args['p'], $args['page_id'], $args['pagename'] );

	// ⚠ Keys are encoded as well as values. `add_query_arg()` encodes neither, so a key holding `&` or
	// `=` would split into arguments the request never had, `atlas` among them.
	$mount = sahaj_atlas_mount_url();
	$query = http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

	return '' === $query ? $mount : $mount . ( false === strpos( $mount, '?' ) ? '?' : '&' ) . $query;
}

/**
 * 301 the home view's spelled-out address to the mount page.
 *
 * ⚠ Priority 5, ahead of core's `redirect_canonical()` and of `sahaj_atlas_seo_boot()`. Core's own
 * redirect is switched off for a path route, so nothing else would answer.
 */
function sahaj_atlas_home_redirect() {
	$target = sahaj_atlas_home_redirect_target();

	if ( '' !== $target ) {
		wp_safe_redirect( $target, 301, 'Sahaj Atlas' );
		exit;
	}
}

/**
 * The atlas route this request is for, whichever routing mode carried it, or an empty string.
 *
 * @return string
 */
function sahaj_atlas_current_route() {
	$route = sahaj_atlas_path_route();

	return '' !== $route ? $route : sahaj_atlas_query_route();
}

/**
 * The route `sahaj_atlas_parse_request()` claimed, or an empty string.
 *
 * @return string
 */
function sahaj_atlas_path_route() {
	$route = get_query_var( SAHAJ_ATLAS_ROUTE_VAR );

	return is_string( $route ) ? $route : '';
}

/**
 * The route carried in `?atlas=`, or an empty string.
 *
 * ⚠ Query routing is a supported, permanent shape, not a transitional one. A host whose server
 * cannot path-route — plain permalinks, an atlas at the front page, a server SahajCloud cannot
 * probe — stays on it for good, and SahajCloud publishes real canonical URLs for those routes. Read
 * here, so `sahaj_atlas_current_route()` answers for both shapes and the SEO takeover follows for
 * free.
 *
 * ⚠ The Atlas page check is load-bearing. `?atlas=` is a parameter anyone can append to any URL on
 * the site, and this function feeds `sahaj_atlas_seo_boot()`. Without the check, an arbitrary page
 * could be talked into claiming an atlas route's canonical as its own.
 *
 * ⚠ This reads `$_GET` rather than registering `atlas` through `query_vars`, and that is a
 * deliberate exception to preferring a core API. A registered var is filled from `$_POST` before
 * `$_GET`, so the route would become accepted from a request body. It would still need the Atlas
 * page check above, since `get_query_var()` answers on every page. It would claim the bare name
 * `atlas` as a public query var across the host's whole site. And `sahaj_atlas_parse_request()`
 * replaces `$wp->query_vars` wholesale, so it would be discarded on the path-routed requests.
 *
 * @return string
 */
function sahaj_atlas_query_route() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a public URL parameter on a read-only request, sanitized below once the cheap guards pass.
	$raw = isset( $_GET[ SAHAJ_ATLAS_ROUTE_PARAM ] ) ? $_GET[ SAHAJ_ATLAS_ROUTE_PARAM ] : '';

	if ( ! is_string( $raw ) || '' === $raw || ! sahaj_atlas_is_atlas_page() ) {
		return '';
	}

	// The same sanitiser the block and shortcode attribute uses. A value it refuses leaves the route
	// empty, and an empty route on the Atlas page is its root view — so the page describes itself,
	// never the crafted value. The refused string reaches neither the endpoint nor the canonical.
	//
	// ⚠ `wp_unslash()` is not optional. `wp_magic_quotes()` slashes every request variable before any
	// plugin reads one, so `/\evil.com` arrives as `/\\evil.com` and would walk past the sanitiser's
	// backslash check unrecognised.
	//
	// ⚠ The widget nests its own view state in the value (`?atlas=/nl/amsterdam%3Fcenter%3D4.9,52.3`),
	// which decodes to a route with a `?` in it. The endpoint 404s that, so only the path is the route.
	$raw = wp_unslash( $raw );

	return sahaj_atlas_clean_route( substr( $raw, 0, strcspn( $raw, '?#' ) ) );
}

/**
 * Should the widget use path routing?
 *
 * The server must serve the subtree: that is `sahaj_atlas_parse_request()` above, and it needs
 * pretty permalinks to have a path to work with. The page then says where its routes start, as the
 * script's `base` (`sahaj_atlas_page_base()`), so nothing in SahajCloud's record decides it.
 * Sending `routing=path` from a site with plain permalinks would advertise a mode this plugin cannot
 * serve.
 *
 * @return bool
 */
function sahaj_atlas_path_routing_viable() {
	return sahaj_atlas_page_is_healthy()
		&& (bool) get_option( 'permalink_structure' )
		&& ! sahaj_atlas_page_is_front_page();
}

/**
 * Is the Atlas page this site's front page?
 *
 * ⚠ This is the one path-routing setup this plugin refuses, and refusing is correct. The shared
 * URL contract can publish `https://example.org/nl/amsterdam` for a root mount, so SahajCloud can
 * be configured to emit this shape. Serving it would mean claiming every URL on the site that no
 * post, page, category, tag, feed or archive answers. Half of those resolve after `parse_request`,
 * so the plugin cannot know which ones. It would turn the site's own 404 page into the atlas.
 *
 * Refusing is safe only because it is visible. The widget defaults to query routing, and the
 * diagnostics panel explains why. A silent fallback here would leave every canonical URL that
 * SahajCloud publishes pointing at a 404.
 *
 * @return bool
 */
function sahaj_atlas_page_is_front_page() {
	$id = sahaj_atlas_page_id();

	return $id > 0 && 'page' === get_option( 'show_on_front' ) && $id === (int) get_option( 'page_on_front' );
}
