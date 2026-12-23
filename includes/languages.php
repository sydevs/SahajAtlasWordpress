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
 * Keep the language codes that were ticked, once each, in the order they arrived.
 *
 * A code is a tag the way SahajCloud writes one, `nl` or `pt-BR`. Anything else is dropped, so a
 * comma, which separates languages in the script's `locale`, can never ride in one. The codes are
 * not checked against SahajCloud's list: this keeps no copy of it, and a save needs no network.
 *
 * ⚠ An unticked box posts nothing, and `options.php` then hands this callback `null`. That is how a
 * site ticks nothing.
 *
 * @param mixed $value Submitted value.
 * @return string[]
 */
function sahaj_atlas_sanitize_locales( $value ) {
	$list  = is_array( $value ) ? $value : array();
	$codes = array();

	foreach ( $list as $code ) {
		if ( is_string( $code ) && preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $code ) && ! in_array( $code, $codes, true ) ) {
			$codes[] = $code;
		}
	}

	return $codes;
}

/**
 * The languages this site ticked, as saved.
 *
 * The read half of what `sahaj_atlas_sanitize_locales()` writes, in the order the settings screen
 * listed them.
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
 * The languages this page's atlas speaks, in the order the script lists them.
 *
 * With nothing ticked, WordPress's own language alone: one `locale` and no language button. With
 * boxes ticked, those languages: WordPress's own first when it is one of them, then the rest as the
 * settings screen listed them, which is SahajCloud's order.
 *
 * ⚠ The first is the language the widget opens in when neither the page's `?locale=` nor its
 * `<html lang>` names a listed one, so it is also the language the SEO head is fetched in
 * (`sahaj_atlas_seo_locale()`). The script and the head read this one list, or the tags above the
 * map describe a language the map is not showing.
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
 * The languages SahajCloud publishes, from `availableLocales` on its `sy-atlas-config` global.
 *
 * The widget offers from the same list, and SahajCloud lets a language in only once the atlas
 * carries translations for it, so a code here is one the widget can speak. This keeps no copy of it:
 * a list here would drift the day a language is added there.
 *
 * ⚠ Only the settings screen reads this. A visitor's page never waits on SahajCloud for it: the
 * script is built from what the site ticked.
 *
 * An answer is cached as it came, a refusal included, so reloading the screen asks once. A
 * transport failure is not cached: it says nothing about the key, as in `sahaj_atlas_client_record()`.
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

	$response = wp_remote_get(
		SAHAJ_ATLAS_API_ORIGIN . '/api/globals/sy-atlas-config?depth=0&select%5BavailableLocales%5D=true',
		array(
			'timeout' => 5,
			'headers' => array(
				'Authorization' => 'clients API-Key ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return null;
	}

	$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$locales = ( 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $body ) && isset( $body['availableLocales'] ) )
		? sahaj_atlas_sanitize_locales( $body['availableLocales'] )
		: array();

	set_transient( $slot, $locales, SAHAJ_ATLAS_CHECK_TTL );

	return $locales ? $locales : null;
}

/**
 * A language's own name, in that language: `Deutsch` for `de`.
 *
 * ICU knows them where PHP has the `intl` extension. WordPress's own list of language names is a
 * request to wordpress.org, which a label does not justify, so without `intl`, or for a code ICU
 * cannot name, the label is the code.
 *
 * @param string $code A locale code.
 * @return string
 */
function sahaj_atlas_language_name( $code ) {
	if ( ! class_exists( 'Locale' ) ) {
		return $code;
	}

	$name = (string) Locale::getDisplayName( $code, $code );

	if ( '' === $name || 0 === strcasecmp( $name, $code ) ) {
		return $code;
	}

	// ICU writes a name the way its language does, `français` and `español`; a list reads better
	// with each one capitalised.
	return function_exists( 'mb_strtoupper' )
		? mb_strtoupper( mb_substr( $name, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $name, 1, null, 'UTF-8' )
		: $name;
}

/**
 * Print the "Languages in the map" row of the settings table.
 *
 * ⚠ With no list to show, the boxes are the languages already saved, still ticked. Printing none
 * would post nothing, and saving any other setting would then quietly untick every language.
 *
 * With a list, the boxes are the languages SahajCloud publishes, in its order. A saved language it
 * no longer publishes has no box, and the next save drops it.
 */
function sahaj_atlas_locales_row() {
	$saved     = sahaj_atlas_saved_locales();
	$published = sahaj_atlas_published_locales();
	$shown     = null === $published ? $saved : $published;
	$heading   = __( 'Languages in the map', 'sahaj-atlas' );
	$keyless   = '' === sahaj_atlas_api_key();
	?>
	<tr>
		<th scope="row"><?php echo esc_html( $heading ); ?></th>
		<td>
			<?php if ( null === $published ) : ?>
				<div class="notice <?php echo esc_attr( $keyless ? 'notice-info' : 'notice-warning' ); ?> inline">
					<p>
						<?php
						echo $keyless
							? esc_html__( 'Add your API key above and save, and the languages Sahaj Atlas offers appear here.', 'sahaj-atlas' )
							: esc_html__( 'The list of languages could not be loaded from Sahaj Atlas. Check the Status panel below, then try again in a few minutes.', 'sahaj-atlas' );
						?>
					</p>
					<?php if ( $saved ) : ?>
						<p><?php echo esc_html__( 'The languages you ticked before stay ticked.', 'sahaj-atlas' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $shown ) : ?>
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo esc_html( $heading ); ?></span></legend>
					<?php foreach ( $shown as $code ) : ?>
						<?php $id = 'sahaj-atlas-locales-' . $code; ?>
						<label for="<?php echo esc_attr( $id ); ?>">
							<input
								id="<?php echo esc_attr( $id ); ?>"
								name="<?php echo esc_attr( SAHAJ_ATLAS_OPTION_LOCALES ); ?>[]"
								type="checkbox"
								value="<?php echo esc_attr( $code ); ?>"
								<?php checked( in_array( $code, $saved, true ) ); ?>
							/>
							<span lang="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( sahaj_atlas_language_name( $code ) ); ?></span>
						</label><br />
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<p class="description">
				<?php
				echo esc_html__(
					'Tick the languages the atlas should offer. With two or more ticked, visitors get a language button, and the atlas opens in your site\'s language when that is one of them. With one ticked, the atlas speaks only that language. With none, it follows your site\'s language.',
					'sahaj-atlas'
				);
				?>
			</p>
		</td>
	</tr>
	<?php
}
