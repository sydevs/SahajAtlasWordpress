<?php
/**
 * Tests the SEO takeover: both routing shapes, both sides of the page-description opt-out, and
 * the order the fetch and the suppression happen in.
 *
 * Two ways in, because the file asserts two different things. Seeding the transient exercises
 * everything after the fetch: the gate that decides whether this plugin owns the page's metadata,
 * the suppression of every other source, and the tags themselves. Stubbing `pre_http_request`
 * exercises the fetch itself — which route is asked about, and what happens when nothing answers.
 * Trap 16 lives in that second half: suppression happens only after a successful fetch, and every
 * way of getting it wrong looks identical from outside, as a page with no description either way.
 *
 * Both answers come from `tests/fixtures/seo-answer.php`, the one copy both render blueprints seed
 * from too. Its own docblock carries the fixture pre-mortem.
 *
 * @package SahajAtlas
 */

/**
 * Put the suite back where it found it, between cases.
 *
 * `sahaj_atlas_seo_boot()` is a one-way door by design — it hooks, and never unhooks. So a suite
 * that runs it more than once has to undo it, or the second case inherits the first one's verdict.
 * Only the state an assertion below reads is restored.
 */
function sahaj_seo_reset() {
	$GLOBALS['sahaj_atlas_seo'] = null;

	remove_action( 'wp_head', 'sahaj_atlas_seo_emit', 1 );
	// ⚠ The priority is part of what has to be undone. `remove_filter` matches callback and
	// priority together, so the default 10 here would leave the real registration in place and
	// every later case would inherit the previous one's title.
	remove_filter( 'pre_get_document_title', 'sahaj_atlas_seo_title', PHP_INT_MAX );
	remove_filter( 'sahaj_atlas_element_children', 'sahaj_atlas_seo_children' );
	remove_filter( 'wpseo_canonical', '__return_false' );
	remove_action( 'wp_head', 'sahaj_atlas_seo_restore_title_tag', 0 );

	// AIOSEO's own switches. An assertion below reads them to tell "this plugin took the page
	// over" from "it left the host's SEO plugin alone", so a case that inherited them from the
	// previous one would look suppressed whatever it did.
	remove_filter( 'aioseo_disable', '__return_true' );
	remove_filter( 'aioseo_disable_schema', '__return_true' );

	// Core's own emitters, at the priorities `wp-includes/default-filters.php` registers them with.
	add_action( 'wp_head', 'rel_canonical' );
	add_action( 'wp_head', 'wp_shortlink_wp_head', 10, 0 );
	add_action( 'wp_head', '_wp_render_title_tag', 1 );

	sahaj_clear_query_route();
	set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );
}

/** @return bool Did the last boot silence the host's SEO plugin? */
function sahaj_seo_suppressed() {
	return false !== has_filter( 'aioseo_disable', '__return_true' );
}

/** The locale `determine_locale()` reports while the filter below is on. */
$GLOBALS['sahaj_seo_locale'] = '';

/** @return string Stand in for the site's language setting. Set the global, never this. */
function sahaj_seo_site_locale() {
	return $GLOBALS['sahaj_seo_locale'];
}

/** @return string The head block the takeover would print. */
function sahaj_seo_head() {
	ob_start();
	sahaj_atlas_seo_emit();

	return (string) ob_get_clean();
}

/**
 * Assert that this request changed nothing: no takeover, and nobody silenced.
 *
 * @param string $label What was tried.
 */
function sahaj_seo_untouched( $label ) {
	sahaj_ok(
		$label,
		null === $GLOBALS['sahaj_atlas_seo'] && false !== has_action( 'wp_head', 'rel_canonical' )
	);
}

update_option( 'permalink_structure', '/%postname%/' );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );
sahaj_mount_atlas_page_at( 'find-a-class' );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );

$sahaj_seo_fixture   = require __DIR__ . '/fixtures/seo-answer.php';
$sahaj_seo_route     = $sahaj_seo_fixture['route'];
$sahaj_seo_canonical = $sahaj_seo_fixture['canonical'];
$sahaj_seo_root      = $sahaj_seo_fixture['root'];

// An ordinary page, queried the way a visitor's request would be. `?atlas=` on it must change
// nothing at all.
$sahaj_seo_other_page = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'About us',
		'post_name'   => 'about-us-seo',
	)
);

$sahaj_seo_page_query  = sahaj_query_page();
$sahaj_seo_other_query = sahaj_query_page( $sahaj_seo_other_page );

$GLOBALS['wp_query'] = $sahaj_seo_page_query;

// The transient is seeded through the plugin's own key builder, not a copy of it. A hand-written
// key that drifts would make every assertion below fetch over the network and fail as a timeout,
// which reads as a broken endpoint rather than a broken fixture.
set_transient( sahaj_atlas_seo_slot( $sahaj_seo_route ), $sahaj_seo_fixture['answer'], MINUTE_IN_SECONDS );

// ⚠ The root answer is seeded under the bare view route as well as under `/`. The endpoint answers
// both with the same document, but the plugin asks about the route it was given and caches under
// it — so a fixture seeded under `/` alone would make the bare view route fetch over the network
// and fail as a timeout, which reads as a broken endpoint rather than a missing seed.
foreach ( array( $sahaj_seo_fixture['rootRoute'], '/search' ) as $sahaj_seo_root_route ) {
	set_transient( sahaj_atlas_seo_slot( $sahaj_seo_root_route ), $sahaj_seo_root, MINUTE_IN_SECONDS );
}

