<?php
/**
 * Server-rendered metadata and body content for atlas routes.
 *
 * A deep atlas link, such as `/find-a-class/gb/london`, is a real URL that a crawler fetches.
 * Without this file, it returns the site's generic page title, the site's generic description,
 * and an empty `<sahaj-atlas>` element. Everything a search engine could index about a class in
 * London arrives later, from JavaScript, under a URL the crawler already judged.
 *
 * Strategy: take over, do not feed. On atlas routes only, this suppresses whichever SEO plugin is
 * active, and one code path emits everything instead.
 *
 * ⚠ This reasoning is not a preference, and it does not survive a "simplified" version with three
 * adapters. Feeding needs a different shape per plugin: Yoast's dozen per-property filters,
 * AIOSEO's single array filter, Rank Math's dynamic filter names. None of the three plugins emits
 * `hreflang` at all, so this plugin must print that itself regardless. Three of the nine surveyed
 * client sites run no SEO plugin, so the standalone emitter must exist anyway. The override costs
 * one emitter plus three one-line suppressions.
 *
 * ⚠ Known cost, accepted: the SEO plugin's own metabox and social preview show its stale idea of
 * these pages. That is cosmetic, and only an administrator ever sees it. The alternative is three
 * adapters that still cannot carry hreflang.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/** How long one route's SEO answer is cached. The endpoint itself says `max-age=300`. */
define( 'SAHAJ_ATLAS_SEO_TTL', 5 * MINUTE_IN_SECONDS );

/**
 * The answer for this request, or null. Fetched once on `template_redirect`.
 *
 * @var array|null
 */
$GLOBALS['sahaj_atlas_seo'] = null;

/**
 * Fetch the answer and, if there is one, take the page over.
 *
 * ⚠ Suppression happens only after a successful fetch. Suppressing first, then finding the
 * endpoint unreachable, would leave the page with no metadata at all — strictly worse than the
 * generic metadata it replaces. A failed fetch is a no-op here, and the site's own SEO plugin
 * continues as if this plugin were not installed.
 */
function sahaj_atlas_seo_boot() {
	if ( is_admin() || ! sahaj_atlas_is_atlas_page() ) {
		return;
	}

	$route = sahaj_atlas_current_route();

	/*
	 * The page itself is the atlas root view. It used to be excluded here, because the endpoint
	 * 404d the root and treated it as unresolvable. SahajCloud#739 answers it: the title and
	 * description are operator-written per locale on `sy-atlas-translations`, so nothing is
	 * composed here and no English sentence lands in a Dutch site's `<head>`.
	 */
	$on_mount = '' === $route;

	if ( $on_mount ) {
		$route = '/';
	}

	$their_seo = sahaj_atlas_seo_host_describes_root();

	// ⚠ One decision, consulted twice. The root spelled as `/` is checked before the request, so an
	// opted-out host pays no round trip on the page their own nav links to. A bare view route still
	// asks, because only the answer names which routes resolve to the root — it is discarded below.
	if ( '/' === $route && $their_seo ) {
		return;
	}

	$answer = $on_mount ? sahaj_atlas_seo_mount_answer() : sahaj_atlas_seo_fetch( $route );

	if ( ! is_array( $answer ) ) {
		return;
	}

	if ( SAHAJ_ATLAS_WORLD_ROUTE === $route ) {
		$answer = sahaj_atlas_seo_world_answer( $answer );
	}

	/*
	 * ⚠ A bare view route — `/search`, `/calendar`, `/filters`, `/online`, `/share` — is a view of
	 * the root, and the endpoint answers it with the root document. This reads the answer rather
	 * than keeping a copy of that segment list, which would drift the day a view is added there:
	 * `type` says it is the root, and a canonical naming this page says it is the home region the
	 * endpoint answers the root with. The same reason `sahaj_atlas_locale()` keeps no copy of the
	 * locale list.
	 */
	if ( $their_seo && sahaj_atlas_seo_is_mount_document( $answer ) ) {
		return;
	}

	// ⚠ Trap 15, on the tag that decides whether this page is indexed at all. A root answer naming
	// another domain is treated as a failed fetch, so the host keeps its own metadata — trap 16's
	// shape. Dropping only the tag would be worse: `rel_canonical` is already gone by then.
	if ( sahaj_atlas_seo_root_points_elsewhere( $answer, $route ) ) {
		return;
	}

	$GLOBALS['sahaj_atlas_seo'] = $answer;

	sahaj_atlas_seo_suppress_others();

	add_action( 'wp_head', 'sahaj_atlas_seo_emit', 1 );

	// ⚠ Last in the chain, never 10. Yoast registers the same filter at 15 and its callback takes
	// no argument at all — it discards whatever ran before it and returns its own title
	// (`src/integrations/front-end-integration.php`, `register_hooks()` and `filter_title()`,
	// confirmed in 28.6). Any priority below the highest vendor's loses, and there is no number
	// that is above all of them for good. On an atlas route this plugin is the designated
	// override, so the end of the chain is the only position that holds.
	add_filter( 'pre_get_document_title', 'sahaj_atlas_seo_title', PHP_INT_MAX );
	add_filter( 'sahaj_atlas_element_children', 'sahaj_atlas_seo_children' );
}

