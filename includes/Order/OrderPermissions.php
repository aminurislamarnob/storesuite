<?php

namespace PluginizeLab\StoreSuite\Order;

use PluginizeLab\StoreSuite\Permission\Registry;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What changing an order needs, and the guard on WooCommerce's own order
 * requests sent from the dashboard order screen.
 *
 * A new order is an `auto-draft` until it is first saved: while it is one,
 * Orders add is enough to build it (items, fees, coupons, shipping, notes,
 * customer). A saved order needs Orders edit.
 *
 * WooCommerce's handlers check only `edit_shop_orders`, so for staff
 * accounts this class checks the exact permission first. Other users (store
 * owners, and roles from other plugins using wp-admin) are left to
 * WooCommerce's own check.
 */
class OrderPermissions {

	/**
	 * WooCommerce order requests => the request field naming the order (or,
	 * for notes, the note).
	 */
	const ORDER_REQUESTS = array(
		'woocommerce_add_order_item'      => 'order_id',
		'woocommerce_add_order_fee'       => 'order_id',
		'woocommerce_add_coupon_discount' => 'order_id',
		'woocommerce_remove_order_coupon' => 'order_id',
		'woocommerce_remove_order_item'   => 'order_id',
		'woocommerce_calc_line_taxes'     => 'order_id',
		'woocommerce_save_order_items'    => 'order_id',
		'woocommerce_load_order_items'    => 'order_id',
		'woocommerce_add_order_note'      => 'post_id',
		'woocommerce_delete_order_note'   => 'note_id',
	);

	/**
	 * Guarded order-item requests that carry existing line or shipping item IDs.
	 * Adding an item saves the posted `items` first, so it is one of them.
	 */
	const ITEM_OWNERSHIP_REQUESTS = array(
		'woocommerce_add_order_item',
		'woocommerce_remove_order_item',
		'woocommerce_calc_line_taxes',
		'woocommerce_save_order_items',
	);

	/**
	 * WooCommerce refund requests: issuing and deleting a refund need Orders
	 * refund.
	 */
	const REFUND_REQUESTS = array( 'woocommerce_refund_line_items', 'woocommerce_delete_refund' );

	/**
	 * Customer search: the order form's customer field and the orders list
	 * filter, so viewing orders is enough.
	 */
	const CUSTOMER_SEARCH = 'woocommerce_json_search_customers';

	/**
	 * A customer's saved addresses, copied into the order form.
	 */
	const CUSTOMER_DETAILS = 'woocommerce_get_customer_details';

