<?php

namespace PluginizeLab\StoreSuite\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Query;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableQuery;

/**
 * Orders list filters matched through the order's line items.
 *
 * Adds the `storesuite_shipping_method` and `storesuite_coupon_code` arguments to
 * order queries. Each becomes a subquery condition on the order query itself, so
 * paging and totals stay WooCommerce's own and no list of matching order IDs is
 * ever loaded.
 */
class OrderItemFilters {

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_orders_table_query_clauses', array( $this, 'filter_orders_table_clauses' ), 10, 3 );
		add_filter( 'posts_where', array( $this, 'filter_posts_where' ), 10, 2 );
	}

	/**
	 * The filter values in the address.
	 *
	 * @return array{shipping_method: string, coupon_code: string}
	 */
	public static function get_request_filters() {
		return self::get_filters_from_address( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list filters, sanitized by the method; no state change.
	}

	/**
	 * The filter values in an Orders list address.
	 *
	 * @param array $query Unslashed query values of the address.
	 * @return array{shipping_method: string, coupon_code: string}
	 */
	public static function get_filters_from_address( array $query ) {
		return array(
			'shipping_method' => sanitize_text_field( $query['shipping_method'] ?? '' ),
			// Cleaned the way WooCommerce cleans a coupon code; sanitize_text_field() would drop characters a code may have.
			'coupon_code'     => isset( $query['coupon_code'] ) && is_string( $query['coupon_code'] ) ? wc_format_coupon_code( $query['coupon_code'] ) : '',
		);
	}

	/**
	 * The registered shipping method types.
	 *
	 * @return array<string, string> Method ID => title. Titles used more than once are followed by the ID.
	 */
	public static function get_shipping_methods() {
		$methods = array();

		foreach ( WC()->shipping()->load_shipping_methods() as $method ) {
			$methods[ $method->id ] = (string) $method->get_method_title();
		}

		// WooCommerce itself has two methods titled "Local pickup": the zone method and the block checkout's.
		$title_counts = array_count_values( $methods );
		foreach ( $methods as $id => $title ) {
			if ( $title_counts[ $title ] > 1 ) {
				/* translators: 1: shipping method title 2: shipping method ID */
				$methods[ $id ] = sprintf( __( '%1$s (%2$s)', 'storesuite' ), $title, $id );
			}
		}

		return $methods;
	}

	/**
	 * The order query arguments for the list's filters. Values that cannot be used are left out.
	 *
	 * @param array $filters {
	 *     Filters of the orders list.
	 *
	 *     @type string $shipping_method Shipping method type, such as `flat_rate`.
	 *     @type string $coupon_code     Code of a coupon the order used.
	 * }
	 * @return array
	 */
	public static function get_query_args( $filters ) {
		$args = array();

		$shipping_method = $filters['shipping_method'] ?? '';
		if ( '' !== $shipping_method && isset( self::get_shipping_methods()[ $shipping_method ] ) ) {
			$args['storesuite_shipping_method'] = $shipping_method;
		}

		$coupon_code = wc_format_coupon_code( $filters['coupon_code'] ?? '' );
		if ( '' !== $coupon_code ) {
			$args['storesuite_coupon_code'] = $coupon_code;
		}

		return $args;
	}

	/**
	 * Add the conditions to a query on high-performance order storage.
	 *
	 * @param string[]         $clauses Query clauses.
	 * @param OrdersTableQuery $query   Order query.
	 * @param array            $args    Query arguments.
	 * @return string[]
	 */
	public function filter_orders_table_clauses( $clauses, $query, $args ) {
		$clauses['where'] .= $this->get_where( $query->get_table_name( 'orders' ) . '.id', $args );

		return $clauses;
	}

	/**
	 * Add the conditions to a query on legacy order storage, where orders are posts.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Post query.
	 * @return string
	 */
	public function filter_posts_where( $where, $query ) {
		global $wpdb;

		return $where . $this->get_where( "{$wpdb->posts}.ID", $query->query_vars );
	}

	/**
	 * The conditions for the line item arguments of a query, empty when it has none.
	 *
	 * @param string $id_column Column holding the order ID.
	 * @param array  $args      Query arguments.
	 * @return string
	 */
	private function get_where( $id_column, $args ) {
		global $wpdb;

		$where = '';

		if ( ! empty( $args['storesuite_shipping_method'] ) ) {
			// Orders from before WooCommerce 3.4 hold the method with its zone instance, such as `flat_rate:3`.
			$where .= " AND {$id_column} IN (" . $wpdb->prepare(
				"SELECT shipping_items.order_id
				FROM {$wpdb->prefix}woocommerce_order_items AS shipping_items
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS shipping_itemmeta ON shipping_itemmeta.order_item_id = shipping_items.order_item_id
				WHERE shipping_items.order_item_type = 'shipping'
				AND shipping_itemmeta.meta_key = 'method_id'
				AND ( shipping_itemmeta.meta_value = %s OR shipping_itemmeta.meta_value LIKE %s )",
				$args['storesuite_shipping_method'],
				$wpdb->esc_like( $args['storesuite_shipping_method'] ) . ':%'
			) . ')';
		}

		if ( isset( $args['storesuite_coupon_code'] ) && '' !== $args['storesuite_coupon_code'] ) {
			// Compared character by character: the column's own collation takes "café" and "cafe" for the same code.
			$where .= " AND {$id_column} IN (" . $wpdb->prepare(
				"SELECT coupon_items.order_id
				FROM {$wpdb->prefix}woocommerce_order_items AS coupon_items
				WHERE coupon_items.order_item_type = 'coupon'
				AND CONVERT( coupon_items.order_item_name USING utf8mb4 ) COLLATE utf8mb4_bin = %s",
				$args['storesuite_coupon_code']
			) . ')';
		}

		return $where;
	}
}