/** Every route this file seeds or stubs, so the stub clears exactly what the fixture wrote. */
$GLOBALS['sahaj_seo_slots'] = array( $sahaj_seo_route, $sahaj_seo_fixture['rootRoute'], '/search' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A query-routed deep link is an atlas route' );

sahaj_seo_reset();
sahaj_set_query_route( $sahaj_seo_route );

sahaj_is( 'the route variable answers for `?atlas=` too', $sahaj_seo_route, sahaj_atlas_current_route() );
sahaj_is( 'though the path router claimed nothing', '', sahaj_atlas_path_route() );

// The widget nests its view state in the value, and the endpoint 404s a route carrying it.
sahaj_set_query_route( $sahaj_seo_route . '?center=4.9,52.3#top' );
sahaj_is( 'the widget\'s own view state is not part of the route', $sahaj_seo_route, sahaj_atlas_current_route() );
sahaj_set_query_route( $sahaj_seo_route );

/*
 * ⚠ The canonical redirect stays live here, and that is the point of keying it on the path route
 * alone. The contract publishes `/?p=42&atlas=…` mounts, and core's 301 to the pretty permalink is
 * what carries a query-routed visitor to the canonical URL, `?atlas=` intact. Returning `false`
 * would strand them on the mount. It would not disable the redirect on ordinary pages — the group
 * below pins that, since `?atlas=` is refused off the Atlas page.
 */
sahaj_is( 'and the canonical redirect is left alone', 'https://example.com/x', sahaj_atlas_suppress_canonical_redirect( 'https://example.com/x' ) );

sahaj_atlas_seo_boot();

sahaj_ok( 'the takeover runs', is_array( $GLOBALS['sahaj_atlas_seo'] ) );
sahaj_is( 'and carries the route\'s own title', 'Free meditation classes in Amsterdam', sahaj_atlas_seo_title( 'Find a class — Example' ) );

// ⚠ Two canonicals is worse than none. The page must carry ours, and nobody else's.
sahaj_ok( 'core\'s rel_canonical is silenced', false === has_action( 'wp_head', 'rel_canonical' ) );
sahaj_ok( 'and its shortlink with it', false === has_action( 'wp_head', 'wp_shortlink_wp_head' ) );
sahaj_ok( 'and Yoast is told to emit none', false !== has_filter( 'wpseo_canonical', '__return_false' ) );

$sahaj_seo_head = sahaj_seo_head();

sahaj_is( 'exactly one canonical is emitted', 1, substr_count( $sahaj_seo_head, '<link rel="canonical"' ) );
sahaj_ok( 'and it is the one SahajCloud published', false !== strpos( $sahaj_seo_head, 'href="' . esc_url( $sahaj_seo_canonical ) . '"' ), $sahaj_seo_head );
sahaj_ok( 'the description is the route\'s own', false !== strpos( $sahaj_seo_head, 'Weekly Sahaja Yoga meditation classes in Amsterdam' ) );
sahaj_ok( 'hreflang rows are emitted', 2 === substr_count( $sahaj_seo_head, '<link rel="alternate" hreflang=' ) );
sahaj_ok( 'og:* uses property, twitter:* uses name', false !== strpos( $sahaj_seo_head, 'property="og:title"' ) && false !== strpos( $sahaj_seo_head, 'name="twitter:card"' ) );

// ⚠ `jsonLd` arrives pre-escaped and is echoed raw. Re-encoding it would double-escape it into
// structured data no crawler can read.
sahaj_ok( 'the JSON-LD block is emitted verbatim', false !== strpos( $sahaj_seo_head, '{"@context":"https://schema.org","@type":"Place","name":"Amsterdam"}' ) );

$sahaj_seo_children = sahaj_atlas_element_children();

sahaj_ok( 'the crawlable body names the region', false !== strpos( $sahaj_seo_children, '<h1>Amsterdam</h1>' ), $sahaj_seo_children );
sahaj_ok( 'and lists its classes', false !== strpos( $sahaj_seo_children, 'Tuesday evening class' ), $sahaj_seo_children );

// ⚠ The root view's canonical is not a `webUrl`. SahajCloud composes it as `origin . mount`
// from the client record, with no `encodeURI`, so an Atlas page at `/карта` answers raw letters —
// which `esc_url()` would publish untouched. Encoded once on the way out, and `og:url` with it.
$sahaj_seo_kept_answer = $GLOBALS['sahaj_atlas_seo'];
$sahaj_seo_cyr         = 'https://example.com/%D0%BA%D0%B0%D1%80%D1%82%D0%B0';

$GLOBALS['sahaj_atlas_seo'] = array(
	'canonical'  => 'https://example.com/карта',
	'alternates' => array( array( 'hreflang' => 'bg', 'href' => 'https://example.com/bg/карта' ) ),
	'openGraph'  => array( 'og:url' => 'https://example.com/карта' ),
);

$sahaj_seo_raw_head = sahaj_seo_head();

sahaj_is( 'a raw canonical is encoded once', 1, substr_count( $sahaj_seo_raw_head, 'href="' . $sahaj_seo_cyr . '" />' ) );
sahaj_ok( 'the hreflang row with it', false !== strpos( $sahaj_seo_raw_head, 'href="https://example.com/bg/%D0%BA%D0%B0%D1%80%D1%82%D0%B0"' ), $sahaj_seo_raw_head );
sahaj_ok( 'and og:url names the same address', false !== strpos( $sahaj_seo_raw_head, 'content="' . $sahaj_seo_cyr . '"' ), $sahaj_seo_raw_head );
sahaj_ok( 'so no raw letters are left in the head', false === strpos( $sahaj_seo_raw_head, 'карта' ), $sahaj_seo_raw_head );

$GLOBALS['sahaj_atlas_seo'] = $sahaj_seo_kept_answer;

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Path routing is unchanged by any of this' );

sahaj_seo_reset();
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, $sahaj_seo_route );

