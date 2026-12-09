<?php
/**
 * Order identity and customer reporting data.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use Automattic\WooCommerce\Admin\API\Reports\DataStore as ReportsDataStore;
use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Read-model queries use authoritative WooCommerce customer assignments.
 */
class OrderSource extends ReportsDataStore {

	/**
	 * Project the order fields needed for directory, history and metrics.
	 *
	 * @return string
	 */
	public static function orders_sql() {
		global $wpdb;

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return "SELECT id, type, status, COALESCE(customer_id, 0) AS user_id,
				LOWER(TRIM(COALESCE(billing_email, ''))) AS email, date_created_gmt AS placed_at
				FROM {$wpdb->prefix}wc_orders";
		}

		return "SELECT p.ID AS id, p.post_type AS type, p.post_status AS status,
			CAST(COALESCE(c.meta_value, '0') AS UNSIGNED) AS user_id,
			LOWER(TRIM(COALESCE(e.meta_value, ''))) AS email, p.post_date_gmt AS placed_at
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_customer_user'
			LEFT JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_billing_email'
			WHERE p.post_type IN ('shop_order', 'shop_order_refund')";
	}

	/**
	 * Create the stable CRM key for an order's current assignment.
	 *
	 * @return string
	 */
	public static function identity_sql() {
		return "CASE WHEN o.user_id > 0 THEN CONCAT('r-', o.user_id) ELSE CONCAT('g-', SHA2(o.email, 256)) END";
	}

	/**
	 * Include placed orders across WooCommerce order statuses.
	 *
	 * @return string
	 */
	public static function placed_sql() {
		return "o.type = 'shop_order' AND o.status NOT IN ('trash', 'auto-draft', 'draft', 'wc-checkout-draft')";
	}

	/**
	 * Aggregate Analytics stats by live order assignment. Refunds follow
	 * their parent order, contribute revenue, and do not count as orders.
	 *
	 * @param string[] $keys Optionally restrict aggregation to these CRM keys.
	 * @return string
	 */
	public function metrics_sql( array $keys = array() ) {
		global $wpdb;
		$stats    = $wpdb->prefix . 'wc_order_stats';
		$orders   = self::orders_sql();
		$identity = self::identity_sql();
		$status   = $this->get_status_subquery( array() );
		$filter   = $status ? " AND ({$status})" : '';

		if ( $keys ) {
			$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The expression and placeholders are generated above.
			$filter .= $wpdb->prepare( " AND {$identity} IN ({$placeholders})", $keys );
		}

		return "SELECT {$identity} AS customer_key,
			COUNT(CASE WHEN s.type = 'shop_order' THEN 1 END) AS orders_count,
			SUM({$stats}.total_sales) AS total_spend, MAX({$stats}.date_created) AS date_last_order
			FROM {$stats}
			INNER JOIN ({$orders}) s ON s.id = {$stats}.order_id
			INNER JOIN ({$orders}) o ON o.id = CASE WHEN s.type = 'shop_order_refund' THEN {$stats}.parent_id ELSE s.id END
			WHERE o.type = 'shop_order' AND (o.user_id > 0 OR o.email <> '') {$filter}
			GROUP BY customer_key";
	}

	/**
	 * Get the order IDs for a page of a single customer's history.
	 *
	 * @param array $customer Directory record.
	 * @param int   $page One-based page number.
	 * @param int   $limit Page size.
	 * @return array
	 */
	public static function history( array $customer, $page, $limit ) {
		global $wpdb;
		$orders = self::orders_sql();
		$placed = self::placed_sql();
		$where  = $customer['user_id']
			? $wpdb->prepare( 'o.user_id = %d', $customer['user_id'] )
			: $wpdb->prepare( 'o.user_id = 0 AND o.email = %s', $customer['email'] );

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- Composed from trusted projections and a prepared identity filter.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ({$orders}) o WHERE {$placed} AND {$where}" );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT o.id FROM ({$orders}) o WHERE {$placed} AND {$where}
				ORDER BY o.placed_at DESC, o.id DESC LIMIT %d OFFSET %d",
				$limit,
				( $page - 1 ) * $limit
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery

		$items = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order ) {
				continue;
			}
			$date    = $order->get_date_created();
			$items[] = array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'date'     => $date ? $date->date( 'Y-m-d H:i:s' ) : '',
				'status'   => wc_get_order_status_name( $order->get_status() ),
				'status_class' => storesuite_get_order_status_class( $order->get_status() ),
				'total'    => $order->get_total(),
				'currency' => $order->get_currency(),
				'url'      => storesuite_current_user_can( 'orders', 'view', $order->get_id() )
					? storesuite_get_navigation_url( 'order-details' ) . $order->get_id() . '/'
					: '',
			);
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}
}
