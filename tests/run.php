<?php
/**
 * Integration tests: a real WordPress, booted by `@wp-playground/cli`, with the plugin active.
 *
 * ⚠ These are not unit tests, on purpose. Everything worth testing here is an agreement with
 * WordPress itself:
 *
 * - Does `parse_request` fire for a deep URL.
 * - Does a page template survive `template_include`.
 * - Does `add_query_arg` escape what this plugin hands it.
 *
 * A mock of WordPress would only assert the mock. This suite covers three things: route matching
 * (the one piece of real logic here, and it fails silently in production), attribute escaping
 * (cheap, and security-relevant), and whether the plugin loads at all.
 *
 *   pnpm test
 */

/** @var int */
$sahaj_failures = 0;
/** @var int */
$sahaj_assertions = 0;

/**
 * @param string $label What is being asserted.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 */
function sahaj_is( $label, $expected, $actual ) {
	global $sahaj_failures, $sahaj_assertions;

	++$sahaj_assertions;

	if ( $expected === $actual ) {
		echo "  ok    $label\n";

		return;
	}

	++$sahaj_failures;

	echo "  FAIL  $label\n";
	echo '        expected: ' . var_export( $expected, true ) . "\n";
	echo '        actual:   ' . var_export( $actual, true ) . "\n";
}

/**
 * @param string $label What is being asserted.
 * @param bool   $condition The condition.
 */
function sahaj_ok( $label, $condition ) {
	sahaj_is( $label, true, (bool) $condition );
}

/**
 * @param string $group Heading.
 */
function sahaj_group( $group ) {
	echo "\n$group\n";
}

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The plugin loaded' );

echo '  runtime PHP ' . PHP_VERSION . ', WordPress ' . get_bloginfo( 'version' ) . "\n";

sahaj_ok( 'is active', is_plugin_active( 'sahaj-atlas/sahaj-atlas.php' ) );
sahaj_is( 'registered the shortcode', true, shortcode_exists( 'sahaj_atlas' ) );
sahaj_ok( 'registered the block', WP_Block_Type_Registry::get_instance()->is_registered( 'sahaj-atlas/embed' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A route the widget would refuse never reaches an attribute' );

// Each of these is a shape the widget's own `safePath` rejects. `/\evil.com` matters because a
// browser normalizes the backslash to a slash. The tab, LF, and CR forms matter because the
// WHATWG URL parser strips those characters before parsing. So `/<TAB>/evil.com` parses as
// `//evil.com`.
foreach ( array(
	'//evil.com',
	'/\\evil.com',
	"/\t/evil.com",
	"/\n/evil.com",
	"/\r/evil.com",
	'https://evil.com',
	'javascript:alert(1)',
	'gb/london',
) as $hostile ) {
	sahaj_is(
		'refuses ' . str_replace( array( "\t", "\n", "\r" ), array( '\t', '\n', '\r' ), $hostile ),
		'',
		sahaj_atlas_clean_route( $hostile )
	);
}

foreach ( array( '/gb/london', '/in/pune/507', '/in/pune/507/register', '/' ) as $good ) {
	sahaj_is( "accepts $good", $good, sahaj_atlas_clean_route( $good ) );
}

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The script URL is the whole configuration surface' );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

$url = sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'page' ) );

sahaj_ok( 'points at auto.js on the widget origin', 0 === strpos( $url, SAHAJ_ATLAS_WIDGET_ORIGIN . '/auto.js?' ) );
sahaj_ok( 'carries the key', false !== strpos( $url, 'key=test-key-123' ) );
sahaj_ok( 'never sends map=true — absent means on', false === strpos( $url, 'map=true' ) );
sahaj_ok( 'sends the site language', false !== strpos( $url, 'locale=en-US' ) );

$sahaj_page = array( 'map' => true, 'home' => '', 'source' => 'page' );

// What a multilingual plugin does per request: the URL follows the locale it switched to.
sahaj_ok(
	'follows the locale WordPress renders in',
	false !== strpos( sahaj_with_filter( 'determine_locale', 'pt_BR', 'sahaj_atlas_script_url', $sahaj_page ), 'locale=pt-BR' )
);
sahaj_ok(
	'sends no locale when none can be read',
	false === strpos( sahaj_with_filter( 'determine_locale', 'default', 'sahaj_atlas_script_url', $sahaj_page ), 'locale=' )
);

$off = sahaj_atlas_script_url( array( 'map' => false, 'home' => '/gb/london', 'source' => 'shortcode' ) );

sahaj_ok( 'sends map=false when the map is off', false !== strpos( $off, 'map=false' ) );
sahaj_ok( 'sends the route as home', false !== strpos( $off, 'home=' ) );
sahaj_ok( 'never claims path routing for an in-content embed', false === strpos( $off, 'routing=path' ) );

sahaj_ok( 'sends no intro while the setting is off', false === strpos( $off, 'intro=' ) );
update_option( SAHAJ_ATLAS_OPTION_INTRO, '1' );
sahaj_ok(
	'sends intro=true once the setting is on, on every embed',
	false !== strpos( sahaj_atlas_script_url( $sahaj_page ), 'intro=true' )
		&& false !== strpos( sahaj_atlas_script_url( array( 'map' => false, 'home' => '', 'source' => 'shortcode' ) ), 'intro=true' )
);
update_option( SAHAJ_ATLAS_OPTION_INTRO, '0' );
sahaj_ok( 'and none once it is off again, the hidden field\'s 0 included', false === strpos( sahaj_atlas_script_url( $sahaj_page ), 'intro=' ) );

sahaj_ok( 'sends no collapse while the setting is off', false === strpos( $off, 'collapse=' ) );
update_option( SAHAJ_ATLAS_OPTION_COLLAPSE, '1' );
sahaj_ok(
	'sends collapse=true once the setting is on, on every embed',
	false !== strpos( sahaj_atlas_script_url( $sahaj_page ), 'collapse=true' )
		&& false !== strpos( sahaj_atlas_script_url( array( 'map' => false, 'home' => '', 'source' => 'shortcode' ) ), 'collapse=true' )
);
update_option( SAHAJ_ATLAS_OPTION_COLLAPSE, '0' );
sahaj_ok( 'and no collapse once it is off again', false === strpos( sahaj_atlas_script_url( $sahaj_page ), 'collapse=' ) );

// A key is sanitized on save, but the URL builder is its own sink too. This test checks the
// escaping, not the sanitizer. Removing either one makes this test fail.
update_option( SAHAJ_ATLAS_OPTION_KEY, 'a"b<c>&d' );

$nasty = sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'page' ) );

sahaj_ok(
	'a key with markup characters cannot break out of the URL: ' . $nasty,
	! preg_match( '/[<>"\']/', $nasty )
);

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'WordPress\'s locale, as the tag the widget and SahajCloud read' );

$sahaj_tags = array(
	'en_US'        => 'en-US',
	'pt_BR'        => 'pt-BR',
	'de_DE_formal' => 'de-DE',
	'ckb'          => 'ckb',
	'be_tarask'    => 'be',
	'default'      => '',
	'x'            => '',
);

foreach ( $sahaj_tags as $sahaj_wp => $sahaj_tag ) {
	sahaj_is( "$sahaj_wp reads as '$sahaj_tag'", $sahaj_tag, sahaj_with_filter( 'determine_locale', $sahaj_wp, 'sahaj_atlas_locale' ) );
}

