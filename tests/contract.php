<?php
/**
 * Asserts the shared canonical Atlas URL contract, from the serving side.
 *
 * `tests/atlas-url-contract.json` is byte-identical across three repos. SahajCloud builds these
 * URLs. SahajAtlasWeb parses them back into a view. This plugin is the third consumer, with the
 * opposite job: it never builds a canonical URL. `includes/seo.php` emits the server's own value,
 * unchanged, on purpose. But this plugin must answer the URLs the other two agree on. A canonical
 * URL that SahajCloud publishes and this plugin 404s is the same defect as a wrong canonical URL,
 * seen from the other side.
 *
 * Every `routing: "path"` case with a URL is replayed here as a request, and every `"query"` case
 * as the parameter it arrives in. Every case the contract refuses is asserted to stay unclaimed.
 *
 * @package SahajAtlas
 */

/**
 * Move the Atlas page to a given single-segment mount.
 *
 * @param string $slug Page slug, no slashes.
 */
function sahaj_mount_atlas_page_at( $slug ) {
	// A language page's address is nested (`fr/map`), and a page slug holds no slash: each
	// segment above the last is a parent page.
	$segments = explode( '/', $slug );
	$name     = array_pop( $segments );
	$parent   = 0;
	$path     = '';

	foreach ( $segments as $segment ) {
		$path    .= ( '' === $path ? '' : '/' ) . $segment;
		$existing = get_page_by_path( $path );
		$parent   = $existing
			? $existing->ID
			: wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => $segment,
					'post_name'   => $segment,
					'post_parent' => $parent,
				)
			);
	}

	wp_update_post(
		array(
			'ID'          => sahaj_atlas_page_id(),
			'post_name'   => $name,
			'post_parent' => $parent,
		)
	);

	clean_post_cache( sahaj_atlas_page_id() );
}

$sahaj_contract_file = __DIR__ . '/atlas-url-contract.json';
$sahaj_contract      = json_decode( (string) file_get_contents( $sahaj_contract_file ), true );

sahaj_group( 'The shared URL contract' );

sahaj_ok( 'the fixture parses', is_array( $sahaj_contract ) && ! empty( $sahaj_contract['cases'] ) );
sahaj_is( 'and reserves the route the world list moves to', SAHAJ_ATLAS_WORLD_ROUTE, isset( $sahaj_contract['worldRoute'] ) ? $sahaj_contract['worldRoute'] : null );

/**
 * The home view of a case's target, or an empty string when it has none that counts.
 *
 * ⚠ Judged by the contract's own `slugPattern`, never by this plugin's own route sanitiser, which is
 * the code under test. A home that is not an emittable path is ignored, as upstream ignores it.
 *
 * @param array $case     The contract case.
 * @param array $contract The whole contract.
 * @return string
 */
function sahaj_contract_home( $case, $contract ) {
	$home = isset( $case['target']['home'] ) ? (string) $case['target']['home'] : '';

	return preg_match( '#' . $contract['slugPattern'] . '#u', $home ) ? $home : '';
}

/**
 * The route a request for this case's URL carries, which is not always its `webPath`.
 *
 * ⚠ Contract v3. A target with a home view opens on it: the home view's own URL is the mount
 * page, which carries no route at all, and the world list (`webPath` `/`) moves to the reserved
 * `worldRoute`.
 *
 * @param array $case     The contract case.
 * @param array $contract The whole contract.
 * @return string The route the plugin must read back from the published URL.
 */
function sahaj_contract_served_route( $case, $contract ) {
	$home = sahaj_contract_home( $case, $contract );
	$path    = (string) $case['webPath'];

	if ( '' === $home ) {
		return rtrim( $path, '/' );
	}

	if ( $path === $home ) {
		return '';
	}

	return '/' === $path ? (string) $contract['worldRoute'] : rtrim( $path, '/' );
}

sahaj_is( 'and is the version this suite was written against', 3, isset( $sahaj_contract['version'] ) ? $sahaj_contract['version'] : null );

update_option( 'permalink_structure', '/%postname%/' );

$sahaj_replayed = 0;
$sahaj_landed   = 0;
$sahaj_refused  = 0;

