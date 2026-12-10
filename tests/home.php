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
	set_transient( sahaj_atlas_seo_slot( $route ), null === $answer ? array( 'miss' => true ) : $answer, MINUTE_IN_SECONDS );
}

/**
 * A URL as SahajCloud writes it inside `jsonLd`: slashes bare, and `&` spelled as an escape.
 *
 * ⚠ Written out here, never through `sahaj_atlas_seo_json_string()`: a test that builds its input
 * with the code it tests agrees with it whatever the producer does.
 *
 * @param string $url A URL.
 * @return string
 */
function sahaj_home_ld_url( $url ) {
	return str_replace( '&', '\u0026', $url );
}

/**
 * A region answer, as SahajCloud writes one: the fixture's own, with what differs by route.
 *
 * ⚠ The locale rows join with `&` once the canonical carries a query, as SahajCloud's
 * `hreflangAlternates()` does, so the query-routed shape is the one a real answer has.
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
			'jsonLd'      => '{"@type":"Place","url":"' . sahaj_home_ld_url( $canonical ) . '","sub":"' . sahaj_home_ld_url( $canonical . '/amsterdam' ) . '"}',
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

/** Forget every answer this file seeded, and every request argument it set. */
function sahaj_home_reset() {
	foreach ( array( '/', '/nl', '/de', '/world', '/search', '/nl/amsterdam' ) as $route ) {
		delete_transient( sahaj_atlas_seo_slot( $route ) );
	}

	sahaj_seo_reset();
	$_GET                      = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	update_option( SAHAJ_ATLAS_OPTION_START_ROUTE, '' );
	update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );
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

// ⚠ The route's third spelling: core fills the public `sahaj_atlas_route` query var from any query
// string. Left in the target it would 301 to its own address, and browsers keep a 301 for good.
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

sahaj_group( 'A home region is known by SahajCloud\'s canonical' );

sahaj_home_reset();
sahaj_home_seed( '/nl', sahaj_home_region( '/nl', untrailingslashit( $sahaj_land_mount ) ) );
sahaj_home_seed( '/nl/amsterdam', sahaj_home_region( '/nl/amsterdam', untrailingslashit( $sahaj_land_mount ) . '/nl/amsterdam', 'Amsterdam' ) );
sahaj_home_seed( '/de', null );
sahaj_home_seed( '/search', sahaj_home_region( '/nl', $sahaj_land_mount ) );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/nl' );
sahaj_is( 'path routing: a route whose canonical is the mount goes there', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );
set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );

