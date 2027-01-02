# Sahaj Atlas for WordPress

This plugin adds the **Sahaj Atlas** — a searchable map of free meditation classes — to your
WordPress site. You do not need to write or paste any code.

It gives you two things:

- **An Atlas page.** A full page with the map, made for you with one click. This is what most
  sites need.
- **A shortcode and a block.** Use these to show the atlas, one country, or one class inside your
  other pages.

---

## Before you start

You need two things:

1. **Administrator access** to your WordPress site.
2. **An API key.** Ask the Sahaj Atlas maintainers for one. It is free, and one key covers your
   whole site. The key is not a password — it is safe to paste and share.

⚠ **If your site already shows the atlas** — an old embed, an iframe, or a pasted script —
**remove it first.** Two atlases on one page will not work.

---

## 1. Install the plugin

1. Download **[sahaj-atlas.zip](https://github.com/sydevs/SahajAtlasWordpress/releases/latest/download/sahaj-atlas.zip)**.
   The link always gives the newest version.
   ⚠ Do **not** download "Source code (zip)" from the Releases page. That one will not install
   correctly.
2. In WordPress, go to **Plugins → Add New Plugin**, and press **Upload Plugin** at the top.
3. Choose the file you downloaded, and press **Install Now**.
4. Press **Activate**.

The plugin updates itself from then on, within a day of each release, with nothing to switch on —
unless your host has turned WordPress's automatic updates off.

## 2. Set it up

1. Go to **Settings → Sahaj Atlas**.
2. Paste your API key into **API key**, and press **Save Changes**.
3. Press **Create the Atlas page**.
4. Add the new page to your site's menu (**Appearance → Menus**, or **Appearance → Editor →
   Navigation** on newer themes).

That is all. Visit the page to see the map. You can rename the page freely — the atlas follows.

Three optional boxes sit on the same screen, all off until you tick them. Tick **Introduction** to
add a short line under the atlas title telling visitors how to search — Sahaj Atlas writes it, in
each visitor's own language. Tick **Shorter lists** to start long lists of places and classes at
part of the screen, with a **Show more** button, so visitors can scroll past the atlas to the rest
of your page. The third, **Page description**, hands your Atlas page's search-engine description
back to your own SEO plugin — see *If something looks wrong*.

## 3. Choose where the atlas opens (optional)

By default the Atlas page opens at your country when the Sahaj Atlas maintainers have set one for
your site, and on the world list otherwise. To open it at **your country or city**:

