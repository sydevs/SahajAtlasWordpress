<?php
/**
 * Keeping thirteen installs current, from GitHub Releases.
 *
 * ⚠ This is why the repo is public. A private repo needs an authentication token baked into every
 * install — thirteen copies of a credential nobody can rotate, on sites nobody here controls. A
 * GPL plugin distributed to third parties is publishable source anyway.
 *
 * ⚠ The slug must be identical in three places: the release zip's top-level directory, the
 * installed folder under `wp-content/plugins/`, and the third argument below. When they disagree,
 * WordPress installs the update as a second plugin beside the first, and the site then runs two
 * copies that each refuse the other's `<sahaj-atlas>` element. `.github/workflows/release.yml`
 * builds the zip with that directory name for exactly this reason. GitHub's own automatic "Source
 * code (zip)" wraps everything in `SahajAtlasWordpress-<tag>/` instead, and must never be the
 * download the README points at.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/** The one place the slug is written. */
define( 'SAHAJ_ATLAS_SLUG', 'sahaj-atlas' );

/**
 * Wire up the update checker.
 *
 * ⚠ This runs from `init` (through `sahaj_atlas_init()`), not from an `admin_*` hook. WP-CLI runs
 * no admin hooks, so an admin-only checker would make `wp plugin update` blind to our releases —
 * the one channel a remote helper can use on somebody else's site.
 */
function sahaj_atlas_register_updates() {
	$library = SAHAJ_ATLAS_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';

	// This library is absent in a source checkout with no vendored dependencies. The plugin still
	// works, but cannot self-update. Failing loudly here would break the site over a convenience.
	if ( ! file_exists( $library ) ) {
		return;
	}

	require_once $library;

	if ( ! class_exists( '\\YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory' ) ) {
		return;
	}

	$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/sydevs/SahajAtlasWordpress/',
		SAHAJ_ATLAS_FILE,
		SAHAJ_ATLAS_SLUG
	);

	$api = $checker->getVcsApi();

	if ( $api ) {
		// Only a release carrying the built zip offers an update. Without the zip, or from a bare
		// tag, PUC would install GitHub's auto-generated source archive: no translations, and the
		// tests and docs shipped to every site. REQUIRE alone is not enough, because PUC then falls
		// through to the latest tag, so the filter drops every strategy but the latest release.
		//
		// ⚠ Read both constants off the instance. Naming the class spells the vendored minor
		// version in a literal, and `load-v5p6.php` aliases no version-free `Vcs\Api`, so the next
		// vendor bump would make this a `Class not found` fatal on `init` across thirteen sites.
		$api->enableReleaseAssets( '/^sahaj-atlas.*\.zip$/i', $api::REQUIRE_RELEASE_ASSETS );
		add_filter(
			$checker->getUniqueName( 'vcs_update_detection_strategies' ),
			function ( $strategies ) use ( $api ) {
				return array_intersect_key( $strategies, array( $api::STRATEGY_LATEST_RELEASE => true ) );
			}
		);

		add_filter( 'auto_update_plugin', 'sahaj_atlas_force_auto_update', 10, 2 );
	}
}

/**
 * Install every release of this plugin by itself, whatever the Plugins screen's toggle says.
 *
 * ⚠ Otherwise WordPress only offers the update, and a volunteer rarely accepts one: sahajayoga.nl
 * sat on 0.4.0 with the 0.4.1 fix for its own page waiting. Registered only once the offer is
 * narrowed to the built zip, and `Update URI` in the plugin header keeps wordpress.org from
 * answering for the slug, so nothing but our own release zip installs unattended.
 *
 * @param bool|null $update Whether the site would update the item.
 * @param object    $item   The update offer, or the plugin's row on the Plugins screen.
 * @return bool|null
 */
function sahaj_atlas_force_auto_update( $update, $item ) {
	if ( isset( $item->plugin ) && plugin_basename( SAHAJ_ATLAS_FILE ) === $item->plugin ) {
		return true;
	}

	return $update;
}