sahaj_set_query_route( '/nl' );
sahaj_is( 'query routing: the same', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/nl/amsterdam' );
sahaj_is( 'a route with a canonical of its own stays', '', sahaj_atlas_home_redirect_target() );

sahaj_set_query_route( '/de' );
sahaj_is( 'no answer is no redirect', '', sahaj_atlas_home_redirect_target() );

// ⚠ `/search` is a view of the root, and the endpoint answers it with the root document, whose
// `route` is not the one asked. A canonical naming the mount must not turn a view into a redirect.
sahaj_set_query_route( '/search' );
sahaj_is( 'a bare view route is never a home view, even answered with the mount\'s canonical', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/search', $sahaj_land_root );
sahaj_is( 'nor when it is answered with the root', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/nl', sahaj_home_region( '/nl', 'https://elsewhere.example.org/nl' ) );
sahaj_set_query_route( '/nl' );
sahaj_is( 'a canonical on another page is no home view', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/nl', sahaj_home_region( '/', $sahaj_land_mount ) );
sahaj_is( 'an answer describing some other route is no home view', '', sahaj_atlas_home_redirect_target() );

sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_is( 'an answer is a home view when it describes the route and names the mount', $sahaj_land_mount, sahaj_atlas_home_redirect_target() );

update_option( SAHAJ_ATLAS_OPTION_KEY, '' );
sahaj_is( 'with no key there is nothing to ask, and no redirect', '', sahaj_atlas_home_redirect_target() );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The mount page with a start route describes the start route' );

$sahaj_land_path_form  = untrailingslashit( $sahaj_land_mount ) . '/nl';
$sahaj_land_query_form = $sahaj_land_mount . '?atlas=/nl';

foreach ( array( 'path' => $sahaj_land_path_form, 'query' => $sahaj_land_query_form ) as $sahaj_land_shape => $sahaj_land_spelled ) {
	sahaj_home_reset();
	sahaj_home_start( '/nl' );
	sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_spelled ) );
	sahaj_home_seed( '/', $sahaj_land_root );
	sahaj_atlas_seo_boot();

	$sahaj_land_seo = $GLOBALS['sahaj_atlas_seo'];

	sahaj_is( "owned, $sahaj_land_shape: the page takes the start route's document", 'Free meditation classes in Netherlands', isset( $sahaj_land_seo['title'] ) ? $sahaj_land_seo['title'] : null );
	sahaj_is( 'and its canonical is the mount page', $sahaj_land_mount, isset( $sahaj_land_seo['canonical'] ) ? $sahaj_land_seo['canonical'] : null );

	$sahaj_land_head = sahaj_seo_head();

	sahaj_ok( 'which is the one canonical printed', 1 === substr_count( $sahaj_land_head, 'rel="canonical"' ) && false !== strpos( $sahaj_land_head, 'rel="canonical" href="' . esc_url( $sahaj_land_mount ) . '"' ) );
	sahaj_ok( 'og:url follows', false !== strpos( $sahaj_land_head, 'content="' . esc_attr( $sahaj_land_mount ) . '"' ) && false === strpos( $sahaj_land_head, $sahaj_land_spelled . '"' ) );
	sahaj_ok( 'this language\'s hreflang row is the mount', false !== strpos( $sahaj_land_head, 'hreflang="en" href="' . esc_url( $sahaj_land_mount ) . '"' ) );
	sahaj_ok( 'and another language\'s page is left as SahajCloud named it', false !== strpos( $sahaj_land_head, 'hreflang="nl" href="' . esc_url( 'https://wemeditate.com/nl/map/nl' ) . '"' ) );
	sahaj_ok( 'and x-default is the mount', false !== strpos( $sahaj_land_head, 'hreflang="x-default" href="' . esc_url( $sahaj_land_mount ) . '"' ) );

	$sahaj_land_ld = $sahaj_land_seo['jsonLd'];

	sahaj_ok(
		'the structured data names the mount, and leaves a deeper route alone',
		false !== strpos( $sahaj_land_ld, '"url":"' . sahaj_home_ld_url( $sahaj_land_mount ) . '"' )
			&& false === strpos( $sahaj_land_ld, '"url":"' . sahaj_home_ld_url( $sahaj_land_spelled ) . '"' )
			&& false !== strpos( $sahaj_land_ld, '"sub":"' . sahaj_home_ld_url( $sahaj_land_spelled . '/amsterdam' ) . '"' )
	);
	sahaj_is( 'and is still the document it was', $sahaj_land_mount, (string) json_decode( $sahaj_land_ld, true )['url'] );
	sahaj_ok( 'and the body is the start route\'s', false !== strpos( sahaj_atlas_seo_children( '' ), '<h1>Netherlands</h1>' ) );
}

// Not owned: another site's route, so the page keeps the root view's metadata.
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/nl', sahaj_home_region( '/nl', 'https://sahajayoga.example/locatelessons' ) );
sahaj_home_seed( '/', $sahaj_land_root );
sahaj_atlas_seo_boot();

sahaj_is( 'not owned: the page keeps the root document', $sahaj_land_root['title'], $GLOBALS['sahaj_atlas_seo']['title'] );
sahaj_is( 'and its canonical', $sahaj_land_root['canonical'], $GLOBALS['sahaj_atlas_seo']['canonical'] );

sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/nl', null );
sahaj_home_seed( '/', $sahaj_land_root );
sahaj_atlas_seo_boot();

sahaj_is( 'no answer for the start route: the root document, as before', $sahaj_land_root['title'], $GLOBALS['sahaj_atlas_seo']['title'] );

// A home region that is the start route already canonicalises to the mount.
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_mount ) );
sahaj_atlas_seo_boot();

sahaj_is( 'a start route that is the home region needs no rewrite', $sahaj_land_mount, $GLOBALS['sahaj_atlas_seo']['canonical'] );

// The opt-out hands the page back, start route or not.
sahaj_home_reset();
sahaj_home_start( '/nl' );
update_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '1' );
sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_path_form ) );
sahaj_atlas_seo_boot();

sahaj_seo_untouched( 'the page-description opt-out still hands the mount page back' );