/**
 * Has this site said its own SEO plugin describes the Atlas page?
 *
 * ⚠ This is the plugin's second setting, and principle 4 says a setting needs a use case somebody
 * actually hit. This one has it: a host that deliberately wrote its own description for the Atlas
 * page had no way to keep it, because the takeover is silent and the volunteer who notices it is
 * the one person on the site who cannot debug it.
 *
 * It governs the root view alone. Every other atlas route is a URL the host's SEO plugin has never
 * heard of — it emits the Atlas page's own metadata there, for a page about London. There is no
 * host-written description to preserve on those, so there is nothing to opt out of.
 *
 * @return bool
 */
function sahaj_atlas_seo_host_describes_root() {
	return '1' === (string) get_option( SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT, '' );
}

/**
 * Is this answer the document of the Atlas page's own address?
 *
 * ⚠ That is the root document, and also — since the mount page opens on a home view — a region
 * document whose canonical IS the mount page: SahajCloud answers `/` with the client's home region
 * when it has one. The page-description opt-out covers both, and so does every bare view route
 * answered with the same document. `type` alone no longer says which.
 *
 * @param array $answer An `AtlasSeoResponse`.
 * @return bool
 */
function sahaj_atlas_seo_is_mount_document( $answer ) {
	return 'root' === sahaj_atlas_seo_get( $answer, 'type' )
		|| sahaj_atlas_is_mount_url( sahaj_atlas_seo_get( $answer, 'canonical' ) );
}

/**
 * Does this answer send the atlas root view to somebody else's domain?
 *
 * ⚠ Trap 15 again, and `sahaj_atlas_is_local_url()` is the same guard `sahaj_atlas_sitemap_rows()`
 * applies to every row it publishes. The endpoint answers what the client owns, and an owned
 * subtree is not necessarily served from the domain asking: a client whose canonical target is
 * unverified is answered with the We Meditate surface, and one key shared between two sites, or a
 * `canonical.domain` that is not this host, does it too.
 *
 * ⚠ The rule is the root view's alone. A region or an event may legitimately canonicalise to
 * another surface — that is a consolidation decision the endpoint owns. The root view is the page
 * this host links from its own nav, and a canonical naming another domain hands that page's
 * indexing away. Asked for `/`, the endpoint may answer with the home region's document instead of
 * the root's, and that is still the root view, so the route asked decides too, not `type` alone.
 * `$route` has no default: a caller that forgets it would quietly narrow the rule.
 *
 * @param array  $answer An `AtlasSeoResponse`.
 * @param string $route  The route the answer was fetched for.
 * @return bool
 */
function sahaj_atlas_seo_root_points_elsewhere( $answer, $route ) {
	return ( 'root' === sahaj_atlas_seo_get( $answer, 'type' ) || '/' === $route )
		&& ! sahaj_atlas_is_local_url( sahaj_atlas_seo_get( $answer, 'canonical' ) );
}

