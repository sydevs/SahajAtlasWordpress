<?php
/**
 * The status panel.
 *
 * ⚠ This panel decides whether the plugin is self-service, or needs support emails from all
 * thirteen sites. Every failure below is silent to the volunteer, and none of them raises a
 * WordPress error.
 *
 * - A rejected key renders an empty box.
 * - Plain permalinks, or an atlas on the front page, leave the atlas on query routing for good.
 * - A non-empty `allowedDomains` list without this site's domain refuses the widget's requests.
 *   An empty list refuses nothing, the embed report included. Check 4 carries the server's rules.
 * - A template that is not this plugin's renders the Atlas page, and the element lands after the
 *   footer. Nothing server-side can tell: the template meta still names ours.
 * - An optimiser rewrites the loader's script tag, and a module that cannot run logs one console
 *   error. Checks 6 and 7 read the live page back to see both.
 * - A host that refuses file changes never installs a release, while the Plugins screen goes on
 *   saying auto-updates are on. Check 9 asks core whether the release waiting would install.
 *
 * The panel makes these problems visible. The browser hides them silently.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/** How long the plugin caches a `clients/me` answer. Long enough to survive a page refresh, and
 * short enough that a key fix appears while the volunteer still watches the screen. */
define( 'SAHAJ_ATLAS_CHECK_TTL', 5 * MINUTE_IN_SECONDS );

/** Transient holding the last client record fetched. Keyed by the key, so changing it re-checks. */
define( 'SAHAJ_ATLAS_CHECK_TRANSIENT', 'sahaj_atlas_client_check' );

/** Transient holding what the last loopback read of the Atlas page found. */
define( 'SAHAJ_ATLAS_PROBE_TRANSIENT', 'sahaj_atlas_page_probe' );

function sahaj_atlas_render_diagnostics() {
	echo '<table class="widefat striped" style="max-width:60rem"><tbody>';

	foreach ( sahaj_atlas_checks() as $check ) {
		list( $glyph, $word ) = sahaj_atlas_status_verdict( $check['status'] );

		printf(
			'<tr><td style="width:1.5rem"><span aria-hidden="true">%s</span><span class="screen-reader-text">%s</span></td><td style="width:14rem"><strong>%s</strong></td><td>%s</td></tr>',
			esc_html( $glyph ),
			esc_html( $word ),
			esc_html( $check['label'] ),
			// ⚠ `strong` belongs here. Two checks emit it around a name the volunteer is meant to
			// read, and without it `wp_kses` strips the tag and nothing says why the text is plain.
			wp_kses( $check['detail'], array( 'code' => array(), 'a' => array( 'href' => array() ), 'em' => array(), 'strong' => array() ) )
		);
	}

	echo '</tbody></table>';
}

/**
 * The verdict a row shows: a glyph, and the word beside it.
 *
 * Text, not colour, so the panel works for a colour-blind reader and in a pasted support email.
 * The glyph reaches the eye alone — a screen reader announces neither `!` nor `–` at its default
 * punctuation level — so the word is what carries the verdict there.
 *
 * @param string $status One of ok|warn|fail|idle.
 * @return array{0:string, 1:string} The glyph, then its word.
 */
function sahaj_atlas_status_verdict( $status ) {
	$map = array(
		'ok'   => array( '✓', __( 'Passed', 'sahaj-atlas' ) ),
		'warn' => array( '!', __( 'Needs attention', 'sahaj-atlas' ) ),
		'fail' => array( '✗', __( 'Failed', 'sahaj-atlas' ) ),
		'idle' => array( '–', __( 'Not checked yet', 'sahaj-atlas' ) ),
	);

	return isset( $map[ $status ] ) ? $map[ $status ] : $map['idle'];
}

/**
 * The row a check shows before the key works.
 *
 * Two checks read the client record, and neither can say anything until it arrives. One spelling,
 * so a third one does not invent a second way of saying "ask me again later".
 *
 * @param string $label The check's own label.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_idle( $label ) {
	return array(
		'status' => 'idle',
		'label'  => $label,
		'detail' => esc_html__( 'Not checked — the API key has to work first.', 'sahaj-atlas' ),
	);
}

/**
 * The nine checks, in the order a volunteer reaches them.
 *
 * @return array<int, array{status:string, label:string, detail:string}>
 */
function sahaj_atlas_checks() {
	$client = sahaj_atlas_client_record();
	// ⚠ One probe, handed to both rows. Asking twice would spend two ten-second timeouts on the
	// host that refuses a loopback request, on a screen a volunteer is watching.
	$probe = sahaj_atlas_page_probe();

	return array(
		sahaj_atlas_check_key( $client ),
		sahaj_atlas_check_page(),
		sahaj_atlas_check_path_routing(),
		sahaj_atlas_check_allowed_domains( $client ),
		sahaj_atlas_check_page_description( $client ),
		sahaj_atlas_check_sitemap_discovery(),
		sahaj_atlas_check_render( $probe ),
		sahaj_atlas_check_loader( $probe ),
		sahaj_atlas_check_updates(),
	);
}