sahaj_is( 'the path route is still the route', $sahaj_seo_route, sahaj_atlas_current_route() );
sahaj_is( 'the canonical redirect is still suppressed', false, sahaj_atlas_suppress_canonical_redirect( 'https://example.com/x' ) );

// ⚠ The path route wins over a parameter, rather than being overridden by one. A crafted `?atlas=`
// on a path-routed deep link must not repoint the page's canonical.
sahaj_set_query_route( '/gb/london' );

sahaj_is( 'and a parameter cannot override it', $sahaj_seo_route, sahaj_atlas_current_route() );

sahaj_clear_query_route();
sahaj_atlas_seo_boot();

sahaj_ok( 'the takeover still runs on a path-routed link', is_array( $GLOBALS['sahaj_atlas_seo'] ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The atlas root is described too, and by the same route' );

/*
 * ⚠ This inverts what this suite asserted before #16. The root used to be excluded here, because
 * the endpoint 404d it. SahajCloud#739 answers it, so the page a host links from its own nav now
 * carries metadata of its own — and the page itself, the root route and an empty parameter are all
 * the same view, so all three resolve to `/`.
 */
foreach ( array( '/' => 'the root route', '' => 'an empty parameter' ) as $sahaj_root => $sahaj_label ) {
	sahaj_seo_reset();
	sahaj_set_query_route( $sahaj_root );

	sahaj_atlas_seo_boot();

	sahaj_ok( "$sahaj_label is described by the atlas", is_array( $GLOBALS['sahaj_atlas_seo'] ) );
	sahaj_is( "and $sahaj_label carries the root's own title", 'Free meditation classes near you', sahaj_atlas_seo_title( 'Find a class — Example' ) );
}

// The page itself, with no parameter at all. This is the request every visitor who clicks the
// host's own nav link makes, and the one the settings-screen button creates a page for.
sahaj_seo_reset();
sahaj_atlas_seo_boot();

sahaj_ok( 'the page itself is described as well', is_array( $GLOBALS['sahaj_atlas_seo'] ) );
sahaj_ok( 'and core\'s own canonical is silenced for it', false === has_action( 'wp_head', 'rel_canonical' ) );

$sahaj_seo_head = sahaj_seo_head();

sahaj_ok( 'the description is the root\'s own', false !== strpos( $sahaj_seo_head, 'Find a free meditation class near you.' ) );
sahaj_ok( 'the canonical is the one SahajCloud published for the mount', false !== strpos( $sahaj_seo_head, 'href="' . esc_url( $sahaj_seo_fixture['rootCanonical'] ) . '"' ) );
sahaj_is( 'one hreflang row per alternate', 2, substr_count( $sahaj_seo_head, 'rel="alternate" hreflang=' ) );
sahaj_ok( 'the Open Graph tags are emitted', false !== strpos( $sahaj_seo_head, 'property="og:title"' ) );

$sahaj_seo_children = sahaj_atlas_element_children();

// ⚠ The root names no document, so it has no name of its own to render. Its heading is the page
// title the operator wrote, which lives at the top level of the answer beside every other route's.
sahaj_ok( 'the crawlable body carries the page title as its heading', false !== strpos( $sahaj_seo_children, '<h1>Free meditation classes near you</h1>' ) );
sahaj_is( 'and one paragraph per block the operator wrote', 1, substr_count( $sahaj_seo_children, '<p>' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A bare view route is a view of the root' );

/*
 * ⚠ `/search`, `/calendar`, `/filters`, `/online` and `/share` answer with the root document, and
 * the plugin learns that from `type` in the answer rather than from a copy of the endpoint's own
 * segment list. A copy here drifts the day a view is added upstream.
 */
sahaj_seo_reset();
sahaj_set_query_route( '/search' );

sahaj_atlas_seo_boot();

sahaj_is( 'it carries the root\'s metadata', 'Free meditation classes near you', sahaj_atlas_seo_title( 'Find a class — Example' ) );
sahaj_ok( 'and takes the page over', sahaj_seo_suppressed() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The opt-out hands the Atlas page back' );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );

foreach ( array( '' => 'the page itself', '/search' => 'a bare view route' ) as $sahaj_root => $sahaj_label ) {
	sahaj_seo_reset();

	if ( '' !== $sahaj_root ) {
		sahaj_set_query_route( $sahaj_root );
	}

	sahaj_atlas_seo_boot();
	sahaj_seo_untouched( "$sahaj_label is left to the host's own SEO plugin" );

	sahaj_is( "and $sahaj_label emits nothing of ours", '', sahaj_seo_head() );
	sahaj_is( "and $sahaj_label keeps the theme's title", 'Find a class — Example', sahaj_atlas_seo_title( 'Find a class — Example' ) );
	sahaj_is( "and $sahaj_label keeps the element's own children", '', sahaj_atlas_element_children() );
}

// The opt-out is about the one page a host's SEO plugin has ever seen. `/nl/amsterdam` is an
// address it has never heard of, and would describe as the Atlas page — so there is nothing to
// hand back there.
sahaj_seo_reset();
sahaj_set_query_route( $sahaj_seo_route );

sahaj_atlas_seo_boot();

sahaj_is( 'a region route is described whatever the checkbox says', 'Free meditation classes in Amsterdam', sahaj_atlas_seo_title( 'Find a class — Example' ) );
sahaj_ok( 'and still taken over', sahaj_seo_suppressed() );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A value the sanitiser refuses is not a route' );

// The same shapes `sahaj_atlas_clean_route()` refuses in a shortcode attribute. Here they arrive
// from a URL anyone can compose, which is the sharper version of the same problem.
foreach ( array( '//evil.com', '/\\evil.com', "/\t/evil.com", 'https://evil.com', 'gb/london' ) as $sahaj_hostile ) {
	sahaj_seo_reset();
	sahaj_set_query_route( $sahaj_hostile );

	$sahaj_label = str_replace( "\t", '\t', $sahaj_hostile );

	sahaj_is( "refuses $sahaj_label", '', sahaj_atlas_current_route() );

	sahaj_atlas_seo_boot();

	/*
	 * ⚠ A refused parameter falls back to the root view, because that is what the page is — and
	 * the assertion that matters is what it does *not* do. The crafted value must never reach the
	 * endpoint or the canonical: a page claiming `//evil.com` as its own canonical is the whole
	 * point of refusing the value in the first place.
	 */
	sahaj_is( "and $sahaj_label is described as the root instead", 'Free meditation classes near you', sahaj_atlas_seo_title( 'Find a class — Example' ) );
	sahaj_ok( "and $sahaj_label never reaches the canonical", false === strpos( sahaj_seo_head(), 'evil.com' ) );
}

// An array value. `?atlas[]=/nl/amsterdam` makes the parameter an array, and a bare string cast on
// one is a PHP notice plus the literal word `Array`.
sahaj_seo_reset();
sahaj_set_query_route( array( $sahaj_seo_route ) );

sahaj_is( 'refuses an array parameter', '', sahaj_atlas_current_route() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Another page is unaffected by ?atlas=' );

sahaj_seo_reset();

$GLOBALS['wp_query'] = $sahaj_seo_other_query;

sahaj_set_query_route( $sahaj_seo_route );

sahaj_is( 'no route is claimed off the Atlas page', '', sahaj_atlas_current_route() );

sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'so no takeover, and no suppression' );

sahaj_is( 'and its own canonical redirect still runs', 'https://example.com/x', sahaj_atlas_suppress_canonical_redirect( 'https://example.com/x' ) );

sahaj_seo_reset();
delete_transient( sahaj_atlas_seo_slot( $sahaj_seo_route ) );
wp_delete_post( $sahaj_seo_other_page, true );

$GLOBALS['wp_query'] = $sahaj_seo_page_query;

// ---------------------------------------------------------------------------------------------
// Everything below asserts the fetch itself, so the transient is out of the way and
// `pre_http_request` answers instead.

/** Every URL the stub was asked for since the last `sahaj_seo_stub()`. */
$GLOBALS['sahaj_seo_requests'] = array();
/** What the stub answers with: `array{status:int, body:mixed}`. */
$GLOBALS['sahaj_seo_answer'] = array( 'status' => 404, 'body' => array( 'errors' => array() ) );
/** A pattern whose matching URL the stub refuses with a 400, or an empty string to refuse none. */
$GLOBALS['sahaj_seo_refuse'] = '';

/**
 * Stand in for `GET /api/atlas/seo`.
 *
 * @param false|array $pre  Short-circuit value.
 * @param array       $args Request arguments.
 * @param string      $url  The URL requested.
 * @return array A `wp_remote_get` response.
 */
function sahaj_seo_http_stub( $pre, $args, $url ) {
	$GLOBALS['sahaj_seo_requests'][] = $url;

	$answer = $GLOBALS['sahaj_seo_answer'];

	// SahajCloud validates `locale` against its own list and refuses an unlisted one with a 400,
	// which is what sends `sahaj_atlas_seo_fetch()` down its retry chain. Which locales a case
	// refuses is its own business, so the pattern is data rather than a second stub.
	if ( '' !== $GLOBALS['sahaj_seo_refuse'] && preg_match( $GLOBALS['sahaj_seo_refuse'], $url ) ) {
		$answer['status'] = 400;
	}

	return sahaj_http_answer(
		is_string( $answer['body'] ) ? $answer['body'] : wp_json_encode( $answer['body'] ),
		$answer['status']
	);
}

/**
 * Arm the stub, forget every request made before now, and drop every cached answer.
 *
 * @param mixed  $body   The body to answer with.
 * @param int    $status The status to answer with.
 * @param string $refuse A pattern whose matching URL is answered with a 400 instead.
 */
function sahaj_seo_stub( $body, $status = 200, $refuse = '' ) {
	$GLOBALS['sahaj_seo_requests'] = array();
	$GLOBALS['sahaj_seo_answer']   = array( 'status' => $status, 'body' => $body );
	$GLOBALS['sahaj_seo_refuse']   = $refuse;

	foreach ( $GLOBALS['sahaj_seo_slots'] as $slot ) {
		delete_transient( sahaj_atlas_seo_slot( $slot ) );
	}
}

/**
 * The `locale` one recorded request asked for.
 *
 * An empty string means that request named no locale. It also answers for a request that was
 * never made, so a case reading a hop asserts how many hops there were as well.
 *
 * @param int $nth Which request, counting from zero.
 * @return string
 */
function sahaj_seo_asked_locale( $nth ) {
	$url = isset( $GLOBALS['sahaj_seo_requests'][ $nth ] ) ? (string) $GLOBALS['sahaj_seo_requests'][ $nth ] : '';

	return preg_match( '#[?&]locale=([^&]*)#', $url, $parts ) ? urldecode( $parts[1] ) : '';
}

add_filter( 'pre_http_request', 'sahaj_seo_http_stub', 10, 3 );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The route the page itself asks about' );

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
sahaj_atlas_seo_boot();

sahaj_is( 'the page itself asks once', 1, count( $GLOBALS['sahaj_seo_requests'] ) );

// ⚠ `route=` with nothing after it is a 400 from the endpoint's own query schema, not a 404. The
// page itself has no route of its own, so this is the one place the plugin supplies one.
sahaj_ok(
	'and asks as `/`, never as the empty route the endpoint refuses',
	(bool) preg_match( '#[?&]route=%2F(&|$)#', (string) $GLOBALS['sahaj_seo_requests'][0] )
);

// ⚠ SahajCloud reads which of its pages asks from `page`, and so which view the bare address
// shows (sydevs/SahajAtlasWeb#667). The page's own address, never a route.
parse_str( (string) wp_parse_url( (string) $GLOBALS['sahaj_seo_requests'][0], PHP_URL_QUERY ), $sahaj_seo_args );
sahaj_is( 'and names the page asking, by its own bare address', sahaj_atlas_page_url(), isset( $sahaj_seo_args['page'] ) ? $sahaj_seo_args['page'] : '' );
sahaj_ok( 'which is an address on this site', '' !== sahaj_atlas_page_url() && sahaj_atlas_is_local_url( sahaj_atlas_page_url() ) );

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
sahaj_set_query_route( '/search' );
sahaj_atlas_seo_boot();

sahaj_ok(
	'a bare view route is sent verbatim, never normalized here',
	(bool) preg_match( '#[?&]route=%2Fsearch(&|$)#', (string) $GLOBALS['sahaj_seo_requests'][0] )
);

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A refused regional locale asks again in its bare language' );

add_filter( 'determine_locale', 'sahaj_seo_site_locale' );

// SahajCloud lists `nl` but not `nl-NL`, and refuses an unlisted locale with a 400.
$GLOBALS['sahaj_seo_locale'] = 'nl_NL';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=[a-z]{2}-#' );
sahaj_atlas_seo_boot();

sahaj_is( 'an nl_NL site asks twice', 2, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'and the second time for `nl`, not for the server\'s default', 'nl', sahaj_seo_asked_locale( 1 ) );

delete_transient( sahaj_atlas_seo_slot( '/' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A locale WordPress spells with a third subtag still asks in its language' );

// Every locale is refused here, so one case walks the whole chain to the server's own choice.
$GLOBALS['sahaj_seo_locale'] = 'de_DE_formal';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=#' );
sahaj_atlas_seo_boot();

// ⚠ A count assertion alone passes against the defect: one request is also what the chain's last
// hop makes, which is all a "German (Formal)" site asked for before #80. The per-hop order is what
// catches it.
sahaj_is( 'a "German (Formal)" site asks three times', 3, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'first for `de-DE`, the third subtag dropped', 'de-DE', sahaj_seo_asked_locale( 0 ) );
sahaj_is( 'then for `de`', 'de', sahaj_seo_asked_locale( 1 ) );
sahaj_is( 'then for nothing, letting the server choose', '', sahaj_seo_asked_locale( 2 ) );

delete_transient( sahaj_atlas_seo_slot( '/' ) );
$GLOBALS['sahaj_seo_locale'] = 'ckb';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=#' );
sahaj_atlas_seo_boot();

sahaj_is( 'a three-letter language is asked for, not dropped', 'ckb', sahaj_seo_asked_locale( 0 ) );
sahaj_is( 'and with no region to drop, the chain is one hop shorter', 2, count( $GLOBALS['sahaj_seo_requests'] ) );

delete_transient( sahaj_atlas_seo_slot( '/' ) );

// ⚠ `default`, not ''. Current WordPress replaces an empty `determine_locale` return with
// `get_locale()`, so '' asks for `en-US` here. The 6.7 floor honours '', so only the
// current-core job turns red on it.
$GLOBALS['sahaj_seo_locale'] = 'default';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=#' );
sahaj_atlas_seo_boot();

// Widening the language subtag must not admit a value with no language subtag in it.
sahaj_is( 'a site with no locale asks once', 1, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'and names no locale', '', sahaj_seo_asked_locale( 0 ) );

delete_transient( sahaj_atlas_seo_slot( '/' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A site that ticked languages is described in the first one its script lists' );

// The settings screen saves the boxes in SahajCloud's order, and SahajCloud refuses a regional tag.
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'en', 'de', 'nl', 'fr' ) );

$GLOBALS['sahaj_seo_locale'] = 'nl_NL';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=[a-z]{2}-#' );
sahaj_atlas_seo_boot();

// ⚠ The count is half of it: with nothing ticked this site asks for `nl-NL`, is refused, and asks
// again for `nl`. The published code needs no second ask.
sahaj_is( 'a site in a ticked language asks once', 1, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'in the published code, not the regional tag', 'nl', sahaj_seo_asked_locale( 0 ) );
sahaj_is(
	'which is the language the script lists first',
	'nl',
	explode( ',', sahaj_script_locale( sahaj_atlas_script_url( $sahaj_page ) ) )[0]
);

delete_transient( sahaj_atlas_seo_slot( '/' ) );

// ⚠ Not WordPress's language. The atlas opens in the first listed, so a head written in `pt-BR`
// above a map opening in English describes a page the visitor is not looking at.
$GLOBALS['sahaj_seo_locale'] = 'pt_BR';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=[a-z]{2}-#' );
sahaj_atlas_seo_boot();

sahaj_is( 'a site whose language is not ticked asks once', 1, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'in the first language SahajCloud lists', 'en', sahaj_seo_asked_locale( 0 ) );
sahaj_is(
	'which is the language the script lists first',
	'en',
	explode( ',', sahaj_script_locale( sahaj_atlas_script_url( $sahaj_page ) ) )[0]
);

// ⚠ The cached answer is keyed by what the head was written in. Keyed by WordPress's language, a site
// that changed its boxes would keep serving the old head for as long as the cache lives.
$sahaj_seo_slot_en = sahaj_atlas_seo_slot( '/' );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl' ) );

sahaj_ok( 'and a different first language is a different cached answer', $sahaj_seo_slot_en !== sahaj_atlas_seo_slot( '/' ) );

delete_transient( $sahaj_seo_slot_en );

// Unticked again, the site asks as it did before the setting existed.
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );

$GLOBALS['sahaj_seo_locale'] = 'nl_NL';

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root, 200, '#[?&]locale=[a-z]{2}-#' );
sahaj_atlas_seo_boot();

sahaj_is( 'a site with nothing ticked asks twice', 2, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_is( 'first in its own language', 'nl-NL', sahaj_seo_asked_locale( 0 ) );
sahaj_is( 'then in its bare language', 'nl', sahaj_seo_asked_locale( 1 ) );

delete_transient( sahaj_atlas_seo_slot( '/' ) );
remove_filter( 'determine_locale', 'sahaj_seo_site_locale' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The opt-out costs no round trip' );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
sahaj_atlas_seo_boot();

// The Atlas page is the busiest page this plugin touches. A host that already said "leave my
// description alone" must not pay an upstream round trip on it to be told so again.
sahaj_is( 'nothing is fetched for a page the host describes', array(), $GLOBALS['sahaj_seo_requests'] );

/*
 * ⚠ A bare view route still asks. Only the answer names which routes resolve to the root, so the
 * saving is the root spelling alone — and the answer is discarded without taking the page over.
 * Pinning both halves keeps the comment in `sahaj_atlas_seo_boot()` honest about its own scope.
 */
sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
sahaj_set_query_route( '/search' );
sahaj_atlas_seo_boot();

sahaj_is( 'a bare view route does ask', 1, count( $GLOBALS['sahaj_seo_requests'] ) );
sahaj_seo_untouched( 'and the answer is discarded, not rendered' );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A failed fetch changes nothing at all (trap 16)' );

sahaj_seo_reset();
sahaj_seo_stub( array( 'errors' => array( array( 'message' => 'Not found' ) ) ), 404 );
sahaj_atlas_seo_boot();

/*
 * ⚠ Suppressing first and fetching second leaves the page with no metadata at all — strictly worse
 * than the generic metadata it replaces, and invisible to everyone but a crawler. An emission
 * assertion alone passes against that defect. This pair is what catches it.
 */
sahaj_ok( 'the host\'s SEO plugin is not silenced', ! sahaj_seo_suppressed() );
sahaj_ok( 'core\'s own canonical still runs', false !== has_action( 'wp_head', 'rel_canonical' ) );
sahaj_is( 'and nothing of ours is emitted', '', sahaj_seo_head() );
sahaj_is( 'and the theme keeps its title', 'Find a class — Example', sahaj_atlas_seo_title( 'Find a class — Example' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A root canonical on another domain is a failed fetch too (trap 15)' );

/*
 * ⚠ The endpoint answers what the client owns, and a client whose canonical target is unverified is
 * answered with the We Meditate surface. Emitting that on the Atlas page — after core's own
 * `rel_canonical` has been removed — hands the host's most-linked page to another domain. The
 * sitemap already refuses a foreign URL row by row; this is the same refusal on the one tag whose
 * job is to say which site owns the page.
 */
$sahaj_seo_foreign = 'https://elsewhere.example.org/map';

sahaj_seo_reset();
sahaj_seo_stub( array_merge( $sahaj_seo_root, array( 'canonical' => $sahaj_seo_foreign ) ) );
sahaj_atlas_seo_boot();

sahaj_seo_untouched( 'a root described as another site\'s page takes nothing over' );
sahaj_ok( 'the host\'s SEO plugin is not silenced', ! sahaj_seo_suppressed() );
sahaj_is( 'and nothing of ours is emitted', '', sahaj_seo_head() );

// ⚠ The rule is the root view's alone. A region page may consolidate onto another surface, and that
// is the endpoint's decision to make — pinning this half keeps the guard from widening into one.
sahaj_seo_reset();
sahaj_seo_stub( array_merge( $sahaj_seo_fixture['answer'], array( 'canonical' => $sahaj_seo_foreign . '/nl/amsterdam' ) ) );
sahaj_set_query_route( $sahaj_seo_route );
sahaj_atlas_seo_boot();

sahaj_ok( 'a region still canonicalises wherever the endpoint says', sahaj_seo_suppressed() );
sahaj_ok( 'and emits that canonical', false !== strpos( sahaj_seo_head(), esc_url( $sahaj_seo_foreign . '/nl/amsterdam' ) ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'What the root\'s crawlable body renders' );

// A locale nobody has written copy for answers `description: null` and no paragraphs, which is the
// documented answer rather than a failure. The title is always there.
sahaj_seo_reset();
sahaj_seo_stub(
	array_merge( $sahaj_seo_root, array( 'description' => null, 'content' => array( 'paragraphs' => array() ) ) )
);
sahaj_atlas_seo_boot();

$sahaj_seo_bare = sahaj_atlas_element_children();

sahaj_ok( 'a description-less root still renders its heading', false !== strpos( $sahaj_seo_bare, '<h1>Free meditation classes near you</h1>' ) );
sahaj_is( 'and no empty paragraph', 0, substr_count( $sahaj_seo_bare, '<p>' ) );
sahaj_is( 'and emits no empty description tag', 0, substr_count( sahaj_seo_head(), 'name="description"' ) );

// ⚠ The root's heading is its top-level title, so it renders with no `content` key at all. A gate
// that gave every type the same "no content, no children" guard would drop the one element a
// crawler reads on the page this ticket exists for.
sahaj_seo_reset();
sahaj_seo_stub( array_diff_key( $sahaj_seo_root, array( 'content' => null ) ) );
sahaj_atlas_seo_boot();

sahaj_ok( 'a root answer carrying no content at all still renders its heading', false !== strpos( sahaj_atlas_element_children(), '<h1>Free meditation classes near you</h1>' ) );

// ⚠ `jsonLd` arrives escaped for a `<script>` element nothing downstream sanitizes — `<` on the
// wire is `<`. Re-encoding it here double-escapes it into structured data no crawler reads,
// and `esc_html` turns it into `&quot;`-laden text. Both still render a script tag, so only the
// payload shows the failure.
$sahaj_seo_escaped = '{"@context":"https://schema.org","@graph":[{"@type":"WebSite","name":"Atlas </script>"}]}';

sahaj_seo_reset();
sahaj_seo_stub( array_merge( $sahaj_seo_root, array( 'jsonLd' => $sahaj_seo_escaped ) ) );
sahaj_atlas_seo_boot();

$sahaj_seo_head = sahaj_seo_head();

sahaj_ok( 'the JSON-LD is echoed exactly as it arrived', false !== strpos( $sahaj_seo_head, '<script type="application/ld+json">' . $sahaj_seo_escaped . '</script>' ) );
sahaj_ok( 'and never re-escaped', false === strpos( $sahaj_seo_head, '&quot;' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The endpoint\'s title cannot break out of `<title>`' );

/*
 * ⚠ These drive `wp_get_document_title()`, not the filter callback alone. A non-empty
 * `pre_get_document_title` return short-circuits that function before every sanitising step below
 * it — core's own path ends with `esc_html()` — and `_wp_render_title_tag()` echoes what comes
 * back raw. That short-circuit is the half that makes the sink reachable, so a case calling the
 * callback directly would pass against the defect.
 */
$sahaj_seo_hostile = 'Atlas </title><script>alert(1)</script>';

sahaj_seo_reset();
sahaj_seo_stub( array_merge( $sahaj_seo_root, array( 'title' => $sahaj_seo_hostile ) ) );
sahaj_atlas_seo_boot();

$sahaj_seo_document_title = wp_get_document_title();

sahaj_ok( 'a hostile title opens no element', false === strpos( $sahaj_seo_document_title, '<' ) );

// ⚠ Not implied by the line above. A half-escape replacing `<` alone would pass it and leave every
// `>` standing, which is the shape a hand-rolled `str_replace()` takes.
sahaj_ok( 'and closes none either', false === strpos( $sahaj_seo_document_title, '>' ) );

// `wp_specialchars_decode()` is `esc_html()`'s own inverse, so this pins that the escape
// round-trips — not that some wider entity table happens to decode it.
sahaj_is( 'and still reads as the text it was', $sahaj_seo_hostile, wp_specialchars_decode( $sahaj_seo_document_title, ENT_QUOTES ) );

/*
 * ⚠ `esc_html()` does not double encode, and the assertion above would pass just the same if it
 * did — decoding once would still return the hostile string. Upstream copy carrying an ampersand
 * is what tells the two apart, and `&amp;amp;` in a browser tab is how a double escape shows.
 */
sahaj_seo_reset();
sahaj_seo_stub( array_merge( $sahaj_seo_root, array( 'title' => 'Cours &amp; ateliers' ) ) );
sahaj_atlas_seo_boot();

sahaj_is( 'an entity already in the title is left as it arrived', 'Cours &amp; ateliers', wp_get_document_title() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'An SEO plugin\'s own `<title>` does not win' );

/**
 * A suppressed SEO plugin's `pre_get_document_title` callback.
 *
 * ⚠ No argument, and priority 15 below. `tests/fixtures/fake-yoast.php` records the shape and the
 * Yoast source each half is copied from — keep the priority here in step with it. A stand-in at
 * 10, or one that passed `$title` through, would pass against the defect.
 *
 * @return string
 */
function sahaj_seo_vendor_title() {
	return 'Find a class — SEO plugin';
}

sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
add_filter( 'pre_get_document_title', 'sahaj_seo_vendor_title', 15 );
sahaj_atlas_seo_boot();

sahaj_is( 'the endpoint\'s title outranks a vendor filter at 15', 'Free meditation classes near you', wp_get_document_title() );

remove_filter( 'pre_get_document_title', 'sahaj_seo_vendor_title', 15 );

/*
 * ⚠ The priority fix alone still ships a page with no title. Yoast removes core's title printers
 * in the same `register_hooks()` and prints `<title>` from a `wpseo_head` presenter instead, so
 * emptying `wpseo_head` leaves a classic theme with neither — and nothing ever calls
 * `wp_get_document_title()`.
 */
sahaj_seo_reset();
sahaj_seo_stub( $sahaj_seo_root );
sahaj_atlas_seo_boot();

sahaj_is( 'the repair is hooked where the printers are, not at `template_redirect`', 0, has_action( 'wp_head', 'sahaj_atlas_seo_restore_title_tag' ) );

remove_action( 'wp_head', '_wp_render_title_tag', 1 );
sahaj_atlas_seo_restore_title_tag();

sahaj_ok( 'core\'s printer goes back when the suppression took the only one', false !== has_action( 'wp_head', '_wp_render_title_tag' ) );

/*
 * ⚠ And never a second one. Core registers `_block_template_render_title_tag` while it resolves
 * the block template, which is after every `template_redirect` callback — so the decision belongs
 * at `wp_head`, and it has to leave a page that already has a printer alone. Two `<title>`
 * elements is the failure a check made too early produces.
 */
// No boot here: `sahaj_seo_reset()` puts core's printer back, and the two lines below are the only
// state the repair reads.
sahaj_seo_reset();

remove_action( 'wp_head', '_wp_render_title_tag', 1 );
add_action( 'wp_head', '_block_template_render_title_tag', 1 );
sahaj_atlas_seo_restore_title_tag();

sahaj_ok( 'and stays out when a block theme already has one', false === has_action( 'wp_head', '_wp_render_title_tag' ) );

remove_action( 'wp_head', '_block_template_render_title_tag', 1 );

/*
 * ⚠ The Gutenberg plugin's printer, and a printer at priority 0. Both are a duplicate `<title>`
 * waiting to happen: Gutenberg swaps core's block-template printer for its own under the same
 * `title-tag` condition, and `has_action()` answers with the priority, so a printer at 0 reads as
 * absent under a bare truthiness test. Neither arm of the guard is exercised by the case above,
 * which registers a name the guard knows at a priority that is truthy anyway.
 */
foreach ( array(
	'the Gutenberg plugin\'s printer' => array( 'gutenberg_render_title_tag', 1 ),
	'a printer at priority 0'         => array( '_block_template_render_title_tag', 0 ),
) as $sahaj_seo_case => $sahaj_seo_printer ) {
	sahaj_seo_reset();

	remove_action( 'wp_head', '_wp_render_title_tag', 1 );
	add_action( 'wp_head', $sahaj_seo_printer[0], $sahaj_seo_printer[1] );
	sahaj_atlas_seo_restore_title_tag();

	sahaj_ok( "and stays out for $sahaj_seo_case too", false === has_action( 'wp_head', '_wp_render_title_tag' ) );

	remove_action( 'wp_head', $sahaj_seo_printer[0], $sahaj_seo_printer[1] );
}

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The cache is keyed by what the answer depends on' );

sahaj_ok( 'a different route gets a different slot', sahaj_atlas_seo_slot( '/' ) !== sahaj_atlas_seo_slot( '/search' ) );

$sahaj_seo_slot_before = sahaj_atlas_seo_slot( '/' );

$GLOBALS['sahaj_seo_locale'] = 'nl_NL';
add_filter( 'determine_locale', 'sahaj_seo_site_locale' );

// ⚠ The root's copy is written per locale upstream. A slot that ignored the locale would serve a
// Dutch visitor the English description the first English visitor cached.
sahaj_ok( 'and a different locale too', $sahaj_seo_slot_before !== sahaj_atlas_seo_slot( '/' ) );

remove_filter( 'determine_locale', 'sahaj_seo_site_locale' );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'another-key-456' );

// ⚠ Two clients on one server answer differently for the same route. A slot that ignored the key
// would serve one site's atlas description on another's page.
sahaj_ok( 'and a different key, so one client never reads another\'s answer', $sahaj_seo_slot_before !== sahaj_atlas_seo_slot( '/' ) );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The checkbox stores one of two values, whatever it is handed' );

sahaj_is( 'a ticked box stores 1', '1', sahaj_atlas_sanitize_checkbox( '1' ) );
sahaj_is( 'the hidden field stores nothing', '', sahaj_atlas_sanitize_checkbox( '0' ) );

// ⚠ `options.php` hands the callback `null` when a field posts nothing at all. An unticked box
// posts nothing, so this is the value that arrives whenever the hidden field is missing.
sahaj_is( 'and so does an absent field', '', sahaj_atlas_sanitize_checkbox( null ) );
sahaj_is( 'and anything else', '', sahaj_atlas_sanitize_checkbox( 'yes please' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The status panel names the side that owns the page description' );

sahaj_seo_stub( $sahaj_seo_root );

$sahaj_seo_check = sahaj_atlas_check_page_description( array( 'name' => 'Test client' ) );

sahaj_is( 'ours, when we supply it', 'ok', $sahaj_seo_check['status'] );
sahaj_ok( 'and it shows the title a visitor would see', false !== strpos( $sahaj_seo_check['detail'], 'Free meditation classes near you' ) );

// ⚠ The panel reports the refusal the front end just made. A row that said "Sahaj Atlas describes
// it" about a page the takeover had declined would hide the one misconfiguration only the site's
// own volunteer can report.
sahaj_seo_stub( array_merge( $sahaj_seo_root, array( 'canonical' => $sahaj_seo_foreign ) ) );

$sahaj_seo_check = sahaj_atlas_check_page_description( array( 'name' => 'Test client' ) );

sahaj_is( 'a root pointed at another domain is a warning', 'warn', $sahaj_seo_check['status'] );
sahaj_ok( 'and it says another website owns it', false !== strpos( $sahaj_seo_check['detail'], 'another website' ) );

sahaj_seo_stub( array( 'errors' => array() ), 404 );

$sahaj_seo_check = sahaj_atlas_check_page_description( array( 'name' => 'Test client' ) );

// ⚠ A warning, not a failure. Nothing is broken: the host's own metadata is still there, because
// suppression never happened. A red row here would send a volunteer to us about a working site.
sahaj_is( 'a silent endpoint is a warning, not a failure', 'warn', $sahaj_seo_check['status'] );

update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );

$sahaj_seo_check = sahaj_atlas_check_page_description( array( 'name' => 'Test client' ) );

sahaj_is( 'theirs, when they asked for it', 'idle', $sahaj_seo_check['status'] );
sahaj_ok( 'and it says so in words', false !== strpos( $sahaj_seo_check['detail'], 'SEO plugin' ) );

// A key that does not work yet is not a verdict about the description either way.
update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );

$sahaj_seo_check = sahaj_atlas_check_page_description( new WP_Error( 'http', 'unreachable' ) );

sahaj_is( 'and nothing at all, until the key works', 'idle', $sahaj_seo_check['status'] );

// ---------------------------------------------------------------------------------------------

// Leave nothing behind: no hooks from the last boot, no stub, and no cached answer for a later
// suite to read as its own.
sahaj_seo_reset();
remove_filter( 'pre_http_request', 'sahaj_seo_http_stub', 10 );

foreach ( $GLOBALS['sahaj_seo_slots'] as $sahaj_seo_leftover ) {
	delete_transient( sahaj_atlas_seo_slot( $sahaj_seo_leftover ) );
}