/**
 * The answer for a route, but only when it is that route's own document.
 *
 * ⚠ A bare view route — `/search` — is answered with the root document, and the answer says so
 * twice: `type` is `root`, and `route` comes back normalised with its view segments dropped. Both
 * are checked, because callers read a canonical off this to decide that a route IS the mount page,
 * and a wrong "yes" 301s a view away or describes one route as another.
 *
 * @param string $route The atlas route asked about.
 * @return array|null An `AtlasSeoResponse`, or null for a failed fetch or another route's document.
 */
function sahaj_atlas_seo_route_document( $route ) {
	$answer = sahaj_atlas_seo_fetch( $route );

	return ( is_array( $answer ) && 'root' !== sahaj_atlas_seo_get( $answer, 'type' ) && sahaj_atlas_seo_get( $answer, 'route' ) === $route )
		? $answer
		: null;
}

/**
 * The answer for the Atlas page's own address — the one a visitor sees there.
 *
 * ⚠ The mount page opens on a home view when the site has a start route (owner, 2026-12-09), so
 * its title, description and body are that route's, and not the root's. A site with none asks for
 * `/`, which SahajCloud answers with the client's home region when it has one. Diagnostics reads
 * the same answer, so the panel never describes a page no visitor gets.
 *
 * @return array|null An `AtlasSeoResponse`, or null when nothing answered.
 */
function sahaj_atlas_seo_mount_answer() {
	$start  = sahaj_atlas_start_route();
	$answer = '' !== $start ? sahaj_atlas_seo_home_answer( $start ) : null;

	return is_array( $answer ) ? $answer : sahaj_atlas_seo_fetch( '/' );
}

/**
 * The start route's document, made this page's own, or null when it is not ours to claim.
 *
 * ⚠ SahajCloud does not know the start route. It canonicalises the route to `{mount}{start}`, in
 * either routing shape, which is the one answer this claims. Any other canonical is somebody
 * else's decision: the route may belong to another site, or the client's home region may be the
 * start route already (its canonical is then the mount page, and needs no rewrite). In every such
 * case this returns null and the page keeps the root view's metadata, as it did before.
 *
 * @param string $start The start route.
 * @return array|null
 */
function sahaj_atlas_seo_home_answer( $start ) {
	$answer = sahaj_atlas_seo_route_document( $start );

	if ( null === $answer ) {
		return null;
	}

	$canonical = sahaj_atlas_seo_get( $answer, 'canonical' );

	if ( sahaj_atlas_is_mount_url( $canonical ) ) {
		return $answer;
	}

	return in_array( sahaj_atlas_url_key( $canonical ), sahaj_atlas_spelled_out_keys( $start ), true )
		? sahaj_atlas_seo_retarget( $answer, sahaj_atlas_mount_url() )
		: null;
}

/**
 * The world list's document, with an address of its own when the mount page shows a start route.
 *
 * ⚠ SahajCloud gives the world list its own canonical (`{mount}/world`) only to a client that owns a
 * home region. For any other caller `/world` is today's root answer, whose canonical is the mount
 * page — which, with a start route, now shows another view. Left alone, the world list would
 * canonicalise onto a page that is not it. So an answer naming the mount page is pointed at the
 * world list's own address, in the shape this site routes in; any other canonical is SahajCloud's
 * own decision, and stays.
 *
 * @param array $answer The `AtlasSeoResponse` for `/world`.
 * @return array
 */
function sahaj_atlas_seo_world_answer( $answer ) {
	if ( '' === sahaj_atlas_start_route() || ! sahaj_atlas_is_mount_url( sahaj_atlas_seo_get( $answer, 'canonical' ) ) ) {
		return $answer;
	}

	$mount = sahaj_atlas_mount_url();

	return sahaj_atlas_seo_retarget(
		$answer,
		sahaj_atlas_path_routing_viable()
			? untrailingslashit( $mount ) . SAHAJ_ATLAS_WORLD_ROUTE
			: add_query_arg( SAHAJ_ATLAS_ROUTE_PARAM, SAHAJ_ATLAS_WORLD_ROUTE, $mount )
	);
}

