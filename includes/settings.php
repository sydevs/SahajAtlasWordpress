<?php
/**
 * The settings screen: six fields, one button, and the status panel.
 *
 * ⚠ These six settings are the whole permitted surface. Every option is something to document,
 * migrate, support, and get wrong, and one non-technical volunteer installs this plugin per site.
 * The routing prefix and the brand come from the client record; the map flag is set per embed.
 * A setting needs a use case somebody actually hit: AGENTS.md principle 4 names each one's,
 * including the owner's calls on the fifth (2026-12-22) and the sixth (2026-12-23).
 *
 * @package SahajAtlas
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the six options. On `init` — `register_setting()` takes translated labels.
 */
function sahaj_atlas_register_settings() {
	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_KEY,
		array(
			'type'              => 'string',
			'label'             => __( 'API key', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_key',
			'default'           => '',
			// ⚠ Use `get_option`, never `get_site_option`. At least one target site is multisite,
			// and two sites sharing one key would report as one embed.
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT,
		array(
			'type'              => 'string',
			'label'             => __( 'Use my SEO plugin\'s description instead', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_checkbox',
			'default'           => '',
			// ⚠ Per site, like the key. On a multisite network one site may write its own atlas
			// description while the next one wants ours.
			'show_in_rest'      => false,
		)
	);

	// ⚠ Registered after the key, and the order matters: `options.php` saves in this order, so a
	// key pasted in the same submission is already stored when this one checks its route with it.
	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_START_ROUTE,
		array(
			'type'              => 'string',
			'label'             => __( 'Starting place', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_start_route',
			'default'           => '',
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_INTRO,
		array(
			'type'              => 'string',
			'label'             => __( 'Show a how-to line under the atlas title', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_checkbox',
			'default'           => '',
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_COLLAPSE,
		array(
			'type'              => 'string',
			'label'             => __( 'Start long lists short, with a Show more button', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_checkbox',
			'default'           => '',
			'show_in_rest'      => false,
		)
	);

	register_setting(
		'sahaj_atlas',
		SAHAJ_ATLAS_OPTION_LOCALES,
		array(
			'type'              => 'array',
			'label'             => __( 'Languages in the map', 'sahaj-atlas' ),
			'sanitize_callback' => 'sahaj_atlas_sanitize_saved_locales',
			'default'           => array(),
			'show_in_rest'      => false,
		)
	);
}

/**
 * A key is an opaque token from SahajCloud. Keep it to the characters one can contain.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function sahaj_atlas_sanitize_key( $value ) {
	return preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $value );
}

/**
 * A checkbox stores `1` or an empty string, and nothing else ever reaches the option.
 *
 * ⚠ An unchecked box posts nothing at all, and `options.php` then hands this callback `null`. The
 * form below also posts a hidden `0` before the box, so the value is never absent. Both halves
 * matter: the hidden field keeps the option honest when the form is submitted, and this callback
 * keeps it honest when anything else writes it.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function sahaj_atlas_sanitize_checkbox( $value ) {
	return '1' === (string) $value ? '1' : '';
}

/**
 * Whether a checkbox option is ticked.
 *
 * The read half of the `1`-or-empty contract `sahaj_atlas_sanitize_checkbox()` writes, so the two
 * halves cannot drift apart.
 *
 * @param string $option Option name.
 * @return bool
 */
function sahaj_atlas_option_ticked( $option ) {
	return '1' === (string) get_option( $option, '' );
}

/**
 * Store the route a volunteer pasted, once the atlas confirms it names a place.
 *
 * A refused or unknown address keeps the previous value and says why, so a typo never quietly
 * sends the Atlas page to the world list. An answer that never arrives saves anyway, with a
 * warning: an unreachable API on the day of saving says nothing about the route.
 *
 * ⚠ Memoised. Core runs a sanitize callback twice when an option is first added — once in
 * `update_option()`, again in `add_option()` — which would ask SahajCloud twice and print every
 * message twice.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function sahaj_atlas_sanitize_start_route( $value ) {
	static $done = array();

	$input = is_string( $value ) ? trim( $value ) : '';

	if ( isset( $done[ $input ] ) ) {
		return $done[ $input ];
	}

	$previous = sahaj_atlas_start_route();
	$route    = sahaj_atlas_route_from_input( $input );

	if ( '' !== $input && '' === $route ) {
		sahaj_atlas_start_route_notice(
			__( 'That address is not a place in the atlas. Open your country or city on sahajatlas.com, and copy the address from your browser.', 'sahaj-atlas' )
		);

		$done[ $input ]    = $previous;
		$done[ $previous ] = $previous;

		return $previous;
	}

	if ( '' !== $route && $route !== $previous ) {
		$answer = sahaj_atlas_seo_request( $route, '' );

		if ( 404 === $answer['status'] ) {
			sahaj_atlas_start_route_notice(
				sprintf(
					/* translators: %s: the route that was entered, such as /gb/london. */
					__( 'The atlas has no country, city or class at %s, so the Atlas page still opens where it did. Check the address on sahajatlas.com.', 'sahaj-atlas' ),
					esc_html( $route )
				)
			);

			$done[ $input ]    = $previous;
			$done[ $previous ] = $previous;

			return $previous;
		}

		if ( 200 !== $answer['status'] ) {
			sahaj_atlas_start_route_notice(
				sprintf(
					/* translators: %s: the route that was saved, such as /gb/london. */
					__( 'Saved %s, but Sahaj Atlas could not be reached to check it. Open your Atlas page to make sure it shows the right place.', 'sahaj-atlas' ),
					esc_html( $route )
				),
				'warning'
			);
		}
	}

	// Under its own spelling too: core's second pass hands back the route this one returned.
	$done[ $input ] = $route;
	$done[ $route ] = $route;

	return $route;
}

/**
 * One message under the "Starting place" field.
 *
 * ⚠ Core interpolates the message into `<p><strong>…</strong></p>` unescaped, so a route named in
 * one is escaped by its caller. A route keeps every character but a control one, a slash and
 * `?#`, so a pasted address can carry markup into this notice.
 *
 * ⚠ `add_settings_error()` exists only in wp-admin. The sanitize callback also runs for any other
 * `update_option()` — WP-CLI, a migration, a test — where calling it would be fatal.
 *
 * @param string $message Already translated.
 * @param string $type    `error` or `warning`.
 */
function sahaj_atlas_start_route_notice( $message, $type = 'error' ) {
	if ( function_exists( 'add_settings_error' ) ) {
		add_settings_error( SAHAJ_ATLAS_OPTION_START_ROUTE, 'sahaj-atlas-start-route', $message, $type );
	}
}

/**
 * Keep the ticked codes, once each, in the order they arrived: tags as SahajCloud writes them
 * (`nl`, `pt-BR`), so the comma that separates the script's languages never rides in one. A save
 * needs no network, so nothing checks them against SahajCloud's list.
 *
 * ⚠ An unticked box posts nothing, and `options.php` then hands this `null`: a site ticking none.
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
 * The ticked codes, in SahajCloud's order where the settings screen's cached list knows it.
 *
 * ⚠ The screen lists the ticked languages first, so a box ticked today posts after the ones ticked
 * before. The first saved language is the fallback the atlas opens in, so the save puts them back
 * in SahajCloud's order rather than the order they were ticked in.
 *
 * @param mixed $value Submitted value.
 * @return string[]
 */
function sahaj_atlas_sanitize_saved_locales( $value ) {
	$codes     = sahaj_atlas_sanitize_locales( $value );
	$published = get_transient( sahaj_atlas_locales_slot( sahaj_atlas_api_key() ) );

	if ( ! is_array( $published ) ) {
		return $codes;
	}

	return array_values( array_unique( array_merge( array_intersect( $published, $codes ), $codes ) ) );
}

/**
 * Print one checkbox row of the settings table.
 *
 * ⚠ The hidden field is what makes "unchecked" arrive at all. An unchecked box posts nothing, so
 * without this line the box cannot be turned off again once it has been turned on.
 *
 * @param string $option      The option name; also the row's field id, with dashes.
 * @param string $heading     Already translated.
 * @param string $label       Already translated.
 * @param string $description Already translated.
 * @param bool   $checked     Whether the box is ticked.
 */
function sahaj_atlas_checkbox_row( $option, $heading, $label, $description, $checked ) {
	$id = str_replace( '_', '-', $option );
	?>
	<tr>
		<th scope="row"><?php echo esc_html( $heading ); ?></th>
		<td>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0" />
			<label for="<?php echo esc_attr( $id ); ?>">
				<input
					id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( $option ); ?>"
					type="checkbox"
					value="1"
					<?php checked( $checked ); ?>
				/>
				<?php echo esc_html( $label ); ?>
			</label>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		</td>
	</tr>
	<?php
}

/**
 * A language's own name, in that language: `Deutsch` for `de`.
 *
 * ICU knows them where PHP has the `intl` extension. WordPress's own list of language names is a
 * request to wordpress.org, which a label does not justify, so without `intl`, or for a code ICU
 * cannot name, the label is the code.
 *
 * @param string $code A locale code.
 * @param string $in   The locale to name it in, such as `get_user_locale()`; itself by default.
 * @return string
 */
function sahaj_atlas_language_name( $code, $in = '' ) {
	if ( ! class_exists( 'Locale' ) ) {
		return $code;
	}

	$name = (string) Locale::getDisplayName( $code, '' === $in ? $code : $in );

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
 * With a list, the boxes are the languages SahajCloud publishes, the ticked ones first, each group in
 * SahajCloud's order. A saved language it no longer publishes has no box, and the next save drops it.
 */
function sahaj_atlas_locales_row() {
	$saved     = sahaj_atlas_saved_locales();
	$published = sahaj_atlas_published_locales();
	$shown     = null === $published ? $saved : array_merge( array_intersect( $published, $saved ), array_diff( $published, $saved ) );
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
							: esc_html__( 'The list of languages could not be loaded from Sahaj Atlas. Try again in a few minutes.', 'sahaj-atlas' );
						?>
					</p>
					<?php if ( $saved ) : ?>
						<p><?php echo esc_html__( 'The languages you ticked before stay ticked.', 'sahaj-atlas' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $shown ) : ?>
				<?php
				// Printed in the footer, so enqueueing here, as the row renders, is still in time.
				wp_enqueue_script( 'sahaj-atlas-settings', SAHAJ_ATLAS_URL . 'assets/settings.js', array(), SAHAJ_ATLAS_VERSION, true );
				?>
				<p id="sahaj-atlas-locales-filter-row" style="margin: 0 0 8px;" hidden>
					<label class="screen-reader-text" for="sahaj-atlas-locales-filter"><?php echo esc_html__( 'Filter languages', 'sahaj-atlas' ); ?></label>
					<input id="sahaj-atlas-locales-filter" class="regular-text" type="search" placeholder="<?php echo esc_attr__( 'Filter languages', 'sahaj-atlas' ); ?>" />
				</p>
				<?php // ⚠ The height ends partway down a row, so the box reads as one that scrolls. ?>
				<fieldset id="sahaj-atlas-locales" class="wp-tab-panel regular-text" style="box-sizing: border-box; max-height: 220px;">
					<legend class="screen-reader-text"><span><?php echo esc_html( $heading ); ?></span></legend>
					<ul>
						<?php foreach ( $shown as $code ) : ?>
							<?php $id = 'sahaj-atlas-locales-' . $code; ?>
							<li>
								<label for="<?php echo esc_attr( $id ); ?>">
									<input
										id="<?php echo esc_attr( $id ); ?>"
										name="<?php echo esc_attr( SAHAJ_ATLAS_OPTION_LOCALES ); ?>[]"
										type="checkbox"
										value="<?php echo esc_attr( $code ); ?>"
										<?php checked( in_array( $code, $saved, true ) ); ?>
									/>
									<?php
									$own   = sahaj_atlas_language_name( $code );
									$yours = sahaj_atlas_language_name( $code, get_user_locale() );
									?>
									<span lang="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $own ); ?></span>
									<?php if ( $yours !== $own ) : ?>
										(<?php echo esc_html( $yours ); ?>)
									<?php endif; ?>
								</label>
							</li>
						<?php endforeach; ?>
					</ul>
				</fieldset>
				<p id="sahaj-atlas-locales-none" hidden><?php echo esc_html__( 'No language matches.', 'sahaj-atlas' ); ?></p>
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

/**
 * Add the settings page under Settings.
 */
function sahaj_atlas_admin_menu() {
	add_options_page(
		__( 'Sahaj Atlas', 'sahaj-atlas' ),
		__( 'Sahaj Atlas', 'sahaj-atlas' ),
		'manage_options',
		'sahaj-atlas',
		'sahaj_atlas_settings_page'
	);
}

function sahaj_atlas_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key       = sahaj_atlas_api_key();
	$page_id   = sahaj_atlas_page_id();
	$has_page  = sahaj_atlas_page_is_healthy();
	$their_seo = sahaj_atlas_seo_host_describes_root();
	$start     = sahaj_atlas_start_route();
	$intro     = sahaj_atlas_intro_shown();
	$collapse  = sahaj_atlas_collapse_lists();
	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Sahaj Atlas', 'sahaj-atlas' ); ?></h1>

		<form action="options.php" method="post">
			<?php settings_fields( 'sahaj_atlas' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="sahaj-atlas-key"><?php echo esc_html__( 'API key', 'sahaj-atlas' ); ?></label>
					</th>
					<td>
						<input
							id="sahaj-atlas-key"
							name="<?php echo esc_attr( SAHAJ_ATLAS_OPTION_KEY ); ?>"
							type="text"
							class="regular-text code"
							value="<?php echo esc_attr( $key ); ?>"
							autocomplete="off"
						/>
						<p class="description">
							<?php
							echo esc_html__(
								'Ask the Sahaj Atlas team for a free key.',
								'sahaj-atlas'
							);
							?>
						</p>
					</td>
				</tr>
				<?php
				sahaj_atlas_checkbox_row(
					SAHAJ_ATLAS_OPTION_SEO_ROOT_OPT_OUT,
					__( 'Page description', 'sahaj-atlas' ),
					__( 'Use my SEO plugin\'s description instead', 'sahaj-atlas' ),
					__( 'Sahaj Atlas describes your Atlas page to search engines, in each visitor\'s language. Tick this to keep a description you wrote yourself. Country, city and class pages stay with Sahaj Atlas.', 'sahaj-atlas' ),
					$their_seo
				);
				?>
				<tr>
					<th scope="row">
						<label for="sahaj-atlas-start"><?php echo esc_html__( 'Starting place', 'sahaj-atlas' ); ?></label>
					</th>
					<td>
						<input
							id="sahaj-atlas-start"
							name="<?php echo esc_attr( SAHAJ_ATLAS_OPTION_START_ROUTE ); ?>"
							type="text"
							class="regular-text code"
							value="<?php echo esc_attr( '' === $start ? '' : untrailingslashit( SAHAJ_ATLAS_WIDGET_ORIGIN ) . $start ); ?>"
							placeholder="https://sahajatlas.com/gb"
							autocomplete="off"
						/>
						<p class="description">
							<?php
							echo esc_html__(
								'Optional. To open your Atlas page at your country or city, find it on sahajatlas.com and paste its address here. Your Atlas page\'s own address then becomes that place\'s.',
								'sahaj-atlas'
							);
							?>
						</p>
					</td>
				</tr>
				<?php
				sahaj_atlas_checkbox_row(
					SAHAJ_ATLAS_OPTION_INTRO,
					__( 'Introduction', 'sahaj-atlas' ),
					__( 'Show a how-to line under the atlas title', 'sahaj-atlas' ),
					__( 'Adds a short line under the atlas title telling visitors how to search, in each visitor\'s own language.', 'sahaj-atlas' ),
					$intro
				);
				sahaj_atlas_checkbox_row(
					SAHAJ_ATLAS_OPTION_COLLAPSE,
					__( 'Shorter lists', 'sahaj-atlas' ),
					__( 'Start long lists short, with a Show more button', 'sahaj-atlas' ),
					__( 'Start long lists at part of the screen\'s height, with a Show more button, so visitors can scroll past the atlas to the rest of the page.', 'sahaj-atlas' ),
					$collapse
				);
				sahaj_atlas_locales_row();
				?>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />

		<h2><?php echo esc_html__( 'The Atlas page', 'sahaj-atlas' ); ?></h2>
		<?php if ( $has_page ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: the page's title, linked to its editor. */
					esc_html__( 'Your atlas lives on %s.', 'sahaj-atlas' ),
					'<a href="' . esc_url( (string) get_edit_post_link( $page_id ) ) . '"><strong>'
						. esc_html( (string) get_the_title( $page_id ) ) . '</strong></a>'
				);
				?>
				<a href="<?php echo esc_url( (string) get_permalink( $page_id ) ); ?>" class="button">
					<?php echo esc_html__( 'View it', 'sahaj-atlas' ); ?>
				</a>
			</p>
			<p class="description">
				<?php echo esc_html__( 'Add it to your site menu so visitors can find it. You can rename it freely — the atlas follows.', 'sahaj-atlas' ); ?>
			</p>
		<?php else : ?>
			<p><?php echo esc_html__( 'You do not have an Atlas page yet.', 'sahaj-atlas' ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="sahaj_atlas_create_page" />
				<?php wp_nonce_field( 'sahaj_atlas_create_page' ); ?>
				<?php submit_button( __( 'Create the Atlas page', 'sahaj-atlas' ), 'primary', 'submit', false ); ?>
			</form>
		<?php endif; ?>

		<hr />

		<h2><?php echo esc_html__( 'Status', 'sahaj-atlas' ); ?></h2>
		<?php sahaj_atlas_render_diagnostics(); ?>
	</div>
	<?php
}

/**
 * Handle the create-page button.
 */
function sahaj_atlas_handle_create_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'sahaj-atlas' ) );
	}

	check_admin_referer( 'sahaj_atlas_create_page' );

	$result = sahaj_atlas_create_page();
	$status = is_wp_error( $result ) ? 'error' : 'created';

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'             => 'sahaj-atlas',
				'sahaj_atlas_page' => $status,
			),
			admin_url( 'options-general.php' )
		)
	);

	exit;
}

/**
 * Nudge an admin who installed the plugin and stopped there.
 *
 * This stays deliberately quiet. It shows only on the plugin's own screens and the Plugins list,
 * and only for the one failure that makes everything else pointless.
 */
function sahaj_atlas_admin_notices() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$here   = $screen ? $screen->id : '';

	if ( ! in_array( $here, array( 'plugins', 'settings_page_sahaj-atlas', 'dashboard' ), true ) ) {
		return;
	}

	if ( '' !== sahaj_atlas_api_key() ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
		esc_html__( 'Sahaj Atlas needs an API key before it can show anything.', 'sahaj-atlas' ),
		esc_url( admin_url( 'options-general.php?page=sahaj-atlas' ) ),
		esc_html__( 'Add it now', 'sahaj-atlas' )
	);
}
