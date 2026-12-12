<?php
/**
 * Tests the home view: the Atlas page opens on one (the start route, else the client's home
 * region), shows it at its own address, and 301s the spelled-out address there.
 *
 * Every answer is a seeded transient, so nothing reaches the network. The seeds go through the
 * plugin's own slot builder, as `tests/seo.php` does. `sahaj_seo_reset()` and the page helpers come
 * from the suites above this one.
 *
 * @package SahajAtlas
 */

/**
 * Seed one route's SEO answer, or a miss.
 *
 * @param string     $route  The route the plugin will ask about.
 * @param array|null $answer The body, or null for an answer the endpoint refused.
 */
function sahaj_home_seed( $route, $answer ) {
	if ( ! in_array( $route, $GLOBALS['sahaj_seo_slots'], true ) ) {
		$GLOBALS['sahaj_seo_slots'][] = $route;
	}

	set_transient( sahaj_atlas_seo_slot( $route ), null === $answer ? array( 'miss' => true ) : $answer, MINUTE_IN_SECONDS );
}

/**
 * A region answer, as SahajCloud writes one: the fixture's own, with what differs by route.
 *
 * @param string $route     The route it describes.
 * @param string $canonical Its canonical.
 * @param string $name      Its name.
 * @return array
 */
function sahaj_home_region( $route, $canonical, $name = 'Netherlands' ) {
	return array_replace(
		$GLOBALS['sahaj_land_region'],
		array(
			'route'       => $route,
			'title'       => "Free meditation classes in $name",
			'description' => "Classes in $name.",
			'canonical'   => $canonical,
			'alternates'  => array(
				array( 'hreflang' => 'en', 'href' => $canonical ),
				array( 'hreflang' => 'nl', 'href' => 'https://wemeditate.com/nl/map' . $route ),
				array( 'hreflang' => 'x-default', 'href' => $canonical ),
			),
			'openGraph'   => array( 'og:url' => $canonical, 'og:title' => $name ),
			'jsonLd'      => '{"@type":"Place","url":"' . $canonical . '"}',
			'content'     => array( 'name' => $name, 'subtitle' => null, 'level' => 'country', 'events' => array(), 'eventCount' => 0 ),
		)
	);
}

/**
 * Store a start route the way the settings screen would, with the check it makes answered.
 *
 * @param string $route The route to store.
 */
function sahaj_home_start( $route ) {
	sahaj_with_filter( 'pre_http_request', sahaj_http_answer( '{"type":"region"}' ), 'update_option', SAHAJ_ATLAS_OPTION_START_ROUTE, $route );
}

/**
 * Forget every answer this file seeded, and every request argument it set. The routes are the ones
 * `sahaj_home_seed()` recorded, beside `tests/seo.php`'s own.
 *
 * ⚠ The start route is part of a slot, so the answers seeded under it are forgotten before it is
 * cleared, and those seeded with none after.
 */
function sahaj_home_reset() {
	$forget = function () {
		foreach ( $GLOBALS['sahaj_seo_slots'] as $route ) {
			delete_transient( sahaj_atlas_seo_slot( $route ) );
		}
	};

	$forget();
	update_option( SAHAJ_ATLAS_OPTION_START_ROUTE, '' );
	$forget();

	sahaj_seo_reset();
	$_GET                      = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );
}

/**
 * The query string of the one request a call makes to SahajCloud, answered with `$body`.
 *
 * @param string   $body The answer's body.
 * @param callable $fn   What makes the request.
 * @return array<string, string> The request's query arguments, decoded.
 */
function sahaj_home_sent( $body, $fn ) {
	$sent = array();
	$spy  = function ( $pre, $args, $url ) use ( $body, &$sent ) {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $sent );

		return sahaj_http_answer( $body );
	};

	add_filter( 'pre_http_request', $spy, 10, 3 );
	$fn();
	remove_filter( 'pre_http_request', $spy, 10 );

	return $sent;
}