// `alternates` spells a translation plugin's language by the same rule, and it arrives as a code.
sahaj_is( 'a language code is a tag already', 'fr', sahaj_atlas_locale_tag( 'fr' ) );
sahaj_is( 'a regional code keeps its region, in the widget\'s case', 'pt-BR', sahaj_atlas_locale_tag( 'pt-br' ) );
sahaj_is( 'and a code with no language spells nothing', '', sahaj_atlas_locale_tag( '' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A site that ticked languages sends them, its own first' );

/**
 * A script URL's parameters, decoded as the widget's own `URLSearchParams` read decodes them.
 *
 * @param string $url A script URL.
 * @return array<string, string>
 */
function sahaj_script_args( $url ) {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

	return $args;
}

/**
 * One parameter of a script URL, or an empty string when it names none.
 *
 * @param string $url A script URL.
 * @param string $name The parameter.
 * @return string
 */
function sahaj_script_arg( $url, $name ) {
	$args = sahaj_script_args( $url );

	return isset( $args[ $name ] ) ? (string) $args[ $name ] : '';
}

/**
 * The `locale` a script URL carries, decoded, or an empty string when it names none.
 *
 * @param string $url A script URL.
 * @return string
 */
function sahaj_script_locale( $url ) {
	return sahaj_script_arg( $url, 'locale' );
}

/**
 * The `locale` the Atlas page's script carries on a site WordPress renders in `$wp`.
 *
 * @param string $wp A WordPress locale, such as `nl_NL`.
 * @return string
 */
function sahaj_script_locale_in( $wp ) {
	return sahaj_script_locale( sahaj_with_filter( 'determine_locale', $wp, 'sahaj_atlas_script_url', array( 'map' => true, 'home' => '', 'source' => 'page' ) ) );
}

// Each row: the boxes ticked in SahajCloud's order (null: none), what WordPress renders in, and the
// script's `locale`. The language WordPress means is found as the widget finds it: the exact tag,
// then its bare language, then another region of it.
foreach (
	array(
		array( 'with nothing ticked, the script carries the site language alone', null, 'nl_NL', 'nl-NL' ),
		array( 'a ticked WordPress language comes first, the rest keeping their order', array( 'en', 'de', 'nl', 'fr' ), 'nl_NL', 'nl,en,de,fr' ),
		array( 'whatever the region WordPress spells it with', array( 'en', 'de', 'nl', 'fr' ), 'de_DE_formal', 'de,en,nl,fr' ),
		array( 'and when it already leads, nothing moves', array( 'en', 'de', 'nl', 'fr' ), 'en_US', 'en,de,nl,fr' ),
		array( 'a WordPress language that is not ticked leaves SahajCloud\'s order alone', array( 'en', 'de', 'nl', 'fr' ), 'pt_BR', 'en,de,nl,fr' ),
		array( 'and so does one with no language to read', array( 'en', 'de', 'nl', 'fr' ), 'default', 'en,de,nl,fr' ),
		array( 'a regional tag WordPress spells exactly comes first', array( 'en', 'pt-BR' ), 'pt_BR', 'pt-BR,en' ),
		array( 'and so does another region of that language', array( 'en', 'pt-BR' ), 'pt_PT', 'pt-BR,en' ),
		array( 'an exact tag outranks its bare language', array( 'fr', 'en-AU', 'en' ), 'en_AU', 'en-AU,fr,en' ),
		array( 'which outranks another region of it', array( 'fr', 'en-AU', 'en' ), 'en_US', 'en,fr,en-AU' ),
	) as list( $sahaj_label, $sahaj_ticked, $sahaj_wp, $sahaj_expected )
) {
	update_option( SAHAJ_ATLAS_OPTION_LOCALES, null === $sahaj_ticked ? array() : $sahaj_ticked );
	sahaj_is( $sahaj_label, $sahaj_expected, sahaj_script_locale_in( $sahaj_wp ) );
}

// One ticked language is a list of one: it pins the atlas to it, whatever WordPress renders in.
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'fr' ) );

sahaj_is( 'one ticked language is the whole of what the script says', 'fr', sahaj_script_locale_in( 'en_US' ) );
sahaj_ok(
	'on an in-content embed too',
	'fr' === sahaj_script_locale( sahaj_atlas_script_url( array( 'map' => false, 'home' => '', 'source' => 'shortcode' ) ) )
);
sahaj_is( 'in one parameter, not repeated', 1, substr_count( sahaj_atlas_script_url( $sahaj_page ), 'locale=' ) );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );

sahaj_is( 'and unticked again, the site language is all it sends', 'nl-NL', sahaj_script_locale_in( 'nl_NL' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The element markup escapes everything that reaches it' );

$GLOBALS['sahaj_atlas_active']  = array( 'map' => false, 'home' => '/gb/london', 'source' => 'shortcode' );
$GLOBALS['sahaj_atlas_printed'] = false;

$markup = sahaj_atlas_element_markup( $GLOBALS['sahaj_atlas_active'] );

sahaj_ok( 'renders one element', 1 === substr_count( $markup, '<sahaj-atlas' ) );

// ⚠ No size of ours. The widget grows the element to what it shows and overrides a page's height
// (SahajAtlasWeb#466), and a `min-height` it leaves alone would only add blank space.
sahaj_ok( 'an in-content embed carries no inline style', false === strpos( $markup, 'style=' ) );

sahaj_is( 'and never a second one for the same request', '', sahaj_atlas_element_markup( $GLOBALS['sahaj_atlas_active'] ) );

$GLOBALS['sahaj_atlas_printed'] = false;
$GLOBALS['sahaj_atlas_active']  = array( 'map' => true, 'home' => '', 'source' => 'shortcode' );

// A page still carrying `ratio="16:9"` from before its removal (owner, 2026-12-02) renders the same
// element as one without it.
sahaj_is(
	'a leftover ratio changes nothing on the element',
	'<sahaj-atlas></sahaj-atlas>',
	sahaj_atlas_element_markup( sahaj_atlas_normalize_attrs( array( 'map' => 'true', 'ratio' => '16:9' ), 'shortcode' ) )
);

sahaj_ok( 'a shortcode with no map attribute shows the map', true === sahaj_atlas_normalize_attrs( array(), 'shortcode' )['map'] );
sahaj_ok( 'and map="false" still asks for the list alone', false === sahaj_atlas_normalize_attrs( array( 'map' => 'false' ), 'shortcode' )['map'] );
// One assertion covers every embed: `sahaj_atlas_script_url()` reads neither `source` nor `map`
// for gestures, and an in-content map is the one case that ever sent the parameter.
sahaj_ok(
	'an in-content map sends no gestures parameter',
	false === strpos( sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'shortcode' ) ), 'gestures=' )
);

$GLOBALS['sahaj_atlas_printed'] = false;
$GLOBALS['sahaj_atlas_active']  = array( 'map' => true, 'home' => '', 'source' => 'page' );

sahaj_is( 'the Atlas page element carries no inline style either', '<sahaj-atlas data-sahaj-atlas-render="template"></sahaj-atlas>', sahaj_atlas_page_element_markup( 'template' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The Atlas page' );

$page_id = sahaj_atlas_create_page();

sahaj_ok( 'is created', is_int( $page_id ) && $page_id > 0 );
sahaj_is( 'is remembered', $page_id, sahaj_atlas_page_id() );
sahaj_ok( 'is healthy', sahaj_atlas_page_is_healthy() );
sahaj_ok( 'is recognised as ours', sahaj_atlas_is_atlas_page( $page_id ) );
sahaj_is( 'carries our template', SAHAJ_ATLAS_TEMPLATE . '.php', get_post_meta( $page_id, '_wp_page_template', true ) );
sahaj_is( 'is the only one', array(), sahaj_atlas_stray_pages() );

/*
 * ⚠ The page this is compared against is a page, never a page archive.
 * `sahaj_atlas_is_atlas_page()` returns false before it compares ids when `is_page()` is false, so
 * an archive query passes however broken the comparison is — and passed while the guard read only
 * `is_page()`.
 */
$sahaj_plain_page = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Not the atlas',
	)
);

