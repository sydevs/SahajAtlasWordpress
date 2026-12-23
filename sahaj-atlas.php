<?php
/**
 * Plugin Name:       Sahaj Atlas
 * Plugin URI:        https://github.com/sydevs/SahajAtlasWordpress
 * Description:       Adds the Sahaj Atlas — a searchable map of free meditation classes — to your site.
 * Version:           0.6.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Sahaja Yoga Developers
 * Author URI:        https://github.com/sydevs
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sahaj-atlas
 * Domain Path:       /languages
 * Update URI:        https://github.com/sydevs/SahajAtlasWordpress
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/**
 * ⚠ This file holds only the header, constants, requires, and one `init` hook.
 *
 * WordPress 6.7 raises `_doing_it_wrong` for just-in-time textdomain loading. This means no
 * translated string may run before `init`. This rule applies at file scope, in an activation hook,
 * and on `plugins_loaded`. Every module below registers its hooks from `sahaj_atlas_init()` instead.
 */

define( 'SAHAJ_ATLAS_VERSION', '0.6.0' );
define( 'SAHAJ_ATLAS_FILE', __FILE__ );
define( 'SAHAJ_ATLAS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAHAJ_ATLAS_URL', plugin_dir_url( __FILE__ ) );

/**
 * The two origins this plugin talks to.
 *
 * A constant can override these for local development. A setting cannot, on purpose. A host that
 * can point the widget at another origin can be pointed at any origin. A `wp-config.php` line
 * always serves this need better than a setting does.
 */
defined( 'SAHAJ_ATLAS_WIDGET_ORIGIN' ) || define( 'SAHAJ_ATLAS_WIDGET_ORIGIN', 'https://sahajatlas.com' );
defined( 'SAHAJ_ATLAS_API_ORIGIN' ) || define( 'SAHAJ_ATLAS_API_ORIGIN', 'https://cloud.sydevelopers.com' );

/** Option names. Always use `get_option`, never `get_site_option`. At least one target site is multisite. */
define( 'SAHAJ_ATLAS_OPTION_KEY', 'sahaj_atlas_api_key' );
define( 'SAHAJ_ATLAS_OPTION_PAGE', 'sahaj_atlas_page_id' );
/**
 * ⚠ The second site setting. It exists for one use case: a host that writes its own description
 * for the Atlas page and needs a way to say so. See `sahaj_atlas_seo_host_describes_root()`.
 */
define( 'SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT', 'sahaj_atlas_seo_root_opt_out' );
/**
 * ⚠ The third site setting: where the Atlas page opens, such as a national site's own country.
 * Volunteers asked to choose it themselves, rather than ask the maintainers to set the client
 * record's home region — and it follows that home region's rule (owner, 2026-12-09): the route is
 * shown at the Atlas page's own address with no rewrite, its metadata and sitemap row are the
 * page's, and its spelled-out address 301s there. The world list moves to `/world`. See
 * `sahaj_atlas_start_route()` and `sahaj_atlas_home_redirect()`.
 */
define( 'SAHAJ_ATLAS_OPTION_START_ROUTE', 'sahaj_atlas_start_route' );
/**
 * ⚠ The fourth site setting: a line under the atlas's page heading saying how to use it, for a site
 * with no words of its own there. Off by default, so an upgrade changes no page. The widget draws
 * it, in its own translations, when the script asks with `intro=true`.
 */
define( 'SAHAJ_ATLAS_OPTION_INTRO', 'sahaj_atlas_intro' );
/**
 * ⚠ The fifth site setting, and the whole permitted surface (owner, 2026-12-22): long lists start
 * at part of the screen with "Show more", so a visitor reaches the rest of the page below the atlas.
 * Off by default, so an upgrade changes no page. The widget does it when the script asks with
 * `collapse=true`.
 */
define( 'SAHAJ_ATLAS_OPTION_COLLAPSE', 'sahaj_atlas_collapse' );
/**
 * ⚠ The sixth site setting, and the whole permitted surface (owner, 2026-12-23): the languages the
 * atlas speaks, ticked from the ones SahajCloud publishes, so a site in several languages gets a
 * language button. Empty by default, so an upgrade changes no page. The widget does it when the
 * script's `locale` lists several. See `includes/languages.php`.
 */
define( 'SAHAJ_ATLAS_OPTION_LOCALES', 'sahaj_atlas_locales' );

/**
 * The query var the path router hands to the widget's page.
 *
 * ⚠ Never registered through `query_vars`. `sahaj_atlas_parse_request()` writes it into the request
 * itself, and `get_query_var()` reads it from there; a public var would also be filled from any
 * query string on any page, so `?sahaj_atlas_route=/gb` would make an ordinary page an atlas route.
 */
define( 'SAHAJ_ATLAS_ROUTE_VAR', 'sahaj_atlas_route' );

/**
 * The public URL parameter a query-routed atlas link carries.
 *
 * ⚠ This is `queryParam` in the shared URL contract, not a name this plugin chose. SahajCloud
 * composes canonical URLs with it, and the widget reads it back. `tests/contract.php` pins the two
 * together.
 *
 * ⚠ A request parameter, read from `$_GET`, and never registered with WordPress as a query var. See
 * `sahaj_atlas_query_route()` for the three reasons.
 */