sahaj_set_permalink_structure( '/%postname%/' );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );
sahaj_mount_atlas_page_at( 'find-a-class' );

$GLOBALS['wp_query'] = sahaj_query_page();

$sahaj_land_mount = home_url( '/find-a-class/' );
$sahaj_land_root  = $sahaj_seo_fixture['root'];

$GLOBALS['sahaj_land_region'] = $sahaj_seo_fixture['answer'];

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The world list is an ordinary route' );

sahaj_is( 'is reserved at /world', '/world', SAHAJ_ATLAS_WORLD_ROUTE );
sahaj_is( 'and path routing claims it like any other', '/world', sahaj_route_for( 'find-a-class/world' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The start route\'s spelled-out address 301s to the mount page' );

sahaj_home_reset();
sahaj_home_start( '/nl' );

// Path routing.
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl' );
sahaj_is( 'path routing: the start route goes to the bare mount', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );

$_GET = array( 'utm_source' => 'newsletter', 'p' => '9' );
sahaj_is( 'the host\'s other query arguments stay, and core\'s page id does not', $sahaj_land_mount . '?utm_source=newsletter', sahaj_atlas_home_redirect_target() );
$_GET = array();

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl/amsterdam' );
sahaj_is( 'a route below it stays where it is', '', sahaj_atlas_home_redirect_target() );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/de' );
sahaj_is( 'another place stays where it is', '', sahaj_atlas_home_redirect_target() );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/world' );
sahaj_is( 'the world list never redirects', '', sahaj_atlas_home_redirect_target() );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );
sahaj_is( 'the mount page itself never redirects, so it cannot loop', '', sahaj_atlas_home_redirect_target() );

$_SERVER['REQUEST_METHOD'] = 'POST';
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl' );
sahaj_is( 'a POST is left alone', '', sahaj_atlas_home_redirect_target() );
$_SERVER['REQUEST_METHOD'] = 'GET';

// A 301 is kept by browsers for good, so a page that cannot show its map yet redirects nothing.
update_option( SAHAJ_ATLAS_OPTION_KEY, '' );
sahaj_is( 'with no key nothing is redirected, whichever way the route is known', '', sahaj_atlas_home_redirect_target() );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );

// Query routing.
sahaj_set_query_route( '/nl' );
sahaj_is( 'query routing: the start route goes to the bare mount', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );

$_GET['utm_source'] = 'newsletter';
sahaj_is( 'keeping the host\'s other arguments, and dropping `atlas`', $sahaj_land_mount . '?utm_source=newsletter', sahaj_atlas_home_redirect_target() );
unset( $_GET['utm_source'] );