	/**
	 * Hook the guard ahead of WooCommerce's handlers (priority 10).
	 */
	public function __construct() {
		foreach ( self::guarded_actions() as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, 'guard_woocommerce_request' ), 1 );
		}

		add_filter( 'woocommerce_admin_order_should_render_refunds', array( $this, 'hide_refund_button' ) );
		add_filter( 'woocommerce_customer_search_customers', array( $this, 'scope_customer_search' ) );
		add_filter( 'woocommerce_json_search_found_customers', array( $this, 'filter_customer_matches' ), PHP_INT_MAX );
	}

	/**
	 * Whether the current user is a staff account. Other users are left to
	 * WooCommerce's own checks.
	 *
	 * @return bool
	 */
	public static function is_staff() {
		return current_user_can( Registry::cap( 'access_dashboard' ) ) && ! current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Whether an account can appear in the order customer picker.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_lookup_customer( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user && ( ! self::is_staff() || (
			array( 'customer' ) === array_values( $user->roles )
			&& ! user_can( $user, Registry::cap( 'access_dashboard' ) )
			&& ! user_can( $user, 'manage_woocommerce' )
			&& ! user_can( $user, 'manage_options' )
		) );
	}

	/**
	 * Search customer roles before WooCommerce applies its result limit.
	 *
	 * @param array $query WP_User_Query arguments.
	 * @return array
	 */
	public function scope_customer_search( $query ) {
		if ( self::is_staff() && doing_action( 'wp_ajax_' . self::CUSTOMER_SEARCH ) ) {
			$query['role'] = 'customer';
		}

		return $query;
	}

	/**
	 * Check each search result, including WooCommerce's direct ID match.
	 *
	 * @param array $matches Customer labels keyed by user ID.
	 * @return array
	 */
	public function filter_customer_matches( $matches ) {
		if ( ! self::is_staff() || ! doing_action( 'wp_ajax_' . self::CUSTOMER_SEARCH ) ) {
			return $matches;
		}

		return array_filter( $matches, array( self::class, 'can_lookup_customer' ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Whether the current user may issue and delete refunds.
	 *
	 * @return bool
	 */
	public static function current_user_can_refund() {
		return ! self::is_staff() || storesuite_current_user_can( 'orders', 'refund' );
	}

	/**
	 * Normalize a candidate order status (`wc-completed` or `completed`) to
	 * its unprefixed slug when it is a registered WooCommerce order status,
	 * or `''` when it is unregistered or internal (`trash`, `auto-draft`).
	 *
	 * @param mixed $status Candidate status value.
	 * @return string Unprefixed registered status slug, or `''`.
	 */
	public static function normalize_order_status( $status ) {
		if ( ! is_string( $status ) ) {
			return '';
		}

		$status = trim( $status );
		if ( '' === $status ) {
			return '';
		}

		$slug = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
		if ( '' === $slug || 'trash' === $slug || 'auto-draft' === $slug ) {
			return '';
		}

		return wc_is_order_status( 'wc-' . $slug ) ? $slug : '';
	}

	/**
	 * Whether the current user may set an order to the given normalized status.
	 *
	 * @param string $status Normalized unprefixed status slug.
	 * @param mixed  $order  Existing order object, if any.
	 * @return bool
	 */
	public static function current_user_can_set_status( $status, $order = null ) {
		if ( '' === $status ) {
			return false;
		}

		if ( 'refunded' === $status && ( ! $order instanceof WC_Order || 'refunded' !== $order->get_status() ) ) {
			return self::current_user_can_refund();
		}

		return true;
	}

	/**
	 * Hide WooCommerce's Refund button from staff without Orders refund.
	 *
	 * @param bool $render Whether WooCommerce would show it.
	 * @return bool
	 */
	public function hide_refund_button( $render ) {
		return $render && self::current_user_can_refund();
	}

	/**
	 * Every WooCommerce request this class guards.
	 *
	 * @return string[]
	 */
	public static function guarded_actions() {
		return array_merge( array_keys( self::ORDER_REQUESTS ), self::REFUND_REQUESTS, array( self::CUSTOMER_SEARCH, self::CUSTOMER_DETAILS ) );
	}

	/**
	 * Whether an order is a new order that was never saved.
	 *
	 * @param mixed $order Order, or anything else.
	 * @return bool
	 */
	public static function is_new_draft( $order ) {
		return $order instanceof WC_Order && 'auto-draft' === $order->get_status();
	}

	/**
	 * The Orders action changing an order needs: add while it is a new
	 * draft, edit once saved (or when there is no order).
	 *
	 * @param mixed $order Order, or anything else.
	 * @return string
	 */
	public static function write_action( $order ) {
		return self::is_new_draft( $order ) ? 'create' : 'edit';
	}

	/**
	 * Whether the current user may change an order.
	 *
	 * @param mixed $order Order, or anything else.
	 * @return bool
	 */
	public static function current_user_can_change( $order ) {
		return storesuite_current_user_can( 'orders', self::write_action( $order ) );
	}

	/**
	 * End an AJAX request unless the current user may change the order.
	 * Call it first, before the nonce check.
	 *
	 * @param mixed $order Order, or anything else.
	 * @return void
	 */
	public static function require_change( $order ) {
		if ( ! self::current_user_can_change( $order ) ) {
			storesuite_ajax_forbidden();
		}
	}

	/**
	 * The order an order note belongs to.
	 *
	 * @param int $note_id Note (comment) ID.
	 * @return WC_Order|false
	 */
	public static function order_of_note( $note_id ) {
		$note = $note_id ? get_comment( $note_id ) : null;
		if ( ! $note || 'order_note' !== $note->comment_type ) {
			return false;
		}

		$order = wc_get_order( (int) $note->comment_post_ID );

		return $order instanceof WC_Order ? $order : false;
	}

	/**
	 * Refuse a guarded WooCommerce request from a staff account without the
	 * permission it needs. Runs before WooCommerce verifies its nonce.
	 *
	 * @return void
	 */
	public function guard_woocommerce_request() {
		if ( ! self::is_staff() ) {
			return;
		}

		$action = substr( current_action(), strlen( 'wp_ajax_' ) );

		// phpcs:disable WordPress.Security.NonceVerification -- Decides the permission only; WooCommerce verifies its nonce next.
		if ( isset( self::ORDER_REQUESTS[ $action ] ) ) {
			$field   = self::ORDER_REQUESTS[ $action ];
			$request = $_REQUEST;
			$id      = isset( $request[ $field ] ) ? absint( wp_unslash( $request[ $field ] ) ) : 0;
			// phpcs:enable
			if ( 'note_id' === $field ) {
				$order = self::order_of_note( $id );
				self::require_change( $order );
				if ( ! $order instanceof WC_Order ) {
					storesuite_ajax_forbidden();
				}
				return;
			}

			self::require_change( $id ? wc_get_order( $id ) : false );
			if ( ! self::request_items_belong_to_order( $action, $id, $request ) ) {
				storesuite_ajax_forbidden();
			}
			if ( 'woocommerce_add_coupon_discount' === $action && ! self::request_customer_allowed( $id ) ) {
				storesuite_ajax_forbidden();
			}
			return;
		}

		if ( in_array( $action, self::REFUND_REQUESTS, true ) ) {
			storesuite_ajax_require( 'orders', 'refund' );
			return;
		}

		if ( self::CUSTOMER_SEARCH === $action ) {
			storesuite_ajax_require( 'orders', 'view' );
			return;
		}

		if ( ! storesuite_current_user_can( 'orders', 'create' ) && ! storesuite_current_user_can( 'orders', 'edit' ) ) {
			storesuite_ajax_forbidden();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Select the permitted customer before WooCommerce checks the nonce.
		$customer_id = isset( $_POST['user_id'] ) && is_scalar( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( ! self::can_lookup_customer( $customer_id ) ) {
			storesuite_ajax_forbidden();
		}
	}

	/**
	 * Check the customer a coupon request names: WooCommerce assigns them to
	 * the order before it looks at the coupon. Staff may name the order's
	 * current customer or one the customer picker would offer them.
	 *
	 * @param int $order_id Order ID named in the request.
	 * @return bool
	 */
	private static function request_customer_allowed( $order_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Cast to an ID the way WooCommerce does; it checks its nonce next.
		$customer_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$order       = $order_id ? wc_get_order( $order_id ) : false;

		return ! $customer_id
			|| ( $order instanceof WC_Order && $customer_id === $order->get_customer_id() )
			|| self::can_lookup_customer( $customer_id );
	}

	/**
	 * Check that every existing order item ID referenced by an order-item
	 * request belongs to the order named in the request.
	 *
	 * @param string $action   WooCommerce AJAX action.
	 * @param int    $order_id Order ID named in the request.
	 * @param array  $request  Raw request parameters.
	 * @return bool
	 */
	private static function request_items_belong_to_order( $action, $order_id, array $request ) {
		if ( ! in_array( $action, self::ITEM_OWNERSHIP_REQUESTS, true ) ) {
			return true;
		}

		$raw_ids = array();

		if ( isset( $request['order_item_ids'] ) && '' !== $request['order_item_ids'] ) {
			$raw_ids = array_merge( $raw_ids, (array) wp_unslash( $request['order_item_ids'] ) );
		}

		if ( ! empty( $request['items'] ) ) {
			$parsed = array();
			if ( is_string( $request['items'] ) ) {
				parse_str( wp_unslash( $request['items'] ), $parsed );
			} elseif ( is_array( $request['items'] ) ) {
				$parsed = wp_unslash( $request['items'] );
			} else {
				return false;
			}

			foreach ( array( 'order_item_id', 'shipping_method_id' ) as $item_key ) {
				if ( isset( $parsed[ $item_key ] ) && '' !== $parsed[ $item_key ] ) {
					$raw_ids = array_merge( $raw_ids, (array) $parsed[ $item_key ] );
				}
			}
		}

		if ( empty( $raw_ids ) ) {
			return true;
		}

		if ( ! $order_id ) {
			return false;
		}

		foreach ( $raw_ids as $raw_id ) {
			if ( ! is_scalar( $raw_id ) ) {
				return false;
			}

			$item_id = absint( $raw_id );
			if ( ! $item_id || (int) wc_get_order_id_by_order_item_id( $item_id ) !== (int) $order_id ) {
				return false;
			}
		}

		return true;
	}
}