// `body_class` is filtered globally. It must add the class on our page, and on no other.
$GLOBALS['wp_query'] = sahaj_query_page();
$GLOBALS['wp_query']->the_post();

sahaj_ok( 'adds a body class on the Atlas page', in_array( 'sahaj-atlas-page', sahaj_atlas_body_class( array( 'page' ) ), true ) );

wp_reset_postdata();
$GLOBALS['wp_query'] = sahaj_query_page( $sahaj_plain_page );

sahaj_ok( 'and not on any other page', ! in_array( 'sahaj-atlas-page', sahaj_atlas_body_class( array( 'page' ) ), true ) );

// Creating the page twice must not make a second page. A volunteer will press the button again.
$again = sahaj_atlas_create_page();

sahaj_is( 'pressing create twice reuses the page', $page_id, is_wp_error( $again ) ? $page_id : $again );
sahaj_is( 'so there is still only one', array(), sahaj_atlas_stray_pages() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The Atlas page switches a theme band off, through the theme itself' );

/**
 * The band switches, as one list: the theme's own hook, the callback, and what each assertion calls
 * it. Adding a theme to `sahaj_atlas_quiet_theme_bands()` is then one row here, not an edit per
 * assertion.
 *
 * @return array[] Hook name, callback, and the words each assertion uses for it.
 */
function sahaj_band_switches() {
	return array(
		array( 'ocean_display_page_header', '__return_false', "OceanWP's page-title bar" ),
		array( 'seva_lite_page_title', '__return_false', "Seva Lite's" ),
	);
}

// Every other page on the site keeps its band. The switches are registered per request, so a page
// that is not the Atlas page must come out of this call with none of them.
wp_reset_postdata();
$GLOBALS['wp_query'] = sahaj_query_page( $sahaj_plain_page );

sahaj_atlas_quiet_theme_bands();

foreach ( sahaj_band_switches() as list( $sahaj_hook, $sahaj_callback, $sahaj_name ) ) {
	sahaj_ok( "another page keeps $sahaj_name", false === has_filter( $sahaj_hook, $sahaj_callback ) );
}

// ⚠ A constant, read by a Cryout theme's own code. Without it, the banner assertions below pass on a
// site that runs no Cryout theme.
define( '_CRYOUT_THEME_NAME', 'esotera' );

wp_reset_postdata();
$GLOBALS['wp_query'] = sahaj_query_page();

sahaj_atlas_quiet_theme_bands();

foreach ( sahaj_band_switches() as list( $sahaj_hook, $sahaj_callback, $sahaj_name ) ) {
	sahaj_ok( "the Atlas page drops $sahaj_name", false !== has_filter( $sahaj_hook, $sahaj_callback ) );

	remove_filter( $sahaj_hook, $sahaj_callback );
}

// A banner stays: see the ⚠ on `sahaj_atlas_quiet_theme_bands()`.
sahaj_ok( "the Atlas page keeps a Cryout theme's banner image", false === has_filter( _CRYOUT_THEME_NAME . '_header_image_url' ) );
sahaj_ok( 'and the height that banner reserves', ! in_array( _CRYOUT_THEME_NAME . '-metahide-headerimg', sahaj_atlas_body_class( array() ), true ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Path routing matches the subtree and nothing else' );

sahaj_set_permalink_structure( '/%postname%/' );

$base = get_page_uri( sahaj_atlas_page_id() );

sahaj_ok( 'the page has a path to route under', is_string( $base ) && '' !== $base );

/**
 * Drive `sahaj_atlas_parse_request()` with a request path and report the route it claimed.
 *
 * @param string $path Request path, no leading slash.
 * @return string|null The claimed route, or null when the plugin did not claim the request.
 */
function sahaj_route_for( $path ) {
	$wp              = new WP();
	$wp->request     = $path;
	$wp->query_vars  = array();

	sahaj_atlas_parse_request( $wp );

	return isset( $wp->query_vars[ SAHAJ_ATLAS_ROUTE_VAR ] ) ? $wp->query_vars[ SAHAJ_ATLAS_ROUTE_VAR ] : null;
}

/**
 * Put a route in `?atlas=`, the way a browser would deliver it.
 *
 * ⚠ `$_GET` is already slashed by the time any plugin reads it. `wp_magic_quotes()` runs on every
 * request, before `init`, so the plugin unslashes — and a fixture that assigns a raw value tests a
 * request WordPress never delivers. `/\evil.com` is where this shows: unslashing a raw value eats
 * the backslash and the hostile shape sails through as `/evil.com`. Every query-routing case here
 * goes through this function for that reason.
 *
 * @param mixed $value The value as a browser would send it.
 */
function sahaj_set_query_route( $value ) {
	$_GET[ SAHAJ_ATLAS_ROUTE_PARAM ] = wp_slash( $value );
}

/**
 * Take the route back out again. The parameter is written and cleared in one place only.
 */
function sahaj_clear_query_route() {
	unset( $_GET[ SAHAJ_ATLAS_ROUTE_PARAM ] );
}

/**
 * Call `$fn` while `$hook` answers `$value`, whatever WordPress would have said.
 *
 * `determine_locale` forces the language the plugin renders in, `home_url` the address it
 * believes it is served at.
 *
 * @param string   $hook    A filter name.
 * @param mixed    $value   What it returns for the duration of the call.
 * @param callable $fn      What to call.
 * @param mixed    ...$args Its arguments.
 * @return mixed
 */
function sahaj_with_filter( $hook, $value, $fn, ...$args ) {
	$force = function () use ( $value ) {
		return $value;
	};

	add_filter( $hook, $force, 99 );
	$result = $fn( ...$args );
	remove_filter( $hook, $force, 99 );

	return $result;
}

/**
 * One `wp_remote_get()` answer, in the shape a `pre_http_request` stub has to return.
 *
 * ⚠ Every key is load-bearing. `wp_remote_retrieve_body()` and `wp_remote_retrieve_response_code()`
 * read `body` and `response.code`, and a stub that omits `headers`, `cookies` or `filename` raises a
 * notice the suite fails on.
 *
 * @param string $body   The body to answer with.
 * @param int    $status The HTTP status.
 * @return array
 */
function sahaj_http_answer( $body, $status = 200 ) {
	return array(
		'headers'  => array(),
		'body'     => $body,
		'response' => array( 'code' => $status, 'message' => '' ),
		'cookies'  => array(),
		'filename' => null,
	);
}

/**
 * Change the permalink structure the way the Permalinks screen does.
 *
 * ⚠ `update_option( 'permalink_structure', … )` alone is not enough. `WP_Rewrite` caches the
 * structure in `init()` and never re-reads the option, so `$wp_rewrite->root` — which
 * `sahaj_atlas_sitemap_url()` reads — keeps answering for the structure the instance booted with.
 * Core's own setter writes the option and re-initialises, which is what a real request has.
 *
 * @param string $structure A permalink structure, or '' for plain.
 */
function sahaj_set_permalink_structure( $structure ) {
	$GLOBALS['wp_rewrite']->set_permalink_structure( $structure );
}

/**
 * Make the Atlas page the request WordPress thinks it is serving.
 *
 * `sahaj_atlas_is_atlas_page()` reads `is_page()` and `get_queried_object_id()` off the main query,
 * so every query-routing assertion needs this first. One spelling, since a second one that forgets
 * part of the setup shows up as a takeover that silently does not run.
 *
 * @param int|null $page_id Page to query, or null for the Atlas page.
 * @return WP_Query
 */
function sahaj_query_page( $page_id = null ) {
	return new WP_Query( array( 'page_id' => null === $page_id ? sahaj_atlas_page_id() : $page_id ) );
}

sahaj_is( 'a deep link is claimed', '/gb/london', sahaj_route_for( "$base/gb/london" ) );
sahaj_is( 'a deeper one too', '/in/pune/507/register', sahaj_route_for( "$base/in/pune/507/register" ) );

// Slugs keep their native letters. WordPress hands the path over percent-encoded, and the route is
// held decoded — raw or encoded request, the same route, and never an encoded one back.
sahaj_is( 'a Cyrillic slug path is claimed from its encoded request', '/bg/софия', sahaj_route_for( "$base/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F" ) );
sahaj_is( 'and from a lower-case-hex one', '/bg/софия', sahaj_route_for( "$base/bg/%d1%81%d0%be%d1%84%d0%b8%d1%8f" ) );
sahaj_is( 'and from a raw one', '/bg/софия', sahaj_route_for( "$base/bg/софия" ) );
sahaj_is( 'a Latin diacritic slug path is claimed from its encoded request', '/de/trier/universität-trier/1998', sahaj_route_for( "$base/de/trier/universit%C3%A4t-trier/1998" ) );
sahaj_is( 'and from a raw one too', '/de/trier/universität-trier/1998', sahaj_route_for( "$base/de/trier/universität-trier/1998" ) );
sahaj_is( 'an encoded slash is no path separator', null, sahaj_route_for( "$base/bg/a%2Fb" ) );
sahaj_is( 'an encoded query delimiter is refused', null, sahaj_route_for( "$base/bg/a%3Fb" ) );
sahaj_is( 'an encoded control byte is refused', null, sahaj_route_for( "$base/bg/a%00b" ) );
sahaj_is( 'invalid UTF-8 is refused', null, sahaj_route_for( "$base/bg/%D1" ) );
sahaj_is( 'an empty segment is still refused', null, sahaj_route_for( "$base/bg//%D1%81" ) );
sahaj_is( 'a prefix match is on decoded segments, not bytes', null, sahaj_route_for( rawurlencode( $base ) . 'x/bg/%D1%81' ) );

// Nothing re-encodes a URL that already is encoded, and an answer that arrives raw is encoded once.
$sahaj_cyr_enc = 'https://example.com/map/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F';
sahaj_is( 'an encoded URL passes through untouched', $sahaj_cyr_enc, sahaj_atlas_encode_url( $sahaj_cyr_enc ) );
sahaj_is( 'a raw one is encoded', $sahaj_cyr_enc, sahaj_atlas_encode_url( 'https://example.com/map/bg/софия' ) );
sahaj_is( 'a Latin diacritic is encoded', 'https://example.com/de/universit%C3%A4t-trier?a=1&b=2', sahaj_atlas_encode_url( 'https://example.com/de/universität-trier?a=1&b=2' ) );
sahaj_is( 'twice is once', $sahaj_cyr_enc, sahaj_atlas_encode_url( sahaj_atlas_encode_url( 'https://example.com/map/bg/софия' ) ) );
sahaj_is( 'an IDN host is left alone, since punycode is its only valid form', 'https://медитация.рф/map/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F', sahaj_atlas_encode_url( 'https://медитация.рф/map/bg/софия' ) );
sahaj_is( 'and a bare path still encodes', '/map/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F', sahaj_atlas_encode_url( '/map/bg/софия' ) );
sahaj_is( 'a pasted encoded address is read as the decoded route', '/bg/софия', sahaj_atlas_route_from_input( 'https://sahajatlas.com/bg/%D1%81%D0%BE%D1%84%D0%B8%D1%8F' ) );
sahaj_is( 'the page itself is left to WordPress', null, sahaj_route_for( $base ) );
sahaj_is( 'an unrelated page is left alone', null, sahaj_route_for( 'about-us' ) );
sahaj_is( 'a page that merely starts with the same letters is left alone', null, sahaj_route_for( $base . '-archive/gb' ) );

// A real page below the Atlas page belongs to whoever made it.
$child = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Directions',
		'post_name'   => 'directions',
		'post_parent' => sahaj_atlas_page_id(),
	)
);

sahaj_is( 'a real child page wins over the route', null, sahaj_route_for( "$base/directions" ) );

wp_delete_post( $child, true );

sahaj_is( 'and once it is gone the route is claimed again', '/directions', sahaj_route_for( "$base/directions" ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Path routing needs pretty permalinks, and says so rather than half-working' );

sahaj_ok( 'viable with pretty permalinks', sahaj_atlas_path_routing_viable() );

sahaj_set_permalink_structure( '' );

sahaj_ok( 'not viable with plain permalinks', ! sahaj_atlas_path_routing_viable() );
sahaj_is( 'and no route is claimed', null, sahaj_route_for( "$base/gb/london" ) );

$plain = sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'page' ) );

sahaj_ok( 'so the widget is never told to use a mode this site cannot serve', false === strpos( $plain, 'routing=path' ) );

sahaj_set_permalink_structure( '/%postname%/' );

$pretty = sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'page' ) );