sahaj_set_query_route( '/nl?center=4.9,52.3' );
sahaj_is( 'a value carrying the widget\'s own view state is not the old address', '', sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/de' );
sahaj_is( 'another place stays where it is', '', sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/world' );
sahaj_is( 'and so does the world list', '', sahaj_atlas_home_redirect_target() );

// With a start route, only the start route is the home view: SahajCloud's word on the home region
// does not make a second one.
sahaj_home_seed( '/de', sahaj_home_region( '/de', $sahaj_land_mount, 'Germany' ) );
sahaj_set_query_route( '/de' );
sahaj_is( 'with a start route, a canonical naming the mount does not make another home view', '', sahaj_atlas_home_redirect_target() );

// ⚠ The route's query var is not public, so core never fills it from a query string on any page.
// An address still carrying it loses it too: left in the target it would 301 to its own address.
sahaj_ok( 'the route\'s query var is not one core fills from a query string', ! in_array( SAHAJ_ATLAS_ROUTE_VAR, apply_filters( 'query_vars', $GLOBALS['wp']->public_query_vars ), true ) );

$_GET = array( SAHAJ_ATLAS_ROUTE_VAR => '/nl', 'utm_source' => 'newsletter' );
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl' );
sahaj_is( 'the route\'s query-var spelling is dropped too, so the target cannot ask for it again', $sahaj_land_mount . '?utm_source=newsletter', sahaj_atlas_home_redirect_target() );

// ⚠ Keys are encoded as well as values: one holding `&` or `=` must not split into arguments the
// request never had, `atlas` among them.
$_GET = array( 'a&atlas=/nl' => '1', 'utm_source' => 'a&b c', 'f' => array( 'x' => 'y' ) );
$sahaj_land_target = sahaj_atlas_home_redirect_target();

parse_str( (string) wp_parse_url( $sahaj_land_target, PHP_URL_QUERY ), $sahaj_land_sent );

sahaj_is( 'every key and value is encoded', $sahaj_land_mount . '?a%26atlas%3D%2Fnl=1&utm_source=a%26b%20c&f%5Bx%5D=y', $sahaj_land_target );
sahaj_is( 'so the target says back what the request said, and no route', $_GET, $sahaj_land_sent );

$_GET = array();
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );

// A mount that carries a query already (plain permalinks) is extended with `&`, and its own page id
// is not said twice.
sahaj_set_permalink_structure( '' );

$sahaj_land_plain = sahaj_atlas_mount_url();

sahaj_set_query_route( '/nl' );
$_GET['page_id'] = (string) sahaj_atlas_page_id();
sahaj_is( 'plain permalinks: the mount alone', $sahaj_land_plain, sahaj_atlas_home_redirect_target() );

$_GET['utm_source'] = 'newsletter';
sahaj_is( 'and the host\'s arguments join it with an ampersand', $sahaj_land_plain . '&utm_source=newsletter', sahaj_atlas_home_redirect_target() );

sahaj_set_permalink_structure( '/%postname%/' );
$_GET = array();

// Another page is not touched at all.
$sahaj_land_other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'About home', 'post_name' => 'about-home' ) );
$GLOBALS['wp_query'] = sahaj_query_page( $sahaj_land_other );
sahaj_set_query_route( '/nl' );
sahaj_is( 'another page carrying `?atlas=` is never redirected', '', sahaj_atlas_home_redirect_target() );
$GLOBALS['wp_query'] = sahaj_query_page();
wp_delete_post( $sahaj_land_other, true );