// A mount that carries a query (plain permalinks) spells the route after an `&`, which the producer
// writes into `jsonLd` as an escape.
sahaj_set_permalink_structure( '' );
sahaj_home_reset();
sahaj_home_start( '/nl' );

$sahaj_land_plain = sahaj_atlas_mount_url();

sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_plain . '&atlas=/nl' ) );
sahaj_atlas_seo_boot();

$sahaj_land_ld = $GLOBALS['sahaj_atlas_seo']['jsonLd'];

sahaj_is( 'plain permalinks: the canonical is the mount page', $sahaj_land_plain, $GLOBALS['sahaj_atlas_seo']['canonical'] );
sahaj_ok(
	'and the structured data follows, though its ampersand is an escape there',
	false !== strpos( $sahaj_land_ld, '"url":"' . $sahaj_land_plain . '"' )
		&& false === strpos( $sahaj_land_ld, '"url":"' . sahaj_home_ld_url( $sahaj_land_plain . '&atlas=/nl' ) . '"' )
		&& false !== strpos( $sahaj_land_ld, '"sub":"' . sahaj_home_ld_url( $sahaj_land_plain . '&atlas=/nl/amsterdam' ) . '"' )
);

sahaj_set_permalink_structure( '/%postname%/' );

sahaj_group( 'An address inside `jsonLd` is written as the producer writes it' );

$sahaj_land_hostile = 'https://h.example/</script><!--"x\\';

sahaj_is( 'slashes stay bare and an ampersand is an escape', '"https://h.example/a/b?x=1\u0026y=2"', sahaj_atlas_seo_json_string( 'https://h.example/a/b?x=1&y=2' ) );
sahaj_is( 'nothing in it can end the script element', '"https://h.example/\u003c/script\u003e\u003c!--\"x\\\\"', sahaj_atlas_seo_json_string( $sahaj_land_hostile ) );
sahaj_is( 'and it still reads back as what it was', $sahaj_land_hostile, json_decode( sahaj_atlas_seo_json_string( $sahaj_land_hostile ) ) );
sahaj_is( 'letters are left as they are', '"https://h.example/bg/софия"', sahaj_atlas_seo_json_string( 'https://h.example/bg/софия' ) );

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

sahaj_home_reset();
sahaj_home_seed( '/world', $sahaj_land_root );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();
sahaj_is( 'the world list is described by the root document', $sahaj_land_root['title'], $GLOBALS['sahaj_atlas_seo']['title'] );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The world list keeps an address of its own beside a start route' );

// SahajCloud answers `/world` as today's root for a client with no home region, whose canonical is
// the mount page. With a start route the mount page shows another view, so the world list moves.
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/world', $sahaj_land_root );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

$sahaj_land_world = untrailingslashit( $sahaj_land_mount ) . '/world';
$sahaj_land_head  = sahaj_seo_head();

sahaj_is( 'its canonical is {mount}/world', $sahaj_land_world, $GLOBALS['sahaj_atlas_seo']['canonical'] );
sahaj_ok( 'which is the one printed', false !== strpos( $sahaj_land_head, 'rel="canonical" href="' . esc_url( $sahaj_land_world ) . '"' ) );
sahaj_ok( 'and every hreflang row follows', false !== strpos( $sahaj_land_head, 'hreflang="x-default" href="' . esc_url( $sahaj_land_world ) . '"' ) && false === strpos( $sahaj_land_head, 'href="' . esc_url( $sahaj_land_root['canonical'] ) . '"' ) );

// A host with plain permalinks has no path to put it at.
sahaj_set_permalink_structure( '' );
sahaj_home_reset();
sahaj_home_start( '/nl' );

$sahaj_land_plain = sahaj_atlas_mount_url();

sahaj_home_seed( '/world', array_replace( $sahaj_land_root, array( 'canonical' => $sahaj_land_plain ) ) );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

sahaj_is( 'with plain permalinks it is the query-routed address, spelled as SahajCloud spells it', $sahaj_land_plain . '&atlas=/world', $GLOBALS['sahaj_atlas_seo']['canonical'] );

sahaj_set_permalink_structure( '/%postname%/' );

// With no start route the mount page IS the world list, so the canonical stays the mount page's.
sahaj_home_reset();
sahaj_home_seed( '/world', $sahaj_land_root );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

sahaj_is( 'with no start route it is left as SahajCloud answered', $sahaj_land_root['canonical'], $GLOBALS['sahaj_atlas_seo']['canonical'] );

