=== Sahaj Atlas ===
Contributors: sydevs
Tags: meditation, map, events, classes
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add the Sahaj Atlas — a searchable map of free meditation classes — to your WordPress site.

== Description ==

This plugin embeds the Sahaj Atlas: a searchable map and directory of free meditation classes,
with pages for each country, city, venue, and class.

It creates and maintains one "Find a class" page for you. You do not need to paste any code.

**You need an API key.** Ask the Sahaj Atlas maintainers for one. The key is free, not secret,
and covers your whole site.

= What it adds to your site =

* One Atlas page, created from the plugin's settings screen. It shows your site's header, the
  atlas, and your site's footer.
* A shortcode and a block. Use them to show the map, a list, one class, or its registration form,
  inside your own pages. Visitors scroll past the map like the rest of the page.
* A title and description for your Atlas page, written by Sahaj Atlas in each visitor's own
  language. One checkbox on the settings screen hands that back to your own SEO plugin.
* A status panel. It shows whether your key works and whether setup is correct.
* A sitemap of every atlas page, listed in your `robots.txt` file, so search engines can find
  them.

= Services this plugin uses =

This plugin connects to the Sahaj Atlas service, operated by Sahaja Yoga International. When
visitors use the atlas, their browsers contact:

* `sahajatlas.com` — the atlas widget and its translations.
* `cloud.sydevelopers.com` — class and location data.

Your server also contacts `cloud.sydevelopers.com` to read page metadata. Full details of every
request are documented at
https://github.com/sydevs/SahajAtlasWeb/blob/main/docs/embedding.md

== Installation ==

⚠ **If your site already shows the Sahaj Atlas** — an old embed, an iframe, or a pasted script —
**remove it first.** Two atlases on one page will not work.

1. Download https://github.com/sydevs/SahajAtlasWordpress/releases/latest/download/sahaj-atlas.zip
   — the link always gives the newest version. Do **not** use "Source code (zip)".
2. In WordPress, go to Plugins → Add New Plugin → Upload Plugin. Choose the file, and install it.
3. Activate the plugin.
4. Go to Settings → Sahaj Atlas. Paste your API key, and press "Create the Atlas page".
5. Add the new page to your site's menu.

== Frequently Asked Questions ==

= Where do I get an API key? =

Ask the Sahaj Atlas maintainers. They issue one key per site by hand.

= The page is blank / the map does not appear =

Open Settings → Sahaj Atlas. The status panel names the problem.

= What are "clean URLs"? =

With clean URLs on, a city link looks like `yoursite.org/find-a-class/gb/london` — easy for
search engines to index and visitors to share. Off, the same page is
`yoursite.org/find-a-class/?atlas=/gb/london`, which still works but is harder to share.

Clean URLs need two things: a permalink setting other than "Plain", and your page's address on
file with the Sahaj Atlas maintainers. The status panel names what is missing and shows the
address to send.

= Can the atlas be my site's front page? =

Not with clean URLs on. The atlas would then have to answer every address on your site, including
addresses that should show "not found". Give the atlas its own page, and link to it from your
menu.

= My SEO plugin's description for the Atlas page stopped showing =

That is Sahaj Atlas describing the page instead, in each visitor's own language. It does this for
your Atlas page and for every country, city and class page under it.

To keep your own description for the Atlas page, tick "Use my SEO plugin's description instead"
under Settings → Sahaj Atlas. Country, city and class pages stay with Sahaj Atlas either way —
your SEO plugin has never seen those addresses, and would describe every one of them as your
Atlas page.

= Search engines are not finding my atlas pages =

Nothing on your site links into the atlas, so a sitemap is the only way a search engine learns
those pages exist. The plugin publishes one and adds a `Sitemap:` line to your `robots.txt`.

WordPress can only write that line when your permalinks are not set to "Plain" and WordPress runs
at the top level of your domain. If it runs in a subfolder, or your site has a real `robots.txt`
file, WordPress never writes the line and nothing says so.

The status panel's "Sitemap" row names which of those applies, and shows the exact address or line
you need. Where there is a line to paste, paste it at the end of the `robots.txt` file at the top
of your domain — the one at `yoursite.org/robots.txt`, not one inside the subfolder. Search
engines read no other. If your site is one of a network, there is no such file to edit: submit the
address the row shows to Google Search Console and Bing Webmaster Tools instead.

