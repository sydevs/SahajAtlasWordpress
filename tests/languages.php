<?php
/**
 * Tests the languages setting: what the settings screen reads from SahajCloud, what its row shows
 * while that read has not worked, and what a save keeps.
 *
 * The script's `locale` is asserted in `tests/run.php` and the SEO head's language in
 * `tests/seo.php`, beside the other tests of each. This file asserts the list's own source and the
 * field.
 *
 * Every answer is a stub, so nothing reaches the network.
 *
 * @package SahajAtlas
 */

/** Every request the stub answered since the last `sahaj_lang_answer()`: `array{url:string, authorization:string}`. */
$GLOBALS['sahaj_lang_requests'] = array();
/** What the stub answers with: a `WP_Error`, or `array{status:int, body:mixed}`. */
$GLOBALS['sahaj_lang_answer'] = null;

/**
 * Stand in for `GET /api/globals/sy-atlas-config`.
 *
 * Any other request is left to the guard, which refuses it and records it as a leak.
 *
 * @param false|array|WP_Error $pre  Short-circuit value.
 * @param array                $args Request arguments.
 * @param string               $url  The URL requested.
 * @return false|array|WP_Error
 */
function sahaj_lang_http_stub( $pre, $args, $url ) {
	if ( false === strpos( $url, '/api/globals/sy-atlas-config' ) ) {
		return $pre;
	}

	$GLOBALS['sahaj_lang_requests'][] = array(
		'url'           => $url,
		'authorization' => isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '',
	);

	$answer = $GLOBALS['sahaj_lang_answer'];

	if ( $answer instanceof WP_Error ) {
		return $answer;
	}

	return sahaj_http_answer(
		is_string( $answer['body'] ) ? $answer['body'] : wp_json_encode( $answer['body'] ),
		$answer['status']
	);
}

/**
 * Arm the stub, forget every request made before now, and drop the cached list.
 *
 * @param WP_Error|array|string $body   A transport failure, or the body to answer with.
 * @param int                   $status The status to answer with.
 */
function sahaj_lang_answer( $body, $status = 200 ) {
	$GLOBALS['sahaj_lang_requests'] = array();
	$GLOBALS['sahaj_lang_answer']   = $body instanceof WP_Error ? $body : array( 'status' => $status, 'body' => $body );

	delete_transient( sahaj_atlas_locales_slot( sahaj_atlas_api_key() ) );
}

/**
 * One field of the first request the stub saw, or an empty string when it saw none.
 *
 * @param string $field `url` or `authorization`.
 * @return string
 */
function sahaj_lang_asked( $field ) {
	return isset( $GLOBALS['sahaj_lang_requests'][0][ $field ] ) ? (string) $GLOBALS['sahaj_lang_requests'][0][ $field ] : '';
}

/** @return string What the languages row prints. */
function sahaj_lang_row() {
	ob_start();
	sahaj_atlas_locales_row();

	return (string) ob_get_clean();
}

/**
 * The boxes a row prints.
 *
 * @param string $html A row.
 * @return array<string,bool> Each box's code and whether it is ticked, in print order.
 */
function sahaj_lang_boxes( $html ) {
	preg_match_all( '#<input\b[^>]*>#s', $html, $tags );

	$boxes = array();

	foreach ( $tags[0] as $tag ) {
		if ( preg_match( '#value="([^"]*)"#', $tag, $value ) ) {
			$boxes[ html_entity_decode( $value[1] ) ] = false !== strpos( $tag, "checked='checked'" );
		}
	}

	return $boxes;
}

$sahaj_lang_key = get_option( SAHAJ_ATLAS_OPTION_KEY );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );
add_filter( 'pre_http_request', 'sahaj_lang_http_stub', 10, 3 );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The languages SahajCloud publishes are read with the site\'s key, and kept' );

sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de', 'nl', 'pt-BR' ) ) );