// A client owning a home region is already answered `{mount}/world`, and that is its own call.
sahaj_home_reset();
sahaj_home_start( '/nl' );
sahaj_home_seed( '/world', array_replace( $sahaj_land_root, array( 'canonical' => $sahaj_land_world ) ) );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

sahaj_is( 'an answer that already has an address of its own is left alone', $sahaj_land_world, $GLOBALS['sahaj_atlas_seo']['canonical'] );

// SahajCloud's answer for a client owning a home region: the world root, at `/world`, whatever the
// plugin's start route is.
sahaj_home_reset();
sahaj_home_seed( '/world', array_replace( $sahaj_land_root, array( 'route' => '/world', 'canonical' => $sahaj_land_world ) ) );
sahaj_set_query_route( '/world' );
sahaj_atlas_seo_boot();

sahaj_ok( 'an owner\'s world list prints its own address', false !== strpos( sahaj_seo_head(), 'rel="canonical" href="' . esc_url( $sahaj_land_world ) . '"' ) );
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
sahaj_home_seed( '/nl', sahaj_home_region( '/nl', $sahaj_land_path_form ) );
sahaj_home_seed( '/', $sahaj_land_root );
$sahaj_land_check = sahaj_atlas_check_page_description( $sahaj_land_client );

sahaj_ok(
	'with a start route, the title of the start route, not the root',
	false !== strpos( $sahaj_land_check['detail'], 'Free meditation classes in Netherlands' ) && false === strpos( $sahaj_land_check['detail'], $sahaj_land_root['title'] )
);

// ---------------------------------------------------------------------------------------------

sahaj_group( 'An address is the mount page by its key, not its spelling' );

sahaj_ok( 'a missing trailing slash is the same page', sahaj_atlas_is_mount_url( untrailingslashit( $sahaj_land_mount ) ) );
sahaj_ok( 'and so is the other scheme', sahaj_atlas_is_mount_url( set_url_scheme( $sahaj_land_mount, 'https' ) ) );
sahaj_ok( 'a query makes it another address', ! sahaj_atlas_is_mount_url( $sahaj_land_mount . '?atlas=/nl' ) );
sahaj_ok( 'a deeper path is another page', ! sahaj_atlas_is_mount_url( untrailingslashit( $sahaj_land_mount ) . '/nl' ) );
sahaj_ok( 'the www twin is another host, as it is to the trap 15 guard', ! sahaj_atlas_is_mount_url( preg_replace( '#^(https?://)#', '$1www.', $sahaj_land_mount ) ) );
sahaj_ok( 'a value that is no URL is no page', ! sahaj_atlas_is_mount_url( '' ) && ! sahaj_atlas_is_mount_url( '/find-a-class/' ) );
sahaj_is( 'raw and encoded letters are one key', sahaj_atlas_url_key( 'https://h.example/bg/%D1%81' ), sahaj_atlas_url_key( 'https://h.example/bg/с' ) );
sahaj_is( 'an encoded slash is no path separator, so it names no page', '', sahaj_atlas_url_key( 'https://h.example/a%2Fb' ) );
sahaj_is( 'the order of the query is not part of the key', sahaj_atlas_url_key( 'https://h.example/p?a=1&b=2' ), sahaj_atlas_url_key( 'https://h.example/p?b=2&a=1' ) );

// ⚠ The path spelling of a route carrying `%2F` keys to '', and so does a canonical this plugin
// cannot read. Left in the list, that empty key would match, and the page would claim an address it
// cannot resolve. The query spelling keeps the mount's own path, so it still keys.
sahaj_ok( 'an unparseable spelling leaves no empty key behind', ! in_array( '', sahaj_atlas_spelled_out_keys( '/a%2Fb' ), true ) );
sahaj_ok( 'and the spelling that does key is still listed', array() !== sahaj_atlas_spelled_out_keys( '/a%2Fb' ) );

// ⚠ `sahaj_atlas_seo_json_string( '' )` is `""`, so an empty needle rewrites every empty value in
// the answer rather than the one address it names.
$sahaj_land_nameless = sahaj_atlas_seo_retarget(
	array( 'canonical' => '', 'openGraph' => array( 'og:url' => '' ), 'jsonLd' => '{"url":"","name":""}' ),
	'https://h.example/find-a-class/'
);