foreach ( $sahaj_contract['cases'] as $case ) {
	$target  = isset( $case['target'] ) ? $case['target'] : array();
	$routing = isset( $target['routing'] ) ? $target['routing'] : '';

	// Query-routing cases never reach the server as a path. They are replayed as parameters in
	// their own group below.
	if ( 'path' !== $routing ) {
		continue;
	}

	$mount = isset( $target['mount'] ) ? (string) $target['mount'] : '';
	$slug  = trim( $mount, '/' );

	// A root mount is the one path case this plugin does not serve. The assertion below covers
	// it separately.
	if ( '' === $slug ) {
		continue;
	}

	// ⚠ An off-site or query-shaped mount is not this site at all, and a page address WordPress
	// cannot spell is another site's shape: `/pt-BR/map` is a Next.js route, and WordPress
	// lowercases a page slug. `sanitize_title()` is the whole test, decoded — it answers a
	// native-script slug in hex, and WordPress does host one of those (trap 29).
	$spellable = rawurldecode( implode( '/', array_map( 'sanitize_title', explode( '/', $slug ) ) ) );

	if ( false !== strpos( $slug, '://' ) || false !== strpos( $slug, '?' ) || $spellable !== $slug ) {
		continue;
	}

	sahaj_mount_atlas_page_at( $slug );

	$expected = isset( $case['expected'] ) ? $case['expected'] : null;
	$name     = isset( $case['name'] ) ? (string) $case['name'] : '(unnamed)';

	if ( null === $expected ) {
		/*
		 * ⚠ Not every refusal is this plugin's to mirror. An earlier version wrongly asserted
		 * that all of them were. The contract refuses cases for two different reasons.
		 *
		 * The first reason is the URL's shape. `/nl//amsterdam` has a blank segment. A crawler
		 * could really send a request like that, so refusing it is this plugin's job.
		 *
		 * The second reason is the owner record: it has no origin, or its input lacks a leading
		 * slash. Both are upstream data problems. Neither produces a malformed request, because
		 * the real request would be the ordinary `/map/nl/amsterdam`. Refusing to serve that
		 * would 404 a page that is fine.
		 *
		 * So this test checks only whether the malformation survives into the request path. It
		 * judges that with the contract's own `slugPattern`, not a second opinion written here.
		 */
		$bad = isset( $case['webPath'] ) ? (string) $case['webPath'] : '';

		if ( '' === $bad ) {
			continue;
		}

		$request = $slug . '/' . ltrim( $bad, '/' );

		// ⚠ The pattern is a Unicode one (`\p{Ll}`), so it compiles with `u`, and it judges the
		// decoded request, segment by segment — the way a parser must read what a server received.
		$decoded = implode( '/', array_map( 'rawurldecode', explode( '/', $request ) ) );

		if ( preg_match( '#' . $sahaj_contract['slugPattern'] . '#u', '/' . $decoded ) ) {
			continue;
		}

		++$sahaj_refused;

		sahaj_is( "refuses what the contract refuses — $name", null, sahaj_route_for( $request ) );

		continue;
	}

	$path = (string) wp_parse_url( (string) $expected, PHP_URL_PATH );

	++$sahaj_replayed;

	sahaj_is(
		"serves the published canonical — $name",
		sahaj_contract_served_route( $case, $sahaj_contract ),
		rtrim( (string) sahaj_route_for( trim( $path, '/' ) ), '/' )
	);

	// The home view's old spelled-out address is not published any more, and 301s to the page.
	if ( '' !== sahaj_contract_home( $case, $sahaj_contract ) && $case['webPath'] === $target['home'] ) {
		++$sahaj_landed;

		sahaj_is(
			"still claims the spelled-out address, to redirect it — $name",
			$target['home'],
			sahaj_route_for( $slug . $target['home'] )
		);
	}
}

sahaj_ok( 'replayed the path cases the contract publishes', $sahaj_replayed >= 12 );
sahaj_ok( 'and the ones it refuses', $sahaj_refused >= 1 );
sahaj_ok( 'and the home views, which are the mount page', $sahaj_landed >= 2 );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A root mount is refused, not mis-served' );

