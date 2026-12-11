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
	}

	/**
	 * Whether the current user is a staff account. Other users are left to
	 * WooCommerce's own checks.
	 *
	 * @return bool
	 */
	public static function is_staff() {
		return current_user_can( Registry::cap( 'access_dashboard' ) );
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

		return $note && 'order_note' === $note->comment_type ? wc_get_order( (int) $note->comment_post_ID ) : false;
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
			$field = self::ORDER_REQUESTS[ $action ];
			$id    = isset( $_REQUEST[ $field ] ) ? absint( wp_unslash( $_REQUEST[ $field ] ) ) : 0;
			// phpcs:enable
			self::require_change( 'note_id' === $field ? self::order_of_note( $id ) : ( $id ? wc_get_order( $id ) : false ) );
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
	}
}
