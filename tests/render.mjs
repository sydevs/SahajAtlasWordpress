/**
 * End-to-end render checks: boot a real WordPress, fetch the Atlas page, and check the markup.
 *
 * The PHP suite (`pnpm test`) covers every decision the plugin makes. This file covers the one
 * thing that suite cannot: whether those decisions add up to a working page, once WordPress, a
 * theme, and core's script loader have all had their say.
 *
 * Both theme kinds run here, because the plugin takes a different code path for each:
 * `register_block_template()` on a block theme, `template_include` on a classic one. The classic
 * path has one specific silent failure mode worth pinning down. `get_header()` on a block theme
 * falls through to `wp-includes/theme-compat/header.php`, which prints a complete second
 * `<!DOCTYPE html><html><head>` with 2010-era markup and no visible error. Counting doctypes is
 * what catches it.
 *
 *   pnpm test:render
 */

import { spawn } from 'node:child_process'
import { readFile, rm } from 'node:fs/promises'
import { setTimeout as sleep } from 'node:timers/promises'
import { blueprintFor } from './versions.mjs'

/**
 * Where `tests/no-network.php` records an outbound request it refused.
 *
 * ⚠ The plugin mount is bidirectional, so a file the instance writes under the plugin directory
 * is readable here — the same channel `tests/bootstrap.php` uses to recover the PHP suite's output.
 */
const NETWORK_LOG = '.test-network.txt'

/** Each theme run uses a fixed port. A failed run then leaves nothing to guess about. */
const RUNS = [
  { theme: 'block', port: 8801, blueprint: 'tests/render-blueprint.json', mounts: [] },
  {
    theme: 'classic',
    port: 8802,
    blueprint: 'tests/render-classic.json',
    mounts: [
      './tests/fixtures/sahaj-classic:/wordpress/wp-content/themes/sahaj-classic',
      './tests/fixtures/mesmerize:/wordpress/wp-content/themes/mesmerize',
      './tests/fixtures/headerless:/wordpress/wp-content/themes/headerless',
    ],
  },
]

const PAGE = '/find-a-class/'
// ⚠ A route the blueprint seeds an answer for. A route it does not seed sends the SEO fetch to the
// live endpoint, which is how this lane called production SahajCloud on every run until #28.
const DEEP = '/find-a-class/nl/amsterdam'
const QUERY_DEEP = '/find-a-class/?atlas=/nl/amsterdam'
const MISSING = '/no-such-page-anywhere/'

let failures = 0

/**
 * @param {string} label
 * @param {boolean} condition
 * @param {string} [detail]
 */
function ok(label, condition, detail = '') {
  if (condition) {
    console.log(`  ok    ${label}`)
    return
  }
  failures += 1
  console.log(`  FAIL  ${label}${detail ? `\n        ${detail}` : ''}`)
}

/**
 * Waits for the Atlas page, not for `/`.
 *
 * ⚠ WordPress answers `/` the moment the server starts, before the blueprint creates the page.
 * So polling `/` reports ready too early, and every assertion then runs against a 404. This cost
 * a debugging round on the classic run. The readiness signal has to be the thing under test.
 *
 * ⚠ Which is why both blueprints create the Atlas page *last*, after the transients. A poll is a
 * real page render: one that lands before the SEO answers are seeded sends the root's fetch to
 * the endpoint for real. Every assertion still passes — seeding wins long before they run — and
 * only the network log remembers, as an intermittent `route=%2F` escape.
 *
 * @param {number} port
 */
async function waitForAtlasPage(port) {
  for (let attempt = 0; attempt < 90; attempt += 1) {
    try {
      const response = await fetch(`http://127.0.0.1:${port}${PAGE}`)
      if (response.status === 200) return true
    } catch {
      // Server not listening yet.
    }
    await sleep(2000)
  }
  return false
}

/**
 * @param {{theme: string, port: number, blueprint: string, mounts: string[]}} run
 */