define( 'SAHAJ_ATLAS_ROUTE_PARAM', 'atlas' );

/**
 * The reserved route of the world list.
 *
 * ⚠ This is `worldRoute` in the shared URL contract, which `tests/contract.php` pins it to. When the
 * Atlas page opens on a home view (the start route, else the client's home region), that route
 * is the mount page and the world list lives here: `{mount}/world` under path routing,
 * `?atlas=/world` under query routing. It is an ordinary atlas route to this plugin —
 * `sahaj_atlas_parse_request()` claims it like any other — and never a home view, so nothing
 * redirects it. SahajCloud gives it its own canonical once it is told the home view.
 */
define( 'SAHAJ_ATLAS_WORLD_ROUTE', '/world' );

require_once SAHAJ_ATLAS_DIR . 'includes/embed.php';
require_once SAHAJ_ATLAS_DIR . 'includes/page.php';
require_once SAHAJ_ATLAS_DIR . 'includes/routing.php';
require_once SAHAJ_ATLAS_DIR . 'includes/shortcode.php';
require_once SAHAJ_ATLAS_DIR . 'includes/beaver-builder.php';
require_once SAHAJ_ATLAS_DIR . 'includes/settings.php';
require_once SAHAJ_ATLAS_DIR . 'includes/languages.php';
require_once SAHAJ_ATLAS_DIR . 'includes/diagnostics.php';
require_once SAHAJ_ATLAS_DIR . 'includes/seo.php';
require_once SAHAJ_ATLAS_DIR . 'includes/sitemap.php';
require_once SAHAJ_ATLAS_DIR . 'includes/updates.php';

add_action( 'init', 'sahaj_atlas_init' );

/**
 * Everything that needs a translated string, a block, or a registered setting.
 */
function sahaj_atlas_init() {
	sahaj_atlas_load_textdomain();
	sahaj_atlas_register_block();
	sahaj_atlas_register_shortcode();
	sahaj_atlas_load_bb_module();
	sahaj_atlas_register_settings();
	sahaj_atlas_register_page_template();
	sahaj_atlas_register_sitemap();
	sahaj_atlas_register_updates();
}

/**
 * Load the admin UI's translations from the plugin's own `languages/` directory.
 *
 * ⚠ Without this call the registry only ever looks in `WP_LANG_DIR/plugins/`, where a wordpress.org
 * language pack would land. This plugin ships from GitHub Releases, so no pack ever arrives and a
 * `.mo` inside the zip is never found. `Domain Path` in the header above is only a hint to
 * tooling — it loads nothing by itself.
 *
 * ⚠ Called from `init`, never earlier: see the rule at the top of this file.
 *
 * @return bool True when a translation file for the current locale was read.
 */
function sahaj_atlas_load_textdomain() {
	return load_plugin_textdomain( 'sahaj-atlas', false, dirname( plugin_basename( SAHAJ_ATLAS_FILE ) ) . '/languages' );
}

/** Hooks that must bind before `init` and produce no translated text. */
add_action( 'parse_request', 'sahaj_atlas_parse_request' );
add_filter( 'redirect_canonical', 'sahaj_atlas_suppress_canonical_redirect' );
add_action( 'template_redirect', 'sahaj_atlas_home_redirect', 5 );
add_action( 'template_redirect', 'sahaj_atlas_resolve_and_enqueue' );
add_action( 'template_redirect', 'sahaj_atlas_quiet_theme_bands' );
// ⚠ This hook runs at priority 11, after the embed resolves at priority 10. This means the SEO
// takeover runs only on a page that already carries the widget. The route validates itself, in
// `sahaj_atlas_query_route()` — the resolver does not, since the Atlas page's embed carries no
// `atlas` attribute at all.
add_action( 'template_redirect', 'sahaj_atlas_seo_boot', 11 );
// ⚠ Three prints, in order of preference, and the first one to run wins. The plugin's own template
// prints in the page flow after the header. `the_content` covers a template this plugin did not
// supply, at a priority past `wpautop()`. `wp_footer` is the last resort, and lands after the
// theme's footer — diagnostics turns red on it rather than reporting the page healthy.
add_filter( 'the_content', 'sahaj_atlas_content_element', 99 );
add_action( 'wp_footer', 'sahaj_atlas_render_element_fallback', 1 );
add_action( 'wp_enqueue_scripts', 'sahaj_atlas_enqueue_page_assets' );
add_filter( 'body_class', 'sahaj_atlas_body_class' );
add_filter( 'template_include', 'sahaj_atlas_template_include' );
add_action( 'save_post', 'sahaj_atlas_forget_page_probe' );
add_action( 'admin_menu', 'sahaj_atlas_admin_menu' );
add_action( 'admin_post_sahaj_atlas_create_page', 'sahaj_atlas_handle_create_page' );
add_action( 'admin_notices', 'sahaj_atlas_admin_notices' );
add_action( 'add_option_' . SAHAJ_ATLAS_OPTION_START_ROUTE, 'sahaj_atlas_flush_sitemap_cache' );
add_action( 'update_option_' . SAHAJ_ATLAS_OPTION_START_ROUTE, 'sahaj_atlas_flush_sitemap_cache' );