sahaj_ok( 'and the redirect runs on template_redirect, ahead of core\'s', 5 === has_action( 'template_redirect', 'sahaj_atlas_home_redirect' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'With no start route, the home region is SahajCloud\'s answer for `/`' );

sahaj_home_reset();
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl' );
sahaj_is( 'path routing: the route `/` is answered with goes to the mount', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );

sahaj_set_query_route( '/nl' );
sahaj_is( 'query routing: the same', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/nl/amsterdam' );
sahaj_is( 'a route below it stays', '', sahaj_atlas_home_redirect_target() );

// ⚠ `/search` is a view of the root, and SahajCloud answers it with the home region's document.
sahaj_set_query_route( '/search' );
sahaj_is( 'a bare view route is never a home view', '', sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/nl' );
sahaj_home_seed( '/', $sahaj_land_root );
sahaj_is( 'a root answer at `/` names no home region', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/', sahaj_home_region( '/nl', 'https://elsewhere.example.org/nl' ) );
sahaj_is( 'nor does one canonicalised on another site (trap 15)', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/', null );
sahaj_is( 'no answer is no redirect', '', sahaj_atlas_home_redirect_target() );

update_option( SAHAJ_ATLAS_OPTION_KEY, '' );
sahaj_is( 'with no key there is nothing to ask, and no redirect', '', sahaj_atlas_home_redirect_target() );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'SahajCloud is told the start route, and its answer is printed as it is' );

sahaj_home_reset();
$sahaj_land_page = sahaj_atlas_page_url();
$sahaj_land_ask  = function () {
	sahaj_atlas_seo_fetch( '/' );
};
$sahaj_land_sent = sahaj_home_sent( wp_json_encode( $sahaj_land_root ), $sahaj_land_ask );

// ⚠ Empty, not absent (owner, 2026-12-11): SahajCloud reads an empty `home` as "this page names
// none", and an absent one as "use what you last verified".
sahaj_is( 'with no start route the request sends `home` empty', '', isset( $sahaj_land_sent['home'] ) ? $sahaj_land_sent['home'] : null );
sahaj_is( 'and names the page', $sahaj_land_page, isset( $sahaj_land_sent['page'] ) ? $sahaj_land_sent['page'] : null );

sahaj_home_reset();
sahaj_home_start( '/nl' );
$sahaj_land_sent = sahaj_home_sent( wp_json_encode( $sahaj_land_root ), $sahaj_land_ask );

sahaj_is( 'with one, the request sends it as `home`', '/nl', isset( $sahaj_land_sent['home'] ) ? $sahaj_land_sent['home'] : null );
sahaj_is( 'beside the page', $sahaj_land_page, isset( $sahaj_land_sent['page'] ) ? $sahaj_land_sent['page'] : null );
sahaj_ok( 'and the answer is cached apart from the one asked with none', sahaj_atlas_seo_slot( '/' ) !== sahaj_with_filter( 'pre_option_' . SAHAJ_ATLAS_OPTION_START_ROUTE, '', 'sahaj_atlas_seo_slot', '/' ) );

// SahajCloud answers `/` with the start route's document, canonical the mount page.
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_atlas_seo_boot();

$sahaj_land_head = sahaj_seo_head();

sahaj_is( 'the page takes the start route\'s document', 'Free meditation classes in Netherlands', $GLOBALS['sahaj_atlas_seo']['title'] );
sahaj_ok( 'under the canonical SahajCloud named', 1 === substr_count( $sahaj_land_head, 'rel="canonical"' ) && false !== strpos( $sahaj_land_head, 'rel="canonical" href="' . esc_url( $sahaj_land_mount ) . '"' ) );
sahaj_ok( 'with its body', false !== strpos( sahaj_atlas_seo_children( '' ), '<h1>Netherlands</h1>' ) );

// Another site's route: SahajCloud canonicalises it there, so the page keeps the host's own (trap 15).
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/', sahaj_home_region( '/nl', 'https://sahajayoga.example/locatelessons' ) );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'a start route canonicalised on another site leaves the page to the host' );

// The opt-out hands the page back, start route or not.
sahaj_home_reset();
sahaj_home_start( '/nl' );
update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'the page-description opt-out still hands the mount page back' );

sahaj_home_seed( '/search', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_set_query_route( '/search' );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'and a bare view route answered with the start route\'s document' );

sahaj_home_seed( '/nl/amsterdam', sahaj_home_region( '/nl/amsterdam', untrailingslashit( $sahaj_land_mount ) . '/nl/amsterdam', 'Amsterdam' ) );
sahaj_set_query_route( '/nl/amsterdam' );
sahaj_atlas_seo_boot();
sahaj_is( 'but not a route of its own', 'Free meditation classes in Amsterdam', isset( $GLOBALS['sahaj_atlas_seo']['title'] ) ? $GLOBALS['sahaj_atlas_seo']['title'] : null );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'With no start route the mount page keeps asking for `/`' );

// SahajCloud answers `/` with the home region's document when the client owns one.
sahaj_home_reset();
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_atlas_seo_boot();

sahaj_is( 'a region document at `/` is rendered', 'Free meditation classes in Netherlands', $GLOBALS['sahaj_atlas_seo']['title'] );
sahaj_ok( 'under the mount page\'s canonical', false !== strpos( sahaj_seo_head(), 'rel="canonical" href="' . esc_url( $sahaj_land_mount ) . '"' ) );
sahaj_ok( 'with the region\'s body', false !== strpos( sahaj_atlas_seo_children( '' ), '<h1>Netherlands</h1>' ) );

sahaj_home_reset();
update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'the opt-out holds for a region document at `/`' );

sahaj_home_seed( '/search', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_set_query_route( '/search' );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'and for a bare view route answered with it' );

sahaj_home_reset();
sahaj_home_seed( '/', sahaj_home_region( '/nl', 'https://elsewhere.example.org/nl' ) );
sahaj_atlas_seo_boot();
sahaj_seo_untouched( 'a region document at `/` naming another domain is a failed fetch (trap 15)' );

// SahajCloud gives the world list its own address once the page has a home view.
$sahaj_land_world = untrailingslashit( $sahaj_land_mount ) . '/world';

sahaj_home_reset();
sahaj_home_seed( '/world', array_replace( $sahaj_land_root, array( 'route' => '/world', 'canonical' => $sahaj_land_world ) ) );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

sahaj_ok( 'the world list prints the address SahajCloud gave it', false !== strpos( sahaj_seo_head(), 'rel="canonical" href="' . esc_url( $sahaj_land_world ) . '"' ) );
sahaj_ok( 'and the root\'s body', false !== strpos( sahaj_atlas_seo_children( '' ), '<h1>' . esc_html( $sahaj_land_root['title'] ) . '</h1>' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The status panel describes what the mount page shows' );

$sahaj_land_client = array( 'name' => 'Test client' );

sahaj_home_reset();
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
$sahaj_land_check = sahaj_atlas_check_page_description( $sahaj_land_client );

sahaj_is( 'a home region answered at `/` is described', 'ok', $sahaj_land_check['status'] );
sahaj_ok( 'by the title a visitor gets', false !== strpos( $sahaj_land_check['detail'], 'Free meditation classes in Netherlands' ) );

// ⚠ The panel reports the refusal the front end makes, for a region document at `/` as for a root.
sahaj_home_seed( '/', sahaj_home_region( '/nl', 'https://elsewhere.example.org/nl' ) );
$sahaj_land_check = sahaj_atlas_check_page_description( $sahaj_land_client );

sahaj_is( 'a region document at `/` naming another domain is a warning, as on the page (trap 15)', 'warn', $sahaj_land_check['status'] );
sahaj_ok( 'and says another website owns it', false !== strpos( $sahaj_land_check['detail'], 'another website' ) );

sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/', sahaj_home_region( '/nl', $sahaj_land_mount ) );
$sahaj_land_check = sahaj_atlas_check_page_description( $sahaj_land_client );

sahaj_ok(
	'with a start route, the answer asked with it',
	false !== strpos( $sahaj_land_check['detail'], 'Free meditation classes in Netherlands' ) && false === strpos( $sahaj_land_check['detail'], $sahaj_land_root['title'] )
);

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The sitemap is asked for with the page and its start route' );

sahaj_home_reset();
sahaj_atlas_flush_sitemap_cache();
$sahaj_land_sent = sahaj_home_sent( '{"urls":[]}', 'sahaj_atlas_sitemap_urls' );

sahaj_is( 'it names the page', $sahaj_land_page, isset( $sahaj_land_sent['page'] ) ? $sahaj_land_sent['page'] : null );
sahaj_is( 'and with no start route, `home` empty', '', isset( $sahaj_land_sent['home'] ) ? $sahaj_land_sent['home'] : null );

set_transient( SAHAJ_ATLAS_SITEMAP_TRANSIENT, array( array( 'loc' => $sahaj_land_mount, 'lastmod' => '' ) ), HOUR_IN_SECONDS );
sahaj_home_start( '/nl' );
sahaj_ok( 'saving a start route forgets the list asked for without it', false === get_transient( SAHAJ_ATLAS_SITEMAP_TRANSIENT ) );

$sahaj_land_sent = sahaj_home_sent( '{"urls":[]}', 'sahaj_atlas_sitemap_urls' );
sahaj_is( 'which is asked for again with it', '/nl', isset( $sahaj_land_sent['home'] ) ? $sahaj_land_sent['home'] : null );

sahaj_atlas_flush_sitemap_cache();
sahaj_home_reset();