async function check(run) {
  console.log(`\n${run.theme} theme`)

  const { path: blueprint, php, wp } = blueprintFor(run.blueprint)
  console.log(`  PHP ${php}, WordPress ${wp}`)

  const args = [
    'wp-playground-cli',
    'server',
    '--blueprint',
    blueprint,
    // ⚠ Under @wp-playground/cli 3.1 the blueprint's `preferredVersions` is what pins the
    // runtime (tests/versions.mjs writes them): given a blueprint, `server` ignores these flags,
    // and a blueprint without the key boots the latest WordPress on PHP 8.5 (measured
    // 2026-10-01). The flags stay for a CLI that reverses the precedence.
    '--php',
    php,
    '--wp',
    wp,
    '--mount',
    '.:/wordpress/wp-content/plugins/sahaj-atlas',
    ...run.mounts.flatMap((mount) => ['--mount', mount]),
    '--port',
    String(run.port),
  ]

  await rm(NETWORK_LOG, { force: true })

  const server = spawn('npx', args, { stdio: 'ignore' })

  try {
    if (!(await waitForAtlasPage(run.port))) {
      ok(`${run.theme}: the Atlas page is served`, false, 'timed out waiting for a 200')
      return
    }

    const base = `http://127.0.0.1:${run.port}`
    const html = await (await fetch(base + PAGE)).text()

    ok('exactly one document', (html.match(/<!doctype/gi) ?? []).length === 1)
    ok('exactly one <sahaj-atlas> element', (html.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)
    ok('no site footer', !/site-footer|wp-block-template-part[^"]*footer/.test(html))

    // ── The contained map (SahajAtlasWeb#170) ──────────────────────────────────────────────────
    // The header is safe to render only because the element is sized. An unsized map embed
    // becomes `position: fixed; inset: 0` and paints straight over the header. These two
    // assertions belong together. Either one alone would pass on the broken page.
    ok('the site header renders', run.theme === 'classic' ? html.includes('site-header') : /<header/.test(html))
    ok('the sizing stylesheet is loaded', html.includes('assets/atlas-page.css'))
    ok('and the measurement script', html.includes('assets/atlas-page.js'))

    // ⚠ The element must come after the header in the page flow. A contained map draws wherever
    // its element sits. Printing the element at `wp_body_open`, which the plugin used to do,
    // puts the atlas above the header instead of below it.
    const headerAt = html.search(/<header/)
    const elementAt = html.search(/<sahaj-atlas[\s>]/)

    ok('with the element below the header', headerAt >= 0 && elementAt > headerAt, `header ${headerAt}, element ${elementAt}`)

    // ⚠ And the measurement script below the element, because it measures it. `<head>` has neither
    // the element nor `document.body`, so the first measure finds nothing and the `ResizeObserver`
    // never attaches (#41). `includes/embed.php` carries the rest.
    const scriptAt = html.indexOf('assets/atlas-page.js')

    ok('with the script below both', scriptAt > elementAt, `element ${elementAt}, script ${scriptAt}`)

    // ── Another template renders the page (#39) ────────────────────────────────────────────────
    // The plugin owns the Atlas page's template, but anything can take it: a page builder's canvas
    // template, a theme-builder layout, or a volunteer switching the template back. The theme then
    // renders header, content and footer, and the element belongs in the content area — not after
    // the footer, where the sizing script measures its top at the document's full height and the
    // map computes to nothing. `tests/fixture-template.php` takes the page over the way each theme
    // kind really loses it.
    {
      const response = await fetch(`${base}${PAGE}?sahaj_fixture_template=theme`)
      const taken = await response.text()
      const elementAt = taken.search(/<sahaj-atlas[\s>]/)
      const footerAt = taken.search(/<footer|wp-block-template-part[^"]*footer|site-footer/)

      ok(`${run.theme}: taken over: the page renders`, response.status === 200, `status ${response.status}`)
      ok(`${run.theme}: taken over: with one document and one element`, (taken.match(/<!doctype/gi) ?? []).length === 1 && (taken.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)

      // The fixture only proves it took the page over if the footer the plugin's template omits is
      // back. Without this, every assertion here would pass on the plugin's own template.
      ok(`${run.theme}: taken over: the theme's footer is back`, footerAt >= 0, taken.slice(-300))
      ok(`${run.theme}: taken over: the element is above it`, elementAt >= 0 && elementAt < footerAt, `element ${elementAt}, footer ${footerAt}`)
      ok(`${run.theme}: taken over: printed from the content area`, taken.includes('data-sahaj-atlas-render="content"'), (taken.match(/<sahaj-atlas[^>]*>/) ?? [])[0] ?? 'no element')

      // ⚠ `wpautop()` must not reach it. A `<p>` wrapper adds a margin above and below, and the map
      // is sized to the viewport less its own top — so the margins push its bottom edge, where the
      // mobile drag handle sits, below the fold.
      ok(`${run.theme}: taken over: and not wrapped in a paragraph`, !/<p>\s*<sahaj-atlas/.test(taken))

      // The sizing still applies: the body class and the stylesheet are gated on the page, not on
      // the template.
      ok(`${run.theme}: taken over: still sized`, taken.includes('sahaj-atlas-page') && taken.includes('assets/atlas-page.css'))
    }

    // ── A classic theme with no header.php ─────────────────────────────────────────────────────
    // ⚠ `get_header()` there falls through to core's 2010 theme-compat header: a banner of its own
    // and no viewport tag. The template prints a minimal document instead. Only a rendered page
    // tells the two apart, because `locate_template()` finds the compat file too.
    if (run.theme === 'classic') {
      const response = await fetch(`${base}${PAGE}?sahaj_fixture_theme=headerless`)
      const bare = await response.text()

      ok('headerless: the page renders', response.status === 200, `status ${response.status}`)
      ok('headerless: as one document with one element', (bare.match(/<!doctype/gi) ?? []).length === 1 && (bare.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)
      ok("headerless: not core's theme-compat header", !bare.includes('id="headerimg"'), bare.slice(0, 300))
      ok("headerless: but the template's own minimal document", bare.includes('name="viewport"'), bare.slice(0, 300))
    }

    // ── A hero theme (#36) ─────────────────────────────────────────────────────────────────────
    // Mesmerize prints a hero image in `header.php`, which leaves the atlas too short for the map.
    // `tests/fixture-theme.php`, which only the classic blueprint installs, serves the fixture for
    // this one request. The header assertion proves it did: without it, "no hero" would pass on
    // the plain classic theme.
    if (run.theme === 'classic') {
      const response = await fetch(`${base}${PAGE}?sahaj_fixture_theme=mesmerize`)
      const hero = await response.text()

      ok('mesmerize: the page renders', response.status === 200, `status ${response.status}`)
      ok('mesmerize: as one document with one element', (hero.match(/<!doctype/gi) ?? []).length === 1 && (hero.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)
      ok("mesmerize: under the theme's header", hero.search(/id="page-top"/) >= 0 && hero.search(/<sahaj-atlas[\s>]/) > hero.search(/id="page-top"/))
      ok('mesmerize: the hero-less one', !hero.includes('header-wrapper'))
    }

    // ── A suppressed SEO plugin (#43) ──────────────────────────────────────────────────────────
    // ⚠ Both halves of this failure are only visible from out here. The plugin cannot tell that
    // its `pre_get_document_title` filter ran and then lost, and it cannot tell that silencing
    // the vendor took the page's only `<title>` printer with it. Either way the page returns 200
    // with a full `<head>`, and the route names one title to a crawler and another to a social
    // preview.
    //
    // ⚠ The classic theme, because that is where losing costs the page its `<title>` outright:
    // it declares `title-tag` and prints no title of its own, so core's `_wp_render_title_tag` is
    // the only printer and `tests/fixtures/fake-yoast.php` removes it. A block theme keeps one
    // whatever a vendor removes, since core registers `_block_template_render_title_tag` later,
    // while it resolves the template.
    if (run.theme === 'classic') {
      const vendor = 'Find a class - Example Site'
      const vendorDescription = 'The description Example Site wrote for this page.'

      for (const [label, path, title] of [
        ['the root view', `${PAGE}?sahaj_fixture_seo_plugin=yoast`, 'Free meditation classes near you'],
        [
          'a query-routed deep link',
          `${QUERY_DEEP}&sahaj_fixture_seo_plugin=yoast`,
          'Free meditation classes in Amsterdam',
        ],
      ]) {
        const contested = await (await fetch(base + path, { redirect: 'manual' })).text()
        const titles = contested.match(/<title>[\s\S]*?<\/title>/g) ?? []

        // ⚠ Count first. A page with no `<title>` at all is what the priority fix alone leaves
        // behind, and every assertion phrased as "not the vendor's title" passes on one.
        ok(`yoast, ${label}: exactly one <title>`, titles.length === 1, titles.join(' | ') || 'none')
        ok(`yoast, ${label}: and it is the endpoint's`, new RegExp(`<title>\\s*${title}\\s*</title>`).test(contested), titles[0] ?? 'none')
        ok(`yoast, ${label}: never the SEO plugin's`, !contested.includes(vendor))

        // The rest of the vendor's head block goes with it, or the page describes itself twice.
        ok(`yoast, ${label}: the SEO plugin describes nothing`, !contested.includes(vendorDescription))
        ok(
          `yoast, ${label}: while our own description is there`,
          (contested.match(/<meta name="description"/g) ?? []).length === 1,
          contested.match(/<meta name="description"[^>]*>/)?.[0] ?? 'none',
        )
      }
    }

    // The tag must stay a module: core prints a script module on its own hooks, and the print
    // order this plugin is built around follows from that. `auto.js` runs either way since
    // SahajAtlasWeb#409, so this assertion and `tests/run.php`'s `sahaj_claim_modules()` check are
    // the two guards keeping the plugin off `wp_enqueue_script`.
    const script = html.match(/<script[^>]*src="([^"]*auto\.js[^"]*)"[^>]*>/)

    ok('the loader is enqueued', Boolean(script), html.includes('auto.js') ? 'found, but not as a script src' : 'absent')
    ok('as a module', Boolean(script) && /type="module"/.test(script[0]))

    const src = (script?.[1] ?? '').replace(/&amp;/g, '&')

    ok('carrying the API key', src.includes('key=demo-key-abc'), src)
    ok('claiming path routing', src.includes('routing=path'), src)
    const lang = html.match(/<html[^>]*\blang="([^"]+)"/)?.[1]

    ok('naming the language core printed on <html lang>', Boolean(lang) && new URL(src).searchParams.get('locale') === lang,`${lang} / ${src}`)
    ok('and no version query core would have appended', !src.includes('ver='), src)

    // ── The root view's metadata (SahajCloud#739) ──────────────────────────────────────────────
    // The blueprint seeds the answer, so this exercises the takeover itself: the suppression, the
    // head block, and the crawlable children, without a real API key. Which routes get asked
    // about, and what happens when nothing answers, are the PHP suite's job.
    //
    // ⚠ This page is the one a host links from its own nav, and it had no metadata of its own
    // until #739. Every assertion below reads the page a crawler gets, not the one a browser
    // assembles: the widget replaces these children the moment it boots.
    ok('the root view takes its title from the atlas', /<title>\s*Free meditation classes near you\s*<\/title>/.test(html))
    ok('with a description of its own', html.includes('name="description" content="Find a free meditation class near you."'))
    ok('a canonical of its own', new RegExp(`<link rel="canonical" href="${base}/find-a-class"`).test(html))
    ok('one hreflang row per locale the answer carries', (html.match(/rel="alternate" hreflang=/g) ?? []).length === 2)
    ok('and Open Graph tags', html.includes('property="og:title" content="Free meditation classes near you"'))

    // ⚠ The producer escapes this value for a `<script>` element nothing downstream sanitizes, so
    // the plugin echoes it raw. `esc_html` here would leave a crawler `&quot;`-laden text, and
    // re-encoding would double-escape it — both still render a script tag, so only the payload shows it.
    ok(
      'the JSON-LD is echoed exactly as it arrived',
      html.includes('<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"WebSite","name":"Sahaj Atlas"}]}</script>'),
    )

    ok(
      'and the element carries crawlable content for a visitor with no JavaScript',
      /<sahaj-atlas[^>]*><section><h1>Free meditation classes near you<\/h1><p>Every class is free/.test(html),
    )

    // ⚠ The root is described as the root, never as a region. A gate keyed on "is there a route"
    // rather than on the answer's own `type` would hand the landing page the last deep link's
    // document, and the page would still return 200 with a full `<head>`.
    ok('the root is not described as a region', !html.includes('Weekly Sahaja Yoga meditation classes'))
    ok('and carries exactly one canonical, ours', (html.match(/<link[^>]+rel=["']canonical["'][^>]*>/gi) ?? []).length === 1)

    const deep = await fetch(base + DEEP)
    const deepHtml = await deep.text()

    ok('a deep link is served', deep.status === 200, `status ${deep.status}`)
    ok('by the same page', (deepHtml.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)

    // ── Query routing ──────────────────────────────────────────────────────────────────────────
    // The other half of the same page. A host that cannot path-route stays on `?atlas=` for good,
    // and SahajCloud publishes real canonical URLs for those routes. So the takeover has to run
    // here too. The blueprint seeds the endpoint's answer, exactly as it does for the sitemap.
    //
    // ⚠ Assert on the rendered <head>, never on a status code. A page with generic metadata and a
    // competing canonical returns 200 just as happily as a correct one.
    const queried = await fetch(base + QUERY_DEEP, { redirect: 'manual' })
    const queriedHtml = await queried.text()

    ok('a query-routed deep link is served, not redirected', queried.status === 200, `status ${queried.status}`)

    const canonicals = queriedHtml.match(/<link[^>]+rel=["']canonical["'][^>]*>/gi) ?? []

    ok('with exactly one canonical', canonicals.length === 1, canonicals.join(' | ') || 'none')
    ok('and it is the one the endpoint published', (canonicals[0] ?? '').includes('atlas=/nl/amsterdam'), canonicals[0] ?? 'none')
    ok('carrying the route\'s own title', /<title>[^<]*Free meditation classes in Amsterdam/.test(queriedHtml))
    ok('and its description', queriedHtml.includes('Weekly Sahaja Yoga meditation classes in Amsterdam'))
    ok('and its JSON-LD', queriedHtml.includes('application/ld+json') && queriedHtml.includes('"name":"Amsterdam"'))
    ok('and hreflang, which no SEO plugin emits', (queriedHtml.match(/rel="alternate" hreflang=/g) ?? []).length === 2)

    // The crawlable body content is what a crawler and a no-JavaScript visitor see. The widget
    // replaces it the moment it boots, so nothing else ever renders it.
    ok(
      'with crawlable content inside the element',
      /<sahaj-atlas[^>]*>[\s\S]*?<h1>Amsterdam<\/h1>[\s\S]*?Tuesday evening class/.test(queriedHtml),
      queriedHtml.slice(queriedHtml.search(/<sahaj-atlas[\s>]/), queriedHtml.search(/<sahaj-atlas[\s>]/) + 200),
    )

    // The plugin claims a subtree, not the whole site. If this regresses, every typo on the site
    // becomes the atlas, and the host loses their 404 page.
    const missing = await fetch(base + MISSING)

    ok('an unrelated missing URL still 404s', missing.status === 404, `status ${missing.status}`)

    // ── The sitemap ────────────────────────────────────────────────────────────────────────────
    // The blueprint seeds the cache, so this exercises the serving path: `parse_request`
    // interception, the headers, and the document, all without a real API key. The fetch itself
    // is `wp_remote_get` and a transient. The PHP suite's rules for the answer cover that part.
    const sitemap = await fetch(`${base}/sahaj-atlas-sitemap.xml`)
    const xml = await sitemap.text()

    ok('the sitemap is served', sitemap.status === 200, `status ${sitemap.status}`)
    ok('as XML', (sitemap.headers.get('content-type') ?? '').includes('xml'), sitemap.headers.get('content-type') ?? '')

    // ⚠ A sitemap must never be indexed itself. It is a machine file. One that turns up in
    // search results is a page of raw XML with the site's name on it.
    ok('and not itself indexed', (sitemap.headers.get('x-robots-tag') ?? '').includes('noindex'), sitemap.headers.get('x-robots-tag') ?? '')

    ok('listing the atlas URLs', (xml.match(/<loc>/g) ?? []).length === 2, xml.slice(0, 200))
    ok('with no WordPress page markup in it', !xml.includes('<html') && !xml.includes('<!doctype'), xml.slice(0, 120))

    // ⚠ This is the whole discovery path for the atlas. Nothing on the site links into these
    // routes. A crawler learns they exist here, or not at all.
    const robots = await (await fetch(`${base}/robots.txt`)).text()

    ok('robots.txt points at it', /Sitemap:\s*\S*sahaj-atlas-sitemap\.xml/.test(robots), robots.trim())

    // ── In-content embeds ──────────────────────────────────────────────────────────────────────
    // A shortcode and a block use two different resolution paths.
    // `sahaj_atlas_embed_from_shortcode` scans the raw content. `sahaj_atlas_find_block` walks
    // the parsed block tree. So one working says nothing about the other. Neither path is
    // reachable from the PHP suite, because that suite never renders a post.
    // ⚠ The builder page takes a third: no scan finds its shortcode (`tests/fixture-builder.php`),
    // so the shortcode claims the page as it renders, and the loader is enqueued that late. Only a
    // real page shows that core still prints it — in `<head>` on a block theme, whose template
    // renders before it, and at `wp_footer` on a classic one.
    for (const [kind, slug] of [
      ['shortcode', '/shortcode-host/'],
      ['block', '/block-host/'],
      ['builder', '/builder-host/'],
    ]) {
      const page = await fetch(base + slug)
      const body = await page.text()
      const tag = body.match(/<sahaj-atlas[^>]*>/)
      const loader = (body.match(/<script[^>]*src="([^"]*auto\.js[^"]*)"/) ?? [])[1]?.replace(/&amp;/g, '&') ?? ''

      ok(`${kind}: the page renders`, page.status === 200, `status ${page.status}`)
      ok(`${kind}: exactly one element`, (body.match(/<sahaj-atlas[\s>]/g) ?? []).length === 1)

      // An in-content embed shows the map by default, sized full-width and square by `aspect-ratio`.
      // Unsized, it would cover the window (a map) or collapse to nothing (a list).
      // ⚠ A definite size, never `min-height`. The widget fills its element with `height: 100%`, which
      // needs a definite height to resolve against. `min-height` leaves nothing to fill, so the
      // widget refuses the box and covers the browser window instead. The plugin shipped
      // `min-height` until SahajAtlasWeb#170 wrote this rule down.
      const style = tag?.[0] ?? ''

      ok(`${kind}: the element is sized`, /aspect-ratio:\s*1\/1/.test(style) && /width:\s*100%/.test(style), style || 'no element')
      ok(`${kind}: with a definite height, not min-height`, !/min-height/.test(style), style)
      ok(`${kind}: and display:block, which a custom element needs to take one`, /display:\s*block/.test(style), style)
      ok(`${kind}: the loader asks for the map`, !loader.includes('map=false'), loader)
      ok(`${kind}: and lets the page scroll past it`, loader.includes('gestures=cooperative'), loader)
      ok(`${kind}: and carries the route`, loader.includes('atlas=%2Fgb%2Flondon%2F1204') || loader.includes('atlas=/gb/london/1204'), loader)

      // ⚠ An in-content embed must never claim path routing. The server only serves the subtree
      // under the Atlas page. A deep link from a widget on an article would 404.
      ok(`${kind}: and never claims path routing`, !loader.includes('routing=path'), loader)

      // The surrounding content still has to render. A render callback that swallowed the post
      // would pass every assertion above.
      if (kind === 'shortcode') {
        ok('shortcode: the rest of the content survives', body.includes('Before.') && body.includes('After.'))
      }

      if (kind === 'builder') {
        ok('builder: the page is the builder\'s, not post_content', body.includes('Built.') && !body.includes('Placeholder.'))
      }
    }

    // ── Nothing reached the network ────────────────────────────────────────────────────────────
    // ⚠ Last, because it reports on every request above. Why a silent refusal needs an assertion
    // at all is in `tests/no-network.php` (#28), which also creates the log as it loads — so a
    // missing log means the mu-plugin never loaded, and this lane is back on the real endpoint.
    const escaped = await readFile(NETWORK_LOG, 'utf8').catch(() => null)

    ok(`${run.theme}: the refusal is armed at all`, escaped !== null, 'no log — the mu-plugin never loaded')
    ok(`${run.theme}: no request left the instance`, (escaped ?? '').trim() === '', (escaped ?? '').trim())
  } finally {
    server.kill('SIGTERM')
    await sleep(1500)
  }
}

for (const run of RUNS) {
  await check(run)
}

console.log(`\n${failures} failure(s)`)
process.exit(failures > 0 ? 1 : 0)
