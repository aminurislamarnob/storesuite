<?php
/**
 * Inventory Manager — stock query + mutation.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes product stock across products and variations. The list
 * holds every published item that carries stock or a stock status, whether or
 * not stock management is on (see listed_items_clause()); only stock-managed
 * items have a quantity, and the module never switches stock management on.
 */
class StockRepository {

	/**
	 * What the list can be sorted by: the product name or the stock quantity.
	 * The first is the default.
	 */
	const ORDERBY = array( 'name', 'stock' );

	/**
	 * Sort directions; the first is the default.
	 */
	const ORDER = array( 'asc', 'desc' );

	/**
	 * Paginated list of published products/variations that carry stock.
	 *
	 * @param array $args {
	 *     @type string $search       Title/SKU search.
	 *     @type int    $product_id   Only this product or variation.
	 *     @type string $stock_status Filter by stock status.
	 *     @type bool   $low_only     Only items at/below their threshold.
	 *     @type string $orderby      `name` (default) or `stock`; see order_by_clause().
	 *     @type string $order        `asc` (default) or `desc`.
	 *     @type int    $paged        Page (1-based).
	 *     @type int    $per_page     Rows per page.
	 * }
	 * @return array{items:array,total:int,total_pages:int}
	 */
	public static function get_paginated( array $args = array() ) {
		global $wpdb;

		$per_page  = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
		$paged     = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		$offset    = ( $paged - 1 ) * $per_page;
		$search    = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		$item_id   = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		$status   = isset( $args['stock_status'] ) ? sanitize_text_field( $args['stock_status'] ) : '';
		$low_only  = ! empty( $args['low_only'] );
		$order_by  = self::order_by_clause(
			isset( $args['orderby'] ) ? (string) $args['orderby'] : '',
			isset( $args['order'] ) ? (string) $args['order'] : ''
		);
		// WooCommerce's store-wide low-stock amount, the fallback
		// wc_get_low_stock_amount() uses for an item (and a variation's
		// parent) without its own.
		$threshold = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );

		$posts    = $wpdb->posts;
		$meta     = $wpdb->postmeta;
		$joins    = array();
		// The base filters are placeholders too, so every query below is prepared.
		$where    = array( 'p.post_type IN (%s, %s)', 'p.post_status = %s' );
		$params   = array( 'product', 'product_variation', 'publish' );

		$joins[] = "LEFT JOIN {$meta} mms ON mms.post_id = p.ID AND mms.meta_key = '_manage_stock'";
		$joins[] = "LEFT JOIN {$posts} pp ON pp.ID = p.post_parent AND p.post_type = 'product_variation'";
		$joins[] = "LEFT JOIN {$meta} pmms ON pmms.post_id = pp.ID AND pmms.meta_key = '_manage_stock'";
		$joins[] = "LEFT JOIN {$meta} ms ON ms.post_id = p.ID AND ms.meta_key = '_stock'";
		$joins[] = "LEFT JOIN {$meta} mls ON mls.post_id = p.ID AND mls.meta_key = '_low_stock_amount'";
		$joins[] = "LEFT JOIN {$meta} pmls ON pmls.post_id = pp.ID AND pmls.meta_key = '_low_stock_amount'";
		$joins[] = "LEFT JOIN {$meta} mss ON mss.post_id = p.ID AND mss.meta_key = '_stock_status'";
		$joins[] = "LEFT JOIN {$meta} msku ON msku.post_id = p.ID AND msku.meta_key = '_sku'";