sahaj_ok( 'and is told once it can', false !== strpos( $pretty, 'routing=path' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The canonical redirect is suppressed only for our routes' );

sahaj_is( 'a normal request still redirects', 'https://example.com/x', sahaj_atlas_suppress_canonical_redirect( 'https://example.com/x' ) );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '/gb/london' );

sahaj_is( 'a deep atlas link does not', false, sahaj_atlas_suppress_canonical_redirect( 'https://example.com/x' ) );

set_query_var( SAHAJ_ATLAS_ROUTE_VAR, '' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The script says where its routes start' );

sahaj_ok( 'on a site path routing works on', sahaj_atlas_path_routing_viable() );

$sahaj_base = sahaj_atlas_page_base();

sahaj_is( 'base is the page path', '/' . get_page_uri( sahaj_atlas_page_id() ), $sahaj_base );

$sahaj_page_script = sahaj_atlas_script_url( array( 'source' => 'page', 'map' => true, 'home' => '' ) );
parse_str( (string) wp_parse_url( $sahaj_page_script, PHP_URL_QUERY ), $sahaj_page_args );

sahaj_is( 'the Atlas page asks for path routing', 'path', isset( $sahaj_page_args['routing'] ) ? $sahaj_page_args['routing'] : '' );
sahaj_is( 'with its own path as base', $sahaj_base, isset( $sahaj_page_args['base'] ) ? $sahaj_page_args['base'] : '' );

$sahaj_inline_script = sahaj_atlas_script_url( array( 'source' => 'shortcode', 'map' => true, 'home' => '' ) );
sahaj_ok( 'an in-content embed sends neither', false === strpos( $sahaj_inline_script, 'routing=' ) && false === strpos( $sahaj_inline_script, 'base=' ) );

sahaj_is( 'the SEO request names the bare page, base and all', untrailingslashit( (string) get_permalink( sahaj_atlas_page_id() ) ), sahaj_atlas_page_url() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A translation of the Atlas page is the atlas in its language' );

/*
 * ⚠ Through WPML's filters, not Polylang's function: a function defined here would outlive this
 * group, and every later group would see a translated site. The filters come off at the end.
 */
$sahaj_fr = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Trouver un cours',
		'post_name'   => 'trouver-un-cours',
	)
);

/*
 * ⚠ One pair of stubs for the group, reading a map each case reassigns. A second pair layered over
 * these, at a priority above them, would leave a reader working out which map is in force where.
 */
$sahaj_wpml_map  = array(
	'en' => sahaj_atlas_page_id(),
	'fr' => $sahaj_fr,
);
$sahaj_wpml_trid = function ( $trid, $id ) use ( &$sahaj_wpml_map ) {
	return in_array( (int) $id, array_map( 'intval', $sahaj_wpml_map ), true ) ? 77 : $trid;
};
$sahaj_wpml_set  = function ( $set, $trid ) use ( &$sahaj_wpml_map ) {
	if ( 77 !== $trid ) {
		return $set;
	}

	$out = array();

	foreach ( $sahaj_wpml_map as $language => $page_id ) {
		$out[ $language ] = (object) array( 'element_id' => (string) $page_id );
	}

	return $out;
};
add_filter( 'wpml_element_trid', $sahaj_wpml_trid, 10, 2 );
add_filter( 'wpml_get_element_translations', $sahaj_wpml_set, 10, 2 );

sahaj_is( 'both pages are atlas pages, the Atlas page first', array( sahaj_atlas_page_id(), (int) $sahaj_fr ), sahaj_atlas_page_ids() );
sahaj_ok( 'a translation is no stray copy', ! in_array( (int) $sahaj_fr, sahaj_atlas_stray_pages(), true ) );
sahaj_is( 'a deep link under the translation is claimed', '/gb/london', sahaj_route_for( 'trouver-un-cours/gb/london' ) );

$sahaj_fr_wp              = new WP();
$sahaj_fr_wp->request     = 'trouver-un-cours/gb/london';
$sahaj_fr_wp->query_vars  = array( 'lang' => 'fr' );
sahaj_atlas_parse_request( $sahaj_fr_wp );

sahaj_is( 'for the translation itself', (int) $sahaj_fr, (int) $sahaj_fr_wp->query_vars['page_id'] );
sahaj_is( 'keeping the translation plugin\'s language', 'fr', $sahaj_fr_wp->query_vars['lang'] );
sahaj_is( 'while the Atlas page keeps its own subtree', '/gb/london', sahaj_route_for( "$base/gb/london" ) );

/*
 * ⚠ A language folder in the translation's permalink, which its `get_page_uri()` does not carry.
 * The permalink's path is the only base, because it is also the `base` the page declares to the
 * widget: claiming the folderless address too would route it against a prefix it does not have.
 */
$sahaj_fr_folder = function ( $link, $post_id ) use ( $sahaj_fr ) {
	return (int) $post_id === (int) $sahaj_fr ? home_url( '/fr/trouver-un-cours/' ) : $link;
};
add_filter( 'page_link', $sahaj_fr_folder, 10, 2 );

sahaj_is( 'the folder the permalink carries is the subtree', '/gb/london', sahaj_route_for( 'fr/trouver-un-cours/gb/london' ) );
sahaj_is( 'and the page path without it claims nothing', null, sahaj_route_for( 'trouver-un-cours/gb/london' ) );

remove_filter( 'page_link', $sahaj_fr_folder, 10 );

/*
 * ⚠ `alternates` carries the site's other map pages, raw on the way in and percent-encoded exactly
 * once on the wire, so one `URLSearchParams` read in the widget returns the pair list. `parse_str()`
 * decodes it the same way, which is why the expected value here is written raw.
 */
$sahaj_alt_script = sahaj_atlas_script_url( $sahaj_page );

sahaj_is(
	'the Atlas page names its translation, and never itself',
	'fr|' . get_permalink( $sahaj_fr ),
	sahaj_script_arg( $sahaj_alt_script, 'alternates' )
);
sahaj_ok( 'encoded once, so the pipe reaches the widget as %7C: ' . $sahaj_alt_script, false !== strpos( $sahaj_alt_script, 'alternates=fr%7Chttp' ) );
sahaj_ok( 'and never twice', false === strpos( $sahaj_alt_script, '%257C' ) );

/*
 * ⚠ The report endpoint keys a trailing slash as another page, and the named page's own report
 * carries its `window.location.pathname`. So a pair keeps the slash the SEO request's `page` drops,
 * and the two spellings of one page differ on purpose.
 */
sahaj_ok(
	'a pair keeps the trailing slash the page itself will report',
	'/' === substr( sahaj_script_arg( $sahaj_alt_script, 'alternates' ), -1 )
);
sahaj_ok( 'which the SEO request drops', '/' !== substr( sahaj_atlas_page_url(), -1 ) );

/**
 * Whether a script URL carries `alternates` at all.
 *
 * ⚠ The key, never the string `alternates=`: `add_query_arg()` spells an empty value as a bare
 * `alternates`, which the widget reads as a list of none and this assertion would miss.
 *
 * @param string $source The embed kind.
 * @return bool
 */
$sahaj_alt_sent = function ( $source ) use ( $sahaj_page ) {
	return array_key_exists( 'alternates', sahaj_script_args( sahaj_atlas_script_url( array( 'source' => $source ) + $sahaj_page ) ) );
};

sahaj_ok( 'an in-content embed names none', ! $sahaj_alt_sent( 'shortcode' ) );

/**
 * Read `alternates` off the Atlas page's script while WPML reports exactly `$map`.
 *
 * @param array $map Language => page id, the Atlas page included.
 * @return string The raw pair list.
 */
$sahaj_alt_for = function ( array $map ) use ( &$sahaj_wpml_map ) {
	$kept           = $sahaj_wpml_map;
	$sahaj_wpml_map = $map;
	$pairs          = sahaj_script_arg( sahaj_atlas_script_url( array( 'map' => true, 'home' => '', 'source' => 'page' ) ), 'alternates' );
	$sahaj_wpml_map = $kept;

	return $pairs;
};

// A language that spells no tag drops its own pair, and no other.
$sahaj_alt_mute = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Nameless',
		'post_name'   => 'nameless',
	)
);