= My theme's page title is missing on the Atlas page =

On that page only, and on purpose: the plugin asks your theme to leave its page-title strip out,
using the theme's own switch for it. A theme with no such switch keeps its page title. Your header
image, logo and menu stay, and every other page on your site is untouched.

= I use Elementor / WPBakery / Beaver Builder =

That is fine, and there is nothing to set up. The Atlas page does not use a page builder.

If your builder renders the Atlas page with its own template, the map appears in the page's content
area instead, with your site's footer below it. Nothing to change. The `[sahaj_atlas]` shortcode is
for your other pages — the map, a list, a single class or its registration form — and is not
needed on the Atlas page.

Beaver Builder has a module of its own. Add a module to any page and pick "Sahaj Atlas", in its own
group in the module panel. Its three settings match the shortcode's: where it opens, whether to
show the map, and its languages. Inside the builder you see a placeholder instead of the map; save the
page and view it to see the atlas. Every other builder uses the shortcode.

= Can the Atlas page open at my country? =

Yes: set its home view. Find your country or city on sahajatlas.com, copy the address from your browser (for example
`https://sahajatlas.com/gb`), and paste it into "Starting place" under Settings → Sahaj
Atlas. The plugin checks the address when you save. Visitors can still move anywhere in the atlas.
Your Atlas page's own address becomes that place's address, and an old link spelling the place out
redirects to it. The world list moves to `/world` below your Atlas page.

The shortcode takes the same address: `[sahaj_atlas home="https://sahajatlas.com/gb"]`.

Settings → Sahaj Atlas names where the map rendered. If that row is red, send it to the Sahaj Atlas
maintainers.

= Can visitors be told how to use the atlas? =

Yes: tick "Introduction" under Settings → Sahaj Atlas and save. A short line then appears under the
atlas title, telling visitors how to search. Sahaj Atlas writes it, in each visitor's own language,
so there is nothing for you to translate. Untick the box and save to take it away. It is off until
you tick it, so an upgrade changes no page.

= Can visitors scroll past a long list to the rest of my page? =

Yes: tick "Shorter lists" under Settings → Sahaj Atlas and save. A long list of places or classes
then starts at part of the screen, with a "Show more" button; one press opens every list for the
rest of the visit. Untick the box and save to show whole lists again. It is off until you tick it,
so an upgrade changes no page.

= Can visitors choose the atlas's language? =

Yes. The atlas speaks the language of the page it is on. Tick "Also offer the atlas in
English on every page" under Settings → Sahaj Atlas and save, and a page in any other language gets a language button that
switches its atlas to English. It is off until you tick it, so an upgrade changes no page.

To offer other languages in one atlas inside a page, list their codes:
`[sahaj_atlas locale="de,fr,it"]`, or "Languages" in the block's or the Beaver Builder module's
settings. That list replaces the setting for that atlas. A visitor's choice lasts until they leave
the page.

== Changelog ==

= 0.7.0 =
* New: "Languages" (Settings → Sahaj Atlas). Tick "Also offer the atlas in English on every page",
  and a page in another language gets a language button, so its visitors can switch the atlas to
  English.
* New: choose the languages of one atlas inside a page, with "Languages" in the block's or the
  Beaver Builder module's settings, or `[sahaj_atlas locale="de,fr,it"]` as a shortcode.
* New: if Polylang or WPML translates your Atlas page, Sahaj Atlas now learns about the page in every
  language at once, without waiting for a visitor to open each one.
* Changed: while you edit a page, the block and the Beaver Builder module now show a blurred
  picture of the atlas, marked as a placeholder. Your visitors see the real one, as before.

= 0.6.0 =
* New: "Introduction" (Settings → Sahaj Atlas). Tick it to show a short line under the atlas
  title telling visitors how to search, in each visitor's own language.
* New: "Shorter lists" (Settings → Sahaj Atlas). Tick it to start long lists of places and
  classes at part of the screen's height, with a "Show more" button, so visitors can scroll past
  the atlas to the rest of your page.
* Changed: plainer names for the other settings. "Atlas page opens at" is now "Starting place",
  and the page description checkbox reads "Use my SEO plugin's description instead".

= 0.5.1 =
* Changed: the plugin now installs each new version by itself, within a day of its release. You no
  longer need to switch on automatic updates for it on the Plugins screen.
