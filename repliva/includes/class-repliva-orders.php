<?php
/**
 * Order lookup for the Repliva agent: signed REST endpoints that tell the agent
 * whether an order belongs to the person chatting, and only then what is in it.
 *
 * Repliva calls these as workspace "custom tools". Every call carries
 *   x-repliva-customer  base64url(JSON customer)
 *   x-repliva-timestamp unix seconds
 *   x-repliva-signature "sha256=" + hex(HMAC-SHA256(identity secret,
 *                       "{timestamp}.{url}.{x-repliva-customer}.{raw body}"))
 * signed with the widget's identity secret, so the customer details can be trusted.
 *
 * @package Repliva
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * POST /wp-json/repliva/v1/order and /wp-json/repliva/v1/orders.
 */
class Repliva_Orders {

	const REST_NAMESPACE = 'repliva/v1';
	const MAX_AGE        = 300;
	const RATE_LIMIT     = 30;
	const RECENT_LIMIT   = 5;

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Whether order lookup can run: WooCommerce is active and a secret is saved.
	 *
	 * @return bool
	 */
	public static function available() {
		return Repliva_WooCommerce::active() && '' !== (string) repliva_setting( 'secret' );
	}

	/**
	 * Address of the order lookup endpoint, as Repliva should call it.
	 *
	 * @param string $route "order" or "orders".
	 * @return string
	 */
	public static function endpoint( $route = 'order' ) {
		return rest_url( self::REST_NAMESPACE . '/' . $route );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		if ( ! Repliva_WooCommerce::active() ) {
			return;
		}
		register_rest_route(
			self::REST_NAMESPACE,
			'/order',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'order' ),
				'permission_callback' => array( __CLASS__, 'authorize_order' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/orders',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'orders' ),
				'permission_callback' => array( __CLASS__, 'authorize_orders' ),
			)
		);
	}

	/**
	 * Permission check for /order.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function authorize_order( $request ) {
		return self::authorize( $request, 'order' );
	}

	/**
	 * Permission check for /orders.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function authorize_orders( $request ) {
		return self::authorize( $request, 'orders' );
	}

	/**
	 * Rate limit, then check Repliva's signature.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $route   "order" or "orders".
	 * @return true|WP_Error
	 */
	private static function authorize( $request, $route ) {
		// WordPress asks again for the Allow header (rest_send_allow_header);
		// answer from memory so one call counts once against the rate limit.
		static $decided = array();
		$id = spl_object_hash( $request ) . $route;
		if ( ! isset( $decided[ $id ] ) ) {
			$decided[ $id ] = self::decide( $request, $route );
		}
		return $decided[ $id ];
	}

	/**
	 * Rate limit, then check Repliva's signature.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $route   "order" or "orders".
	 * @return true|WP_Error
	 */
	private static function decide( $request, $route ) {
		if ( ! self::within_rate_limit() ) {
			return new WP_Error( 'repliva_rate_limited', 'Too many requests.', array( 'status' => 429 ) );
		}
		$secret = (string) repliva_setting( 'secret' );
		if ( '' === $secret ) {
			return new WP_Error( 'repliva_not_configured', 'Order lookup is not set up.', array( 'status' => 401 ) );
		}
		if ( ! self::signature_valid( $request, $route, $secret ) ) {
			return new WP_Error( 'repliva_bad_signature', 'Invalid or missing signature.', array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * At most RATE_LIMIT calls a minute from one address.
	 *
	 * @return bool
	 */
	private static function within_rate_limit() {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key   = 'repliva_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Whether the request is signed with the identity secret, recently.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $route   "order" or "orders".
	 * @param string          $secret  Identity secret.
	 * @return bool
	 */
	public static function signature_valid( $request, $route, $secret ) {
		$timestamp = (string) $request->get_header( 'x-repliva-timestamp' );
		$signature = (string) $request->get_header( 'x-repliva-signature' );
		$customer  = (string) $request->get_header( 'x-repliva-customer' );
		if ( ! ctype_digit( $timestamp ) || '' === $signature || '' === $customer ) {
			return false;
		}
		if ( abs( time() - (int) $timestamp ) > self::MAX_AGE ) {
			return false;
		}
		$body = (string) $request->get_body();
		foreach ( self::signed_urls( $route ) as $url ) {
			$expected = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $url . '.' . $customer . '.' . $body, $secret );
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The addresses Repliva may have signed: the REST URL, and its https form
	 * (behind a proxy WordPress may think it is on http; Repliva only calls https).
	 *
	 * @param string $route "order" or "orders".
	 * @return string[]
	 */
	private static function signed_urls( $route ) {
		$url  = self::endpoint( $route );
		$urls = array( $url, set_url_scheme( $url, 'https' ) );
		/**
		 * Addresses accepted when checking Repliva's signature.
		 *
		 * @param string[] $urls  Candidate URLs, exactly as configured in Repliva.
		 * @param string   $route "order" or "orders".
		 */
		return array_unique( (array) apply_filters( 'repliva_signed_urls', $urls, $route ) );
	}

	/**
	 * The signed customer from the x-repliva-customer header.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array{verified:bool,userId:string,email:string,phoneVerified:bool,phone:string}
	 */
	private static function customer( $request ) {
		$raw  = (string) $request->get_header( 'x-repliva-customer' );
		$json = base64_decode( strtr( $raw, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- base64url header from Repliva, not obfuscation.
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		$data = is_array( $data ) ? $data : array();
		return array(
			'verified'      => ! empty( $data['verified'] ),
			'userId'        => isset( $data['userId'] ) && is_scalar( $data['userId'] ) ? (string) $data['userId'] : '',
			'email'         => isset( $data['email'] ) && is_string( $data['email'] ) ? $data['email'] : '',
			'phoneVerified' => ! empty( $data['phoneVerified'] ),
			'phone'         => isset( $data['phone'] ) && is_string( $data['phone'] ) ? $data['phone'] : '',
		);
	}

	/**
	 * POST /order: { orderNumber, email? }.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function order( $request ) {
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		$number   = isset( $params['orderNumber'] ) && is_scalar( $params['orderNumber'] ) ? trim( (string) $params['orderNumber'] ) : '';
		$email    = isset( $params['email'] ) && is_string( $params['email'] ) ? trim( $params['email'] ) : '';
		$customer = self::customer( $request );

		$order = '' === $number ? null : self::find_order( $number );
		if ( ! $order ) {
			return self::respond( array( 'found' => false ) );
		}
		if ( ! self::belongs_to( $order, $customer, $email ) ) {
			return self::respond(
				array(
					'found'             => true,
					'belongsToCustomer' => false,
				)
			);
		}
		return self::respond(
			array_merge(
				array(
					'found'             => true,
					'belongsToCustomer' => true,
				),
				self::describe( $order )
			)
		);
	}

	/**
	 * POST /orders: the verified customer's most recent orders.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function orders( $request ) {
		$customer = self::customer( $request );
		if ( ! $customer['verified'] ) {
			return self::respond( array( 'error' => 'The customer is not signed in.' ), 403 );
		}
		$query = array(
			'type'    => 'shop_order',
			'limit'   => self::RECENT_LIMIT,
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		if ( ctype_digit( $customer['userId'] ) && (int) $customer['userId'] > 0 ) {
			$query['customer_id'] = (int) $customer['userId'];
		} elseif ( is_email( $customer['email'] ) ) {
			$query['billing_email'] = $customer['email'];
		} else {
			return self::respond( array( 'error' => 'The customer is not signed in.' ), 403 );
		}
		$orders = wc_get_orders( $query );
		return self::respond(
			array(
				'orders' => array_values( array_map( array( __CLASS__, 'describe' ), is_array( $orders ) ? $orders : array() ) ),
			)
		);
	}

	/**
	 * The order with this number: the order ID, or a custom number through the filter.
	 *
	 * @param string $number What the customer gave, e.g. "1042" or "#1042".
	 * @return WC_Order|null
	 */
	private static function find_order( $number ) {
		$number = ltrim( $number, "# \t" );
		/**
		 * Find an order by the number customers see, for custom order-number plugins.
		 * Return a WC_Order to use it, or null to fall back to the order ID.
		 *
		 * @param WC_Order|null $order  Order found so far.
		 * @param string        $number The number, without a leading "#".
		 */
		$order = apply_filters( 'repliva_find_order', null, $number );
		if ( ! $order instanceof WC_Order && ctype_digit( $number ) ) {
			$order = wc_get_order( (int) $number );
		}
		if ( ! $order instanceof WC_Order && '' !== $number ) {
			// Sequential order number plugins keep the visible number here.
			$matches = wc_get_orders(
				array(
					'type'       => 'shop_order',
					'limit'      => 1,
					'meta_key'   => '_order_number', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only when the number is not an order ID.
					'meta_value' => $number, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				)
			);
			$order   = ! empty( $matches ) ? $matches[0] : null;
		}
		// Refunds are orders too; only real orders count.
		return $order instanceof WC_Order && 'shop_order' === $order->get_type() ? $order : null;
	}

	/**
	 * Whether the order belongs to the person chatting.
	 *
	 * @param WC_Order $order    The order.
	 * @param array    $customer Signed customer.
	 * @param string   $email    Email the customer gave in the chat.
	 * @return bool
	 */
	public static function belongs_to( $order, $customer, $email ) {
		$billing_email = strtolower( trim( (string) $order->get_billing_email() ) );
		$belongs       = false;

		if ( $customer['verified'] && ctype_digit( $customer['userId'] ) && (int) $customer['userId'] > 0
			&& (int) $order->get_customer_id() === (int) $customer['userId'] ) {
			$belongs = true;
		} elseif ( $customer['verified'] && '' !== $billing_email && strtolower( trim( $customer['email'] ) ) === $billing_email ) {
			$belongs = true;
		} elseif ( '' !== $email && '' !== $billing_email && strtolower( $email ) === $billing_email ) {
			$belongs = true;
		} elseif ( $customer['phoneVerified'] && self::same_phone( $customer['phone'], (string) $order->get_billing_phone() ) ) {
			$belongs = true;
		}

		/**
		 * Whether an order belongs to the person chatting.
		 *
		 * @param bool     $belongs  The plugin's answer.
		 * @param WC_Order $order    The order.
		 * @param array    $customer Signed customer: verified, userId, email, phoneVerified, phone.
		 * @param string   $email    Email the customer gave in the chat.
		 */
		return (bool) apply_filters( 'repliva_order_belongs_to_customer', $belongs, $order, $customer, $email );
	}

	/**
	 * Same phone number, ignoring formatting and a country prefix.
	 *
	 * @param string $a One number.
	 * @param string $b The other.
	 * @return bool
	 */
	public static function same_phone( $a, $b ) {
		$a = preg_replace( '/\D+/', '', $a );
		$b = preg_replace( '/\D+/', '', $b );
		if ( strlen( $a ) < 8 || strlen( $b ) < 8 ) {
			return false;
		}
		// The last nine digits are the subscriber number in most countries.
		return substr( $a, -9 ) === substr( $b, -9 );
	}

	/**
	 * What the agent may tell the customer about their own order.
	 *
	 * @param WC_Order $order The order.
	 * @return array<string, mixed>
	 */
	public static function describe( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => wp_strip_all_tags( $item->get_name() ),
				'quantity' => (int) $item->get_quantity(),
			);
		}
		$created = $order->get_date_created();
		return array(
			'number'         => (string) $order->get_order_number(),
			'status'         => wc_get_order_status_name( $order->get_status() ),
			'date'           => $created ? $created->date( 'c' ) : null,
			'total'          => wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'currency'       => $order->get_currency(),
			'items'          => $items,
			'shippingMethod' => $order->get_shipping_method(),
			'tracking'       => self::tracking( $order ),
		);
	}

	/**
	 * Tracking numbers from the common shipment tracking plugins, or null.
	 *
	 * @param WC_Order $order The order.
	 * @return array<int, array{carrier:string,number:string,url:string}>|null
	 */
	private static function tracking( $order ) {
		$tracking = array();
		// WooCommerce Shipment Tracking and Advanced Shipment Tracking.
		$items = $order->get_meta( '_wc_shipment_tracking_items' );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || empty( $item['tracking_number'] ) ) {
					continue;
				}
				$carrier    = ! empty( $item['custom_tracking_provider'] ) ? $item['custom_tracking_provider'] : ( isset( $item['tracking_provider'] ) ? $item['tracking_provider'] : '' );
				$tracking[] = array(
					'carrier' => sanitize_text_field( (string) $carrier ),
					'number'  => sanitize_text_field( (string) $item['tracking_number'] ),
					'url'     => isset( $item['custom_tracking_link'] ) ? esc_url_raw( (string) $item['custom_tracking_link'] ) : '',
				);
			}
		}
		// Plain meta some themes and carriers use.
		$number = $order->get_meta( '_tracking_number' );
		if ( empty( $tracking ) && is_string( $number ) && '' !== $number ) {
			$tracking[] = array(
				'carrier' => sanitize_text_field( (string) $order->get_meta( '_tracking_provider' ) ),
				'number'  => sanitize_text_field( $number ),
				'url'     => esc_url_raw( (string) $order->get_meta( '_tracking_url' ) ),
			);
		}
		/**
		 * Tracking details shared with the agent for an order the customer owns.
		 *
		 * @param array    $tracking List of { carrier, number, url }.
		 * @param WC_Order $order    The order.
		 */
		$tracking = apply_filters( 'repliva_order_tracking', $tracking, $order );
		return empty( $tracking ) ? null : array_values( (array) $tracking );
	}

	/**
	 * A JSON answer that is never cached.
	 *
	 * @param array $data   Body.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function respond( $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