sahaj_is(
	'a language that spells no tag costs only its own pair',
	'fr|' . get_permalink( $sahaj_fr ),
	$sahaj_alt_for( array( 'en' => sahaj_atlas_page_id(), 'x' => $sahaj_alt_mute, 'fr' => $sahaj_fr ) )
);

wp_delete_post( $sahaj_alt_mute, true );

/*
 * More translations than the contract carries. The fixture's size comes from the constant, so
 * raising the cap cannot leave a fixture too small to reach it.
 */
$sahaj_alt_extra = array();

foreach ( range( 'a', 'z' ) as $sahaj_alt_letter ) {
	if ( count( $sahaj_alt_extra ) >= SAHAJ_ATLAS_MAX_ALTERNATES ) {
		break;
	}

	$sahaj_alt_extra[ 'q' . $sahaj_alt_letter ] = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Atlas q' . $sahaj_alt_letter,
			'post_name'   => 'atlas-q' . $sahaj_alt_letter,
		)
	);
}

sahaj_is(
	'at most ' . SAHAJ_ATLAS_MAX_ALTERNATES . ' pairs, however many translations exist',
	SAHAJ_ATLAS_MAX_ALTERNATES,
	count( explode( ' ', $sahaj_alt_for( array( 'en' => sahaj_atlas_page_id(), 'fr' => $sahaj_fr ) + $sahaj_alt_extra ) ) )
);

foreach ( $sahaj_alt_extra as $sahaj_alt_page ) {
	wp_delete_post( $sahaj_alt_page, true );
}

$sahaj_fr_query      = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
$GLOBALS['wp_query'] = sahaj_query_page( $sahaj_fr );

sahaj_is( 'on the translation, base is its own path', '/trouver-un-cours', sahaj_atlas_page_base() );

