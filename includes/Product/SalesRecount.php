<?php
/**
 * Background repair for product sales totals.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit;

class SalesRecount {

	const HOOK        = 'storesuite_recount_product_sales';
	const CURSOR      = 'storesuite_sales_recount_cursor';
	const GROUP       = 'storesuite';
	const BATCH_SIZE  = 100;

	/**
	 * Set up the repair once for an existing install, and resume failed batches.
	 *
	 * @param bool $existing_install Whether a previous database version exists.
	 * @return void
	 */
	public function maybe_schedule( $existing_install ) {
		add_action( self::HOOK, array( $this, 'run' ) );
		$cursor = get_option( self::CURSOR );
		if ( false === $cursor ) {
			$cursor = $existing_install ? '0' : 'complete';
			add_option( self::CURSOR, $cursor );
			$cursor = get_option( self::CURSOR );
		}

		if ( 'complete' !== $cursor && did_action( 'action_scheduler_init' ) ) {
			$this->schedule( (int) $cursor );
		}
	}

	/**
	 * Schedule one job for the current product cursor.
	 *
	 * @param int $cursor Last processed product ID.
	 * @return void
	 */
	private function schedule( $cursor ) {
		$args = array( $cursor );
		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
		}
	}

	/**
	 * Repair a batch of products up to the next checkpoint.
	 *
	 * @param int $cursor Last processed product ID.
	 * @return void
	 */
	public function run( $cursor ) {
		if ( (string) $cursor !== (string) get_option( self::CURSOR ) ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Resumable product-ID cursor.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND ID > %d ORDER BY ID LIMIT %d", $cursor, self::BATCH_SIZE ) );
		$this->check_query();

		if ( $ids ) {
			$first = (int) reset( $ids );
			$last  = (int) end( $ids );
			// Read counts before aggregating orders so a concurrent WooCommerce update can invalidate the repair.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$stored = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, MIN(meta_value + 0) AS units FROM {$wpdb->postmeta} WHERE meta_key = 'total_sales' AND post_id BETWEEN %d AND %d GROUP BY post_id", $first, $last ), OBJECT_K );
			$this->check_query();

			$totals = $this->recount( $first, $last );
			$store  = \WC_Data_Store::load( 'product' );
			foreach ( $ids as $id ) {
				$total  = (int) ( $totals[ $id ]->units ?? 0 );
				$before = (int) ( $stored[ $id ]->units ?? 0 );
				if ( $total <= 0 || $total < $before ) {
					continue;
				}

				if ( $total > $before ) {
					add_post_meta( $id, 'total_sales', 0, true );
					// Update only the value seen before the recount. Retry the batch if WooCommerce changed it.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %d WHERE post_id = %d AND meta_key = 'total_sales' AND meta_value + 0 = %d", $total, $id, $before ) );
					$this->check_query();
					if ( ! $changed ) {
						throw new \RuntimeException( 'Product sales changed during the recount. Retry this batch.' );
					}
				}

				// Also refresh matching totals so a retry can finish a previously interrupted lookup update.
				$store->update_product_sales( (int) $id, 0, 'increase' );
				$this->check_query();
			}
		}

		if ( count( $ids ) < self::BATCH_SIZE ) {
			update_option( self::CURSOR, 'complete' );
			return;
		}

		$next = (int) end( $ids );
		update_option( self::CURSOR, (string) $next );
		$this->schedule( $next );
	}

	/**
	 * Sum WooCommerce line item quantities against the parent product ID on
	 * orders whose authoritative store marks their sales as recorded.
	 *
	 * @param int $first First product ID in this batch.
	 * @param int $last  Last product ID in this batch.
	 * @return array
	 */
	private function recount( $first, $last ) {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$orders = $wpdb->prepare(
				"SELECT orders.id FROM %i AS orders INNER JOIN %i AS operational ON operational.order_id = orders.id WHERE orders.type = 'shop_order' AND operational.recorded_sales = 1",
				OrdersTableDataStore::get_orders_table_name(),
				OrdersTableDataStore::get_operational_data_table_name()
			);
		} else {
			$orders = "SELECT DISTINCT orders.ID FROM {$wpdb->posts} AS orders INNER JOIN {$wpdb->postmeta} AS recorded ON recorded.post_id = orders.ID AND recorded.meta_key = '_recorded_sales' WHERE orders.post_type = 'shop_order' AND LOWER(recorded.meta_value) IN ('yes', 'true', '1')";
		}

		// The order-store SELECT above is fixed SQL, with trusted WP table identifiers.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$totals = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT line.product_id, SUM(line.quantity) AS units
				FROM (
					SELECT MAX(CASE WHEN meta.meta_key = '_product_id' THEN CAST(meta.meta_value AS UNSIGNED) END) AS product_id,
						MAX(CASE WHEN meta.meta_key = '_qty' THEN FLOOR(ABS(meta.meta_value + 0)) END) AS quantity
					FROM %i AS items
					INNER JOIN ($orders) AS recorded_orders ON recorded_orders.id = items.order_id
					INNER JOIN %i AS meta ON meta.order_item_id = items.order_item_id AND meta.meta_key IN ('_product_id', '_qty')
					WHERE items.order_item_type = 'line_item'
					GROUP BY items.order_item_id
					HAVING product_id BETWEEN %d AND %d
				) AS line
				GROUP BY line.product_id",
				$wpdb->prefix . 'woocommerce_order_items',
				$wpdb->prefix . 'woocommerce_order_itemmeta',
				$first,
				$last
			),
			OBJECT_K
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$this->check_query();

		return $totals;
	}

	/**
	 * Fail a batch without advancing the cursor when the database is unavailable.
	 *
	 * @throws \RuntimeException When a query failed.
	 * @return void
	 */
	private function check_query() {
		global $wpdb;
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Product sales recount database query failed.' );
		}
	}
}
