<?php
/**
 * The floating chat bubble on the public site.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads widget.js in the footer and boots it with Repliva("init", {...}).
 */
class Repliva_Frontend {

	const HANDLE = 'repliva-widget';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether the bubble belongs on the current page.
	 *
	 * @return bool
	 */
	public static function should_load() {
		$load = repliva_setting( 'bubble' )
			&& repliva_is_valid_key( (string) repliva_setting( 'key' ) )
			&& ! is_admin()
			&& ! is_feed()
			&& ! is_embed()
			&& ! is_customize_preview();

		if ( $load && 'post_types' === repliva_setting( 'display' ) ) {
			$types = (array) repliva_setting( 'post_types' );
			$load  = ! empty( $types ) && is_singular( $types );
		}

		if ( $load && self::excluded( self::request_path() ) ) {
			$load = false;
		}

		/**
		 * Whether to load the Repliva chat bubble on this page.
		 *
		 * @param bool $load Whether to load it.
		 */
		return (bool) apply_filters( 'repliva_should_load', $load );
	}

	/**
	 * The path (and query) of the current request.
	 *
	 * @return string
	 */
	private static function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw sanitizes.
		return '' === $uri ? '/' : $uri;
	}

	/**
	 * Whether a request path matches one of the "hide on" patterns.
	 *
	 * A pattern without "?" is matched against the path alone; * matches
	 * anything. "/shop" also matches "/shop/".
	 *
	 * @param string $uri Request path and query.
	 * @return bool
	 */
	public static function excluded( $uri ) {
		$patterns = array_filter( array_map( 'trim', explode( "\n", (string) repliva_setting( 'exclude' ) ) ) );
		if ( empty( $patterns ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		foreach ( $patterns as $pattern ) {
			$subject = false === strpos( $pattern, '?' ) ? $path : $uri;
			$regex   = '#^' . str_replace( '\*', '.*', preg_quote( untrailingslashit( $pattern ), '#' ) ) . '/?$#i';
			if ( '' === untrailingslashit( $pattern ) ) {
				$regex = '#^/?$#';
			}
			if ( preg_match( $regex, $subject ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Options passed to Repliva("init", ...).
	 *
	 * @return array<string, mixed>
	 */
	public static function init_options() {
		$options = array(
			'key'     => (string) repliva_setting( 'key' ),
			'baseUrl' => repliva_base_url(),
		);

		$lang = repliva_language();
		if ( '' !== $lang ) {
			$options['lang'] = $lang;
		}
		if ( repliva_setting( 'open' ) ) {
			$options['open'] = true;
		}

		if ( is_user_logged_in() ) {
			/**
			 * The signed identity of the current visitor, or null.
			 *
			 * @param array|null $identity { id, hash, name?, email?, phone? }.
			 * @param WP_User    $user     The signed-in user.
			 */
			$user     = wp_get_current_user();
			$identity = apply_filters( 'repliva_user', repliva_user_identity( $user ), $user );
			if ( is_array( $identity ) && isset( $identity['id'], $identity['hash'] ) ) {
				$options['user'] = $identity;
			}
		}

		/**
		 * Unsigned context shared with the chat (cart total, page, …).
		 *
		 * @param array<string, scalar> $attributes Flat key => value list.
		 */
		$attributes = apply_filters( 'repliva_attributes', array() );
		if ( is_array( $attributes ) && ! empty( $attributes ) ) {
			$options['attributes'] = $attributes;
		}

		/**
		 * Every option passed to Repliva("init", ...).
		 *
		 * @param array<string, mixed> $options Init options.
		 */
		return apply_filters( 'repliva_init_options', $options );
	}

	/**
	 * Enqueue widget.js in the footer as the standard embed code:
	 * <script src="{base}/widget.js" data-key="wc_…" async></script>.
	 *
	 * The data-* attributes boot every widget.js version. A signed-in user and
	 * store context need widget.js v2, so they go through the queue stub and
	 * Repliva("init", …) printed just before, and only when there is any.
	 */
	public static function enqueue() {
		if ( ! self::should_load() ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			repliva_base_url() . '/widget.js',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the script is versioned by Repliva.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );

		$options = self::init_options();
		if ( isset( $options['user'] ) || isset( $options['attributes'] ) ) {
			// The stub queues calls until widget.js arrives, so the async load is safe.
			$script = 'window.Repliva=window.Repliva||function(){(window.Repliva.q=window.Repliva.q||[]).push(arguments)};'
				. 'window.Repliva("init",' . wp_json_encode( $options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');';
			wp_add_inline_script( self::HANDLE, $script, 'before' );
		}

		if ( repliva_setting( 'hide_mobile' ) ) {
			// CSS rather than script, so it holds however the widget boots.
			wp_register_style( self::HANDLE, false, array(), REPLIVA_VERSION );
			wp_enqueue_style( self::HANDLE );
			wp_add_inline_style( self::HANDLE, '@media (max-width: 767px){[data-repliva-widget]{display:none!important}}' );
		}
	}

	/**
	 * Add data-key (and data-lang, data-open) to the widget.js tag.
	 *
	 * @param string $tag    The <script> tag(s) for the handle.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function script_tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$attributes = ' data-key="' . esc_attr( (string) repliva_setting( 'key' ) ) . '"';
		$lang       = repliva_language();
		if ( '' !== $lang ) {
			$attributes .= ' data-lang="' . esc_attr( $lang ) . '"';
		}
		if ( repliva_setting( 'open' ) ) {
			$attributes .= ' data-open="true"';
		}
		// WordPress before 6.3 ignores the async strategy.
		if ( ! preg_match( '/<script\b(?=[^>]*\bsrc=)[^>]*\sasync\b/', $tag ) ) {
			$attributes .= ' async';
		}
		// Only the tag that loads widget.js, not the inline script before it.
		return (string) preg_replace( '/<script\b(?=[^>]*\bsrc=)/', '<script' . $attributes, $tag, 1 );
	}
}