/**
 * Check 1 — is the key accepted?
 *
 * @param array|WP_Error|null $client Result of the client read.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_key( $client ) {
	$label = __( 'API key', 'sahaj-atlas' );

	if ( '' === sahaj_atlas_api_key() ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'No key set. Ask the Sahaj Atlas maintainers for one — it is free and takes a day.', 'sahaj-atlas' ),
		);
	}

	if ( is_wp_error( $client ) ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: an error message from the server. */
				esc_html__( 'The Atlas server refused it: %s', 'sahaj-atlas' ),
				'<em>' . esc_html( $client->get_error_message() ) . '</em>'
			),
		);
	}

	$name = isset( $client['name'] ) ? (string) $client['name'] : '';

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => '' === $name
			? esc_html__( 'Accepted.', 'sahaj-atlas' )
			: sprintf(
				/* translators: %s: the name the Atlas server has for this site. */
				esc_html__( 'Accepted, as %s.', 'sahaj-atlas' ),
				'<strong>' . esc_html( $name ) . '</strong>'
			),
	);
}

/**
 * Check 2 — is there exactly one healthy Atlas page?
 *
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_page() {
	$label = __( 'Atlas page', 'sahaj-atlas' );
	$id    = sahaj_atlas_page_id();

	if ( ! $id ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'Not created yet. Use the button above.', 'sahaj-atlas' ),
		);
	}

	$post = get_post( $id );

	if ( ! $post || 'page' !== $post->post_type ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'The page this plugin created has been deleted. Create it again.', 'sahaj-atlas' ),
		);
	}

	if ( 'publish' !== $post->post_status ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: the post status, e.g. draft or trash. */
				esc_html__( 'The page exists but is %s, so visitors cannot see it.', 'sahaj-atlas' ),
				'<code>' . esc_html( $post->post_status ) . '</code>'
			),
		);
	}

	$strays = sahaj_atlas_stray_pages();

	if ( $strays ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %d: how many other pages use the Atlas template. */
				esc_html( _n(
					'Published — but %d other page also uses the Atlas template. Only one can be the atlas; change the others back to a normal template.',
					'Published — but %d other pages also use the Atlas template. Only one can be the atlas; change the others back to a normal template.',
					count( $strays ),
					'sahaj-atlas'
				) ),
				count( $strays )
			),
		);
	}

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => sprintf(
			'<a href="%s"><code>%s</code></a>',
			esc_url( (string) get_permalink( $id ) ),
			esc_html( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ) )
		),
	);
}

/**
 * Check 3: is path routing live? Two conditions decide this, both this site's: pretty permalinks,
 * and an atlas on a page of its own. The page tells the widget where its routes start (`base`), so
 * nothing on the Atlas server has to be registered first (sydevs/SahajAtlasWeb#667). The check
 * reports each condition on its own, so a volunteer never just sees silence after turning the
 * setting on.
 *
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_path_routing() {
	$label = __( 'Clean URLs', 'sahaj-atlas' );

	if ( ! get_option( 'permalink_structure' ) ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: a link to the Permalinks settings screen. */
				esc_html__( 'Off, because this site uses plain permalinks. Choose any other option under %s and the atlas will use clean URLs.', 'sahaj-atlas' ),
				'<a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Settings → Permalinks', 'sahaj-atlas' ) . '</a>'
			),
		);
	}

	if ( sahaj_atlas_page_is_front_page() ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => esc_html__(
				'Off, because your atlas is the site\'s front page. Clean URLs need the atlas on a page of its own — anything else would mean the atlas answering every address on the site, including the ones that should show "not found". Give it its own page under Settings → Reading, or leave clean URLs off.',
				'sahaj-atlas'
			),
		);
	}

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => esc_html__( 'On. Links into the atlas are shareable and search engines can index them.', 'sahaj-atlas' ),
	);
}

/**
 * Check 4 — will this site's own domain be accepted?
 *
 * ⚠ This mirrors `normalizeHost()` and `isHostAllowed()` in SahajCloud
 * (`src/plugins/usage/originEnforcement.ts`), and `siteHosts()` in `src/lib/clients/site.ts`.
 * Do not rederive these rules.
 *
 * The first version of this check guessed at all three rules, and got all three wrong. A wrong
 * check is worse than no check. A volunteer trusts this panel instead of emailing us, so a
 * confident wrong red sends them to us about a site that already works.
 *
 * - The list is newline-separated. It is a textarea, and a comma alone is not a separator. An
 *   earlier version split on commas only, read one real two-domain client as one impossible
 *   domain, and reported it unusable.
 * - An empty list allows every origin. This is the documented default, for backward compatibility.
 *   An earlier version refused everything instead, and told the volunteer to contact us. A design
 *   note once proposed that opposite behaviour, but nobody built it — the old check matched the
 *   unbuilt proposal, not the real server.
 * - `*.example.org` is a wildcard. It matches only subdomains, never the apex. A bare `example.org`
 *   matches only that exact host. An earlier version treated every entry as a suffix, so a bare
 *   apex entry silently allowed every subdomain too.
 * - A bare entry carries its www-or-bare twin. The server accepts a registered `example.org` at
 *   `www.example.org` too, and the reverse.
 *
 * @param array|WP_Error|null $client Result of the client read.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_allowed_domains( $client ) {
	$label = __( 'This domain', 'sahaj-atlas' );
	$host  = sahaj_atlas_normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

	if ( ! is_array( $client ) ) {
		return sahaj_atlas_check_idle( $label );
	}

	$patterns = sahaj_atlas_parse_allowed_domains( isset( $client['allowedDomains'] ) ? $client['allowedDomains'] : '' );

	if ( ! $patterns ) {
		return array(
			'status' => 'ok',
			'label'  => $label,
			'detail' => esc_html__( 'Your key has no domain restriction, so this site is accepted.', 'sahaj-atlas' ),
		);
	}

	/*
	 * ⚠ A wildcard stays matchable here and gains nothing. Upstream refuses every origin for a
	 * wildcard domain instead. This check still reads `allowedDomains` as the widget contract's
	 * pattern list, which #112 left open.
	 */
	$accepted = array_merge( $patterns, ...array_map( 'sahaj_atlas_site_hosts', $patterns ) );

	if ( sahaj_atlas_is_host_allowed( $host, $accepted ) ) {
		return array(
			'status' => 'ok',
			'label'  => $label,
			'detail' => '<code>' . esc_html( $host ) . '</code>',
		);
	}

	return array(
		'status' => 'fail',
		'label'  => $label,
		'detail' => sprintf(
			/* translators: 1: this site's host. 2: the domains registered with the Atlas server. */
			esc_html__( 'The Atlas server does not have %1$s registered. It has %2$s. Ask the maintainers to add this one.', 'sahaj-atlas' ),
			'<code>' . esc_html( $host ) . '</code>',
			'<code>' . esc_html( implode( ', ', $patterns ) ) . '</code>'
		),
	);
}

