<?php
/**
 * Background repair for product sales totals.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;
use PluginizeLab\StoreSuite\Upgrader;

defined( 'ABSPATH' ) || exit;

class SalesRecount {

	const HOOK        = 'storesuite_recount_product_sales';
	const CURSOR      = 'storesuite_sales_recount_cursor';
	const GROUP       = 'storesuite';
	const BATCH_SIZE  = 100;
	const ITEM_BATCH  = 500;
	const ITEM_CURSOR = 'storesuite_sales_recount_item_cursor';
	const TABLE       = 'storesuite_sales_recount_items';

	/**
	 * Mark the repair done when StoreSuite is activated on a site it has never
	 * run on. Every StoreSuite version creates the dashboard page and settings
	 * on activation, so a site without them never had the bug. Call this
	 * before activation creates them.
	 *
	 * @return void
	 */
	public static function skip_on_new_install() {
		foreach ( array( Upgrader::DB_VERSION_OPTION, 'storesuite_settings', 'storesuite_myshopdashboard_page_id' ) as $option ) {
			if ( false !== get_option( $option ) ) {
				return;
			}
		}

		add_option( self::CURSOR, 'complete' );
	}

	/**
	 * Set up the repair once, and resume failed batches.
	 *
	 * Runs on every site not marked as a new install, including 1.0.x sites
	 * updated in place, which stored no database version.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		add_action( self::HOOK, array( $this, 'run' ) );
		$cursor = get_option( self::CURSOR );
		if ( false === $cursor ) {
			add_option( self::CURSOR, '0' );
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
		global $wpdb;
		// A failed action and its replacement can overlap. Only one worker may
		// advance the checkpoints or remove the shared repair index.
		$lock = 'storesuite_sales_' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Connection-scoped migration lock.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
		$this->check_query();
		if ( '1' !== (string) $acquired ) {
			return;
		}
		try {
			if ( (string) $cursor === (string) get_option( self::CURSOR ) ) {
				$this->repair_batch( $cursor );
			}
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release the connection-scoped lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Process one checkpoint under the migration lock.
	 *
	 * @param int $cursor Last processed product ID.
	 */
	private function repair_batch( $cursor ) {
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

			// Index one bounded slice of order lines before reading their live sales data.
			if ( ! $this->index_order_items() ) {
				as_enqueue_async_action( self::HOOK, array( (int) $cursor ), self::GROUP );
				return;
			}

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
			delete_option( self::ITEM_CURSOR );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Remove the one-time repair index.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . self::TABLE ) );
			$this->check_query();
			update_option( self::CURSOR, 'complete' );
			return;
		}

		$next = (int) end( $ids );
		update_option( self::CURSOR, (string) $next );
		$this->schedule( $next );
	}

	/**
	 * Index the next order-item page by product. WooCommerce's item metadata
	 * has no index on product ID values. Replaying a page replaces its rows.
	 *
	 * @return bool Whether the index has caught up to current order items.
	 */
	private function index_order_items() {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$after = get_option( self::ITEM_CURSOR, false );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bounded, resumable migration of authoritative order item metadata.
		if ( false === $after ) {
			$wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i (item_id bigint unsigned NOT NULL PRIMARY KEY, product_id bigint unsigned NOT NULL, KEY product_id (product_id))', $table ) );
			$this->check_query();
		}
		$items = $wpdb->prefix . 'woocommerce_order_items';
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT order_item_id FROM %i WHERE order_item_id > %d ORDER BY order_item_id LIMIT %d', $items, (int) $after, self::ITEM_BATCH ) );
		$this->check_query();
		if ( $ids ) {
			$last = (int) end( $ids );
			$wpdb->query(
				$wpdb->prepare(
					"REPLACE INTO %i (item_id, product_id)
					SELECT order_item_id, MAX(CAST(meta_value AS UNSIGNED)) FROM %i
					WHERE order_item_id > %d AND order_item_id <= %d AND meta_key = '_product_id'
					GROUP BY order_item_id",
					$table,
					$wpdb->prefix . 'woocommerce_order_itemmeta',
					(int) $after,
					$last
				)
			);
			$this->check_query();
			update_option( self::ITEM_CURSOR, (string) $last, false );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return count( $ids ) < self::ITEM_BATCH;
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
				"SELECT 1 FROM %i AS orders INNER JOIN %i AS operational ON operational.order_id = orders.id WHERE orders.id = items.order_id AND orders.type = 'shop_order' AND operational.recorded_sales = 1",
				OrdersTableDataStore::get_orders_table_name(),
				OrdersTableDataStore::get_operational_data_table_name()
			);
		} else {
			$orders = "SELECT 1 FROM {$wpdb->posts} AS orders INNER JOIN {$wpdb->postmeta} AS recorded ON recorded.post_id = orders.ID AND recorded.meta_key = '_recorded_sales' WHERE orders.ID = items.order_id AND orders.post_type = 'shop_order' AND LOWER(recorded.meta_value) IN ('yes', 'true', '1')";
		}

		// The order-store SELECT above is fixed SQL, with trusted WP table identifiers.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$totals = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT line.product_id, SUM(line.quantity) AS units
				FROM (
					SELECT MAX(CASE WHEN meta.meta_key = '_product_id' THEN CAST(meta.meta_value AS UNSIGNED) END) AS product_id,
						MAX(CASE WHEN meta.meta_key = '_qty' THEN FLOOR(ABS(meta.meta_value + 0)) END) AS quantity
					FROM %i AS indexed
					STRAIGHT_JOIN %i AS items ON items.order_item_id = indexed.item_id
					STRAIGHT_JOIN %i AS meta ON meta.order_item_id = items.order_item_id AND meta.meta_key IN ('_product_id', '_qty')
					WHERE indexed.product_id BETWEEN %d AND %d AND items.order_item_type = 'line_item' AND ($orders LIMIT 1) = 1
					GROUP BY items.order_item_id
				) AS line
				GROUP BY line.product_id",
				$wpdb->prefix . self::TABLE,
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
