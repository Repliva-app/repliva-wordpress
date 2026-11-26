<?php
/**
 * Settings › Repliva admin page.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the setting, renders the page and answers "Test connection".
 */
class Repliva_Settings {

	const PAGE  = 'repliva';
	const GROUP = 'repliva';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_repliva_test_connection', array( __CLASS__, 'test_connection' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( REPLIVA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the page under Settings.
	 */
	public static function menu() {
		add_options_page(
			__( 'Repliva', 'repliva' ),
			__( 'Repliva', 'repliva' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'repliva' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the option. The page renders its own fields (see render_page()).
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			REPLIVA_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => repliva_defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Clean every submitted value; keep the old one when a value is invalid.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$old = repliva_settings();
		// options.php has already unslashed the submitted values.
		$in  = is_array( $input ) ? $input : array();
		$out = $old;

		$out['bubble'] = empty( $in['bubble'] ) ? 0 : 1;

		// Widget key; the whole embed snippet may be pasted, so pick the key out of it.
		$key = isset( $in['key'] ) ? repliva_extract_key( (string) $in['key'] ) : '';
		if ( '' === $key || repliva_is_valid_key( $key ) ) {
			$out['key'] = $key;
		} else {
			add_settings_error( REPLIVA_OPTION, 'repliva_key', __( 'The widget key should look like wc_ followed by 24 letters and numbers. It was not changed.', 'repliva' ) );
		}

		// The Repliva address is fixed per plugin release; forget any old saved value.
		unset( $out['base_url'] );

		// Identity secret: blank keeps the saved one; the checkbox removes it.
		$secret = isset( $in['secret'] ) ? trim( sanitize_text_field( $in['secret'] ) ) : '';
		if ( ! empty( $in['secret_clear'] ) ) {
			$out['secret'] = '';
		} elseif ( '' !== $secret ) {
			if ( repliva_is_valid_secret( $secret ) ) {
				$out['secret'] = $secret;
			} else {
				add_settings_error( REPLIVA_OPTION, 'repliva_secret', __( 'The identity verification secret should start with wis_. It was not changed.', 'repliva' ) );
			}
		}

		$lang        = isset( $in['lang'] ) ? sanitize_key( $in['lang'] ) : 'auto';
		$out['lang'] = in_array( $lang, array( 'auto', 'en', 'fr', 'ar' ), true ) ? $lang : 'auto';

		$out['open']        = empty( $in['open'] ) ? 0 : 1;
		$out['hide_mobile'] = empty( $in['hide_mobile'] ) ? 0 : 1;

		$display        = isset( $in['display'] ) ? sanitize_key( $in['display'] ) : 'everywhere';
		$out['display'] = in_array( $display, array( 'everywhere', 'post_types' ), true ) ? $display : 'everywhere';

		$public            = array_keys( get_post_types( array( 'public' => true ) ) );
		$types             = isset( $in['post_types'] ) && is_array( $in['post_types'] ) ? array_map( 'sanitize_key', $in['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, $public ) );

		$lines = isset( $in['exclude'] ) ? preg_split( '/\r\n|\r|\n/', (string) $in['exclude'] ) : array();
		$lines = array_filter( array_map( array( __CLASS__, 'sanitize_pattern' ), $lines ) );
		$out['exclude'] = implode( "\n", array_unique( $lines ) );

		if ( Repliva_WooCommerce::active() ) {
			$out['woo_identify']    = empty( $in['woo_identify'] ) ? 0 : 1;
			$out['woo_attributes']  = empty( $in['woo_attributes'] ) ? 0 : 1;
			$out['woo_account_tab'] = empty( $in['woo_account_tab'] ) ? 0 : 1;
			if ( (int) $old['woo_account_tab'] !== $out['woo_account_tab'] ) {
				update_option( 'repliva_flush_rewrite', 1, false );
			}
		}

		return $out;
	}

	/**
	 * One "hide on" pattern: a path with optional * wildcards.
	 *
	 * @param string $line Raw line.
	 * @return string
	 */
	public static function sanitize_pattern( $line ) {
		$line = trim( sanitize_text_field( $line ) );
		return preg_replace( '/[^A-Za-z0-9\/\-_.~*%?=&+]/', '', $line );
	}

	/**
	 * Load the page script on our page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'repliva-admin', REPLIVA_URL . 'assets/admin.css', array(), self::asset_version( 'assets/admin.css' ) );
		wp_enqueue_script( 'repliva-admin', REPLIVA_URL . 'assets/admin.js', array(), self::asset_version( 'assets/admin.js' ), true );
		wp_localize_script(
			'repliva-admin',
			'replivaAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'repliva_test_connection' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'repliva' ),
					/* translators: %s: the chat widget's name. */
					'ok'      => __( 'Connected to “%s”.', 'repliva' ),
					'failed'  => __( 'Could not reach Repliva.', 'repliva' ),
					'copy'    => __( 'Copy', 'repliva' ),
					'copied'  => __( 'Copied', 'repliva' ),
					'copyErr' => __( 'Select the text and copy it', 'repliva' ),
				),
			)
		);
	}