/**
 * Check 5 — which side describes the Atlas page?
 *
 * ⚠ A silent takeover is the shape that generates a support request nobody local can answer: a
 * volunteer sees their own description replaced, and the plugin that replaced it says nothing. So
 * this check names the side that owns it, either way, and shows the title a visitor would get.
 *
 * ⚠ The read is `sahaj_atlas_seo_fetch( '/' )`, the answer the mount page renders, so a failure here is
 * the failure a visitor gets rather than a second opinion about it. It asks in the admin's own
 * language, which is not always the site's — the panel is for the person reading it, and the cache
 * slot is keyed per locale, so this warms the admin's own slot rather than the visitor's.
 *
 * @param array|WP_Error|null $client Result of the client read.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_page_description( $client ) {
	$label = __( 'Page description', 'sahaj-atlas' );

	if ( sahaj_atlas_seo_host_describes_root() ) {
		return array(
			'status' => 'idle',
			'label'  => $label,
			'detail' => esc_html__(
				'Your own SEO plugin describes the Atlas page, because you ticked the box above. Pages for a country, a city or a class are still described by Sahaj Atlas.',
				'sahaj-atlas'
			),
		);
	}

	if ( ! is_array( $client ) ) {
		return sahaj_atlas_check_idle( $label );
	}

	$answer = sahaj_atlas_seo_fetch( '/' );
	$title  = is_array( $answer ) ? sahaj_atlas_seo_get( $answer, 'title' ) : '';

	if ( '' === $title ) {
		/*
		 * ⚠ This is a warning, not a failure. Nothing is broken or missing: the plugin suppresses
		 * the host's SEO plugin only after a successful fetch, so a page nobody upstream describes
		 * keeps whatever described it before this plugin was installed.
		 */
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => esc_html__(
				'The Atlas server has nothing to say about this page yet, so whatever describes your pages now stays in place. Nothing is broken. Tell the Sahaj Atlas maintainers if it stays this way.',
				'sahaj-atlas'
			),
		);
	}

	/*
	 * ⚠ The same refusal `sahaj_atlas_seo_boot()` makes, reported rather than hidden. Without this
	 * row the panel would say "Sahaj Atlas describes it" about a page Sahaj Atlas had just declined
	 * to describe — and the one person who could report the misconfiguration would never see it. A
	 * warning, not a failure: the host's own description is still there, exactly as before.
	 */
	if ( sahaj_atlas_seo_root_points_elsewhere( $answer, '/' ) ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => esc_html__(
				'The Atlas server describes this page as belonging to another website, so Sahaj Atlas left your own description in place. Nothing is broken. Tell the Sahaj Atlas maintainers — your site is set up under the wrong address.',
				'sahaj-atlas'
			),
		);
	}

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => sprintf(
			/* translators: %s: the page title the Atlas server supplies. */
			esc_html__( 'Sahaj Atlas describes it, in each visitor\'s own language, as %s.', 'sahaj-atlas' ),
			'<strong>' . esc_html( $title ) . '</strong>'
		),
	);
}
/**
 * Check 6 — can a crawler find the atlas at all?
 *
 * ⚠ The `Sitemap:` line in `robots.txt` is the whole discovery path (see `sitemap.php`), and on
 * part of the fleet it cannot exist. Core adds the `robots.txt` rewrite rule only when rewriting
 * is on at all and WordPress sits at the domain root — `WP_Rewrite::rewrite_rules()` returns an
 * empty rule set for a plain permalink structure, and gates the rule itself on an empty
 * `home_url()` path (`wp-includes/class-wp-rewrite.php:1279-1285`, WordPress 6.7.9). A rule core
 * did write still needs the server to route `/robots.txt` to it, which an `index.php` structure
 * says it cannot. A real `robots.txt` file on disk never reaches WordPress at all. Each of those is
 * silent: the plugin registers its filter, the filter never runs, and the atlas is never crawled.
 *
 * ⚠ So this row names the address a crawler actually reads, and the exact line to paste into it.
 * A row saying only "your sitemap is not listed" would leave the one person who can fix it with
 * nothing to do.
 *
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_sitemap_discovery() {
	global $wp_rewrite;

	$label = __( 'Sitemap', 'sahaj-atlas' );

	// The same gate `sahaj_atlas_register_sitemap()` applies. Checks 1 and 2 name both causes.
	if ( ! sahaj_atlas_page_is_healthy() || '' === sahaj_atlas_api_key() ) {
		return sahaj_atlas_check_idle( $label );
	}

	// ⚠ `blog_public = 0` is the owner's own answer, and `sahaj_atlas_robots_txt()` honours it.
	// A warning here would be this plugin arguing with a decision it was told about.
	if ( ! get_option( 'blog_public' ) ) {
		return array(
			'status' => 'idle',
			'label'  => $label,
			'detail' => esc_html__(
				'Not listed, because this site asks search engines not to index it. That is the "Search engine visibility" box under Settings → Reading.',
				'sahaj-atlas'
			),
		);
	}

	if ( ! sahaj_atlas_sitemap_is_servable() ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: a link to the Permalinks settings screen. */
				esc_html__( 'Search engines cannot find your atlas pages. With plain permalinks WordPress serves neither the sitemap file nor a robots.txt, so there is nothing to point a crawler at. Choose any other option under %s.', 'sahaj-atlas' ),
				'<a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">' . esc_html__( 'Settings → Permalinks', 'sahaj-atlas' ) . '</a>'
			),
		);
	}

	$url   = sahaj_atlas_sitemap_url();
	$line  = 'Sitemap: ' . $url;
	$parts = (array) wp_parse_url( home_url() );

	if ( '' !== untrailingslashit( isset( $parts['path'] ) ? (string) $parts['path'] : '' ) ) {
		/*
		 * ⚠ A subdirectory network has no file for anyone to edit. The robots.txt at the top of
		 * the domain is WordPress's own, generated for the main site, and the filter that writes
		 * it runs with the main site's options — so it publishes the main site's sitemap and can
		 * never publish this one's. Telling a volunteer to edit that address sends them looking
		 * for a file that does not exist. Submitting the address is the only remedy left.
		 */
		if ( is_multisite() ) {
			return array(
				'status' => 'warn',
				'label'  => $label,
				'detail' => sprintf(
					/* translators: %s: the address of this site's sitemap. */
					esc_html__( 'This site is one of a network, so its sitemap cannot be listed in a robots.txt file. Submit this address to Google Search Console and Bing Webmaster Tools instead: %s', 'sahaj-atlas' ),
					'<code>' . esc_html( $url ) . '</code>'
				),
			);
		}

		// The port belongs in an address somebody is told to open. Dropping it names a different file.
		$origin = $parts['scheme'] . '://' . $parts['host']
			. ( empty( $parts['port'] ) ? '' : ':' . (int) $parts['port'] );

		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: 1: the only robots.txt address a search engine reads. 2: the line to add to that file. */
				esc_html__( 'WordPress runs in a subfolder here, so it cannot write %1$s — the only robots.txt a search engine reads. Add this line to that file yourself, or ask whoever hosts the site to: %2$s', 'sahaj-atlas' ),
				'<code>' . esc_html( $origin . '/robots.txt' ) . '</code>',
				'<code>' . esc_html( $line ) . '</code>'
			),
		);
	}

	// ⚠ `get_home_path()` is `wp-admin`'s, and this panel only ever renders there. `ABSPATH` is
	// the fallback for a direct call, and the same directory on every install that has not given
	// WordPress its own folder.
	$root = function_exists( 'get_home_path' ) ? get_home_path() : ABSPATH;

	if ( file_exists( $root . 'robots.txt' ) ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: the line to add to the site's robots.txt file. */
				esc_html__( 'This site has a real robots.txt file, and WordPress never adds anything to one of those. Add this line to it yourself: %s', 'sahaj-atlas' ),
				'<code>' . esc_html( $line ) . '</code>'
			),
		);
	}

	/*
	 * ⚠ An `index.php` structure is what WordPress offers when mod_rewrite is unavailable, and then
	 * `/robots.txt` reaches the filesystem rather than WordPress — core's rule for it maps to
	 * `index.php?robots=1`, and on such a server nothing routes there. A site can also choose this
	 * structure with mod_rewrite present, where the line is published; the two are indistinguishable
	 * from here. So warn and name the line, rather than claim either.
	 */
	if ( $wp_rewrite->using_index_permalinks() ) {
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: 1: the only robots.txt address a search engine reads. 2: the line to add to that file. */
				esc_html__( 'Your permalinks keep index.php in the address, which usually means this server cannot rewrite URLs — and then a search engine asking for %1$s never reaches WordPress. Open that address, and if it does not already name your sitemap, add this line to it: %2$s', 'sahaj-atlas' ),
				'<code>' . esc_html( untrailingslashit( home_url() ) . '/robots.txt' ) . '</code>',
				'<code>' . esc_html( $line ) . '</code>'
			),
		);
	}

	// ⚠ The path comes out of the composer's URL, never `SAHAJ_ATLAS_SITEMAP_PATH`. Link text that
	// spells the address a second time is free to disagree with the `href` beside it.
	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => sprintf(
			/* translators: %s: the address of the sitemap, as a link. */
			esc_html__( 'Listed in your robots.txt, at %s.', 'sahaj-atlas' ),
			'<a href="' . esc_url( $url ) . '"><code>' . esc_html( (string) wp_parse_url( $url, PHP_URL_PATH ) ) . '</code></a>'
		),
	);
}