1. Go to [sahajatlas.com](https://sahajatlas.com), and click through to your country (or city).
2. Copy the address from your browser's address bar. For example:
   `https://sahajatlas.com/gb` (the United Kingdom) or `https://sahajatlas.com/gb/london`.
3. In WordPress, go to **Settings → Sahaj Atlas**, paste it into **Starting place**, and
   press **Save Changes**.

The setting chooses the home view: what the bare Atlas page shows. The plugin checks the address when you save. If it is not a place in the atlas, it tells you, and
nothing changes. To go back to the default, empty the field and save.

Visitors can still move anywhere in the atlas, and links to other places keep working. Only the
starting point changes. Your Atlas page's own address is the address of that place, so an old link
spelling the place out (`/your-atlas-page/gb`) redirects to the page. The world list is at
`/your-atlas-page/world`.

## 4. Offer English as well (optional)

The atlas speaks the language of the page it is on, and visitors cannot change it. If your site has
pages in other languages, you can let those visitors switch the atlas to English:

1. Go to **Settings → Sahaj Atlas**. Under **Languages**, tick **Also offer the atlas
   in English on every page**.
2. Press **Save Changes**.

A French page then opens its atlas in French, with a language button that offers English. An English
page shows no button, as there is nothing to switch to. A visitor's choice lasts until they leave
the page.

This covers your Atlas page and every atlas inside your other pages. To offer different languages
in one of those, see [`locale`](#the-shortcode) below.

---

## Show the atlas inside your other pages

The Atlas page is the main way to show the map. To show the atlas **inside another page** — a
"Classes" section on your home page, or one class on an event page — use the shortcode or the
block.

### The shortcode

Type the shortcode into any page or post, or into a "Shortcode" widget in a page builder
(Elementor, WPBakery and others). **Beaver Builder has its own module** — see below — and the
shortcode is the way in for every other builder.

| What you want to show | Type this |
| --- | --- |
| The map | `[sahaj_atlas]` |
| The map, opened at your country | `[sahaj_atlas home="https://sahajatlas.com/gb"]` |
| The classes in your city, as a list without a map | `[sahaj_atlas map="false" home="https://sahajatlas.com/gb/london"]` |
| One class | `[sahaj_atlas map="false" home="https://sahajatlas.com/gb/london/1234"]` |
| One class's sign-up form | `[sahaj_atlas map="false" home="https://sahajatlas.com/gb/london/1234/register"]` |
| The map, in German, French or Italian | `[sahaj_atlas locale="de,fr,it"]` |

**`home`** is where it opens. Find the place or class on [sahajatlas.com](https://sahajatlas.com),
copy the address from your browser, and paste it between the quotes. The number at the end of a
class address (`1234` above) is only an example — use your own class's address, and add
`/register` to the end for its sign-up form. The short form works too: `home="/gb"` is the same
as `home="https://sahajatlas.com/gb"`.

**`map="false"`** shows a list, without the map. Leave it out to show the map.

**`locale`** lists the languages this atlas offers, as codes with a comma between them. With two or
more, visitors get a language button. The atlas opens in your page's language when that is one of
them, and in the first one otherwise. Your page's language is the one under **Settings → General →
Site Language**, unless a translation plugin sets it. With one, the atlas speaks only that language. It replaces
the **Languages** setting for this atlas, so add `en` if you want English too. A language Sahaj
Atlas does not speak is skipped. Leave it out to follow your settings.

**How it fits on your page.** The atlas takes the full width of the column it sits in, and is as
tall as what it shows: a heading, then the classes beside a map in a wide column, or below a strip
of map in a narrow one. Visitors scroll past it like the rest of your page. A tap on the map, or
its "Expand map" button, opens the full map over your page.

Good to know:

- **One atlas per page.** A second shortcode on the same page shows nothing.
- **Pages and posts only.** On a list of posts — a blog page or an archive — the shortcode shows
  nothing.
- **Not on the Atlas page.** That page already has the atlas.
- **A very narrow column shows only a button.** Under 280 pixels wide — a narrow sidebar — the atlas
  shows its heading and "Expand map" alone, which opens the map over your page.

### The block

In the block editor, add the **Sahaj Atlas** block. In the block's settings panel on the right:

- **Open at** is the same as `home` above. Paste an address from sahajatlas.com.
- **Show the map** is on unless you turn it off, the same as leaving out `map="false"`.
- **Languages** is the same as `locale` above.

### Beaver Builder

Open a page in Beaver Builder, add a module, and pick **Sahaj Atlas** — it is in its own "Sahaj
Atlas" group in the module panel. Its three settings are the block's: **Open at**, **Show the
map** and **Languages**.

While you are in the builder you see a placeholder saying what the atlas will show, not the map
itself. Save the page and view it to see the real thing.

---

## If something looks wrong

Go to **Settings → Sahaj Atlas** and look at the **Status** panel. Each row is green when that
part works, and a red row says what to do. It checks your key, your Atlas page, clean URLs, your
domain, the sitemap, and whether the map loads on your page.

If a row stays red and you are not sure why, send a screenshot of the panel to the Sahaj Atlas
maintainers.

**Common questions**

- **The Atlas page is blank, or the map does not appear.** Check the Status panel. The usual
  causes are a missing key, or a "JavaScript optimisation" setting in a caching plugin — turn that
  off for the Atlas page.
- **My theme's page title is missing on the Atlas page.** That is on purpose, on that page only:
  the plugin asks your theme to leave its page-title strip out, using the theme's own switch for
  it. Your header image, logo and menu stay.
- **I use a page builder.** That is fine. If the builder takes over the Atlas page, the map still
  appears, inside the page's content with your footer below it.
- **My SEO plugin's description for the Atlas page stopped showing.** Sahaj Atlas describes the
  page in each visitor's language. To keep your own, tick **Use my SEO plugin's description
  instead** under Settings → Sahaj Atlas.

---

## For developers

Start with [`AGENTS.md`](AGENTS.md), then `docs/implementation-plan.md`. The widget's own contract
is [`docs/embedding.md`](https://github.com/sydevs/SahajAtlasWeb/blob/main/docs/embedding.md) in
SahajAtlasWeb.

No Docker and no system PHP are needed —
[`@wp-playground/cli`](https://www.npmjs.com/package/@wp-playground/cli) runs PHP in WebAssembly.

```
pnpm install
pnpm test:all        # syntax, measure, behaviour, render — the required CI job
pnpm test:browser    # the real widget in real themes, in Chromium (needs a key; see AGENTS.md)
pnpm start           # a real WordPress site with the plugin, for manual testing
```

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).