	/**
	 * Cache-busting version of a plugin file: the plugin version plus its change time.
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		$time = @filemtime( REPLIVA_DIR . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file just falls back to the plugin version.
		return REPLIVA_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * AJAX: fetch the widget's settings from Repliva and report its name.
	 */
	public static function test_connection() {
		check_ajax_referer( 'repliva_test_connection', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'repliva' ) ), 403 );
		}

		$key  = isset( $_POST['key'] ) ? repliva_extract_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- repliva_extract_key() returns only "wc_" + hex, or the trimmed input that is then rejected.
		$base = repliva_base_url();
		if ( ! repliva_is_valid_key( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a widget key first: wc_ followed by 24 letters and numbers.', 'repliva' ) ) );
		}

		$response = wp_remote_get(
			untrailingslashit( $base ) . '/api/widget/' . rawurlencode( $key ),
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json',
					// Ask as this site would, so the widget's allowed-sites list is checked too.
					'Origin' => untrailingslashit( home_url() ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && is_array( $body ) ) {
			$name = isset( $body['title'] ) && is_string( $body['title'] ) ? $body['title'] : ( isset( $body['name'] ) && is_string( $body['name'] ) ? $body['name'] : $key );
			wp_send_json_success(
				array(
					'name'   => sanitize_text_field( $name ),
					'online' => ! empty( $body['online'] ),
				)
			);
		}

		if ( 404 === $code ) {
			$message = __( 'No chat widget has this key. Check it in Repliva under Channels › Website chat.', 'repliva' );
		} elseif ( 403 === $code ) {
			$message = __( 'This widget does not allow this site. Add this site’s address to its allowed sites in Repliva.', 'repliva' );
		} elseif ( is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) ) {
			$message = sanitize_text_field( $body['error'] );
		} else {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'Repliva answered with HTTP %d.', 'repliva' ), $code );
		}
		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * Field name for a setting.
	 *
	 * @param string $name Setting name.
	 * @return string
	 */
	private static function name( $name ) {
		return REPLIVA_OPTION . '[' . $name . ']';
	}

	/**
	 * An on/off switch bound to a 0/1 setting.
	 *
	 * @param string $setting     Setting name.
	 * @param string $label       Visible label.
	 * @param string $description Optional help under the label.
	 */
	private static function switch_row( $setting, $label, $description = '' ) {
		$id = 'repliva_' . $setting;
		?>
		<div class="rp-row rp-row--switch">
			<div class="rp-row__text">
				<label class="rp-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( '' !== $description ) : ?>
					<p class="rp-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</div>
			<span class="rp-switch">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" role="switch" name="<?php echo esc_attr( self::name( $setting ) ); ?>" value="1" <?php checked( 1, (int) repliva_setting( $setting ) ); ?>>
				<span class="rp-switch__track" aria-hidden="true"></span>
			</span>
		</div>
		<?php
	}

	/**
	 * The Repliva mark, drawn in the current text colour.
	 */
	private static function logo() {
		?>
		<svg class="rp-logo" viewBox="0 0 32 32" width="36" height="36" aria-hidden="true" focusable="false"><g fill="currentColor"><path d="M2 11.18A8.01 8.01 0 0 1 10.01 3.17h8.65A7.34 8.01 0 0 1 11.32 11.18Z"/><path d="M19.47 3.17h2.56A8.01 8.01 0 0 1 30 11.18h-3.2A7.34 8.01 0 0 1 19.47 3.17Z"/><path d="M2 28.83v-8.82A8.01 8.01 0 0 1 10.01 11.99h1.31A7.34 8.01 0 0 1 18.66 20.01h-8.65v.81A8.01 8.01 0 0 1 2 28.83Z"/><path d="M26.8 11.99H30A8.01 8.01 0 0 1 22.03 20.01h-2.56A7.34 8.01 0 0 1 26.8 11.99Z"/><path d="M10.82 20.82h11.21A8.01 8.01 0 0 1 30 28.83H18.84A8.01 8.01 0 0 1 10.82 20.82Z"/></g></svg>
		<?php
	}

	/**
	 * The settings page: Repliva-styled cards around one Settings API form.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$live = repliva_setting( 'bubble' ) && repliva_is_valid_key( (string) repliva_setting( 'key' ) );
		?>
		<div class="wrap rp">
			<h1 class="screen-reader-text"><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php // Pages under Settings print settings_errors() themselves (options-head.php). ?>

			<header class="rp-head">
				<?php self::logo(); ?>
				<div class="rp-head__text">
					<p class="rp-head__title"><?php esc_html_e( 'Repliva', 'repliva' ); ?></p>
					<p class="rp-head__sub"><?php esc_html_e( 'Your AI assistant on every page of your site.', 'repliva' ); ?></p>
				</div>
				<span class="rp-pill <?php echo esc_attr( $live ? 'rp-pill--on' : 'rp-pill--off' ); ?>" id="repliva-status">
					<span class="rp-pill__dot" aria-hidden="true"></span>
					<?php echo esc_html( $live ? __( 'Live on your site', 'repliva' ) : __( 'Not on your site', 'repliva' ) ); ?>
				</span>
			</header>

			<form action="options.php" method="post" class="rp-form">
				<?php settings_fields( self::GROUP ); ?>

				<?php self::card_bubble(); ?>
				<?php self::card_behaviour(); ?>
				<?php self::card_identity(); ?>
				<?php
				if ( Repliva_WooCommerce::active() ) {
					self::card_woo();
					self::card_orders();
				}
				?>
				<?php self::card_inline(); ?>

				<div class="rp-actions">
					<?php submit_button( __( 'Save changes', 'repliva' ), 'rp-button', 'submit', false ); ?>
				</div>
				<?php self::service_info(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Chat bubble: on/off, widget key, and where it shows.
	 */
	private static function card_bubble() {
		$display  = repliva_setting( 'display' );
		$selected = (array) repliva_setting( 'post_types' );
		$types    = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		?>
		<section class="rp-card" aria-labelledby="rp-bubble-title">
			<div class="rp-row rp-row--switch rp-row--head">
				<div class="rp-row__text">
					<h2 class="rp-card__title" id="rp-bubble-title"><?php esc_html_e( 'Chat bubble', 'repliva' ); ?></h2>
					<p class="rp-help"><?php esc_html_e( 'The Repliva chat in a bubble at the corner of your pages.', 'repliva' ); ?></p>
				</div>
				<span class="rp-switch">
					<input type="checkbox" id="repliva_bubble" role="switch" aria-label="<?php esc_attr_e( 'Show the chat bubble', 'repliva' ); ?>" name="<?php echo esc_attr( self::name( 'bubble' ) ); ?>" value="1" <?php checked( 1, (int) repliva_setting( 'bubble' ) ); ?>>
					<span class="rp-switch__track" aria-hidden="true"></span>
				</span>
			</div>

			<div class="rp-field">
				<label class="rp-label" for="repliva_key"><?php esc_html_e( 'Widget key', 'repliva' ); ?></label>
				<div class="rp-inline">
					<input type="text" id="repliva_key" class="rp-input rp-input--mono" name="<?php echo esc_attr( self::name( 'key' ) ); ?>" value="<?php echo esc_attr( repliva_setting( 'key' ) ); ?>" placeholder="wc_…" autocomplete="off" spellcheck="false" aria-describedby="repliva-key-help repliva-test-result">
					<button type="button" class="rp-button rp-button--ghost" id="repliva-test"><?php esc_html_e( 'Test connection', 'repliva' ); ?></button>
				</div>
				<p class="rp-help" id="repliva-key-help"><?php esc_html_e( 'In Repliva, open Channels › Website chat and copy the data-key from the embed code. Pasting the whole code works too.', 'repliva' ); ?></p>
				<p class="rp-result" id="repliva-test-result" role="status" aria-live="polite"></p>
			</div>

			<div class="rp-depends" data-depends="repliva_bubble">
				<fieldset class="rp-field">
					<legend class="rp-label"><?php esc_html_e( 'Show it on', 'repliva' ); ?></legend>
					<div class="rp-segmented">
						<label><input type="radio" name="<?php echo esc_attr( self::name( 'display' ) ); ?>" value="everywhere" <?php checked( 'everywhere', $display ); ?>><span><?php esc_html_e( 'Every page', 'repliva' ); ?></span></label>
						<label><input type="radio" name="<?php echo esc_attr( self::name( 'display' ) ); ?>" value="post_types" <?php checked( 'post_types', $display ); ?>><span><?php esc_html_e( 'Only some content types', 'repliva' ); ?></span></label>
					</div>
					<div class="rp-chips" data-show-when="post_types">
						<?php foreach ( $types as $type ) : ?>
							<label class="rp-chip"><input type="checkbox" name="<?php echo esc_attr( self::name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $selected, true ) ); ?>><span><?php echo esc_html( $type->labels->name ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<div class="rp-field">
					<label class="rp-label" for="repliva_exclude"><?php esc_html_e( 'Hide it on these pages', 'repliva' ); ?></label>
					<textarea id="repliva_exclude" class="rp-input rp-input--mono" rows="3" name="<?php echo esc_attr( self::name( 'exclude' ) ); ?>" placeholder="/checkout/*" aria-describedby="repliva-exclude-help"><?php echo esc_textarea( repliva_setting( 'exclude' ) ); ?></textarea>
					<p class="rp-help" id="repliva-exclude-help"><?php esc_html_e( 'One address per line. * matches anything, for example /checkout/* or /landing-*.', 'repliva' ); ?></p>
				</div>

				<?php self::switch_row( 'hide_mobile', __( 'Hide it on phones', 'repliva' ) ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * Language and open on load.
	 */
	private static function card_behaviour() {
		$current = repliva_setting( 'lang' );
		$choices = array(
			'auto' => __( 'Automatic (visitor’s browser)', 'repliva' ),
			'en'   => __( 'English', 'repliva' ),
			'fr'   => __( 'French', 'repliva' ),
			'ar'   => __( 'Arabic', 'repliva' ),
		);
		?>
		<section class="rp-card" aria-labelledby="rp-behaviour-title">
			<h2 class="rp-card__title" id="rp-behaviour-title"><?php esc_html_e( 'Language and behaviour', 'repliva' ); ?></h2>
			<div class="rp-field">
				<label class="rp-label" for="repliva_lang"><?php esc_html_e( 'Language', 'repliva' ); ?></label>
				<select id="repliva_lang" class="rp-input rp-select" name="<?php echo esc_attr( self::name( 'lang' ) ); ?>">
					<?php foreach ( $choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php self::switch_row( 'open', __( 'Open the chat when a page loads', 'repliva' ) ); ?>
		</section>
		<?php
	}

	/**
	 * A value with a Copy button.
	 *
	 * @param string $id    Unique id for the value.
	 * @param string $value Text to show and copy.
	 * @param bool   $block Wrap long text on several lines.
	 */
	private static function copy_pill( $id, $value, $block = false ) {
		?>
		<div class="rp-copy<?php echo $block ? ' rp-copy--block' : ''; ?>">
			<code class="rp-code" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $value ); ?></code>
			<button type="button" class="rp-copy__button" data-copy="<?php echo esc_attr( $id ); ?>" aria-describedby="<?php echo esc_attr( $id . '-status' ); ?>">
				<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><rect x="9" y="9" width="11" height="11" rx="2.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 15V6.5A2.5 2.5 0 0 1 7.5 4H15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
				<span class="rp-copy__label"><?php esc_html_e( 'Copy', 'repliva' ); ?></span>
			</button>
			<span class="screen-reader-text" id="<?php echo esc_attr( $id . '-status' ); ?>" role="status" aria-live="polite"></span>
		</div>
		<?php
	}

	/**
	 * Identity verification: the secret that signs signed-in users and order lookups.
	 */
	private static function card_identity() {
		$saved = '' !== (string) repliva_setting( 'secret' );
		?>
		<section class="rp-card" aria-labelledby="rp-identity-title">
			<div class="rp-row__text">
				<h2 class="rp-card__title" id="rp-identity-title"><?php esc_html_e( 'Identity verification', 'repliva' ); ?> <span class="rp-tag"><?php esc_html_e( 'Optional', 'repliva' ); ?></span></h2>
				<p class="rp-help"><?php esc_html_e( 'Recognises people who are signed in to this site, so their conversations follow them on every device, and lets your agent look up their orders safely.', 'repliva' ); ?></p>
			</div>
			<div class="rp-field">
				<label class="rp-label" for="repliva_secret"><?php esc_html_e( 'Identity secret', 'repliva' ); ?></label>
				<input type="password" id="repliva_secret" class="rp-input rp-input--mono" name="<?php echo esc_attr( self::name( 'secret' ) ); ?>" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( $saved ? __( 'Saved. Leave empty to keep it.', 'repliva' ) : 'wis_…' ); ?>" aria-describedby="repliva-secret-help">
				<p class="rp-help" id="repliva-secret-help"><?php esc_html_e( 'In Repliva, open Channels › Website chat › Identity verification, click “Create secret” and paste it here. It stays on this server and is never sent to browsers.', 'repliva' ); ?></p>
				<?php if ( $saved ) : ?>
					<label class="rp-check"><input type="checkbox" name="<?php echo esc_attr( self::name( 'secret_clear' ) ); ?>" value="1"> <?php esc_html_e( 'Remove the saved secret', 'repliva' ); ?></label>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * WooCommerce context.
	 */
	private static function card_woo() {
		?>
		<section class="rp-card" aria-labelledby="rp-woo-title">
			<h2 class="rp-card__title" id="rp-woo-title"><?php esc_html_e( 'WooCommerce', 'repliva' ); ?></h2>
			<?php self::switch_row( 'woo_attributes', __( 'Share the cart and the product being viewed', 'repliva' ), __( 'Items, total and currency of the cart, and the product name and SKU, so the assistant knows what the customer is looking at.', 'repliva' ) ); ?>
			<?php self::switch_row( 'woo_account_tab', __( 'Add a Support tab to My Account', 'repliva' ), __( 'Customers can chat from their account page.', 'repliva' ) ); ?>
			<?php self::switch_row( 'woo_identify', __( 'Use billing details for signed-in customers', 'repliva' ), __( 'Name, email and phone from the billing address. Needs the identity secret.', 'repliva' ) ); ?>
		</section>
		<?php
	}

	/**
	 * Order lookup: the endpoint to add as a custom tool in Repliva.
	 */
	private static function card_orders() {
		$ready       = Repliva_Orders::available();
		$https       = 0 === strpos( Repliva_Orders::endpoint(), 'https://' );
		$description = __( 'Look up a WooCommerce order. Use it before discussing any order, with the order number and, if the customer gave it, the email used at checkout. Share details only when belongsToCustomer is true. Otherwise ask for the email used at checkout and say nothing about the order.', 'repliva' );
		?>
		<section class="rp-card" aria-labelledby="rp-orders-title">
			<div class="rp-row rp-row--head">
				<div class="rp-row__text">
					<h2 class="rp-card__title" id="rp-orders-title"><?php esc_html_e( 'Order lookup for your agent', 'repliva' ); ?></h2>
					<p class="rp-help"><?php esc_html_e( 'Your agent can check an order’s status, items and tracking, and only tells customers about their own orders.', 'repliva' ); ?></p>
				</div>
				<span class="rp-pill <?php echo esc_attr( $ready ? 'rp-pill--on' : 'rp-pill--off' ); ?>">
					<span class="rp-pill__dot" aria-hidden="true"></span>
					<?php echo esc_html( $ready ? __( 'Ready', 'repliva' ) : __( 'Needs the identity secret', 'repliva' ) ); ?>
				</span>
			</div>

			<?php if ( ! $https ) : ?>
				<p class="rp-note"><?php esc_html_e( 'Repliva only calls https addresses. Serve this site over https to use order lookup.', 'repliva' ); ?></p>
			<?php endif; ?>

			<div class="rp-field">
				<span class="rp-label"><?php esc_html_e( 'Endpoint', 'repliva' ); ?></span>
				<?php self::copy_pill( 'repliva-order-url', Repliva_Orders::endpoint() ); ?>
			</div>

			<ol class="rp-steps">
				<li><?php esc_html_e( 'Save the identity secret above.', 'repliva' ); ?></li>
				<li><?php esc_html_e( 'In Repliva, open Automation › Custom tools and add a tool.', 'repliva' ); ?></li>
				<li>
					<?php esc_html_e( 'Name it', 'repliva' ); ?>
					<?php self::copy_pill( 'repliva-order-name', 'order_lookup' ); ?>
				</li>
				<li><?php esc_html_e( 'Method POST, and paste the endpoint above as the address.', 'repliva' ); ?></li>
				<li><?php esc_html_e( 'Add two parameters: orderNumber (text, required) and email (text, optional).', 'repliva' ); ?></li>
				<li>
					<?php esc_html_e( 'Use this description, so the agent knows when to call it:', 'repliva' ); ?>
					<?php self::copy_pill( 'repliva-order-description', $description, true ); ?>
				</li>
			</ol>
			<p class="rp-help"><?php esc_html_e( 'Optional: a second tool named my_orders, method POST, no parameters, at the address below, lists a signed-in customer’s five latest orders.', 'repliva' ); ?></p>
			<?php self::copy_pill( 'repliva-orders-url', Repliva_Orders::endpoint( 'orders' ) ); ?>
		</section>
		<?php
	}

	/**
	 * How to put the chat inside a page.
	 */
	private static function card_inline() {
		?>
		<section class="rp-card" aria-labelledby="rp-inline-title">
			<h2 class="rp-card__title" id="rp-inline-title"><?php esc_html_e( 'Chat inside a page', 'repliva' ); ?></h2>
			<p class="rp-help"><?php esc_html_e( 'For a contact or help page: add the “Repliva Chat” block in the editor, or this shortcode.', 'repliva' ); ?></p>
			<?php self::copy_pill( 'repliva-shortcode', '[repliva_chat height="600"]' ); ?>
		</section>
		<?php
	}

	/**
	 * The Repliva service the plugin talks to: information, set by the plugin release.
	 */
	private static function service_info() {
		?>
		<p class="rp-meta">
			<?php
			printf(
				/* translators: 1: Repliva address, 2: plugin version. */
				esc_html__( 'Connected service: %1$s · Plugin version %2$s', 'repliva' ),
				'<code>' . esc_html( repliva_base_url() ) . '</code>',
				esc_html( REPLIVA_VERSION )
			);
			?>
		</p>
		<?php
	}
}
