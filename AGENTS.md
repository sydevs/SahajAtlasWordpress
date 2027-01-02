# Sahaj Atlas — WordPress plugin (developer guide)

Guidance for AI agents in this repository, including Claude Code, OpenAI Codex, and Cursor.

> `CLAUDE.md` is a symlink to this file, so every tool reads one guide that cannot drift.
> Claude-only configuration stays under `.claude/`.

This plugin installs the Sahaj Atlas widget — a map of free meditation classes — on a WordPress
site, and makes its pages indexable by search engines.

`docs/implementation-plan.md` has background context this file does not cover. Read it only if
the code and comments do not answer your question.

## Why this plugin exists

WordPress strips `<script>` tags from saved post content through `wp_kses`. This applies to every
role below Administrator, and to every Site Administrator on a multisite network. A plugin's own
output never passes through `wp_kses`, so a plugin is the only reliable way to install the widget.
13 of the 29 known client domains run self-hosted WordPress.

## Who uses it

One non-technical local volunteer manages each site, across 13 national organisations. This fact
drives the whole design:

- The plugin has a diagnostics panel.
- Setup is one button, not a set of instructions.
- Updates run automatically.

## Principles — acceptance criteria, not goals

1. Prefer a WordPress core API over custom code — every custom line is a line someone must
   maintain against a WordPress release they cannot see.
2. Ship no build step: no npm, no webpack, no `node_modules`. See "The block — no build step" in
   the implementation plan.
3. Use no framework, service container, or abstraction layer. The plugin has seven
   responsibilities, listed in the implementation plan — question an eighth.
4. Treat configuration as a cost. The plugin allows six site settings (the API key, the
   Atlas page's description opt-out, where the Atlas page opens, the widget's how-to line,
   shorter lists, and the languages in the map) and two per-embed attributes (`map`, `home`). Add a
   setting only for a use case someone actually hit — #16 is the shape that qualifies, the national
   sites asking to open at their own country is the third, sites asking for a how-to line is the
   fourth, shorter lists, so a visitor can scroll past the atlas, is the fifth (owner, 2026-12-22),
   and the languages in the map, so a site in several gets a language button, is the sixth (owner,
   2026-12-23). The bar does not move because a seventh one would be convenient.
5. Fail loudly to the admin, never to the visitor.
6. Do not reimplement anything the widget already does — routing, translation, layout, errors,
   and reporting are its job.

## Decisions already taken — do not relitigate

`docs/implementation-plan.md` has the full decision table. The load-bearing decisions:

- The plugin owns one atlas page per site, created by a settings-screen button. The volunteer
  does not place a block — 4 of the 9 surveyed sites use a page builder where a block never
  appears.
