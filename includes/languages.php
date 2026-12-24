<?php
/**
 * The languages a site offers in the map: the ones its volunteer ticked, from the ones SahajCloud
 * publishes.
 *
 * With two or more ticked, the script's `locale` lists them and the widget shows a language button.
 * With none ticked, nothing here applies: the script carries WordPress's own language alone.
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/** Transient holding the languages SahajCloud publishes. Keyed by the key, so changing it re-reads. */
define( 'SAHAJ_ATLAS_LOCALES_TRANSIENT', 'sahaj_atlas_published_locales' );

/**
 * The languages this site ticked, in the order the settings screen listed them.
 *
 * @return string[]
 */
function sahaj_atlas_saved_locales() {
	return sahaj_atlas_sanitize_locales( get_option( SAHAJ_ATLAS_OPTION_LOCALES, array() ) );
}

/**
 * The offered code a language means, or an empty string.
 *
 * The widget's own order (`preferredLocale()` in SahajAtlasWeb `src/config/i18n-options.ts`): the
 * exact tag, then its bare language, then another region of that language. So `de-DE` finds `de`,
 * and `pt-PT` finds `pt-BR` where that is the only Portuguese offered.
 *
 * @param string   $wanted  A tag, such as `sahaj_atlas_locale()` returns.
 * @param string[] $offered Locale codes.
 * @return string
 */
function sahaj_atlas_match_locale( $wanted, $offered ) {
	$wanted = strtolower( $wanted );
	$base   = explode( '-', $wanted )[0];

	foreach ( array( $wanted, $base ) as $name ) {
		foreach ( $offered as $code ) {
			if ( strtolower( $code ) === $name ) {
				return $code;
			}
		}
	}

	foreach ( $offered as $code ) {
		if ( strtolower( explode( '-', $code )[0] ) === $base ) {
			return $code;
		}
	}

	return '';
}

/**
 * The languages this page's atlas speaks, in the script's order: WordPress's own alone with nothing
 * ticked, else the ticked ones, WordPress's own first where it is one, then SahajCloud's order.
 *
 * ⚠ The script and the SEO head read this one list (`sahaj_atlas_seo_locale()`), or the tags above
 * the map describe a language the map is not showing.
 *
 * @return string[] Locale codes, or none when there is no language to send.
 */
function sahaj_atlas_page_locales() {
	$own    = sahaj_atlas_locale();
	$ticked = sahaj_atlas_saved_locales();

	if ( ! $ticked ) {
		return '' === $own ? array() : array( $own );
	}

	$first = sahaj_atlas_match_locale( $own, $ticked );

	return '' === $first ? $ticked : array_merge( array( $first ), array_diff( $ticked, array( $first ) ) );
}

/**
 * The transient a site's list of published languages lands in.
 *
 * ⚠ Named, like `sahaj_atlas_client_slot()`, so a lane seeds it through this function instead of
 * copying the rule. A hand-written key that drifts sends the lane to the real endpoint.
 *
 * @param string $key The API key.
 * @return string
 */
function sahaj_atlas_locales_slot( $key ) {
	return SAHAJ_ATLAS_LOCALES_TRANSIENT . '_' . substr( md5( $key ), 0, 12 );
}

/**
 * The languages SahajCloud publishes (`availableLocales` on `sy-atlas-config`), the list the widget
 * offers from too, so no copy here can drift from it.
 *
 * ⚠ Only the settings screen reads this; a visitor's page is built from what the site ticked. An
 * answer is cached as it came, a refusal included; a transport failure is not, as in
 * `sahaj_atlas_client_record()`.
 *
 * @return string[]|null The codes in SahajCloud's order, or null with no key or no usable answer.
 */
function sahaj_atlas_published_locales() {
	$key = sahaj_atlas_api_key();

	if ( '' === $key ) {
		return null;
	}

	$slot   = sahaj_atlas_locales_slot( $key );
	$cached = get_transient( $slot );

	if ( is_array( $cached ) ) {
		return $cached ? $cached : null;
	}

	$answer = sahaj_atlas_api_get( SAHAJ_ATLAS_API_ORIGIN . '/api/globals/sy-atlas-config?depth=0&select%5BavailableLocales%5D=true' );

	if ( 0 === $answer['status'] ) {
		return null;
	}

	$body    = $answer['body'];
	$locales = ( 200 === $answer['status'] && is_array( $body ) && isset( $body['availableLocales'] ) )
		? sahaj_atlas_sanitize_locales( $body['availableLocales'] )
		: array();

	set_transient( $slot, $locales, SAHAJ_ATLAS_CHECK_TTL );

	return $locales ? $locales : null;
}