/**
 * Check 7 — which of the three prints rendered the element on the live page?
 *
 * ⚠ This is the one check that reads the rendered page instead of the database. Nothing
 * server-side can answer it: the page still carries this plugin's template meta while a later
 * `template_include` filter, a theme-builder layout, or a maintenance-mode plugin renders it
 * instead. The old check 2 called that page healthy.
 *
 * @param array|WP_Error|null $probe Result of the loopback probe.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_render( $probe ) {
	$label  = __( 'Map placement', 'sahaj-atlas' );
	$unavailable = sahaj_atlas_probe_unavailable( $label, $probe );

	if ( null !== $unavailable ) {
		return $unavailable;
	}

	if ( '' === $probe['render'] ) {
		/*
		 * ⚠ Two diagnoses, not one. The body class says the Atlas page itself answered this
		 * address. Without it, something else did — a maintenance-mode plugin, or a cache holding
		 * another page — and telling the volunteer the map is missing would send them looking in
		 * the wrong place entirely.
		 */
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => $probe['page']
				? esc_html__( 'Your Atlas page loads, but the map is not on it. Send this page\'s address to the Sahaj Atlas maintainers.', 'sahaj-atlas' )
				: esc_html__( 'Something else answers your Atlas page\'s address, so the map never renders. Check your caching and maintenance-mode plugins first.', 'sahaj-atlas' ),
		);
	}

	if ( 'footer' === $probe['render'] ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: the name of the plugin's page template, as the editor shows it. */
				esc_html__( 'The map renders below your footer. Set the Atlas page back to the %s template, or ask your page builder to render the page\'s content.', 'sahaj-atlas' ),
				'<strong>' . esc_html__( 'Sahaj Atlas', 'sahaj-atlas' ) . '</strong>'
			),
		);
	}

	if ( 'content' === $probe['render'] ) {
		return array(
			'status' => 'ok',
			'label'  => $label,
			'detail' => esc_html__( 'In your page\'s content area, with your own footer below it. Another template renders this page, which is fine.', 'sahaj-atlas' ),
		);
	}

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => esc_html__( 'On this plugin\'s own template: your site header, the map, then your site footer.', 'sahaj-atlas' ),
	);
}