parse_str( (string) wp_parse_url( sahaj_atlas_script_url( array( 'source' => 'page', 'map' => true, 'home' => '' ) ), PHP_URL_QUERY ), $sahaj_fr_args );
sahaj_is( 'and the script sends it', '/trouver-un-cours', isset( $sahaj_fr_args['base'] ) ? $sahaj_fr_args['base'] : '' );
sahaj_is( 'the SEO request names the translation', untrailingslashit( (string) get_permalink( $sahaj_fr ) ), sahaj_atlas_page_url() );
sahaj_is(
	'and its alternate is the page it was translated from',
	'en|' . get_permalink( sahaj_atlas_page_id() ),
	isset( $sahaj_fr_args['alternates'] ) ? $sahaj_fr_args['alternates'] : ''
);

/*
 * ⚠ The Atlas page is in the list whatever its status, so `sahaj_atlas_is_atlas_page()` still
 * answers for it and diagnostics can report it. A translation must not name it while it is a draft.
 */
wp_update_post(
	array(
		'ID'          => sahaj_atlas_page_id(),
		'post_status' => 'draft',
	)
);

sahaj_ok(
	'and an unpublished one is named by nobody',
	'' === sahaj_script_arg( sahaj_atlas_script_url( $sahaj_page ), 'alternates' )
);
sahaj_ok( 'while it is still an atlas page', sahaj_atlas_is_atlas_page( sahaj_atlas_page_id() ) );

wp_update_post(
	array(
		'ID'          => sahaj_atlas_page_id(),
		'post_status' => 'publish',
	)
);

$GLOBALS['wp_query'] = $sahaj_fr_query;

/*
 * ⚠ Polylang filters `page_on_front` to the current language, so a French request reports the French
 * id. The refusal has to ask about every atlas page, or path routing stays on for a site whose atlas
 * is its front page and claims the whole language folder (trap 12).
 */
$sahaj_fr_show  = (string) get_option( 'show_on_front' );
$sahaj_fr_front = (int) get_option( 'page_on_front' );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $sahaj_fr );
clean_post_cache( $sahaj_fr );

sahaj_ok( 'a translation on the front page refuses path routing', ! sahaj_atlas_path_routing_viable() );
sahaj_is( 'and claims no route under it', null, sahaj_route_for( 'trouver-un-cours/gb/london' ) );

update_option( 'show_on_front', $sahaj_fr_show );
update_option( 'page_on_front', $sahaj_fr_front );
clean_post_cache( $sahaj_fr );

remove_filter( 'wpml_element_trid', $sahaj_wpml_trid, 10 );
remove_filter( 'wpml_get_element_translations', $sahaj_wpml_set, 10 );
wp_delete_post( $sahaj_fr, true );

sahaj_is( 'without the translation plugin, the Atlas page alone', array( sahaj_atlas_page_id() ), sahaj_atlas_page_ids() );
sahaj_ok( 'and the script names no alternate at all', ! $sahaj_alt_sent( 'page' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Polylang is asked for a page\'s locale, not for its editable slug' );

/*
 * ⚠ Polylang has functions where WPML has filters, and a function defined here cannot be taken
 * away again. So both stubs answer nothing until `$sahaj_pll` holds a map, which leaves every later
 * group seeing a site with no Polylang, exactly as the groups above it do.
 *
 * ⚠ The map is keyed by slug and the locales are held apart, because that is the divergence under
 * test: a stub whose key already spells the locale would pass either way.
 */
$GLOBALS['sahaj_pll']         = array();
$GLOBALS['sahaj_pll_locales'] = array();

function pll_get_post_translations( $id ) {
	return $GLOBALS['sahaj_pll'];
}

function pll_get_post_language( $id, $field = '' ) {
	return isset( $GLOBALS['sahaj_pll_locales'][ (int) $id ] ) ? $GLOBALS['sahaj_pll_locales'][ (int) $id ] : false;
}

sahaj_is( 'with no Polylang map, the Atlas page alone', array( sahaj_atlas_page_id() ), sahaj_atlas_page_ids() );

$sahaj_pll_pt = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Encontrar um curso',
		'post_name'   => 'encontrar-um-curso',
	)
);
$sahaj_pll_ua = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Znaity kurs',
		'post_name'   => 'znaity-kurs',
	)
);

/*
 * ⚠ Two slugs that are not the language: Polylang's own default for `pt_BR` drops the region, and
 * `ua` is a rename a volunteer can type on the Languages screen while Ukrainian's code is `uk`.
 * Spelling a pair from the key would publish `pt`, losing the region `locale=` keeps, and `ua`,
 * which names no language at all — so that page would never be found.
 */
$GLOBALS['sahaj_pll']         = array(
	'en' => sahaj_atlas_page_id(),
	'pt' => $sahaj_pll_pt,
	'ua' => $sahaj_pll_ua,
);
$GLOBALS['sahaj_pll_locales'] = array(
	sahaj_atlas_page_id() => 'en_GB',
	(int) $sahaj_pll_pt   => 'pt_BR',
	(int) $sahaj_pll_ua   => 'uk_UA',
);

sahaj_is( 'every translation is an atlas page', array( sahaj_atlas_page_id(), (int) $sahaj_pll_pt, (int) $sahaj_pll_ua ), sahaj_atlas_page_ids() );
sahaj_is(
	'and each pair is spelled from the locale, never the slug',
	'pt-BR|' . get_permalink( $sahaj_pll_pt ) . ' uk-UA|' . get_permalink( $sahaj_pll_ua ),
	sahaj_script_arg( sahaj_atlas_script_url( $sahaj_page ), 'alternates' )
);

$GLOBALS['sahaj_pll']         = array();
$GLOBALS['sahaj_pll_locales'] = array();

wp_delete_post( $sahaj_pll_pt, true );
wp_delete_post( $sahaj_pll_ua, true );

sahaj_ok( 'and the stubs are inert again', ! $sahaj_alt_sent( 'page' ) );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The Atlas page assets' );

$sahaj_asset_query   = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
$GLOBALS['wp_query'] = sahaj_query_page();

sahaj_atlas_enqueue_page_assets();

sahaj_ok( 'the measurement script is enqueued', wp_script_is( 'sahaj-atlas-page', 'enqueued' ) );

// ⚠ Group 1 is the footer. The `why` lives at the enqueue, in `includes/embed.php` (#41).
sahaj_is( 'in the footer, not `<head>`', 1, wp_scripts()->get_data( 'sahaj-atlas-page', 'group' ) );

$GLOBALS['wp_query'] = $sahaj_asset_query;

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The element prints once, by the best path still available' );

/**
 * Run `the_content` the way a theme's page template does, with the print flag reset.
 *
 * @return string What the filter chain returned.
 */
function sahaj_content_print() {
	$GLOBALS['sahaj_atlas_printed'] = false;

	return (string) apply_filters( 'the_content', '' );
}

/** Ask for the content inside `<head>`, the way an SEO plugin building a description does. */
function sahaj_content_in_head() {
	$GLOBALS['sahaj_head_content'] = sahaj_content_print();
}

$sahaj_print_query   = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
$GLOBALS['wp_query'] = sahaj_query_page();
$GLOBALS['wp_query']->the_post();

$GLOBALS['sahaj_atlas_active'] = array( 'map' => true, 'home' => '', 'source' => 'page' );

// A page builder's canvas template, or the theme's own `page.php`, renders the content area. The
// element belongs there, above the footer the theme is about to print.
$sahaj_printed_content = sahaj_content_print();

sahaj_ok( 'the content area prints it', false !== strpos( $sahaj_printed_content, 'data-sahaj-atlas-render="content"' ) );
sahaj_ok( 'exactly once', 1 === substr_count( $sahaj_printed_content, '<sahaj-atlas' ) );