* New: an "Updates" row in the Status panel (Settings → Sahaj Atlas). It turns red when WordPress
  cannot install a new version on your site by itself, and says what to do.

= 0.5.0 =
* Changed: when "Atlas page opens at" is set, your Atlas page's own address now shows that place.
  The address no longer changes when the page loads, and an old link that spells the place out
  redirects to your Atlas page. The whole world list is at `/world` below your Atlas page.
* Changed: each translation of your Atlas page (Polylang or WPML) is its own map page. Classes
  and places open under the translation's address, in that language.
* Changed: search engines are told each language's own map page, so a visitor searching in their
  language is sent to the page in that language.
* Changed: the shortcode takes the place as `home`, for example
  `[sahaj_atlas home="https://sahajatlas.com/gb"]`. The old `atlas` spelling still works.

= 0.4.1 =
* Fixed: on a theme whose menu bar stays fixed at the top of the screen, such as some Astra sites,
  the Atlas page now starts below that bar. The bar covered the atlas's heading, and sometimes the
  buttons above the map, so the page looked as if it were already scrolled down.
* Fixed: the status panel under Settings → Sahaj Atlas no longer reports a problem with your
  domain when your site is registered as "example.org" and opens at "www.example.org", or the
  other way round. The map already worked there. An address pasted into "Atlas page opens at"
  with either spelling is now kept too.

= 0.4.0 =
* Changed: the atlas now sizes itself. On the Atlas page and in your own pages it is as tall as
  what it shows, visitors scroll past the map like the rest of the page, and tapping the map opens
  the full map. The "Shape" setting on the block, shortcode and Beaver Builder module is gone,
  since the atlas decides its own height. An existing embed keeps working and ignores it.
* Changed: the Atlas page keeps your theme's header image and ends with your site's footer, like
  your other pages.
* Changed: the atlas shows in the language WordPress shows your site in, even where your theme
  labels its pages with a different language.

= 0.3.6 =
* Fixed: map pages for places whose names use letters beyond plain English — "Oberösterreich",
  "София", "João Pessoa" — now open at their own address, with the right title and description
  for search engines, and appear correctly in the sitemap. Those places' addresses now keep the
  name's own letters instead of a plain-English spelling.

= 0.3.5 =
* Fixed: the status panel under Settings → Sahaj Atlas now says each row's verdict in words —
  "Passed", "Needs attention", "Failed" or "Not checked yet". Each row showed only a tick, an
  exclamation mark or a dash, which a screen reader does not read out, so someone using one heard
  the check's name and no verdict. The panel looks exactly as it did.

= 0.3.4 =
* Fixed: a site whose language is Dutch, German, Italian or the like now gives search engines that
  language's title and description. It was handed the English ones. A few languages still get
  English, including any WordPress lists as a variant, such as "German (Formal)".
* Fixed: a link copied from the map, which remembers where the map was pointing, now carries the
  atlas title and description. Those pages fell back to your site's generic ones.
* Fixed: an update offered in WordPress now always installs the plugin's own zip. It could install
  GitHub's source copy instead, which lands beside this plugin as a second one, and the two then
  refuse each other's map.

= 0.3.3 =
* Fixed: the `[sahaj_atlas]` shortcode now works inside a page builder's own modules — a Beaver
  Builder text module, Elementor's shortcode widget, and others — and in widgets. Before, the map
  did not appear there, and an editor saw "another one on this page came first" on a page with
  no other atlas.
* Fixed: when the shortcode cannot show an atlas, the message an editor sees now says why: another
  atlas is already on the page, or the shortcode is on a list of posts rather than a page or post.

= 0.3.2 =
* New: Beaver Builder has a Sahaj Atlas module. Add a module to any page and pick "Sahaj Atlas",
  in its own group in the module panel. Its three settings match the shortcode's: where it opens,
  whether to show the map, and the shape. Inside the builder you see a placeholder; save the page
  and view it to see the atlas.
* Fixed: on a page built with Beaver Builder, the plugin now reads the page's Beaver Builder
  layout. Before, a block or shortcode left behind by a page's conversion to Beaver Builder could
  leave the page loading the atlas and showing nothing.

= 0.3.1 =
* Fixed: the map in the `[sahaj_atlas]` shortcode and the Sahaj Atlas block is now square. 0.3.0
  made it three wide for every four tall, which was too tall on most pages.