/**
 * Check 8 — did the loader's script tag survive the page?
 *
 * ⚠ A module cannot report on itself from inside a tag that never ran, which is why
 * SahajAtlasWeb#239 handed this detection here. An "HTML5 cleanup" snippet, a script optimiser, or
 * any `wp_script_attributes` filter can strip the tag's `type` or add `async`.
 *
 * ⚠ Both `fail` rows below now describe pages that work: since SahajAtlasWeb#409 `auto.js` is a
 * classic bridge that runs with or without `type="module"`. Dropping them or downgrading them to a
 * warning is a behaviour change with translated copy behind it, so it waits on a decision.
 * TODO: settle the two verdicts, and the `probe.php` and `browser.mjs` cases pinned to them.
 *
 * @param array|WP_Error|null $probe Result of the loopback probe.
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_loader( $probe ) {
	$label  = __( 'Map script', 'sahaj-atlas' );
	$unavailable = sahaj_atlas_probe_unavailable( $label, $probe );

	if ( null !== $unavailable ) {
		return $unavailable;
	}

	if ( ! $probe['loader'] ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'Your Atlas page carries no map script, so nothing can load the map. A script optimiser has most likely removed it.', 'sahaj-atlas' ),
		);
	}

	// ⚠ One message per fault, never a sentence assembled from fragments. A translator cannot
	// reorder clauses this plugin glued together, and 34 locales would each get the English shape.
	if ( ! $probe['module'] ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'Something on your site has changed the map script so the browser refuses to run it. Turn off JavaScript optimisation for your Atlas page.', 'sahaj-atlas' ),
		);
	}

	if ( $probe['async'] ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'Something on your site loads the map script asynchronously, which breaks it. Turn off JavaScript optimisation for your Atlas page.', 'sahaj-atlas' ),
		);
	}

	if ( ! $probe['keyed'] ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => esc_html__( 'The map script\'s address has lost your API key, so the Atlas server will refuse it. Turn off JavaScript optimisation for your Atlas page.', 'sahaj-atlas' ),
		);
	}

	return array(
		'status' => 'ok',
		'label'  => $label,
		'detail' => esc_html__( 'Loads as a module, with your key.', 'sahaj-atlas' ),
	);
}

/**
 * Check 9 — will the release that is waiting install itself?
 *
 * ⚠ `sahaj_atlas_force_auto_update()` takes the install away from the volunteer, and the Plugins
 * screen then reads "Auto-updates enabled" on a site where core still refuses to install:
 * `DISALLOW_FILE_MODS`, a filesystem WordPress cannot write as its own user, a release wanting a
 * newer PHP, cron that never fires. Every one of those is silent, and a site left days behind with
 * nobody able to see it is the harm that forced the updates on.
 *
 * ⚠ Ask core, never re-derive its answer. `should_update()` is the call
 * `WP_Automatic_Updater::run()` makes, so this row cannot drift from what the site will do. It runs
 * only while an offer waits, because testing the filesystem writes a temporary file.
 *
 * @return array{status:string, label:string, detail:string}
 */