/*
 * ⚠ The contract publishes `https://sahajayoga.nl/nl/amsterdam` for a root mount: an atlas that
 * IS the site's front page. This plugin deliberately refuses to serve that case.
 *
 * The reason: serving it correctly is impossible to tell apart from serving it catastrophically.
 * With no path prefix, "everything below the atlas page" means every URL on the site. The route
 * matcher would have to claim every URL that no post, page, category, tag, feed, or archive
 * answers. WordPress resolves half of those only after `parse_request`, so the plugin cannot
 * know about them in time. It would turn the site's own 404 page into the atlas.
 *
 * Refusing is correct, but only if it is visible. A silent fallback to query routing, while
 * SahajCloud still publishes path canonicals, makes every canonical URL 404. The diagnostics
 * panel reports this, which turns it from a bug into a supported limitation.
 */
sahaj_mount_atlas_page_at( 'find-a-class' );

$sahaj_front = (int) get_option( 'page_on_front' );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', sahaj_atlas_page_id() );
clean_post_cache( sahaj_atlas_page_id() );

sahaj_is( 'a front-page atlas claims no route at the site root', null, sahaj_route_for( 'nl/amsterdam' ) );

// ⚠ Not under its old slug either. WordPress serves the front page at `/` and redirects the old
// permalink there, so a deep link under the old slug is dead either way. But only this assertion
// tells "the front-page check fired" apart from "the prefix simply did not match" — the line
// above would pass that second case too, even with no front-page handling at all.
sahaj_is( 'nor under the slug it still has', null, sahaj_route_for( 'find-a-class/nl/amsterdam' ) );
sahaj_ok( 'and path routing reports itself unavailable', ! sahaj_atlas_path_routing_viable() );

update_option( 'show_on_front', 'posts' );
update_option( 'page_on_front', $sahaj_front );
clean_post_cache( sahaj_atlas_page_id() );

sahaj_ok( 'which is restored once it is no longer the front page', sahaj_atlas_path_routing_viable() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'Query routing answers the same contract' );

/*
 * ⚠ The path cases above are replayed as requests. These are replayed as parameters, because that
 * is how the route arrives — the server sees the page's own permalink either way. Both halves
 * matter equally: a canonical URL SahajCloud publishes and this plugin renders as a generic page is
 * the same defect as one it 404s, seen from the other side.
 *
 * Query routing is permanent for the hosts on it, not a waiting room. A site with plain permalinks,
 * an atlas at its front page, or a server SahajCloud cannot probe stays here for good.
 */
sahaj_is(
	'the plugin reads the parameter the contract names',
	isset( $sahaj_contract['queryParam'] ) ? $sahaj_contract['queryParam'] : null,
	SAHAJ_ATLAS_ROUTE_PARAM
);

$sahaj_previous_query = isset( $GLOBALS['wp_query'] ) ? $GLOBALS['wp_query'] : null;
$GLOBALS['wp_query']  = sahaj_query_page();

$sahaj_query_replayed = 0;

foreach ( $sahaj_contract['cases'] as $case ) {
	$target  = isset( $case['target'] ) ? $case['target'] : array();
	$routing = isset( $target['routing'] ) ? $target['routing'] : '';

	if ( 'query' !== $routing || empty( $case['expected'] ) ) {
		continue;
	}

	parse_str( (string) wp_parse_url( (string) $case['expected'], PHP_URL_QUERY ), $sahaj_args );

	// ⚠ v3 publishes the home view as the bare mount page, so three of these cases carry no
	// parameter at all. Skipping them would leave the one shape the home mapping introduced
	// untested on this half, while the path half asserts it. The page is the root view either
	// way (trap 19), which is what the contract's own answer for them says.
	if ( isset( $sahaj_args[ SAHAJ_ATLAS_ROUTE_PARAM ] ) ) {
		sahaj_set_query_route( $sahaj_args[ SAHAJ_ATLAS_ROUTE_PARAM ] );
	} else {
		sahaj_clear_query_route();
	}

	++$sahaj_query_replayed;

	sahaj_is(
		'reads the published route — ' . ( isset( $case['name'] ) ? (string) $case['name'] : '(unnamed)' ),
		sahaj_contract_served_route( $case, $sahaj_contract ),
		sahaj_atlas_current_route()
	);
}

sahaj_clear_query_route();

sahaj_ok( 'replayed the query cases the contract publishes', $sahaj_query_replayed >= 12 );

$GLOBALS['wp_query'] = $sahaj_previous_query;
