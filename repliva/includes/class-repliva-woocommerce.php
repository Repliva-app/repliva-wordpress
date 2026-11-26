<?php
/**
 * WooCommerce: customer identity, cart context and a My Account "Support" tab.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything here runs only when WooCommerce is active.
 */
class Repliva_WooCommerce {

	const ENDPOINT = 'repliva-support';

	/**
	 * Hook everything up once plugins are loaded, so WooCommerce can be detected.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
	}

	/**
	 * Whether WooCommerce is running.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Add the WooCommerce hooks when WooCommerce is there.
	 */
	public static function boot() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'repliva_user', array( __CLASS__, 'identity' ), 10, 2 );
		add_filter( 'repliva_attributes', array( __CLASS__, 'attributes' ) );

		if ( repliva_setting( 'woo_account_tab' ) ) {
			add_action( 'init', array( __CLASS__, 'add_endpoint' ) );
			add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_vars' ) );
			add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu_items' ) );
			add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
			add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render_tab' ) );
		}
	}

	/**
	 * Rebuild rewrite rules after the Support tab was switched on or off.
	 */
	public static function maybe_flush() {
		if ( get_option( 'repliva_flush_rewrite' ) ) {
			delete_option( 'repliva_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Use the billing name, email and phone for the signed identity.
	 *
	 * @param array|null $identity Identity from the WordPress account.
	 * @param WP_User    $user     The signed-in user.
	 * @return array|null
	 */
	public static function identity( $identity, $user ) {
		if ( ! is_array( $identity ) || ! repliva_setting( 'woo_identify' ) || ! class_exists( 'WC_Customer' ) ) {
			return $identity;
		}
		try {
			$customer = new WC_Customer( $user->ID );
		} catch ( Exception $e ) {
			return $identity;
		}
		$name  = trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() );
		$email = $customer->get_billing_email();
		$phone = $customer->get_billing_phone();
		if ( '' !== $name ) {
			$identity['name'] = $name;
		}
		if ( '' !== $email && is_email( $email ) ) {
			$identity['email'] = $email;
		}
		if ( '' !== $phone ) {
			$identity['phone'] = $phone;
		}
		return $identity;
	}

	/**
	 * Cart and product context for the chat.
	 *
	 * @param array $attributes Attributes so far.
	 * @return array
	 */
	public static function attributes( $attributes ) {
		if ( ! repliva_setting( 'woo_attributes' ) ) {
			return $attributes;
		}
		$attributes = is_array( $attributes ) ? $attributes : array();

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$attributes['cartItems'] = (int) WC()->cart->get_cart_contents_count();
			$attributes['cartTotal'] = (float) WC()->cart->get_total( 'edit' );
			$attributes['currency']  = get_woocommerce_currency();
		}

		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				$attributes['productName'] = wp_strip_all_tags( $product->get_name() );
				if ( '' !== $product->get_sku() ) {
					$attributes['productSku'] = $product->get_sku();
				}
			}
		}
		return $attributes;
	}

	/**
	 * Register the My Account endpoint.
	 */
	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * Tell WooCommerce about the endpoint.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Add "Support" before "Log out".
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public static function menu_items( $items ) {
		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items[ self::ENDPOINT ] = __( 'Support', 'repliva' );
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	/**
	 * Title of the Support tab.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Support', 'repliva' );
	}

	/**
	 * The Support tab: the chat inline.
	 */
	public static function render_tab() {
		echo Repliva_Embed::render( 640 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}
}