sahaj_is( 'in the order SahajCloud lists them', array( 'en', 'de', 'nl', 'pt-BR' ), sahaj_atlas_published_locales() );
sahaj_is( 'in one request', 1, count( $GLOBALS['sahaj_lang_requests'] ) );
sahaj_ok(
	'to the atlas config global',
	0 === strpos( sahaj_lang_asked( 'url' ), SAHAJ_ATLAS_API_ORIGIN . '/api/globals/sy-atlas-config?' )
);
sahaj_ok( 'asking for the languages alone', false !== strpos( sahaj_lang_asked( 'url' ), 'select%5BavailableLocales%5D=true' ) );
sahaj_is( 'as the site\'s own client', 'clients API-Key test-key-123', sahaj_lang_asked( 'authorization' ) );

sahaj_is( 'a second look at the screen has the same list', array( 'en', 'de', 'nl', 'pt-BR' ), sahaj_atlas_published_locales() );
sahaj_is( 'without asking again', 1, count( $GLOBALS['sahaj_lang_requests'] ) );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'another-key-456' );
sahaj_atlas_published_locales();

sahaj_is( 'another key asks for its own', 2, count( $GLOBALS['sahaj_lang_requests'] ) );
sahaj_is(
	'as that key\'s client',
	'clients API-Key another-key-456',
	isset( $GLOBALS['sahaj_lang_requests'][1]['authorization'] ) ? $GLOBALS['sahaj_lang_requests'][1]['authorization'] : ''
);

delete_transient( sahaj_atlas_locales_slot( 'another-key-456' ) );
update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ⚠ A comma separates languages in the script's `locale`, so a code carrying one would name a
// language nobody ticked.
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'nl,fr', 'de', 'de', 42, 'pt-BR', '<b>' ) ) );

sahaj_is( 'a code that is no tag, or comes twice, is dropped', array( 'en', 'de', 'pt-BR' ), sahaj_atlas_published_locales() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A read that did not work is no list' );

sahaj_lang_answer( array( 'errors' => array() ), 403 );

sahaj_is( 'a refusal gives none', null, sahaj_atlas_published_locales() );
sahaj_atlas_published_locales();
sahaj_is( 'and is remembered, so reloading the screen does not ask again', 1, count( $GLOBALS['sahaj_lang_requests'] ) );

// The status decides, not the body: whatever answered a refusal with a list did not mean it.
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de' ) ), 403 );

sahaj_is( 'a refusal that carries a list is still a refusal', null, sahaj_atlas_published_locales() );

sahaj_lang_answer( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );

sahaj_is( 'an unreachable SahajCloud gives none', null, sahaj_atlas_published_locales() );
sahaj_atlas_published_locales();
sahaj_is( 'and is asked again, since it says nothing about the key', 2, count( $GLOBALS['sahaj_lang_requests'] ) );

// Each failed read also leaves the row with what was ticked, saying so as a warning.
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'fr' ) );

foreach ( array(
	'a refusal'                   => array( array( 'errors' => array() ), 403 ),
	'a timeout'                   => array( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ), 0 ),
	'a list with nothing in it'   => array( array( 'availableLocales' => array() ), 200 ),
	'an answer without the field' => array( array( 'something' => 'else' ), 200 ),
	'an answer that is not JSON'  => array( '<html>Bad gateway</html>', 200 ),
) as $sahaj_lang_case => $sahaj_lang_read ) {
	sahaj_lang_answer( $sahaj_lang_read[0], $sahaj_lang_read[1] );

	sahaj_is( "$sahaj_lang_case gives none", null, sahaj_atlas_published_locales() );

	$sahaj_lang_html = sahaj_lang_row();

	sahaj_is( "after $sahaj_lang_case the saved languages stay ticked", array( 'nl' => true, 'fr' => true ), sahaj_lang_boxes( $sahaj_lang_html ) );
	sahaj_ok( 'the row says the list could not be loaded', false !== strpos( $sahaj_lang_html, 'could not be loaded' ) );
	sahaj_ok( 'as a warning, not as a missing key', false !== strpos( $sahaj_lang_html, 'notice-warning' ) && false === strpos( $sahaj_lang_html, 'Add your API key' ) );
}

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );

update_option( SAHAJ_ATLAS_OPTION_KEY, '' );
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de' ) ) );