* New: choose the map's shape with `ratio`, width to height — for example
  `[sahaj_atlas ratio="16:9"]`, or "Shape" in the block's settings. Leave it out for a square.

= 0.3.0 =
* The Atlas page now renders the map even when a page builder or another template takes the page
  over. The map then sits in the page's content area, with your site's footer below it.
* The status panel gained three rows. One shows which part of your page printed the map. One
  checks that the map's script tag reached the page unchanged. One shows how search engines find
  the atlas sitemap, and gives the line to add to your `robots.txt` file when the plugin cannot.
* New setting: "Atlas page opens at", under Settings → Sahaj Atlas. Paste the address of your
  country or city from sahajatlas.com, and your Atlas page opens there. The plugin checks the
  address when you save.
* Changed: the `[sahaj_atlas]` shortcode and the Sahaj Atlas block now show the map unless you add
  `map="false"`. The map takes the full width of its column, three wide for every four tall, and
  visitors scroll past it like the rest of the page — the map moves with two fingers, or with Ctrl
  (⌘ on a Mac) held while scrolling. Both also accept an address pasted from sahajatlas.com.
* The plugin can now load translations of its settings screen. Translators can start from the
  template file shipped in `languages/`. No translation ships yet.
* Fixed: on the Esotera, Fluida, OceanWP and Seva Lite themes, the Atlas page leaves out the
  theme's header image or page-title band, using the theme's own switch for it. The full map now
  fits instead of a single "Find a class near you" button. Your logo and menu stay.
* Fixed: when a theme's header is fixed to the top of the screen, it no longer covers the map,
  the search box or the top of the side panel.
* Fixed: when a cookie banner, a late-loading logo or a wrapping menu makes the header taller, the
  map now shrinks to fit. Before, its bottom edge slid off the screen.
* Fixed: on Twenty Twenty-Four, Twenty Twenty-Five, PopularFX and Mesmerize, the map now reaches
  the bottom of the screen. Before, it stopped a few pixels short.
* Fixed: on sites running Yoast, country, city and class pages now carry the title Sahaj Atlas
  writes for them. On some themes they had no title at all.
* Fixed: on sites with plain or `index.php` permalinks, the plugin no longer gives search engines a
  sitemap address that leads to a "not found" page.
* Fixed: a theme without its own header file no longer shows a 2010-era default header on the
  Atlas page.
* Changed: the readme's advice for page-builder sites now describes what actually happens. The
  `[sahaj_atlas]` shortcode is for your other pages, not the Atlas page.
* Changed: the README on GitHub is rewritten as a step-by-step guide to installing and setting up
  the plugin, with examples of the shortcode.

= 0.2.1 =
* Fixed: on the Mesmerize and Mesmerize Pro themes, the Atlas page no longer shows the theme's
  large header image above the map. The page keeps your site's menu, and the full map now fits
  on laptops and phones instead of a single "Find a class near you" button.

= 0.2.0 =
* Your Atlas page now carries a title and description written by Sahaj Atlas, in each visitor's
  own language. To keep your own, tick "Let my SEO plugin describe the Atlas page" under
  Settings → Sahaj Atlas.
* Sites without clean URLs now get a title, description and search-engine tags on every country,
  city and class page. Before this, those pages named a different address to search engines than
  the one in the sitemap.
* The status panel gained a fifth row. It names which side describes the Atlas page.
* Fixed: a title containing a `<` character no longer breaks the page's HTML.
* Fixed: if the Sahaj Atlas service answers with another site's address, your Atlas page keeps the
  title and description it already had.

= 0.1.0 =
* First release.
* Creates one Atlas page per site, with your site's header and no footer.
* Serves deep atlas links as real URLs, for example `/find-a-class/gb/london`, given pretty
  permalinks and a page registered with the maintainers.
* Renders page titles, descriptions, canonicals, hreflang, Open Graph tags, and structured data
  for every atlas link, replacing any output from Yoast, All in One SEO, or Rank Math.
* Adds a `[sahaj_atlas]` shortcode and a block, for one class or its registration form.
* Adds a sitemap at `/sahaj-atlas-sitemap.xml`, listed in `robots.txt` and in the sitemap indexes
  of Yoast and Rank Math.
* Adds a status panel for the API key, the Atlas page, clean URLs, and domain registration.