/**
 * Point every address an answer gives for itself at another one.
 *
 * Covers the canonical, `og:url`, each hreflang row naming the same address, and the JSON-LD's
 * `url`. Every other hreflang row is another language's own page — this site's translation, or
 * wemeditate.com's — and stays as SahajCloud wrote it (sydevs/SahajAtlasWeb#667): no row is a
 * `?locale=` copy of this page any more.
 *
 * @param array  $answer An `AtlasSeoResponse`.
 * @param string $to     The address to name instead of its canonical.
 * @return array
 */
function sahaj_atlas_seo_retarget( $answer, $to ) {
	$from = sahaj_atlas_seo_get( $answer, 'canonical' );

	$swap = function ( $url ) use ( $from, $to ) {
		return (string) $url === $from ? $to : (string) $url;
	};

	$answer['canonical'] = $to;

	if ( isset( $answer['openGraph']['og:url'] ) ) {
		$answer['openGraph']['og:url'] = $swap( $answer['openGraph']['og:url'] );
	}

	foreach ( sahaj_atlas_seo_list( $answer, 'alternates' ) as $i => $alternate ) {
		if ( isset( $alternate['href'] ) ) {
			$answer['alternates'][ $i ]['href'] = $swap( $alternate['href'] );
		}
	}

	if ( ! empty( $answer['jsonLd'] ) && is_string( $answer['jsonLd'] ) ) {
		// Whole quoted values only: `…/nl` must not eat the front of `…/nl/amsterdam`.
		$answer['jsonLd'] = str_replace( sahaj_atlas_seo_json_string( $from ), sahaj_atlas_seo_json_string( $to ), $answer['jsonLd'] );
	}

	return $answer;
}

/**
 * A string as the producer writes it into `jsonLd`, quotes included.
 *
 * ⚠ `jsonLd` is echoed raw, so what this swaps in must be as safe as what it swaps out. SahajCloud's
 * `jsonLdEscape()` is `JSON.stringify()` with `<`, `>` and `&` spelled as escapes, so the block can
 * never end its `<script>` element. Slashes and letters are left as they are, which is why a needle
 * must be built here and not by `wp_json_encode()` alone: its default escapes every slash, and its
 * `JSON_HEX_*` flags spell the hex in capitals.
 *
 * @param string $value A URL.
 * @return string
 */