sahaj_is( 'with no key there is none', null, sahaj_atlas_published_locales() );
sahaj_is( 'and nobody is asked', 0, count( $GLOBALS['sahaj_lang_requests'] ) );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A save keeps the languages ticked, and nothing else' );

sahaj_is( 'in the order they were ticked', array( 'nl', 'en', 'pt-BR' ), sahaj_atlas_sanitize_locales( array( 'nl', 'en', 'pt-BR' ) ) );
sahaj_is( 'once each', array( 'nl', 'en' ), sahaj_atlas_sanitize_locales( array( 'nl', 'en', 'nl' ) ) );
sahaj_is(
	'a value that is no language tag is dropped, a comma, an ampersand or a newline never riding in one',
	array( 'nl' ),
	sahaj_atlas_sanitize_locales( array( 'nl', 'en,fr', '', 'x', 'nl&locale=ru', '<b>', 5, array( 'de' ), "fr\n" ) )
);
sahaj_is( 'a tag may carry a script and a region', array( 'sr-Latn-RS', 'pt-BR' ), sahaj_atlas_sanitize_locales( array( 'sr-Latn-RS', 'pt-BR' ) ) );

// ⚠ An unticked box posts nothing, so `options.php` hands the callback `null`. That is how a site
// ticks nothing.
sahaj_is( 'nothing posted ticks nothing', array(), sahaj_atlas_sanitize_locales( null ) );
sahaj_is( 'and so does a value that is no list', array(), sahaj_atlas_sanitize_locales( 'nl' ) );

// The sanitizer reaches the option through WordPress's own save, so a registration that went missing
// would store whatever was handed over.
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'nl,en', 'fr' ) );
sahaj_is( 'a save goes through it', array( 'nl', 'fr' ), get_option( SAHAJ_ATLAS_OPTION_LOCALES ) );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, null );
sahaj_is( 'including the save that posts nothing', array(), get_option( SAHAJ_ATLAS_OPTION_LOCALES ) );

// ⚠ The row lists the ticked boxes first, so a box ticked today posts last. The first saved language
// is the atlas's fallback, so the save restores SahajCloud's order from the list the screen showed.
set_transient( sahaj_atlas_locales_slot( 'test-key-123' ), array( 'en', 'de', 'nl' ), 3600 );
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'en', 'fr' ) );
sahaj_is( 'a save puts the boxes back in SahajCloud\'s order, one it does not list last', array( 'en', 'nl', 'fr' ), get_option( SAHAJ_ATLAS_OPTION_LOCALES ) );

delete_transient( sahaj_atlas_locales_slot( 'test-key-123' ) );
$GLOBALS['sahaj_lang_requests'] = array();
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'en' ) );
sahaj_is( 'and with no list to read, keeps them as they came', array( 'nl', 'en' ), get_option( SAHAJ_ATLAS_OPTION_LOCALES ) );
sahaj_is( 'nobody is asked for it', 0, count( $GLOBALS['sahaj_lang_requests'] ) );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'The row offers what SahajCloud publishes, with the saved languages ticked' );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'en' ) );
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de', 'nl' ) ) );

$sahaj_lang_html = sahaj_lang_row();

