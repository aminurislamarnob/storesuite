<?php
/**
 * Inventory Manager — stock movement log.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes and reads the stock movement log. Captures every stock change via the
 * WooCommerce stock hooks (order reductions included) as well as explicit
 * dashboard/bulk edits.
 */
class StockLog {

	const CRON_HOOK = 'storesuite_inventory_manager_purge_log';

	/**
	 * Separates the old and new status in a `status` row's note.
	 */
	const STATUS_SEPARATOR = ' -> ';

	/**
	 * Guards against double-logging when our own setter also triggers the WC
	 * stock hook.
	 *
	 * @var array<int,bool>
	 */
	private static $suppress = array();

	/**
	 * Log row IDs inserted by the generic WC-hook capture in this request,
	 * keyed by product ID. Lets the order-item hooks re-attribute the row
	 * (WC fires `woocommerce_product_set_stock` per item *before*
	 * `woocommerce_reduce_order_item_stock`) instead of inserting a duplicate.
	 *
	 * @var array<int,int>
	 */
	private static $hook_rows = array();

	/**
	 * Stored quantities read when WooCommerce announces a stock change, keyed
	 * by product ID, so the capture after the change can log before → after.
	 *
	 * @var array<int,int|null>
	 */
	private static $before = array();

	/**
	 * Register capture hooks + purge cron. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		if ( (bool) Settings::value( 'enable_stock_log' ) ) {
			add_action( 'woocommerce_product_before_set_stock', array( $this, 'on_before_stock_set' ), 10, 1 );
			add_action( 'woocommerce_variation_before_set_stock', array( $this, 'on_before_stock_set' ), 10, 1 );
			add_action( 'woocommerce_product_set_stock', array( $this, 'on_stock_set' ), 10, 1 );
			add_action( 'woocommerce_variation_set_stock', array( $this, 'on_stock_set' ), 10, 1 );
			add_action( 'woocommerce_reduce_order_item_stock', array( $this, 'on_order_item_reduce' ), 10, 3 );
			add_action( 'woocommerce_restore_order_item_stock', array( $this, 'on_order_item_restore' ), 10, 4 );

			add_action( self::CRON_HOOK, array( $this, 'purge' ) );
			// Action Scheduler can't accept new actions before `init`.
			add_action( 'init', array( __CLASS__, 'sync_schedule' ) );
		}
	}

	/**
	 * Reconcile the recurring purge action with the current settings. Runs on
	 * `init` while the stock log is enabled and directly after every settings
	 * save, so toggling the log never leaves an orphan action.
	 *
	 * @return void
	 */
	public static function sync_schedule() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		// Clean up the legacy WP-Cron event from pre-Action Scheduler versions.
		$legacy_ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $legacy_ts ) {
			wp_unschedule_event( $legacy_ts, self::CRON_HOOK );
			\storesuite_log( '[inventory-manager] Migrated stock-log purge schedule from WP-Cron to Action Scheduler.', 'info' );
		}

		if ( (bool) Settings::value( 'enable_stock_log' ) ) {
			if ( false === as_next_scheduled_action( self::CRON_HOOK, array(), Emails\Manager::AS_GROUP ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::CRON_HOOK, array(), Emails\Manager::AS_GROUP, true );
				\storesuite_log( '[inventory-manager] Scheduled the recurring stock-log purge action.', 'info' );
			}
			return;
		}

		if ( false !== as_next_scheduled_action( self::CRON_HOOK, array(), Emails\Manager::AS_GROUP ) ) {
			as_unschedule_all_actions( self::CRON_HOOK, array(), Emails\Manager::AS_GROUP );
			\storesuite_log( '[inventory-manager] Unscheduled the stock-log purge action (stock log is off).', 'info' );
		}
	}

	/**
	 * Insert a movement row.
	 *
	 * @param int      $product_id Product/variation ID.
	 * @param int|null $before     Quantity before.
	 * @param int|null $after      Quantity after.
	 * @param string   $type       Change type (manual/bulk/order_reduce/...).
	 * @param string   $reference  Optional reference (e.g. order #).
	 * @param string   $note       Optional note.
	 * @return int Inserted row ID, or 0 when logging is disabled/failed.
	 */
	public static function record( $product_id, $before, $after, $type = 'manual', $reference = '', $note = '' ) {
		if ( ! (bool) Settings::value( 'enable_stock_log' ) ) {
			return 0;
		}

		// A quantity row shows before → after. Without a quantity after the
		// change (no stock management), or with the one it had before, there
		// is no change to show. A `status` row has no quantities by design.
		if ( 'status' !== $type && ( null === $after || ( null !== $before && (int) $before === (int) $after ) ) ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			Installer::stock_log_table(),
			array(
				'product_id'  => (int) $product_id,
				'user_id'     => get_current_user_id(),
				'qty_before'  => null === $before ? null : (int) $before,
				'qty_after'   => null === $after ? null : (int) $after,
				'change_type' => substr( (string) $type, 0, 32 ),
				'reference'   => $reference ? substr( (string) $reference, 0, 128 ) : null,
				'note'        => $note ? substr( (string) $note, 0, 255 ) : null,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Log a stock-status change made on the inventory screen: a `status` row
	 * without quantities, the old and new status in its note.
	 *
	 * @param int    $product_id Product/variation ID.
	 * @param string $before     Status before.
	 * @param string $after      Status after.
	 * @return int Inserted row ID, or 0 when logging is disabled/failed.
	 */
	public static function record_status( $product_id, $before, $after ) {
		return self::record( $product_id, null, null, 'status', '', $before . self::STATUS_SEPARATOR . $after );
	}

	/**
	 * The old and new status a `status` row records, or null for any other row.
	 *
	 * @param array $row Log row as stored.
	 * @return array{before:string,after:string}|null
	 */
	public static function status_change( array $row ) {
		if ( 'status' !== $row['change_type'] || empty( $row['note'] ) ) {
			return null;
		}
		$statuses = explode( self::STATUS_SEPARATOR, (string) $row['note'], 2 );
		if ( 2 !== count( $statuses ) ) {
			return null;
		}

		return array(
			'before' => $statuses[0],
			'after'  => $statuses[1],
		);
	}

	/**
	 * The name of a stock status, as WooCommerce shows it; a status without
	 * one is returned as stored.
	 *
	 * @param string $status Stock status slug.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = wc_get_product_stock_status_options();

		return $labels[ $status ] ?? (string) $status;
	}

	/**
	 * Suppress the next WC-hook capture for a product (used when we log the
	 * change explicitly ourselves). Call before the write that fires the WC
	 * stock hook, and pair with unsuppress() afterwards so a save that ends up
	 * not firing the hook (e.g. unchanged quantity) can't leave a stale flag.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public static function suppress( $product_id ) {
		self::$suppress[ (int) $product_id ] = true;
	}

	/**
	 * Clear a suppression flag.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public static function unsuppress( $product_id ) {
		unset( self::$suppress[ (int) $product_id ] );
	}

	/**
	 * Remember the stored quantity just before WooCommerce changes it. Both of
	 * WooCommerce's write paths (the product save and wc_update_product_stock())
	 * fire this before touching the database, so the stored value is still the
	 * old one; the product object may already hold the new quantity.
	 *
	 * @param \WC_Product $product Product whose stock is about to change.
	 * @return void
	 */
	public function on_before_stock_set( $product ) {
		if ( ! $product instanceof \WC_Product || ! $product->get_id() ) {
			return;
		}
		$stored = get_post_meta( $product->get_id(), '_stock', true );

		self::$before[ $product->get_id() ] = is_numeric( $stored ) ? (int) wc_stock_amount( $stored ) : null;
	}

	/**
	 * Capture a generic stock set from WooCommerce.
	 *
	 * @param \WC_Product $product Product whose stock changed.
	 * @return void
	 */
	public function on_stock_set( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$id     = $product->get_id();
		$before = isset( self::$before[ $id ] ) ? self::$before[ $id ] : null;
		unset( self::$before[ $id ] );

		if ( ! empty( self::$suppress[ $id ] ) ) {
			unset( self::$suppress[ $id ] );
			return;
		}
		// Remember the row so an order-item hook firing later in this request
		// can re-attribute it instead of adding a duplicate.
		$row_id = self::record( $id, $before, $product->get_stock_quantity(), 'adjustment' );
		if ( $row_id ) {
			self::$hook_rows[ $id ] = $row_id;
		}
	}

	/**
	 * Attribute an order-driven reduction to the order. WC has already fired
	 * the generic set-stock hook for this item (writing an `adjustment` row),
	 * so update that row in place with the order reference and the exact
	 * before/after quantities.
	 *
	 * @param \WC_Order_Item_Product $item   Order item.
	 * @param array                  $change Change details (product, from, to).
	 * @param \WC_Order              $order  Order being reduced.
	 * @return void
	 */
	public function on_order_item_reduce( $item, $change, $order ) {
		unset( $item );
		if ( ! $order instanceof \WC_Order || empty( $change['product'] ) || ! $change['product'] instanceof \WC_Product ) {
			return;
		}
		// A variation sold from its parent's shared stock changes the parent,
		// which is where WC fired the set-stock hook and where the row belongs.
		$this->attribute_to_order(
			$change['product']->get_stock_managed_by_id(),
			isset( $change['from'] ) ? (int) $change['from'] : null,
			isset( $change['to'] ) ? (int) $change['to'] : null,
			'order_reduce',
			'#' . $order->get_order_number()
		);
	}

	/**
	 * Attribute an order-driven restock (cancellation/refund) to the order.
	 *
	 * @param \WC_Order_Item_Product $item      Order item.
	 * @param int|float              $new_stock New quantity.
	 * @param int|float              $old_stock Previous quantity.
	 * @param \WC_Order              $order     Order being restored.
	 * @return void
	 */
	public function on_order_item_restore( $item, $new_stock, $old_stock, $order ) {
		if ( ! $order instanceof \WC_Order || ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}
		$product = $item->get_product();
		if ( ! $product ) {
			return;
		}
		$this->attribute_to_order( $product->get_stock_managed_by_id(), (int) $old_stock, (int) $new_stock, 'order_restore', '#' . $order->get_order_number() );
	}

	/**
	 * Re-attribute the hook-captured row for a product to an order, or insert
	 * a fresh row when no hook capture happened in this request.
	 *
	 * @param int      $product_id Product/variation ID.
	 * @param int|null $before     Quantity before.
	 * @param int|null $after      Quantity after.
	 * @param string   $type       order_reduce|order_restore.
	 * @param string   $reference  Order reference.
	 * @return void
	 */
	private function attribute_to_order( $product_id, $before, $after, $type, $reference ) {
		if ( ! (bool) Settings::value( 'enable_stock_log' ) ) {
			return;
		}

		$row_id = isset( self::$hook_rows[ $product_id ] ) ? self::$hook_rows[ $product_id ] : 0;
		unset( self::$hook_rows[ $product_id ] );

		if ( ! $row_id ) {
			self::record( $product_id, $before, $after, $type, $reference );
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Installer::stock_log_table(),
			array(
				'qty_before'  => null === $before ? null : (int) $before,
				'qty_after'   => null === $after ? null : (int) $after,
				'change_type' => substr( (string) $type, 0, 32 ),
				'reference'   => substr( (string) $reference, 0, 128 ),
			),
			array( 'id' => $row_id ),
			array( '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * The movement types and their names, in the order the log's type filter
	 * lists them.
	 *
	 * @return array<string,string> Type slug => translated label.
	 */
	public static function type_labels() {
		return array(
			'manual'        => __( 'Manual edit', 'storesuite' ),
			'bulk'          => __( 'Bulk update', 'storesuite' ),
			'adjustment'    => __( 'Changed elsewhere', 'storesuite' ),
			'order_reduce'  => __( 'Order placed', 'storesuite' ),
			'order_restore' => __( 'Order cancelled or refunded', 'storesuite' ),
			'status'        => __( 'Status change', 'storesuite' ),
		);
	}

	/**
	 * The name of a movement type; a type without one is returned as stored.
	 *
	 * @param string $type Type slug.
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = self::type_labels();

		return $labels[ $type ] ?? (string) $type;
	}

	/**
	 * Query the log with optional product and type filters.
	 *
	 * @param array $args {
	 *     @type int    $product_id Filter by product.
	 *     @type string $type       Filter by movement type slug.
	 *     @type int    $paged      Page (1-based).
	 *     @type int    $per_page   Rows per page.
	 * }
	 * @return array{items:array,total:int,total_pages:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;

		$table    = Installer::stock_log_table();
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 30;
		$paged    = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		$offset   = ( $paged - 1 ) * $per_page;

		// The table is the first placeholder (%i), so every query below is prepared.
		$where  = array( '1=1' );
		$params = array( $table );
		if ( ! empty( $args['product_id'] ) ) {
			$where[]  = 'product_id = %d';
			$params[] = (int) $args['product_id'];
		}
		if ( isset( $args['type'] ) && '' !== (string) $args['type'] ) {
			$where[]  = 'change_type = %s';
			$params[] = (string) $args['type'];
		}
		$where_sql = implode( ' AND ', $where );

		// $where_sql is built only from the fixed fragments above; its placeholders
		// and the table are matched by $params, which the sniffs cannot count.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $params )
		);

		// Newest first; rows written in the same second (a bulk update) by ID,
		// so a page never repeats or skips a row of the one before.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'items'       => is_array( $rows ) ? $rows : array(),
			'total'       => $total,
			'total_pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Purge entries past the retention window.
	 *
	 * @return void
	 */
	public function purge() {
		$days = (int) Settings::value( 'log_retention_days' );
		if ( $days <= 0 ) {
			return;
		}
		global $wpdb;
		$table  = Installer::stock_log_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Clear the purge cron. Called on deactivate.
	 *
	 * @return void
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CRON_HOOK, array(), Emails\Manager::AS_GROUP );
		}

		// Also clear the legacy WP-Cron event from pre-Action Scheduler versions.
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}
}