function sahaj_atlas_seo_json_string( $value ) {
	return str_replace(
		array( '<', '>', '&' ),
		array( '\u003c', '\u003e', '\u0026' ),
		(string) wp_json_encode( (string) $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
	);
}

/**
 * Silence every other source of the tags we are about to emit.
 *
 * All four are the vendors' own documented switches.
 */
function sahaj_atlas_seo_suppress_others() {
	// Yoast. ⚠ The priority is part of the API. Yoast adds `present_head` at -9999, and
	// `remove_action` matches only an identical callback and priority together.
	if ( class_exists( 'WPSEO_Frontend' ) || defined( 'WPSEO_VERSION' ) ) {
		add_action(
			'wp_head',
			function () {
				if ( function_exists( 'YoastSEO' ) ) {
					$front_end = YoastSEO()->classes->get( \Yoast\WP\SEO\Integrations\Front_End_Integration::class );

					remove_action( 'wpseo_head', array( $front_end, 'present_head' ), -9999 );
				}
			},
			0
		);

		remove_all_actions( 'wpseo_head' );
	}

	// All in One SEO.
	add_filter( 'aioseo_disable', '__return_true' );
	add_filter( 'aioseo_disable_schema', '__return_true' );

	// Rank Math. Absent from all nine surveyed sites. One line is cheaper than finding out.
	add_action( 'wp_head', function () { remove_all_actions( 'rank_math/head' ); }, 0 );

	// Core.
	remove_action( 'wp_head', 'rel_canonical' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	add_filter( 'wpseo_canonical', '__return_false' );

	add_action( 'wp_head', 'sahaj_atlas_seo_restore_title_tag', 0 );
}

/**
 * Put core's `<title>` printer back when the suppression above removed the only one.
 *
 * ⚠ The suppression costs the page its `<title>` element outright on some themes, which is worse
 * than the wrong title it was aimed at. Yoast removes `_wp_render_title_tag`,
 * `_block_template_render_title_tag` and `gutenberg_render_title_tag` from `wp_head` in its own
 * `register_hooks()`, on `init`, and prints `<title>` from a `wpseo_head` presenter instead.
 * Emptying `wpseo_head` leaves a classic theme with neither. Re-adding core's printer is enough,
 * because it reads `wp_get_document_title()` and the filter above owns that answer.
 *
 * ⚠ This runs at `wp_head` priority 0, not at `template_redirect`. Core registers
 * `_block_template_render_title_tag` while it resolves the block template, which is after every
 * `template_redirect` callback — so a check made earlier sees no printer on a block theme that
 * has a perfectly good one, and adds a second `<title>`.
 *
 * Re-adding core's own function, rather than printing the element here, keeps the theme-support
 * test and the escaping where core already decides them: `_wp_render_title_tag()` is a no-op
 * unless the theme declares `title-tag`, which is exactly when a theme prints its own.
 */
function sahaj_atlas_seo_restore_title_tag() {
	/*
	 * ⚠ All three names, and `false !==` on each. `has_action()` answers with the priority, so a
	 * printer registered at 0 reads as absent under a bare truthiness test and earns the page a
	 * second `<title>`. The third name is the Gutenberg plugin's: it swaps core's block-template
	 * printer for its own under the same `title-tag` condition.
	 */
	foreach ( array( '_wp_render_title_tag', '_block_template_render_title_tag', 'gutenberg_render_title_tag' ) as $printer ) {
		if ( false !== has_action( 'wp_head', $printer ) ) {
			return;
		}
	}

	add_action( 'wp_head', '_wp_render_title_tag', 1 );
}

/**
 * `<title>` for an atlas route.
 *
 * ⚠ `esc_html()` here, and nowhere downstream. A non-empty `pre_get_document_title` return
 * short-circuits `wp_get_document_title()` before every sanitising step below it, and
 * `_wp_render_title_tag()` echoes the result raw — so a `title` carrying `<` would close the
 * `<title>` element and put whatever followed into the document. Core's own path ends with
 * `esc_html()` too, so this hands every other caller of `wp_get_document_title()` exactly the
 * entity-encoded text they already receive on every non-atlas page. And `esc_html()` does not
 * double encode, so a title that already carries an entity survives unchanged.
 *
 * The other branch returns `$title` as it arrived because the value is not ours: it is whatever
 * core or an earlier `pre_get_document_title` callback composed, and escaping it would edit
 * another plugin's output.
 *
 * @param string $title The title core or a plugin composed.
 * @return string
 */
function sahaj_atlas_seo_title( $title ) {
	$seo = $GLOBALS['sahaj_atlas_seo'];

	return ( is_array( $seo ) && ! empty( $seo['title'] ) ) ? esc_html( (string) $seo['title'] ) : $title;
}

/**
 * Emit the whole head block.
 */
function sahaj_atlas_seo_emit() {
	$seo = $GLOBALS['sahaj_atlas_seo'];

	if ( ! is_array( $seo ) ) {
		return;
	}

	echo "\n<!-- Sahaj Atlas -->\n";

	if ( ! empty( $seo['description'] ) ) {
		printf( '<meta name="description" content="%s" />' . "\n", esc_attr( (string) $seo['description'] ) );
	}

	/*
	 * ⚠ This emits `canonical` verbatim. It is the document's own `webUrl`, read from the CMS and
	 * never recomputed. A canonical composed here would be a second implementation, free to
	 * disagree with the one the rest of the system publishes — on the one tag whose only job is to
	 * be the single agreed address.
	 */
	if ( ! empty( $seo['canonical'] ) ) {
		printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( sahaj_atlas_encode_url( (string) $seo['canonical'] ) ) );
	}

	if ( ! empty( $seo['alternates'] ) && is_array( $seo['alternates'] ) ) {
		foreach ( $seo['alternates'] as $alternate ) {
			if ( empty( $alternate['hreflang'] ) || empty( $alternate['href'] ) ) {
				continue;
			}

			printf(
				'<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
				esc_attr( (string) $alternate['hreflang'] ),
				esc_url( sahaj_atlas_encode_url( (string) $alternate['href'] ) )
			);
		}
	}

	if ( ! empty( $seo['openGraph'] ) && is_array( $seo['openGraph'] ) ) {
		foreach ( $seo['openGraph'] as $property => $content ) {
			if ( '' === (string) $content ) {
				continue;
			}

			// `og:*` and `article:*` use the `property` attribute. `twitter:*` uses `name`. Every
			// consumer silently ignores the wrong attribute, which is the worst kind of wrong.
			$attribute = 0 === strpos( (string) $property, 'twitter:' ) ? 'name' : 'property';

			// `og:url` is the canonical restated. Encoded on one tag and raw on the other, the page
			// would name two addresses for one document.
			if ( 'og:url' === $property ) {
				$content = sahaj_atlas_encode_url( (string) $content );
			}

			printf(
				'<meta %s="%s" content="%s" />' . "\n",
				esc_attr( $attribute ),
				esc_attr( (string) $property ),
				esc_attr( (string) $content )
			);
		}
	}

	/*
	 * ⚠ `jsonLd` arrives pre-escaped, and this echoes it raw. Do not wrap it in `esc_html`,
	 * `wp_json_encode`, or `wp_kses`. The producer escapes `<`, `>` and `&` as `<` and so on,
	 * because this value lands inside a `<script>` element on a page nothing else sanitizes. An
	 * HTML parser ends that element at the first `</script`, and starts a comment at `<!--`. Those
	 * escapes are valid JSON for the same characters, so the block still parses to the same value.
	 * Re-encoding here would double-escape it into invalid structured data. `esc_html` would turn
	 * it into `&quot;`-laden text a crawler cannot read.
	 */
	if ( ! empty( $seo['jsonLd'] ) ) {
		echo '<script type="application/ld+json">' . $seo['jsonLd'] . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the producer for this exact sink; see above.
	}

	echo "<!-- /Sahaj Atlas -->\n\n";
}

/**
 * The crawlable body content, rendered as children of `<sahaj-atlas>`.
 *
 * The widget replaces its own children when it boots. So this is what a crawler sees, and what a
 * visitor with no JavaScript sees, and nothing else ever renders it. No HTML crosses the wire — the
 * endpoint sends plain text per block. That matters, because this output never passes through
 * `wp_kses`.
 *
 * @param string $children Existing children.
 * @return string
 */
function sahaj_atlas_seo_children( $children ) {
	$seo = $GLOBALS['sahaj_atlas_seo'];

	if ( ! is_array( $seo ) ) {
		return $children;
	}

	// ⚠ The root is decided before the `content` guard below, not after it. Its heading is the
	// top-level title, so it renders with no content at all — and a locale nobody has written copy
	// for answers exactly that. A region and an event have nothing to show without `content`.
	if ( 'root' === sahaj_atlas_seo_get( $seo, 'type' ) ) {
		return sahaj_atlas_seo_root_children( $seo );
	}

	if ( empty( $seo['content'] ) || ! is_array( $seo['content'] ) ) {
		return $children;
	}

	return 'event' === sahaj_atlas_seo_get( $seo, 'type' )
		? sahaj_atlas_seo_event_children( $seo['content'] )
		: sahaj_atlas_seo_region_children( $seo['content'] );
}

/**
 * The root view's crawlable content.
 *
 * ⚠ This one takes the whole answer, not just `content`. The root names no document, so it has no
 * name of its own to render — its heading is the page title the operator wrote, which lives at the
 * top level beside every other route's. `content.paragraphs` carries the description, already
 * plain text, one entry per block, and is empty in a locale nobody has written one for.
 *
 * @param array $seo An `AtlasSeoResponse` of `type: root`.
 * @return string
 */
function sahaj_atlas_seo_root_children( $seo ) {
	$content = ( isset( $seo['content'] ) && is_array( $seo['content'] ) ) ? $seo['content'] : array();

	return '<section><h1>' . esc_html( sahaj_atlas_seo_get( $seo, 'title' ) ) . '</h1>'
		. sahaj_atlas_seo_paragraphs( $content ) . '</section>';
}

/**
 * @param array $content An `AtlasSeoEventContent`.
 * @return string
 */
function sahaj_atlas_seo_event_children( $content ) {
	$out = '<article>';

	$out .= '<h1>' . esc_html( (string) sahaj_atlas_seo_get( $content, 'title' ) ) . '</h1>';

	$schedule = isset( $content['schedule'] ) && is_array( $content['schedule'] ) ? $content['schedule'] : array();

	if ( ! empty( $schedule['oneLine'] ) ) {
		$out .= '<p>' . esc_html( (string) $schedule['oneLine'] ) . '</p>';
	}

	$address = isset( $content['address'] ) && is_array( $content['address'] ) ? $content['address'] : array();

	if ( ! empty( $address['oneLine'] ) ) {
		$out .= '<address>' . esc_html( (string) $address['oneLine'] ) . '</address>';
	}

	$out .= sahaj_atlas_seo_paragraphs( $content );

	foreach ( sahaj_atlas_seo_list( $content, 'images' ) as $image ) {
		if ( empty( $image['url'] ) ) {
			continue;
		}

		$out .= sprintf(
			'<img src="%s" alt="%s" loading="lazy" />',
			esc_url( (string) $image['url'] ),
			esc_attr( isset( $image['alt'] ) ? (string) $image['alt'] : '' )
		);
	}

	if ( ! empty( $content['website'] ) ) {
		$out .= '<p><a href="' . esc_url( (string) $content['website'] ) . '">' . esc_html( (string) $content['website'] ) . '</a></p>';
	}

	return $out . '</article>';
}

/**
 * @param array $content An `AtlasSeoRegionContent`.
 * @return string
 */
function sahaj_atlas_seo_region_children( $content ) {
	$out = '<section>';

	$out .= '<h1>' . esc_html( (string) sahaj_atlas_seo_get( $content, 'name' ) ) . '</h1>';

	if ( ! empty( $content['subtitle'] ) ) {
		$out .= '<p>' . esc_html( (string) $content['subtitle'] ) . '</p>';
	}

	$events = sahaj_atlas_seo_list( $content, 'events' );

	if ( $events ) {
		$out .= '<ul>';

		foreach ( $events as $event ) {
			$title = isset( $event['title'] ) ? (string) $event['title'] : '';

			if ( '' === $title ) {
				continue;
			}

			$label = ! empty( $event['url'] )
				? '<a href="' . esc_url( (string) $event['url'] ) . '">' . esc_html( $title ) . '</a>'
				: esc_html( $title );

			$facts = array_filter(
				array(
					isset( $event['schedule'] ) ? (string) $event['schedule'] : '',
					isset( $event['address'] ) ? (string) $event['address'] : '',
				)
			);

			$out .= '<li>' . $label;

			if ( $facts ) {
				$out .= ' — ' . esc_html( implode( ' · ', $facts ) );
			}

			$out .= '</li>';
		}

		$out .= '</ul>';
	}

	return $out . '</section>';
}

/**
 * @param array  $source Array to read.
 * @param string $key    Key to read.
 * @return string
 */
function sahaj_atlas_seo_get( $source, $key ) {
	return isset( $source[ $key ] ) ? (string) $source[ $key ] : '';
}

/**
 * @param array  $source Array to read.
 * @param string $key    Key holding a list.
 * @return array
 */
function sahaj_atlas_seo_list( $source, $key ) {
	return ( isset( $source[ $key ] ) && is_array( $source[ $key ] ) ) ? $source[ $key ] : array();
}

/**
 * One `<p>` per block of plain text the operator wrote, escaped.
 *
 * Both the root and an event render the same list from the same key, so the escaping rule lives in
 * one place rather than once per renderer.
 *
 * @param array $content The answer's `content` object.
 * @return string
 */
function sahaj_atlas_seo_paragraphs( $content ) {
	$out = '';

	foreach ( sahaj_atlas_seo_list( $content, 'paragraphs' ) as $paragraph ) {
		$out .= '<p>' . esc_html( (string) $paragraph ) . '</p>';
	}

	return $out;
}

/**
 * Read `GET /api/atlas/seo`, cached per route and locale.
 *
 * @param string $route The atlas route, e.g. `/gb/london`.
 * @return array|null
 */
function sahaj_atlas_seo_fetch( $route ) {
	$key = sahaj_atlas_api_key();

	if ( '' === $key ) {
		return null;
	}

	$slot   = sahaj_atlas_seo_slot( $route );
	$cached = get_transient( $slot );

	if ( is_array( $cached ) ) {
		return isset( $cached['miss'] ) ? null : $cached;
	}

	$locale = sahaj_atlas_locale();

	// ⚠ A 400 means the locale was refused, not the route. SahajCloud validates `locale` against
	// its own list, which holds `nl` but not `nl-NL`, and `pt-BR` but not `pt`. This plugin
	// deliberately keeps no copy of that list — a hard-coded copy here would drift the day a
	// language is added there. So a refused regional tag is retried as its bare language, then
	// with no locale at all. Two retries are cheaper than a list, and they cannot go stale.
	foreach ( array_unique( array( $locale, explode( '-', $locale )[0], '' ) ) as $ask ) {
		$answer = sahaj_atlas_seo_request( $route, $ask );

		if ( 400 !== $answer['status'] ) {
			break;
		}
	}

	if ( ! is_array( $answer['body'] ) ) {
		// Cache the miss too. A 404 is a permanent answer for a route that does not resolve.
		// Without this cache, every crawler hit on a dead deep link becomes a fresh upstream
		// request.
		set_transient( $slot, array( 'miss' => true ), SAHAJ_ATLAS_SEO_TTL );

		return null;
	}

	set_transient( $slot, $answer['body'], SAHAJ_ATLAS_SEO_TTL );

	return $answer['body'];
}

/**
 * The transient name holding one route's answer.
 *
 * The key is part of it: two sites sharing a database must not share an answer, and a key change is
 * a different client record. So is the locale, since the answer is written in it, and the page
 * asking, since each translation is a page SahajCloud answers for on its own.
 *
 * ⚠ The locale is computed here, never passed in. A caller free to name a different one writes a
 * transient nothing ever reads, and that failure surfaces as a request timing out against the live
 * endpoint rather than as a wrong key. The retry at a failed locale deliberately reuses this slot.
 *
 * @param string $route The atlas route.
 * @return string
 */
function sahaj_atlas_seo_slot( $route ) {
	$parts = $route . '|' . sahaj_atlas_locale() . '|' . sahaj_atlas_api_key() . '|' . sahaj_atlas_page_url();

	return 'sahaj_atlas_seo_' . substr( md5( $parts ), 0, 20 );
}

/**
 * One request. Separated so the locale retry above is a call rather than a copy.
 *
 * @param string $route  The atlas route.
 * @param string $locale Locale to ask for, or an empty string to let the server choose.
 * @return array{status:int, body:array|null}
 */
function sahaj_atlas_seo_request( $route, $locale ) {
	$args = array( 'route' => $route );

	// ⚠ The page's own bare address, so SahajCloud knows which of this site's pages asks, and so
	// which view its bare address shows (sydevs/SahajAtlasWeb#667, 3A). Every translation is a
	// page of its own, with an answer of its own.
	$page = sahaj_atlas_page_url();

	if ( '' !== $page ) {
		$args['page'] = $page;
	}

	if ( '' !== $locale ) {
		$args['locale'] = $locale;
	}

	$response = wp_remote_get(
		add_query_arg( rawurlencode_deep( $args ), SAHAJ_ATLAS_API_ORIGIN . '/api/atlas/seo' ),
		array(
			'timeout' => 5,
			'headers' => array(
				'Authorization' => 'clients API-Key ' . sahaj_atlas_api_key(),
				'Accept'        => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return array( 'status' => 0, 'body' => null );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	return array(
		'status' => $status,
		'body'   => ( 200 === $status && is_array( $body ) ) ? $body : null,
	);
}