sahaj_is(
	'one box per published language, the ticked ones first, each group in SahajCloud\'s order',
	array( 'en' => true, 'nl' => true, 'de' => false ),
	sahaj_lang_boxes( $sahaj_lang_html )
);
sahaj_ok( 'in a box that scrolls, as WordPress\'s own checklists do', false !== strpos( $sahaj_lang_html, 'class="wp-tab-panel' ) );
// ⚠ Shown by the script alone, so without it no field sits there doing nothing.
sahaj_ok( 'with a filter field that waits for its script', 1 === preg_match( '#<p id="sahaj-atlas-locales-filter-row"[^>]*\shidden>#', $sahaj_lang_html ) );
sahaj_ok( 'which the row enqueues', wp_script_is( 'sahaj-atlas-settings', 'enqueued' ) );
if ( class_exists( 'Locale' ) ) {
	sahaj_ok( 'each named in the admin\'s language too', false !== strpos( $sahaj_lang_html, '<span lang="de">Deutsch</span>' ) && false !== strpos( $sahaj_lang_html, '(German)' ) );
	sahaj_ok( 'but once where the two names agree', false === strpos( $sahaj_lang_html, '(English)' ) );
}
sahaj_ok( 'posted as a list under the option\'s name', false !== strpos( $sahaj_lang_html, 'name="sahaj_atlas_locales[]"' ) );
sahaj_ok(
	'each label belongs to its box',
	false !== strpos( $sahaj_lang_html, 'for="sahaj-atlas-locales-de"' ) && false !== strpos( $sahaj_lang_html, 'id="sahaj-atlas-locales-de"' )
);
sahaj_ok( 'each named in its own language, for a screen reader to speak it so', false !== strpos( $sahaj_lang_html, '<span lang="de">' ) );
sahaj_ok( 'with no complaint', false === strpos( $sahaj_lang_html, 'class="notice' ) );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'de', 'xx' ) );
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de' ) ) );

sahaj_is(
	'a saved language SahajCloud no longer publishes has no box',
	array( 'de' => true, 'en' => false ),
	sahaj_lang_boxes( sahaj_lang_row() )
);

// ---------------------------------------------------------------------------------------------

sahaj_group( 'With no key, the row keeps what was ticked and says what is missing' );

update_option( SAHAJ_ATLAS_OPTION_KEY, '' );
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array( 'nl', 'fr' ) );
sahaj_lang_answer( array( 'availableLocales' => array( 'en', 'de' ) ) );

$sahaj_lang_html = sahaj_lang_row();

// ⚠ Printing no boxes would post nothing, and saving any other setting would then untick them all.
sahaj_is( 'the saved languages stay ticked', array( 'nl' => true, 'fr' => true ), sahaj_lang_boxes( $sahaj_lang_html ) );
sahaj_ok( 'it says to add the key', false !== strpos( $sahaj_lang_html, 'Add your API key' ) );
sahaj_ok( 'and that what was ticked stays', false !== strpos( $sahaj_lang_html, 'stay ticked' ) );
sahaj_is( 'without asking SahajCloud', 0, count( $GLOBALS['sahaj_lang_requests'] ) );

update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );

$sahaj_lang_html = sahaj_lang_row();

sahaj_is( 'with nothing saved there is nothing to tick', array(), sahaj_lang_boxes( $sahaj_lang_html ) );
sahaj_ok( 'and nothing said about what was ticked', false === strpos( $sahaj_lang_html, 'stay ticked' ) );

update_option( SAHAJ_ATLAS_OPTION_KEY, 'test-key-123' );

// ---------------------------------------------------------------------------------------------

sahaj_group( 'A language is named in itself, or in another' );

// ⚠ ICU is what knows these, and it is a PHP extension a host may lack. The label is then the code,
// which names the language less well and breaks nothing.
if ( class_exists( 'Locale' ) ) {
	sahaj_is( 'German as Deutsch', 'Deutsch', sahaj_atlas_language_name( 'de' ) );
	sahaj_is( 'French with a capital, though ICU writes it small', 'Français', sahaj_atlas_language_name( 'fr' ) );
	sahaj_is( 'and in another language, as WordPress spells its locale', 'Duits', sahaj_atlas_language_name( 'de', 'nl_NL' ) );
} else {
	sahaj_is( 'without ICU, by its code', 'de', sahaj_atlas_language_name( 'de' ) );
}

sahaj_is( 'a code nothing names stays the code', 'zz', sahaj_atlas_language_name( 'zz' ) );

// ---------------------------------------------------------------------------------------------

// Leave nothing behind: no stub, no cached list, no ticked language, and the key as it was.
remove_filter( 'pre_http_request', 'sahaj_lang_http_stub', 10 );
delete_transient( sahaj_atlas_locales_slot( 'test-key-123' ) );
update_option( SAHAJ_ATLAS_OPTION_LOCALES, array() );
update_option( SAHAJ_ATLAS_OPTION_KEY, $sahaj_lang_key );