sahaj_is( 'an answer naming no address of its own is left alone', '{"url":"","name":""}', $sahaj_land_nameless['jsonLd'] );
sahaj_is( 'including its og:url', '', $sahaj_land_nameless['openGraph']['og:url'] );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The sitemap lists the home view once, as the mount page' );

$sahaj_land_base = 'https://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/find-a-class';

/**
 * Cache these rows as SahajCloud listed them, then read what the sitemap would publish.
 *
 * @param array $pairs Rows as `array( loc, lastmod )`.
 * @return array<int, array{loc:string, lastmod:string}>
 */
function sahaj_home_sitemap( $pairs ) {
	$rows = array_map(
		function ( $pair ) {
			return array( 'loc' => $pair[0], 'lastmod' => $pair[1] );
		},
		$pairs
	);

	set_transient( SAHAJ_ATLAS_SITEMAP_TRANSIENT, $rows, HOUR_IN_SECONDS );

	return sahaj_atlas_sitemap_urls();
}

sahaj_home_reset();
sahaj_is(
	'with no start route nothing is folded',
	array( "$sahaj_land_base/nl", "$sahaj_land_base/nl/amsterdam" ),
	array_column( sahaj_home_sitemap( array( array( "$sahaj_land_base/nl", '' ), array( "$sahaj_land_base/nl/amsterdam", '' ) ) ), 'loc' )
);

sahaj_home_start( '/nl' );

sahaj_is(
	'path form: the start route becomes the mount page, in place, and its descendants stay',
	array( $sahaj_land_mount, "$sahaj_land_base/nl/amsterdam", "$sahaj_land_base/de" ),
	array_column( sahaj_home_sitemap( array( array( "$sahaj_land_base/nl", '2026-01-01' ), array( "$sahaj_land_base/nl/amsterdam", '' ), array( "$sahaj_land_base/de", '' ) ) ), 'loc' )
);

sahaj_is(
	'query form too',
	array( $sahaj_land_mount ),
	array_column( sahaj_home_sitemap( array( array( "$sahaj_land_base/?atlas=/nl", '' ) ) ), 'loc' )
);

$sahaj_land_both = sahaj_home_sitemap( array( array( "$sahaj_land_base/nl", '2026-02-01' ), array( $sahaj_land_base, '2026-01-01' ), array( "$sahaj_land_base/?atlas=/nl", '2026-03-01' ) ) );

sahaj_is( 'a mount row SahajCloud already lists absorbs the spelled-out ones', array( $sahaj_land_mount ), array_column( $sahaj_land_both, 'loc' ) );
sahaj_is( 'and keeps the newest lastmod', '2026-03-01', $sahaj_land_both[0]['lastmod'] );

sahaj_is(
	'a home region that is the start route is listed once',
	array( $sahaj_land_mount, "$sahaj_land_base/nl/amsterdam" ),
	array_column( sahaj_home_sitemap( array( array( $sahaj_land_base, '' ), array( "$sahaj_land_base/nl/amsterdam", '' ), array( $sahaj_land_base, '' ) ) ), 'loc' )
);

// ⚠ `$sahaj_land_base` is SahajCloud's spelling and `$sahaj_land_mount` the permalink's, the same
// page with and without its trailing slash. The row carries the permalink's, because that is the
// spelling this page's `rel=canonical` carries, and a crawler folds neither for us.
sahaj_is(
	'the row is spelled as the page canonicalises itself, not as SahajCloud listed it',
	array( $sahaj_land_mount ),
	array_column( sahaj_home_sitemap( array( array( $sahaj_land_base, '2026-01-01' ) ) ), 'loc' )
);

// ⚠ The fold is read-time, so a start route saved after the rows were cached shows at once: nothing
// flushes the cache when a volunteer saves the setting.
sahaj_home_sitemap( array( array( "$sahaj_land_base/nl", '' ) ) );
update_option( SAHAJ_ATLAS_OPTION_START_ROUTE, '' );
sahaj_is( 'changing the start route re-folds the cached rows: cleared', array( "$sahaj_land_base/nl" ), array_column( sahaj_atlas_sitemap_urls(), 'loc' ) );

sahaj_home_start( '/nl' );
sahaj_is( 'and set again', array( $sahaj_land_mount ), array_column( sahaj_atlas_sitemap_urls(), 'loc' ) );

sahaj_atlas_flush_sitemap_cache();
sahaj_home_reset();