// ⚠ `wpautop()` must not reach it. The browser closes a `<p>` around the element, and the element
// with it, at the first heading inside.
sahaj_ok( 'and not wrapped in a paragraph', ! preg_match( '#<p>\s*<sahaj-atlas#', $sahaj_printed_content ) );

sahaj_is( 'so the footer fallback has nothing left to print', '', sahaj_atlas_page_element_markup( 'footer' ) );

// The last resort still renders the widget, for a template that runs neither path.
$GLOBALS['sahaj_atlas_printed'] = false;

sahaj_ok(
	'the footer fallback prints when nothing earlier did',
	false !== strpos( sahaj_atlas_page_element_markup( 'footer' ), 'data-sahaj-atlas-render="footer"' )
);

/*
 * ⚠ Two callers run `the_content` without rendering the page body, and either one would spend the
 * single print on a string nobody shows — leaving the page empty and the footer fallback no-opping
 * behind it. `wp_trim_excerpt()` is the first: `get_the_excerpt()` on a page with no excerpt of its
 * own runs the content through this filter to build one.
 */
$GLOBALS['sahaj_atlas_printed'] = false;
$sahaj_excerpt                  = (string) get_the_excerpt( sahaj_atlas_page_id() );

// ⚠ The flag, not just the string. Asserting on the excerpt alone passes while the print flag is
// already spent, which is exactly the state this case exists to rule out.
sahaj_ok(
	'an excerpt never spends the print',
	false === strpos( $sahaj_excerpt, '<sahaj-atlas' ) && ! $GLOBALS['sahaj_atlas_printed']
);

// The second is an SEO plugin asking for a description while `<head>` is being built.
$GLOBALS['sahaj_head_content'] = '';

add_action( 'wp_head', 'sahaj_content_in_head', 0 );
ob_start();
wp_head();
ob_end_clean();
remove_action( 'wp_head', 'sahaj_content_in_head', 0 );

sahaj_ok( 'nor does a request for the content inside <head>', false === strpos( (string) $GLOBALS['sahaj_head_content'], '<sahaj-atlas' ) );

// And the filter is global, so it must add nothing to any other page's content.
$sahaj_other_page = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'Elsewhere',
		'post_name'   => 'elsewhere',
	)
);

$GLOBALS['wp_query'] = sahaj_query_page( $sahaj_other_page );
$GLOBALS['wp_query']->the_post();

sahaj_is( 'and no other page gets an element', '', sahaj_content_print() );

wp_reset_postdata();
wp_delete_post( $sahaj_other_page, true );
$GLOBALS['wp_query']            = $sahaj_print_query;
$GLOBALS['sahaj_atlas_printed'] = false;
$GLOBALS['sahaj_atlas_active']  = null;

// ---------------------------------------------------------------------------------------------

sahaj_group( 'An in-content embed no scan found claims the page as it renders' );

/**
 * Render one shortcode on a fresh request for `$query`, as the editor who would see a notice.
 *
 * ⚠ `did_action()` is per process, and this suite has already fired `wp_head` above. Each case
 * states how far its own request has got instead, or the claim's "is a print still ahead" test
 * would answer for the suite's history rather than for the case.
 *
 * @param WP_Query $query     The request's main query.
 * @param string   $reached   The last of `wp_head` and `wp_footer` the request has fired, or ''.
 * @param string   $shortcode The shortcode to render.
 * @return string What the shortcode rendered.
 */
function sahaj_claim_render( $query, $reached = '', $shortcode = '[sahaj_atlas home="/gb"]' ) {
	$GLOBALS['wp_query']                = $query;
	$GLOBALS['wp_actions']['wp_head']   = in_array( $reached, array( 'wp_head', 'wp_footer' ), true ) ? 1 : 0;
	$GLOBALS['wp_actions']['wp_footer'] = 'wp_footer' === $reached ? 1 : 0;
	$GLOBALS['sahaj_atlas_active']      = null;
	$GLOBALS['sahaj_atlas_printed']     = false;

	wp_dequeue_script_module( 'sahaj-atlas' );

	return do_shortcode( $shortcode );
}

/** The script-module tags core would print now. */
function sahaj_claim_modules() {
	ob_start();
	wp_script_modules()->print_enqueued_script_modules();

	return (string) ob_get_clean();
}

$sahaj_claim_actions = array( $GLOBALS['wp_actions']['wp_head'] ?? 0, $GLOBALS['wp_actions']['wp_footer'] ?? 0 );
$sahaj_claim_query   = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
$sahaj_claim_user    = get_current_user_id();

wp_set_current_user( 1 );

/*
 * ⚠ The case a Beaver Builder site hit: the shortcode sits in a builder text module, which the
 * resolve never reads, so nothing was active when it rendered — and the editor was told another
 * atlas came first on a page with no other atlas. `do_shortcode()` on a page whose own content
 * holds no shortcode is that request.
 */
$sahaj_claimed = sahaj_claim_render( sahaj_query_page( $sahaj_plain_page ) );

sahaj_ok( 'a shortcode no scan found still prints the element', 1 === substr_count( $sahaj_claimed, '<sahaj-atlas' ) );
sahaj_ok( 'and enqueues the widget it asked for', false !== strpos( sahaj_claim_modules(), 'home=%2Fgb' ) );

$sahaj_second = do_shortcode( '[sahaj_atlas]' );

sahaj_ok(
	'a second one on that page is told another came first',
	false !== strpos( $sahaj_second, 'came first' ) && false === strpos( $sahaj_second, '<sahaj-atlas' )
);

// A list of posts is many pages' content at once: which one would own the atlas is a guess.
$sahaj_listing = sahaj_claim_render( new WP_Query( array( 'post_type' => 'post' ) ) );

sahaj_ok( 'a list of posts prints no element', false === strpos( $sahaj_listing, '<sahaj-atlas' ) );
sahaj_ok( 'and its notice says where an atlas can go, not that another came first', false !== strpos( $sahaj_listing, 'single page or post' ) && false === strpos( $sahaj_listing, 'came first' ) );
sahaj_is( 'and enqueues nothing', '', sahaj_claim_modules() );

// Past `wp_footer` the script has nowhere to print, and an element with no loader is an empty box.
$sahaj_late = sahaj_claim_render( sahaj_query_page( $sahaj_plain_page ), 'wp_footer' );

sahaj_ok( 'a shortcode rendered after the footer prints no element', false === strpos( $sahaj_late, '<sahaj-atlas' ) );
sahaj_is( 'and enqueues nothing', '', sahaj_claim_modules() );

// An SEO plugin building a description inside `<head>` renders the content too.
$GLOBALS['sahaj_head_content'] = '';

/** Render the shortcode from inside `<head>`. */
function sahaj_claim_in_head() {
	$GLOBALS['sahaj_head_content'] = do_shortcode( '[sahaj_atlas]' );
}

sahaj_claim_render( sahaj_query_page( $sahaj_plain_page ), '', '' );
add_action( 'wp_head', 'sahaj_claim_in_head', 0 );
ob_start();
wp_head();
ob_end_clean();
remove_action( 'wp_head', 'sahaj_claim_in_head', 0 );

// ⚠ The globals, not just the string: an empty string with the claim spent is the defect.
sahaj_ok(
	'a render inside <head> neither prints nor claims',
	'' === $GLOBALS['sahaj_head_content'] && null === $GLOBALS['sahaj_atlas_active'] && ! $GLOBALS['sahaj_atlas_printed']
);

