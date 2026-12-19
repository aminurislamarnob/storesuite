<?php

namespace PluginizeLab\StoreSuite\Notification;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listens to store events and records notifications, plus the daily
 * retention cleanup cron.
 */
class NotificationHooks {

	/**
	 * Cron hook name for the daily retention cleanup.
	 *
	 * @var string
	 */
	const CLEANUP_HOOK = 'storesuite_notifications_cleanup';

	/**
	 * Product meta holding the stock state last notified: `low` or `out`.
	 *
	 * @var string
	 */
	const STOCK_MARKER_META = '_storesuite_stock_notice';

	/**
	 * The constructor.
	 */
	public function __construct() {
		// Classic checkout and block (Store API) checkout fire different hooks.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_new_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_new_order' ) );
		add_action( 'woocommerce_created_customer', array( $this, 'on_new_customer' ) );
		add_action( 'comment_post', array( $this, 'on_new_comment' ), 10, 2 );
		add_action( 'woocommerce_low_stock', array( $this, 'on_low_stock' ) );
		add_action( 'woocommerce_no_stock', array( $this, 'on_no_stock' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_stock_change' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_stock_change' ) );
		add_action( self::CLEANUP_HOOK, array( $this, 'cleanup_old_notifications' ) );
	}

	/**
	 * Record a notice when WooCommerce reports a product low on stock.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return void
	 */
	public function on_low_stock( $product ) {
		$this->record_stock_notice( 'low_stock', $product );
	}

	/**
	 * Record a notice when WooCommerce reports a product out of stock.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return void
	 */
	public function on_no_stock( $product ) {
		$this->record_stock_notice( 'out_of_stock', $product );
	}

	/**
	 * Record a low_stock or out_of_stock notice for a product, once per state.
	 *
	 * The notice belongs to the product that holds the stock (the parent of a
	 * variation whose stock the parent manages). Its marker remembers the
	 * state it was last notified for: staying low, or rising from out of stock
	 * into low, records nothing.
	 *
	 * @param string      $type    low_stock or out_of_stock.
	 * @param \WC_Product $product Product or variation.
	 * @return void
	 */
	private function record_stock_notice( $type, $product ) {
		if ( ! $product instanceof \WC_Product || ! $product->managing_stock() || ! storesuite_is_notification_enabled( $type ) ) {
			return;
		}

		$product_id = $product->get_stock_managed_by_id();
		$state      = 'out_of_stock' === $type ? 'out' : 'low';
		$notified   = get_post_meta( $product_id, self::STOCK_MARKER_META, true );

		if ( 'out' === $notified || $state === $notified ) {
			return;
		}

		( new NotificationManager() )->insert( $type, $product_id, false );
		update_post_meta( $product_id, self::STOCK_MARKER_META, $state );
	}

	/**
	 * Forget the notified stock state once stock rises above the product's
	 * low-stock threshold, so the next drop notifies again.
	 *
	 * Uses WooCommerce's own threshold lookup (the product's low-stock amount,
	 * else the store-wide one), the same one its low-stock event uses.
	 *
	 * @param \WC_Product $product Product or variation whose stock changed.
	 * @return void
	 */
	public function on_stock_change( $product ) {
		if ( ! $product instanceof \WC_Product || ! $product->managing_stock() ) {
			return;
		}

		$product_id = $product->get_id();
		$stock      = $product->get_stock_quantity();

		if ( null === $stock || $stock <= wc_get_low_stock_amount( $product ) ) {
			return;
		}

		if ( '' !== get_post_meta( $product_id, self::STOCK_MARKER_META, true ) ) {
			delete_post_meta( $product_id, self::STOCK_MARKER_META );
		}
	}

	/**
	 * Record a notification for a newly placed order.
	 *
	 * @param int|\WC_Order $order Order ID (classic checkout) or order object (Store API).
	 * @return void
	 */
	public function on_new_order( $order ) {
		$order_id = $order instanceof \WC_Order ? $order->get_id() : absint( $order );

		if ( $order_id ) {
			( new NotificationManager() )->insert( 'new_order', $order_id );
		}
	}

	/**
	 * Record a notification for a newly registered customer.
	 *
	 * @param int $customer_id New customer user ID.
	 * @return void
	 */
	public function on_new_customer( $customer_id ) {
		( new NotificationManager() )->insert( 'new_customer', $customer_id );
	}

	/**
	 * Record a notification when a product review is submitted.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param int|string $approved   1, 0, or 'spam'.
	 * @return void
	 */
	public function on_new_comment( $comment_id, $approved ) {
		if ( 'spam' === $approved ) {
			return;
		}

		$comment = get_comment( $comment_id );

		// Only top-level reviews on products, not replies.
		if ( ! $comment || ! empty( $comment->comment_parent ) || 'product' !== get_post_type( $comment->comment_post_ID ) ) {
			return;
		}

		( new NotificationManager() )->insert( 'product_review', $comment_id );
	}

	/**
	 * Daily cron: delete notifications older than the retention window.
	 *
	 * @return void
	 */
	public function cleanup_old_notifications() {
		( new NotificationManager() )->delete_older_than();
	}
}