- In-content embeds are a separate, secondary feature, shipped as a shortcode, a block and a
  Beaver Builder module — the module because one client site builds with it and asked (#63).
  They show the map by default (owner, 2026-10-05). The widget sizes them, so they take no shape:
  `ratio` is gone (owner, 2026-12-02, replacing the 2026-10-06 decision that added it for the
  contained map). They send no `gestures` parameter: since SahajAtlasWeb#592 (which superseded #466)
  the inline map is a still picture a tap expands, so the page always scrolls past it.
  `map="false"` gives the list, a single class, or its registration form.
- The editor shows a static placeholder — the widget cannot upgrade to a live map inside its
  iframe.
- Every embed sends WordPress's own locale as the widget's `locale` (owner, 2026-12-03), so the
  atlas speaks the language WordPress renders the page in, not whatever the theme prints on
  `<html lang>`. A locale with no language to read sends nothing, and `<html lang>` decides. See
  `sahaj_atlas_locale()` in `includes/embed.php`. A site that ticks "Languages in the map" (owner,
  2026-12-23) sends those instead, comma-separated with WordPress's own first when it is one of
  them, and the widget then speaks only those and shows a language button. The SEO head is fetched
  in the first one. See `sahaj_atlas_page_locales()` in `includes/languages.php`.
- The plugin takes over SEO on atlas pages, instead of feeding the site's own SEO plugin. The
  Atlas page's root view is included, by default, with one checkbox to hand it back — the one
  atlas URL a host's own SEO plugin has ever seen.
- The plugin ships as a public repo with GitHub Releases and Plugin Update Checker, since a
  manual zip upload gives no updates at all.
- Multisite is in scope: the plugin uses per-site `get_option`, never `get_site_option`.

## Traps already paid for

Each entry states the trap. The `⚠` comment in the function or file it names carries the full
story. Name the function, never a line number: a line number moves with every edit above it.

1. Use `wp_enqueue_script_module()`, not `wp_enqueue_script()` with `defer`. Core prints a script
   module on its own hooks, and traps 2, 3 and 21 are written against that timing. `defer` is no
   slower, and `auto.js` has run either way since SahajAtlasWeb#409, so neither page speed nor
   syntax separates the two — only the print order does. See `sahaj_atlas_activate()` in
   `includes/embed.php`.
2. Print an explicit `<sahaj-atlas></sahaj-atlas>` element. Core prints script modules in the
   footer on classic themes, and in `<head>` on block themes — but the loader refuses `<head>`.
   Core adopts an existing element wherever it sits, so the script tag's own position no longer
   matters.
3. Print the element in the page flow, right after the header: the atlas opens inline, where its
   element sits. `wp_body_open` would place the atlas above the header.
   Three prints exist, and the first to run wins: the plugin's template, then `the_content` for a
   template this plugin did not supply, then `wp_footer`. The last one lands after the theme's
   footer — so it is a last resort, and diagnostics turns red
   on it rather than reporting the page healthy. A caller that runs `the_content` without rendering
   the page body, `wp_trim_excerpt()` above all, must not spend the one print. See the hook list
   in `sahaj-atlas.php`, and `sahaj_atlas_content_element()` and
   `sahaj_atlas_render_element_fallback()` in `includes/embed.php`.
4. Never size `<sahaj-atlas>`. The widget grows it to what it shows, and overrides a page's height
   with inline `!important` styles (SahajAtlasWeb#466). It leaves `min-height` alone, so a minimum
   of ours would only add blank space under a short view. See `sahaj_atlas_element_markup()` in
   `includes/embed.php`.
5. Keep `<sahaj-atlas>` out of any wrapper of ours with `transform`, `filter` or `contain`. Each
   makes that wrapper the containing block for fixed content, so the widget's expanded map would
   open inside it instead of over the page. See SahajAtlasWeb's `docs/embedding.md`, "The expanded
   map".
6. Never run `wp_kses()` on markup this plugin generates. Its allowlist has no `<sahaj-atlas>`, and
   drops the tag. It once broke the block path silently while the shortcode path stayed fine: back
   when the element carried a style, `safecss_filter_attr()` stripped its `display`. Sanitize only
   content someone else authored — our own markup takes no caller input.
7. Never call `get_header()` on a block theme — it falls through to theme-compat and prints a
   duplicate, 2010-era `<!DOCTYPE html>`. See `templates/atlas-page.php`.
8. `wp_footer()` must fire on the Atlas page: it prints the widget's script module on a classic
   theme. `get_footer()` fires it through the theme's `footer.php`. A theme with no `footer.php`
   would get core's theme-compat footer instead, so the template fires `wp_footer()` itself there.
   See `templates/atlas-page.php`.
9. `redirect_canonical()` 301s deep links back to the page root. Suppress it when the **path**
   route is set, never on every atlas route — the contract publishes `/?p=42&atlas=…` mounts, and
   core's 301 to the pretty permalink is what carries a query-routed visitor to the canonical URL,
   `?atlas=` intact. The reason is not a site-wide cost: `?atlas=` is refused off the Atlas page
   already. See `sahaj_atlas_suppress_canonical_redirect()` in `includes/routing.php`.
10. No translated string may run before `init` (WordPress 6.7) — not at file scope, in an
    activation hook, or on `plugins_loaded`. See the top of `sahaj-atlas.php`.
11. One `_wp_page_template` value serves both theme kinds. Core strips the suffix automatically,
    so do not branch to "fix" it. See `sahaj_atlas_create_page()` in `includes/page.php`.
12. A front-page atlas refuses path routing, or it would turn the host's own 404 page into the
    atlas. See `sahaj_atlas_path_routing_viable()` in `includes/routing.php`, and
    `tests/contract.php`.
13. An empty sitemap must return a 404, never an empty `<urlset>` or an index line. See
    `sahaj_atlas_maybe_serve_sitemap()` in `includes/sitemap.php`, and `tests/sitemap.php`.
14. `allowedDomains` is newline-separated, and a comma separates too — the bug already fixed was
    splitting on commas alone, which read one two-domain client as one impossible domain. An empty
    list allows every origin — the documented default, not a refusal. A bare entry matches that
    host exactly; only a `*.` prefix matches subdomains, and never the apex — where the server
    refuses a wildcard domain outright, this check still matches one. A bare entry also carries
    its www-or-bare twin, which the server accepts the same key at. Mirror
    `normalizeHost()` / `isHostAllowed()` in SahajCloud's `src/plugins/usage/originEnforcement.ts`,
    and `siteHosts()` in its `src/lib/clients/site.ts`, instead of re-deriving them. See
    `sahaj_atlas_check_allowed_domains()`, `sahaj_atlas_site_hosts()` and
    `sahaj_atlas_is_host_allowed()` in `includes/diagnostics.php`, `sahaj_atlas_route_from_input()`
    in `includes/embed.php`, and `tests/domains.php`.
15. Publish sitemap URLs only for this host. A shared key, or a mis-set `canonical.embed`, can add
    a foreign one. The same guard decides whether the root view may take the Atlas page over at
    all: a root answer whose canonical names another domain is a failed fetch, not a tag to drop,
    because `rel_canonical` is gone by the time the tag is printed. A region may canonicalise
    elsewhere. The root may not, and `/` answered with the home region's document is still the root
    (trap 30). See `sahaj_atlas_sitemap_rows()` in `includes/sitemap.php`,
    `sahaj_atlas_seo_boot()` and `sahaj_atlas_seo_root_points_elsewhere()` in `includes/seo.php`,
    and `tests/sitemap.php`.
16. Suppress the host's SEO plugin only after a successful fetch. Suppressing first, then finding
    the endpoint unreachable, leaves the page with no metadata at all — worse than leaving the
    original, generic metadata in place.
17. `sahaj_atlas_current_route()` answers for both routing shapes, so everything keyed on it —
    the SEO takeover, the `<title>` filter, the JSON-LD, the crawlable body — follows a
    query-routed deep link too. Reading `?atlas=` stays gated on the Atlas page: the parameter is
    one anyone can append to any URL on the site, and an ungated read would let an arbitrary page
    claim an atlas route's canonical. See `sahaj_atlas_query_route()` in `includes/routing.php`.
18. A bare view route, such as `/search` or `/calendar`, is a view of the atlas root, and the
    endpoint answers it with the root document — or, for a client with a home region, with that
    region's document, whose canonical is the Atlas page itself. Decide that from the answer: `type`
    is `root`, or its `route` is the home view (`sahaj_atlas_route_is_home()`). Never keep a copy of that segment list here; it
    drifts the day a view is added upstream, the same reason `sahaj_atlas_locale()` keeps no copy of
    the locale list. See `sahaj_atlas_seo_boot()` in `includes/seo.php`.
19. An empty route on the Atlas page is the root view, not "no route". That includes a `?atlas=`
    the sanitiser refused, which falls back to the root rather than to nothing — the page is the
    root view either way, and the refused value must reach neither the endpoint nor the canonical.
    See `sahaj_atlas_seo_boot()` in `includes/seo.php`, and `tests/seo.php`.
20. A non-empty `pre_get_document_title` return short-circuits `wp_get_document_title()` before
    every sanitising step below it — core's own `esc_html()` included — and
    `_wp_render_title_tag()` echoes the result raw. Escape inside the filter, or nothing does.
    See `sahaj_atlas_seo_title()` in `includes/seo.php`.
21. Enqueue `assets/atlas-page.js` in the footer. `<head>` has neither the element it measures nor
    `document.body`, so both the first measure and the observer are lost there — silently. See
    `sahaj_atlas_enqueue_page_assets()` in `includes/embed.php`, and `start()` in
    `assets/atlas-page.js`.
22. A header the theme takes out of flow occupies nothing for the element's own top to measure, so
    `assets/atlas-page.js` measures that header and writes a top margin that clears it (#40). The
    offset walks to its answer over several frames, and asks for them itself — no resize event
    fires for a margin it wrote, and the body observer is not guaranteed to be attached. Two bounds
    are load-bearing. The offset is clamped, or a theme that refuses the margin spins the
    measurement loop forever. And a header reaching past half the screen is refused outright: a
    `position: fixed; bottom: 0` toolbar is not a bar across the top. A header element with no
    height of its own is read through the out-of-flow bar inside it, as Astra prints one. See
    `assets/atlas-page.css`, and `coveredTo()`, `barInside()` and `measure()` in
    `assets/atlas-page.js`.
23. Owning `<title>` takes a priority *and* a printer. Yoast registers
    `pre_get_document_title` at 15, with a callback that takes no argument and so discards
    whatever ran before it — any priority below the highest vendor's loses. It also removes core's
    three title printers and emits `<title>` from its own `wpseo_head` presenter, so silencing
    that presenter leaves a classic theme with no `<title>` element at all. Both halves are
    invisible from inside this plugin: the page returns 200 with a full `<head>` either way. See
    `sahaj_atlas_seo_boot()` and `sahaj_atlas_seo_suppress_others()` in `includes/seo.php`, and
    `tests/fixtures/fake-yoast.php`.
24. Wrapping a string in `__()` delivers nothing on its own. Three separate pieces have to be in
    place before any locale sees a translation, and none of them implies the others. `Domain Path`
    is a hint to tooling and loads nothing. `load_plugin_textdomain()` is what makes the registry
    look inside the plugin at all — without it only `WP_LANG_DIR/plugins/` is searched, where a
    wordpress.org language pack would land, and this plugin ships from GitHub Releases.
    `wp_set_script_translations()` covers a second, independent reader: `wp.i18n` reads a `.json`
    keyed on an md5 of the script's path, never the `.mo`. Each piece fails silently in English.
    See `sahaj_atlas_load_textdomain()` in `sahaj-atlas.php`, `sahaj_atlas_register_block()` in
    `includes/embed.php`, and `tests/i18n.php`.
25. The sitemap's address follows the permalink shape, and two shapes break it. An `index.php`
    structure needs the prefix core keeps in `$wp_rewrite->root`, and cannot publish a `Sitemap:`
    line at all, so the sitemap-discovery check warns and names the line to paste. A plain
    structure can serve nothing,
    so both index entries and the `robots.txt` line are withheld — `/?robots=1` reaches that filter
    with no rewrite rules, so it needs the guard too. The serve guard still needs none. Keep one
    composer, and one `sahaj_atlas_sitemap_is_servable()` beside it — anything that spells either
    answer a second time is free to disagree with it. See `sahaj_atlas_sitemap_url()`,
    `sahaj_atlas_sitemap_is_servable()`, `sahaj_atlas_robots_txt()` and
    `sahaj_atlas_sitemap_index_entry()` in `includes/sitemap.php`, and
    `sahaj_atlas_check_sitemap_discovery()` in `includes/diagnostics.php`.
26. A Beaver Builder module must set `'editor_export' => false`. On publish, Beaver Builder renders
    every exportable module into `post_content`, which leaves a second element beside any
    shortcode, and the widget refuses the second one. See `editor_export` in
    `modules/sahaj-atlas/sahaj-atlas.php`.
27. A theme's banner image stays on the Atlas page (owner, 2026-12-01). Only a page-title strip
    goes, through the theme's own switch. Never hide a banner to make room for the atlas. See
    `sahaj_atlas_quiet_theme_bands()` in `includes/page.php`.
28. The resolve on `template_redirect` sees only `post_content` and our own Beaver Builder module.
    A shortcode in a builder's text module, Elementor's shortcode widget, a sidebar or a
    theme-builder template renders all the same, so it claims the page as it renders — but only on
    a request that resolved nothing, and only while core's script-module print is still ahead.
    See `sahaj_atlas_claim_embed()` in `includes/embed.php`, and `sahaj_atlas_render_embed()` in
    `includes/shortcode.php`.
29. A request carries a path route percent-encoded, while a slug keeps its native letters, so one
    decode on the way in and one encode on the way out are the whole rule — and each has exactly
    one home. Decode through `sahaj_atlas_decode_route_path()`, **both sides of every compare**:
    `get_permalink()` spells a non-ASCII page slug in hex, a pasted address may carry it raw or in
    the other hex case, and a byte-wise `strpos()` of the two misses with nothing to show for it.
    Encode through `sahaj_atlas_encode_url()`, which starts below the authority — a non-ASCII host
    is an IDN, and only punycode spells one. That encode is not dead weight: the root view's
    canonical is `origin . mount` from the client record, composed with no `encodeURI`, and
    `esc_url()` publishes bytes ≥ 0x80 untouched. See `sahaj_atlas_parse_request()` and
    `sahaj_atlas_encode_url()` in `includes/routing.php`, `sahaj_atlas_route_from_input()` in
    `includes/embed.php`, and `tests/start.php`.
30. The Atlas page shows a home view L (owner, 2026-12-09): the start route, else the
    client's home region. The script is sent `home=`, never `atlas=` (its deprecated alias); the
    shortcode's `atlas` attribute is kept as an alias, and `home` wins. L is shown at the mount page with no rewrite, its SEO, canonical and
    sitemap row are the page's, and the spelled-out address (`{mount}{L}`, `?atlas={L}`) 301s to the
    bare mount. The world list is the reserved route `/world`. Both SahajCloud requests send the
    start route as `home`, so SahajCloud composes the page's canonical, hreflang, sitemap row and
    `/world` itself, and nothing here rewrites an answer (#117). `home` is sent empty with no start
    route (owner, 2026-12-11), which tells SahajCloud the page names none — leaving it out would
    keep a cleared start route answering until SahajCloud next verifies the page. The 301 reads L as
    the start route, or with none as the route of SahajCloud's answer for `/` — never a root
    document, a failed answer or another site's canonical. See `sahaj_atlas_route_is_home()` and
    `sahaj_atlas_home_redirect_target()` in `includes/routing.php`, `sahaj_atlas_client_args()` in
    `includes/seo.php`, and `tests/home.php`.
31. The page says where its routes start. With `routing=path` the script always carries `base`, the
    page's own path (decoded, no trailing slash), and the widget reads the prefix from nowhere else —
    it no longer comes from the client record's `canonical.embed` (sydevs/SahajAtlasWeb#667). Every
    SEO request names the page asking as `page`, its bare address, which is how SahajCloud knows
    which view that page's bare address shows; the answer is cached per page. A Polylang or WPML
    translation of the Atlas page is the atlas in its language, not a duplicate: it routes under its
    own address, sends its own `base` and `page`, and is no stray. Its hreflang rows are
    SahajCloud's, each language's own page — never a `?locale=` copy of this one. See
    `sahaj_atlas_page_ids()` and `sahaj_atlas_current_page_id()` in `includes/page.php`,
    `sahaj_atlas_request_base()`, `sahaj_atlas_page_base()` and `sahaj_atlas_page_url()` in
    `includes/routing.php`, and the translation group in `tests/run.php`.

    Each such page also names its siblings, as the script's `alternates`
    (sydevs/SahajAtlasWeb#691), so SahajCloud finds a translated map page before anyone opens it —
    the translation plugin is the only source here that knows one that early, and the page's own
    hreflang rows are SahajCloud's answer, which names only pages it already knows. The language is
    each plugin's own spelling for hreflang, Polylang's locale and WPML's language code, through
    `sahaj_atlas_locale_tag()`, the rule `locale=` takes too; the address is that page's
    permalink, trailing slash and all, which is how the page itself reports — never
    `sahaj_atlas_page_url()`, whose bare spelling the report endpoint keys as a second page. The
    separators go in raw, because `add_query_arg()` adds no encoding and `rawurlencode_deep()` is
    the one encode the value takes. The Atlas page is named only while it is published, which that
    list filters for every page but it. See `sahaj_atlas_page_translations()` in
    `includes/page.php`, and `sahaj_atlas_script_url()` in `includes/embed.php`.
32. One list of languages serves the script and the SEO head. With languages ticked, the widget
    opens in the first one the script lists, so the head is fetched in it and cached under it.
    `sahaj_atlas_locale()` for either would describe a language the map is not showing, with a
    full `<head>` and a 200 either way. Only the settings screen reads SahajCloud's list of
    published languages: a visitor's page is built from what the site ticked and never waits on
    it. See `sahaj_atlas_page_locales()` and `sahaj_atlas_published_locales()` in
    `includes/languages.php`, `sahaj_atlas_seo_locale()` in `includes/seo.php`, and the languages
    groups in `tests/run.php`, `tests/seo.php` and `tests/languages.php`.
33. A languages row with no list still prints the saved languages, ticked. An unticked box posts
    nothing, so a row that printed none would hand the sanitizer `null`, and saving any other
    setting would quietly untick every language. See `sahaj_atlas_locales_row()` and
    `sahaj_atlas_sanitize_locales()` in `includes/settings.php`, which holds every setting's row
    and sanitizer; `includes/languages.php` holds the list the script and the head read.

## Sitemaps

Sitemaps ship (SahajCloud#651 supplied the endpoint that #650 requested). The plugin serves one
sitemap file, `/sahaj-atlas-sitemap.xml`, instead of four SEO-plugin adapters we mostly cannot
test — untested integration code tends to look correct and fail live. Each SEO system just points
at our file. `robots.txt` is the load-bearing line, read by every crawler regardless of which SEO
plugin runs. The Yoast and Rank Math index entries are only a convenience.

Load-bearing, and not always writable. Core serves a virtual `robots.txt` only with rewriting on
and WordPress at the domain root, and never over a real file. The sitemap-discovery check names
each case
and the line to paste; the ⚠ on `sahaj_atlas_robots_txt()` is the pointer back.

## Testing

Every lane but Measure boots PHP on `@wp-playground/cli` (PHP in WebAssembly), which needs no
Docker and no system PHP. The browser lane then drives Chromium against it. The Measure lane runs
the one shipped script in plain node.

| Lane | Command | Covers |
| --- | --- | --- |
| Syntax | `pnpm lint` | `token_get_all(…, TOKEN_PARSE)` over every PHP file, at the PHP floor |
| Measure | `pnpm test:measure` | `assets/atlas-page.js`'s header arithmetic, against a stubbed geometry |
| Behaviour | `pnpm test` | The behaviour suite, in a booted WordPress at the floor |
| Render | `pnpm test:render` | Real HTTP requests against a real server, per theme kind |
| Zip | `pnpm test:zip <zip>` | The built release zip, unzipped and mounted in place of the source tree (`tests/zip.mjs`). Catches a file `.distignore` wrongly leaves out. CI runs it on the zip `package.sh` builds; locally, build one first (`.github/scripts/package.sh . build`, needs PHP). Not in `pnpm test:all`. |
| Browser | `pnpm test:browser` | The production widget in Chromium, in every free theme the fleet runs, plus page builders and hostile conditions. Runs in CI (`.github/workflows/browser.yml`, sharded) on a PR that touches a file shaping the embed, and on demand; never a required check, and skipped visibly without the `SAHAJ_ATLAS_TEST_KEY` repo secret. Needs the network, `SAHAJ_ATLAS_TEST_KEY` (the "Sahaj Atlas (Local Test Key)" client's key, from a SahajCloud admin) in `.env.claude.local`, and Chromium (`pnpm exec playwright-core install chromium`, again after every `playwright-core` bump — the version pins a browser build, and `pnpm install` downloads none). `--only <cell,…>` runs a subset, `--shard k/n` runs every n-th cell, `--list` names them. Each cell prints its seconds, and a hung cell fails. `SAHAJ_ATLAS_WIDGET_FROM=<preview origin>` judges a SahajAtlasWeb PR's Cloudflare preview instead of production. |

`pnpm test` and `pnpm test:render` boot the floor — `Requires at least` and `Requires PHP` in the
`sahaj-atlas.php` header — unless `SAHAJ_ATLAS_PHP` and `SAHAJ_ATLAS_WP` say otherwise
(`SAHAJ_ATLAS_PHP=8.3 SAHAJ_ATLAS_WP=latest pnpm test`).
CI runs both: the floor job ("Lint & test", required), and "Tests (current PHP and WordPress)",
which boots PHP 8.3 on WordPress `latest`, so a new core release shows up on the next pull request.
That job is not required. A pull request touching only Markdown, `docs/`, `.claude/` or
`.vscode/` skips every suite in both jobs. **None of the test suites runs on a schedule.** Only the
`workflow-state.yml` residue sweeper does. The suite also fails on any PHP deprecation, warning or
notice raised from the plugin's own files.

`pnpm test:all` runs the first four. The browser lane is the one that sees what a theme's CSS,
the sizing script and the widget do to the page once a browser runs it, which is where every
live defect so far has been (#36, SahajAtlasWeb#235, SahajAtlasWeb#236). It prints three verdicts: `FAIL`
is the plugin's, and fails the run; `WIDGET` is a finding about the production widget, SahajAtlasWeb's to
settle — check its open tickets before filing; `KNOWN` is a fit check in a cell whose exposure is already ticketed. Invariants —
the page is served, PHP never reaches SahajCloud — fail in every cell. Screenshots land in
`tests/screenshots/`, gitignored.

A new assertion is not finished until it has failed once. Reintroduce the real defect, watch it
fail, then restore the fix. This step matters: the first version of `tests/lint.php` passed every
file, including broken ones, and three early render assertions passed against a 404 page.

More traps apply here. Their inline `⚠` comments carry the full detail.

- Run one lane at a time. `pnpm test` deletes `.test-network.txt`, the log every lane's
  no-network assertion reads, so a lane running beside it fails that assertion for no reason.
- Every lane refuses outbound HTTP by default, through an mu-plugin each blueprint writes. A lane
  that needs an answer stubs it or seeds the transient; an unstubbed call is recorded and fails the
  run. Never reach the real endpoint to make a lane pass. A request to the instance's own host is
  let through, and is not a way out of it — the diagnostics loopback check reads this server's own
  Atlas page. See tests/no-network.php. The browser lane is the exception for the **browser** only:
  the theme comes from wordpress.org and the widget from production, while PHP stays offline and
  the cell's last assertion proves it. See tests/browser.mjs.

Traps that bind only while writing or changing a test live in `tests/AGENTS.md`.

## Where the truth lives

| | |
| --- | --- |
| Host-facing widget contract | `docs/embedding.md` in sydevs/SahajAtlasWeb — the source of truth |
| What changes for hosts | `CHANGELOG.md` in SahajAtlasWeb |
| Loader behaviour | `src/loader/index.ts` in SahajAtlasWeb |
| Sizing and the too-small rule | `docs/embedding.md`, "Sizing the element", in SahajAtlasWeb |
| SEO endpoint | `GET /api/atlas/seo` — SahajCloud PR #646, response types in `src/endpoints/responseTypes.ts` |
| Sitemap enumeration | `GET /api/atlas/sitemap` — SahajCloud PR #651 |
| Published languages | `GET /api/globals/sy-atlas-config`, field `availableLocales` — `src/globals/SahajAtlasConfig/SahajAtlasConfig.ts` in SahajCloud |
| Shared URL contract | `src/lib/atlas/atlas-url-contract.json` in sydevs/SahajCloud — public, CI diffs the raw file, no token needed |

Ask, do not guess, when these docs and the code disagree. The code is what ships.

## Conventions

- The plugin slug is `sahaj-atlas`, byte-identical in three places: the release zip's top-level
  directory, the installed folder, and Plugin Update Checker's third argument. Confirmed free on
  wordpress.org as of 2026-08-25.
- Every release attaches the zip twice: `sahaj-atlas-<version>.zip` and `sahaj-atlas.zip`. The
  second is the permanent download link, `releases/latest/download/sahaj-atlas.zip`, that README.md,
  readme.txt and SahajCloud's Install tab (SahajCloud#1058,
  `src/components/admin/InstallGuide/steps.ts`) give volunteers. Rename or drop it and that link
  404s for every new install.
- **A `.po` file is the only translation anyone commits.**
- Pass every value reaching markup through the escape its sink wants: `esc_attr()` for an
  attribute, `esc_url()` for a URL, `esc_html()` for text — the `<title>` element included. The one
  exception is the SEO endpoint's `jsonLd` value, already escaped on arrival — echo it raw, never
  re-encode it.
- **Merging a version bump to `main` is the release.** Change the version only in a release PR,
  and never push a tag to cut one.
- Every site already running a release that carries `sahaj_atlas_force_auto_update()` installs the
  next one by itself at its next update check; there is no hold. A site on an older release takes
  one update by hand first. The plugin forces WordPress's automatic updates on for itself (owner,
  2026-12-13); the ⚠ on that function in `includes/updates.php` says why, and check 9 in
  `includes/diagnostics.php` is the row that turns red where core still refuses to install. CI
  boots the built zip (`pnpm test:zip`) before merge, and `docs/releasing.md` carries the rollback
  procedure.