function sahaj_atlas_check_updates() {
	$label = __( 'Updates', 'sahaj-atlas' );
	$file  = plugin_basename( SAHAJ_ATLAS_FILE );
	$state = get_site_transient( 'update_plugins' );
	$offer = isset( $state->response[ $file ] ) ? $state->response[ $file ] : null;

	// An offer with no version names nothing, and core would refuse it anyway.
	if ( ! is_object( $offer ) || empty( $offer->new_version ) ) {
		if ( isset( $state->no_update[ $file ] ) ) {
			return array(
				'status' => 'ok',
				'label'  => $label,
				'detail' => sprintf(
					/* translators: %s: the version of the plugin this site runs. */
					esc_html__( 'Running %s, and nothing newer has been released.', 'sahaj-atlas' ),
					'<code>' . esc_html( SAHAJ_ATLAS_VERSION ) . '</code>'
				),
			);
		}

		return array(
			'status' => 'idle',
			'label'  => $label,
			'detail' => esc_html__( 'Not checked — WordPress has not looked for a new release yet.', 'sahaj-atlas' ),
		);
	}

	// ⚠ The two files `wp_maybe_auto_update()` loads before it asks the same question. This screen
	// is not one of the admin pages that already has them.
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$updater = new WP_Automatic_Updater();
	$waiting = '<code>' . esc_html( $offer->new_version ) . '</code>';
	$running = '<code>' . esc_html( SAHAJ_ATLAS_VERSION ) . '</code>';
	$screen  = '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">'
		. esc_html__( 'Plugins', 'sahaj-atlas' ) . '</a>';

	if ( ! $updater->should_update( 'plugin', $offer, WP_PLUGIN_DIR ) ) {
		return array(
			'status' => 'fail',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: 1: the version waiting. 2: the version this site runs. 3: a link to the Plugins screen. */
				esc_html__( 'Version %1$s is waiting and this site runs %2$s, but WordPress will not install it here on its own. Install it yourself on %3$s, and ask whoever hosts the site to allow automatic plugin updates.', 'sahaj-atlas' ),
				$waiting,
				$running,
				$screen
			),
		);
	}

	return array(
		'status' => 'warn',
		'label'  => $label,
		'detail' => sprintf(
			/* translators: 1: the version waiting. 2: the version this site runs. 3: a link to the Plugins screen. */
			esc_html__( 'Version %1$s is waiting and this site runs %2$s. It installs itself within a day. If it is still waiting tomorrow, this site is not running its scheduled jobs — install it on %3$s.', 'sahaj-atlas' ),
			$waiting,
			$running,
			$screen
		),
	);
}

/**
 * The row both loopback checks show when the probe has nothing to report.
 *
 * One spelling for both, the same reason `sahaj_atlas_check_idle()` has one: a second way of
 * saying "there is nothing to read yet" is a second thing to keep true.
 *
 * @param string              $label The check's own label.
 * @param array|WP_Error|null $probe Result of the probe.
 * @return array{status:string, label:string, detail:string}|null Null once the probe has an answer.
 */
function sahaj_atlas_probe_unavailable( $label, $probe ) {
	if ( null === $probe ) {
		return array(
			'status' => 'idle',
			'label'  => $label,
			'detail' => esc_html__( 'Not checked — the API key and the Atlas page come first.', 'sahaj-atlas' ),
		);
	}

	if ( is_wp_error( $probe ) ) {
		/*
		 * ⚠ A warning, not a failure. This is the server failing to reach itself, which many hosts
		 * refuse outright, and it says nothing about the page a visitor gets. A red row a volunteer
		 * cannot act on is the shape that sends them to us about a site that already works.
		 */
		return array(
			'status' => 'warn',
			'label'  => $label,
			'detail' => sprintf(
				/* translators: %s: an error message from the request. */
				esc_html__( 'This server could not load your Atlas page to check it: %s', 'sahaj-atlas' ),
				'<em>' . esc_html( $probe->get_error_message() ) . '</em>'
			),
		);
	}

	return null;
}

/**
 * Read the Atlas page back as a visitor receives it, cached.
 *
 * ⚠ Asked once per panel render, by `sahaj_atlas_checks()`, and handed to both rows. A transport
 * failure is deliberately not cached — it would pin an unactionable warning for five minutes — so
 * a second caller here would cost a second ten-second timeout.
 *
 * @return array|WP_Error|null Null when there is nothing to probe yet.
 */