		$listed   = self::listed_items_clause();
		$where[]  = $listed['sql'];
		$params   = array_merge( $params, $listed['params'] );

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '( p.post_title LIKE %s OR msku.meta_value LIKE %s )';
			$params[] = $like;
			$params[] = $like;
		}

		if ( $item_id ) {
			$where[]  = 'p.ID = %d';
			$params[] = $item_id;
		}

		if ( '' !== $status ) {
			$where[]  = 'mss.meta_value = %s';
			$params[] = $status;
		}

		if ( $low_only ) {
			// Only a kept count can be low, at the amount wc_get_low_stock_amount()
			// gives: the item's own, a variation's parent's, else store-wide.
			$where[]  = 'mms.meta_value = %s AND CAST(ms.meta_value AS SIGNED) <= COALESCE(NULLIF(mls.meta_value, ""), NULLIF(pmls.meta_value, ""), %d)';
			$params[] = 'yes';
			$params[] = $threshold;
		}

		$join_sql  = implode( "\n", $joins );
		$where_sql = implode( ' AND ', $where );

		// $join_sql/$where_sql/$order_by are built only from the fixed fragments
		// above; user input, and every placeholder value, flows through $params,
		// which the placeholder sniffs cannot count.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$posts} p {$join_sql} WHERE {$where_sql}", $params )
		);

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$posts} p {$join_sql} WHERE {$where_sql} ORDER BY {$order_by} LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$items = array();
		foreach ( (array) $ids as $id ) {
			$row = self::describe( (int) $id );
			if ( $row ) {
				$items[] = $row;
			}
		}

		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * The ORDER BY for a sort, over `p` (the item), `mms` (its `_manage_stock`)
	 * and `ms` (its `_stock`). An unknown field or direction falls back to the
	 * default, name A to Z. Every order ends on the item ID, so a page never
	 * repeats or skips a row of the one before.
	 *
	 * - `name`: by product name, ties by ID, both in the given direction.
	 * - `stock`: by quantity in the given direction, ties by name A to Z.
	 *   Rows without a quantity (no stock management, whatever `_stock` was
	 *   left behind) come after every row with one in both directions, by name.
	 *
	 * @param string $orderby `name` or `stock`.
	 * @param string $order   `asc` or `desc`.
	 * @return string
	 */
	private static function order_by_clause( $orderby, $order ) {
		$dir = 'desc' === strtolower( $order ) ? 'DESC' : 'ASC';

		if ( 'stock' === $orderby ) {
			$qty = "CASE WHEN mms.meta_value = 'yes' AND ms.meta_value <> '' THEN CAST(ms.meta_value AS SIGNED) END";

			return "{$qty} IS NULL, {$qty} {$dir}, p.post_title ASC, p.ID ASC";
		}

		return "p.post_title {$dir}, p.ID {$dir}";
	}

	/**
	 * Which products and variations carry stock of their own, as a WHERE
	 * fragment over `p` (the item), `mms` (its `_manage_stock`), `pp` (a
	 * variation's parent) and `pmms` (the parent's `_manage_stock`):
	 *
	 * - a product of any type but grouped and external, which hold no stock;
	 *   a variable product only when it keeps stock for all its variations;
	 * - a variation of a published product, unless it follows the stock its
	 *   parent keeps (no stock management of its own under a parent with it).
	 *
	 * @return array{sql:string,params:array}
	 */
	private static function listed_items_clause() {
		global $wpdb;

		$relationships = $wpdb->term_relationships;
		$no_stock      = array( self::type_term_id( 'grouped' ), self::type_term_id( 'external' ) );

		return array(
			'sql'    => "( ( p.post_type = %s
					AND NOT EXISTS ( SELECT 1 FROM {$relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id IN ( %d, %d ) )
					AND ( mms.meta_value = %s OR NOT EXISTS ( SELECT 1 FROM {$relationships} tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d ) ) )
				OR ( p.post_type = %s AND pp.post_status = %s
					AND ( mms.meta_value = %s OR COALESCE( pmms.meta_value, %s ) <> %s ) ) )",
			'params' => array(
				'product',
				$no_stock[0],
				$no_stock[1],
				'yes',
				self::type_term_id( 'variable' ),
				'product_variation',
				'publish',
				'yes',
				'no',
				'yes',
			),
		);
	}

	/**
	 * Whether WooCommerce would show this product in the unfiltered stock list.
	 *
	 * @param \WC_Product|false $product Product or variation.
	 * @return bool
	 */
	public static function is_listed_product( $product ) {
		if ( ! $product || 'publish' !== get_post_status( $product->get_id() ) ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			return $parent && 'publish' === get_post_status( $parent->get_id() )
				&& ( $product->get_manage_stock( 'edit' ) || ! $parent->get_manage_stock( 'edit' ) );
		}

		return ! $product->is_type( array( 'grouped', 'external' ) )
			&& ( ! $product->is_type( 'variable' ) || $product->get_manage_stock( 'edit' ) );
	}

	/**
	 * The term-taxonomy ID of a product type, or 0 when it does not exist.
	 *
	 * @param string $type Product type slug.
	 * @return int
	 */
	private static function type_term_id( $type ) {
		$term = get_term_by( 'slug', $type, 'product_type' );

		return $term ? (int) $term->term_taxonomy_id : 0;
	}

	/**
	 * Describe a product/variation for the list, using the WC product object.
	 *
	 * @param int $id Product or variation ID.
	 * @return array|null
	 */
	public static function describe( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return null;
		}

		$managed = self::manages_own_stock( $product );
		$qty     = $managed ? $product->get_stock_quantity() : null;
		// The amount WooCommerce raises its low-stock event at: the item's
		// own, else WooCommerce's store-wide threshold. Only a kept count has one.
		$low = $managed ? wc_get_low_stock_amount( $product ) : '';

		return array(
			'id'               => $product->get_id(),
			'name'             => $product->get_name(),
			'sku'              => $product->get_sku(),
			'type'             => $product->get_type(),
			'managed'          => $managed,
			'stock_status'     => $product->get_stock_status(),
			// No count is kept without stock management: quantity and
			// threshold stay empty.
			'stock_qty'        => null === $qty ? '' : (int) $qty,
			// The item's own low-stock amount ('' when it has none), which
			// the row edits; `low_stock` is the amount that applies.
			'low_stock_amount' => $managed ? $product->get_low_stock_amount() : '',
			'low_stock'        => $low,
			'backorders'       => $product->get_backorders(),
			'is_low'           => ( null !== $qty && (int) $qty <= $low ),
			'edit_url'         => storesuite_get_navigation_url( 'edit-product' ) . ( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ),
		);
	}

	/**
	 * Whether the item keeps its own stock count. A variation that follows
	 * its parent's stock (`'parent'`) does not; see
	 * manages_own_or_parent_stock().
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function manages_own_stock( $product ) {
		return true === $product->get_manage_stock();
	}

	/**
	 * Change a stock-managed item's stock fields in a single save. Only a
	 * quantity change is logged (as a manual edit); the low-stock amount and
	 * backorder mode do not change what is in stock.
	 *
	 * @param int   $id      Product/variation ID.
	 * @param array $changes Field => value; any of `qty`, `low_stock_amount`
	 *                       (`''` clears it) and `backorders`.
	 * @return true|\WP_Error
	 */
	public static function update_item( $id, array $changes ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return new \WP_Error( 'storesuite_no_product', __( 'Product not found.', 'storesuite' ) );
		}

		// Fields only a kept count has.
		$refused = self::refuse_change( $product, true );
		if ( $refused ) {
			return $refused;
		}

		if ( array_key_exists( 'low_stock_amount', $changes ) ) {
			$product->set_low_stock_amount( $changes['low_stock_amount'] );
		}
		if ( array_key_exists( 'backorders', $changes ) ) {
			$product->set_backorders( $changes['backorders'] );
		}

		if ( array_key_exists( 'qty', $changes ) ) {
			return self::save_quantity( $product, $changes['qty'], 'manual' );
		}

		$product->save();

		return true;
	}

	/**
	 * Why a change does not apply to an item, or null when it does: a change
	 * to its count (quantity, low-stock amount, backorders) when it keeps no
	 * count of its own, or a stock status set by hand when its status follows
	 * a quantity. The inventory screen never switches stock management on or
	 * off to make a change fit.
	 *
	 * @param \WC_Product $product     Product or variation.
	 * @param bool        $needs_count True for a change to the item's count,
	 *                                 false for a change to its stock status.
	 * @return \WP_Error|null
	 */
	public static function refuse_change( $product, $needs_count ) {
		if ( $needs_count && ! self::manages_own_stock( $product ) ) {
			return new \WP_Error( 'storesuite_stock_not_managed', __( 'Stock is not managed for this product.', 'storesuite' ) );
		}
		if ( ! $needs_count && self::manages_own_or_parent_stock( $product ) ) {
			return new \WP_Error( 'storesuite_stock_managed', __( 'The stock status of this product follows its stock quantity.', 'storesuite' ) );
		}

		return null;
	}

	/**
	 * Whether the item's stock is managed, by itself or, for a variation
	 * that follows its parent's stock (`'parent'`), by its parent. Either way
	 * WooCommerce derives its stock status from a quantity; only an item
	 * where it does not can have its status set by hand.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	private static function manages_own_or_parent_stock( $product ) {
		return (bool) $product->get_manage_stock();
	}

	/**
	 * Set an item's stock quantity, logging the movement.
	 *
	 * @param int    $id     Product/variation ID.
	 * @param int    $qty    New quantity.
	 * @param string $reason Change type for the log.
	 * @return int|\WP_Error New quantity, or error.
	 */
	public static function set_quantity( $id, $qty, $reason = 'manual' ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return new \WP_Error( 'storesuite_no_product', __( 'Product not found.', 'storesuite' ) );
		}

		// A quantity is only kept with stock management.
		$refused = self::refuse_change( $product, true );
		if ( $refused ) {
			return $refused;
		}

		return self::save_quantity( $product, $qty, $reason );
	}

	/**
	 * Save a stock-managed item with a new quantity, along with any other
	 * change already set on it, and log the movement.
	 *
	 * @param \WC_Product $product Product/variation.
	 * @param int         $qty     New quantity.
	 * @param string      $reason  Change type for the log.
	 * @return int New quantity.
	 */
	private static function save_quantity( $product, $qty, $reason ) {
		$before = $product->get_stock_quantity();
		$qty    = wc_stock_amount( $qty );

		$product->set_stock_quantity( $qty );

		// We log this change explicitly below; suppress the generic WC-hook
		// capture the save fires so it isn't logged twice. Unsuppress after in
		// case the save didn't fire the hook (e.g. unchanged quantity).
		StockLog::suppress( $product->get_id() );
		$product->save();
		StockLog::unsuppress( $product->get_id() );

		StockLog::record( $product->get_id(), $before, $qty, $reason );

		return (int) $qty;
	}

	/**
	 * Set the stock status of an item without stock management, logging the
	 * change. A stock-managed item's status follows its quantity, so it is
	 * refused.
	 *
	 * @param int    $id     Product/variation ID.
	 * @param string $status instock|outofstock|onbackorder.
	 * @return string|\WP_Error New status, or error.
	 */
	public static function set_stock_status( $id, $status ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return new \WP_Error( 'storesuite_no_product', __( 'Product not found.', 'storesuite' ) );
		}

		$refused = self::refuse_change( $product, false );
		if ( $refused ) {
			return $refused;
		}

		$before = $product->get_stock_status();
		if ( $before === $status ) {
			return $before;
		}

		$product->set_stock_status( $status );
		$product->save();

		StockLog::record_status( $product->get_id(), $before, $product->get_stock_status() );

		return $product->get_stock_status();
	}
}