wp_dequeue_script_module( 'sahaj-atlas' );
wp_set_current_user( $sahaj_claim_user );
list( $GLOBALS['wp_actions']['wp_head'], $GLOBALS['wp_actions']['wp_footer'] ) = $sahaj_claim_actions;
$GLOBALS['wp_query']            = $sahaj_claim_query;
$GLOBALS['sahaj_atlas_printed'] = false;
$GLOBALS['sahaj_atlas_active']  = null;

// ---------------------------------------------------------------------------------------------

echo "\nUpdates come only from a release\n";

/*
 * ⚠ The strategies come from PUC itself, never a hand-written array. `GitHubApi` offers
 * `latest_release` only on branch `master` or `main`, and that is the coupling worth asserting:
 * lose the key and the filter returns an empty array, PUC chooses no reference, and no site is
 * offered an update again — silently, with no diagnostics check on updates.
 */
$sahaj_api_class = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::getLatestClassVersion( 'GitHubApi' );
$sahaj_api       = new $sahaj_api_class( 'https://github.com/sydevs/SahajAtlasWordpress/' );

sahaj_ok( 'PUC still builds its strategies where we can read them', method_exists( $sahaj_api, 'getUpdateDetectionStrategies' ) );

$sahaj_strategies = array();

if ( method_exists( $sahaj_api, 'getUpdateDetectionStrategies' ) ) {
	$sahaj_offered = new ReflectionMethod( $sahaj_api, 'getUpdateDetectionStrategies' );
	$sahaj_offered->setAccessible( true );

	// PUC's own default branch, so this is the set production filters.
	$sahaj_strategies = $sahaj_offered->invoke( $sahaj_api, 'master' );
}

sahaj_ok( 'and offers the latest release among them', isset( $sahaj_strategies[ $sahaj_api::STRATEGY_LATEST_RELEASE ] ) );
sahaj_ok( 'beside the fallbacks the filter exists to drop', count( $sahaj_strategies ) > 1 );

sahaj_is(
	'the tag and branch fallbacks are dropped',
	array( $sahaj_api::STRATEGY_LATEST_RELEASE ),
	array_keys( apply_filters( 'puc_vcs_update_detection_strategies-sahaj-atlas', $sahaj_strategies ) )
);

// ---------------------------------------------------------------------------------------------

require __DIR__ . '/beaver-builder.php';
require __DIR__ . '/contract.php';
require __DIR__ . '/sitemap.php';
require __DIR__ . '/domains.php';
require __DIR__ . '/seo.php';
require __DIR__ . '/i18n.php';
require __DIR__ . '/start.php';
require __DIR__ . '/home.php';
require __DIR__ . '/languages.php';
require __DIR__ . '/diagnostics.php';

// ---------------------------------------------------------------------------------------------

require __DIR__ . '/probe.php';

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Every release installs itself' );

/*
 * ⚠ Through core's own readers: the Plugins screen asks `wp_is_auto_update_forced_for_item()`, the
 * updater asks `should_update()`, and only the second installs anything. Last among the sections,
 * because core's updater includes load admin code and hooks every later section would run under.
 * The offer is PUC's own entry in the transient, so the key our filter matches is the one PUC files.
 */
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

$sahaj_file = plugin_basename( SAHAJ_ATLAS_FILE );
$sahaj_ours = get_site_transient( 'update_plugins' )->no_update[ $sahaj_file ] ?? null;

/*
 * ⚠ `WP_Automatic_Updater::run()` walks `->response` and hands `should_update()` nothing else, so
 * a `no_update` entry put to it proves only that the filter fires. The offer below is PUC's own
 * entry carrying the two fields a published release adds, which is what core would pass.
 */
$sahaj_offer = is_object( $sahaj_ours ) ? clone $sahaj_ours : (object) array( 'plugin' => $sahaj_file );

$sahaj_offer->new_version = '99.0.0';
$sahaj_offer->package     = 'https://example.invalid/sahaj-atlas-99.0.0.zip';

sahaj_ok( 'PUC files an entry for the plugin', is_object( $sahaj_ours ) );
sahaj_is( 'the Plugins screen shows auto-updates forced on', true, wp_is_auto_update_forced_for_item( 'plugin', null, $sahaj_ours ) );
sahaj_ok( 'and the updater installs an offered release', ( new WP_Automatic_Updater() )->should_update( 'plugin', $sahaj_offer, WP_PLUGIN_DIR ) );
sahaj_is( 'and no other plugin is forced', null, wp_is_auto_update_forced_for_item( 'plugin', null, (object) array( 'plugin' => 'hello-dolly/hello.php' ) ) );

/*
 * ⚠ And the panel says so, because the Plugins screen's "Auto-updates enabled" is a label, not a
 * promise: it reads the same on a site where core refuses every install. The row follows core's own
 * answer, so a forced update nobody can see is the one state it cannot report healthy.
 */
$sahaj_waiting = (object) array( 'response' => array( $sahaj_file => $sahaj_offer ), 'no_update' => array() );
$sahaj_current = (object) array( 'response' => array(), 'no_update' => array( $sahaj_file => $sahaj_ours ) );

$sahaj_row = sahaj_with_filter( 'site_transient_update_plugins', $sahaj_waiting, 'sahaj_atlas_check_updates' );

sahaj_is( 'the panel warns while a release waits', 'warn', $sahaj_row['status'] );
sahaj_ok( 'and names the version waiting', false !== strpos( $sahaj_row['detail'], '99.0.0' ) );
sahaj_is(
	'and fails where WordPress refuses to install it',
	'fail',
	sahaj_with_filter(
		'automatic_updater_disabled',
		true,
		function () use ( $sahaj_waiting ) {
			return sahaj_with_filter( 'site_transient_update_plugins', $sahaj_waiting, 'sahaj_atlas_check_updates' );
		}
	)['status']
);
sahaj_is( 'and passes with nothing waiting', 'ok', sahaj_with_filter( 'site_transient_update_plugins', $sahaj_current, 'sahaj_atlas_check_updates' )['status'] );
sahaj_is( 'and reports nothing before the first check', 'idle', sahaj_with_filter( 'site_transient_update_plugins', false, 'sahaj_atlas_check_updates' )['status'] );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Nothing reached the network' );

/*
 * ⚠ Last, because it reports on every lane above. `tests/no-network.php` refuses an unstubbed
 * outbound request, and a refusal alone is silent — the plugin treats an unreachable endpoint as
 * a miss and carries on. This is the line that turns it into a failure instead. Until #28 the
 * suite called production SahajCloud with a fake key, and every call filed a Sentry event there.
 */
// ⚠ First, because an empty log proves nothing on its own. A blueprint that stopped writing the
// mu-plugin would leave the suite calling the real endpoint again, and reading a file nobody
// writes reports that as a pass.
sahaj_ok( 'the refusal is armed at all', false !== has_filter( 'pre_http_request', 'sahaj_atlas_test_refuse_http' ) );

$sahaj_escaped = defined( 'SAHAJ_ATLAS_NETWORK_LOG' ) && file_exists( SAHAJ_ATLAS_NETWORK_LOG )
	? trim( (string) file_get_contents( SAHAJ_ATLAS_NETWORK_LOG ) )
	: '';

sahaj_is( 'every request a lane made, that lane stubbed', '', $sahaj_escaped );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'PHP raised nothing in the plugin' );

// ⚠ Last, so it covers every lane above. Set by the handler in tests/bootstrap.php.
sahaj_is( 'no deprecation, warning or notice from plugin code', array(), array_values( array_unique( $GLOBALS['sahaj_php_diagnostics'] ) ) );

// ---------------------------------------------------------------------------------------------

echo "\n$sahaj_assertions assertion(s), $sahaj_failures failure(s)\n";
exit( $sahaj_failures > 0 ? 1 : 0 );