function sahaj_atlas_page_probe() {
	if ( '' === sahaj_atlas_api_key() || ! sahaj_atlas_page_is_healthy() ) {
		return null;
	}

	$cached = get_transient( SAHAJ_ATLAS_PROBE_TRANSIENT );

	if ( is_array( $cached ) ) {
		return isset( $cached['error'] )
			? new WP_Error( 'sahaj_atlas_probe', (string) $cached['error'] )
			: $cached;
	}

	$response = wp_remote_get(
		sahaj_atlas_mount_url(),
		array(
			'timeout'     => 10,
			'redirection' => 3,
			/*
			 * ⚠ `sslverify` off, as core's own Site Health loopback test does. A server that cannot
			 * verify its own host's certificate is common on this fleet, and the body is read only
			 * to report on the markup this plugin printed into it.
			 */
			'sslverify'   => false,
			'headers'     => array( 'Accept' => 'text/html' ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $code ) {
		/* translators: %d: an HTTP status code. */
		$probe = array( 'error' => sprintf( __( 'HTTP %d', 'sahaj-atlas' ), $code ) );
	} else {
		$probe = sahaj_atlas_read_page( (string) wp_remote_retrieve_body( $response ) );
	}

	set_transient( SAHAJ_ATLAS_PROBE_TRANSIENT, $probe, SAHAJ_ATLAS_CHECK_TTL );

	return isset( $probe['error'] ) ? new WP_Error( 'sahaj_atlas_probe', (string) $probe['error'] ) : $probe;
}

/**
 * Drop the cached probe when the Atlas page is saved.
 *
 * ⚠ What check 7 asks a volunteer to do is change the page's template, and that is a save. Without
 * this the row they just acted on stays red for five minutes, which reads as the fix not working.
 *
 * @param int $post_id The post saved.
 */
function sahaj_atlas_forget_page_probe( $post_id ) {
	if ( sahaj_atlas_is_atlas_page( $post_id ) ) {
		delete_transient( SAHAJ_ATLAS_PROBE_TRANSIENT );
	}
}

/**
 * One attribute's value out of one tag, quoted or not.
 *
 * ⚠ Unquoted values too. An HTML minifier that drops optional quotes is common on this fleet, and
 * a reader that insists on them reads a working page as an absent attribute — check 7 then tells
 * the volunteer the map is missing and to send us the address. An empty value and an absent one
 * are the same answer to every caller here.
 *
 * @param string $tag  One tag, opening angle bracket to closing.
 * @param string $name The attribute to read.
 * @return string The value, or `''`.
 */
function sahaj_atlas_tag_attr( $tag, $name ) {
	$pattern = '/\b' . preg_quote( $name, '/' ) . '=(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/';

	if ( ! preg_match( $pattern, $tag, $value ) ) {
		return '';
	}

	foreach ( array( 1, 2, 3 ) as $quoting ) {
		if ( isset( $value[ $quoting ] ) && '' !== $value[ $quoting ] ) {
			return $value[ $quoting ];
		}
	}

	return '';
}

/**
 * What the Atlas page's own HTML says about itself.
 *
 * @param string $html The page as a visitor received it.
 * @return array{page:bool, render:string, loader:bool, module:bool, async:bool, keyed:bool}
 */
function sahaj_atlas_read_page( $html ) {
	preg_match( '/<sahaj-atlas\b[^>]*>/', $html, $element );
	preg_match( '/<body\b[^>]*>/', $html, $body );
	preg_match_all( '/<script\b[^>]*>/', $html, $scripts );

	$tag = '';

	foreach ( $scripts[0] as $script ) {
		if ( false !== strpos( sahaj_atlas_tag_attr( $script, 'src' ), '/auto.js' ) ) {
			$tag = $script;
			break;
		}
	}

	$source = sahaj_atlas_tag_attr( $tag, 'src' );

	return array(
		// ⚠ Exact membership, never a word boundary. Core adds `page-template-sahaj-atlas-page` from
		// the page's template meta, and `\b` matches inside it — so the flag would say this
		// plugin's own `body_class` filter ran on a page where it never did, and the two diagnoses
		// in check 7 would collapse into the wrong one.
		'page'   => in_array(
			'sahaj-atlas-page',
			preg_split( '/\s+/', sahaj_atlas_tag_attr( isset( $body[0] ) ? $body[0] : '', 'class' ) ),
			true
		),
		'render' => sahaj_atlas_tag_attr( isset( $element[0] ) ? $element[0] : '', 'data-sahaj-atlas-render' ),
		// ⚠ A flag, never the tag. The tag carries the API key in its `src`, and this array is
		// written to a transient — the key is already an option, and twice is once too many.
		'loader' => '' !== $tag,
		'module' => 'module' === strtolower( trim( sahaj_atlas_tag_attr( $tag, 'type' ) ) ),
		// ⚠ Whitespace before it, or `data-async` from an optimiser's own marker reads as `async`
		// and reports a working page broken. `defer` is not here: the HTML spec ignores it on a
		// module script, so matching it would turn this row red on a page that works.
		'async'  => (bool) preg_match( '/\sasync[\s=>]/', $tag ),
		'keyed'  => false !== strpos( $source, 'key=' ),
	);
}

/**
 * Normalize one entry or host into a comparable bare host, or `''` if it is not one.
 *
 * @param string $value A host, URL, or allowlist entry.
 * @return string
 */
function sahaj_atlas_normalize_host( $value ) {
	$value = strtolower( trim( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	$wildcard = 0 === strpos( $value, '*.' );

	if ( $wildcard ) {
		$value = substr( $value, 2 );
	}

	// An entry may be a full URL. This strips everything after the authority.
	$value = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $value );
	$value = preg_replace( '#[/?\#].*$#', '', (string) $value );

	// This strips the port. The server compares hostnames with no port.
	$value = preg_replace( '#:\d+$#', '', (string) $value );

	// This removes a trailing dot from a fully qualified domain.
	$value = rtrim( (string) $value, '.' );

	if ( '' === $value || false !== strpos( $value, '*' ) ) {
		return '';
	}

	return $wildcard ? '*.' . $value : $value;
}

/**
 * Parse the newline-separated `allowedDomains` textarea into host patterns.
 *
 * @param mixed $raw The stored value.
 * @return string[]
 */
function sahaj_atlas_parse_allowed_domains( $raw ) {
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return array();
	}

	$entries  = preg_split( '/[\r\n,]+/', $raw );
	$patterns = array();

	foreach ( (array) $entries as $entry ) {
		$host = sahaj_atlas_normalize_host( $entry );

		if ( '' !== $host ) {
			$patterns[] = $host;
		}
	}

	return $patterns;
}

/**
 * The pair of hosts the Atlas server accepts one registered domain at.
 *
 * ⚠ This mirrors `siteHosts()` in SahajCloud (`src/lib/clients/site.ts`). A site served at both
 * `example.org` and `www.example.org` is one site there. A wildcard gets nothing, and `www.local`
 * keeps no twin, because stripping `www.` would leave a bare label, which is another machine.
 *
 * @param string $domain A registered domain, in any shape `sahaj_atlas_normalize_host()` accepts.
 * @return string[]
 */
function sahaj_atlas_site_hosts( $domain ) {
	$host = sahaj_atlas_normalize_host( $domain );

	if ( '' === $host || 0 === strpos( $host, '*.' ) ) {
		return array();
	}

	$twin = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;

	return false !== strpos( $twin, '.' ) ? array( $host, $twin ) : array( $host );
}

/**
 * @param string   $host     A normalized bare host.
 * @param string[] $patterns Normalized patterns.
 * @return bool
 */
function sahaj_atlas_is_host_allowed( $host, $patterns ) {
	if ( '' === $host ) {
		return false;
	}

	foreach ( $patterns as $pattern ) {
		if ( 0 === strpos( $pattern, '*.' ) ) {
			// ⚠ The leading dot stops suffix injection. `evil-example.org` must not match
			// `*.example.org`. The apex itself never matches a wildcard.
			$suffix = substr( $pattern, 1 );

			if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}

			continue;
		}

		if ( $host === $pattern ) {
			return true;
		}
	}

	return false;
}

/**
 * The cache slot a client record lands in, keyed by the key so changing it re-checks.
 *
 * ⚠ Named, like `sahaj_atlas_seo_slot()`, so a lane seeds the slot through this function instead of
 * copying the rule. A hand-written key that drifts sends every seeded lane to the real endpoint.
 *
 * @param string $key The API key.
 * @return string
 */
function sahaj_atlas_client_slot( $key ) {
	return SAHAJ_ATLAS_CHECK_TRANSIENT . '_' . substr( md5( $key ), 0, 12 );
}

/**
 * Read `GET /api/clients/me`, cached.
 *
 * @param bool $force Skip the cache.
 * @return array|WP_Error|null Null when there is no key to try.
 */
function sahaj_atlas_client_record( $force = false ) {
	$key = sahaj_atlas_api_key();

	if ( '' === $key ) {
		return null;
	}

	$slot   = sahaj_atlas_client_slot( $key );
	$cached = $force ? false : get_transient( $slot );

	if ( is_array( $cached ) ) {
		return isset( $cached['error'] )
			? new WP_Error( 'sahaj_atlas_client', (string) $cached['error'] )
			: $cached;
	}

	$response = wp_remote_get(
		SAHAJ_ATLAS_API_ORIGIN . '/api/clients/me?depth=0',
		array(
			'timeout' => 8,
			'headers' => array(
				'Authorization' => 'clients API-Key ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		// A transport failure means a problem with this site's network. It is not a verdict on the
		// key. Do not cache it as a refusal, or a single blip pins "refused" on the panel for five
		// minutes.
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( 200 !== $code ) {
		$message = is_array( $body ) && ! empty( $body['errors'][0]['message'] )
			? (string) $body['errors'][0]['message']
			/* translators: %d: an HTTP status code. */
			: sprintf( __( 'HTTP %d', 'sahaj-atlas' ), $code );

		set_transient( $slot, array( 'error' => $message ), SAHAJ_ATLAS_CHECK_TTL );

		return new WP_Error( 'sahaj_atlas_client', $message );
	}

	// `clients/me` answers `{ user: {...} }`. Older shapes returned the record directly.
	$record = is_array( $body ) && isset( $body['user'] ) && is_array( $body['user'] ) ? $body['user'] : $body;

	if ( ! is_array( $record ) ) {
		$message = __( 'The server sent something unexpected.', 'sahaj-atlas' );

		set_transient( $slot, array( 'error' => $message ), SAHAJ_ATLAS_CHECK_TTL );

		return new WP_Error( 'sahaj_atlas_client', $message );
	}

	set_transient( $slot, $record, SAHAJ_ATLAS_CHECK_TTL );

	return $record;
}
