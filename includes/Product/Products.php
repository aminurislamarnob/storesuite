<?php
/**
 * Products handler
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products class
 */
class Products {

	/**
	 * What the list can be sorted by: the `orderby` values of its address.
	 */
	const SORT_COLUMNS = array( 'title', 'date', 'price', 'sku', 'stock' );

	/**
	 * The address key of each filter and sort value, by the key get_paginated_products() takes it under.
	 */
	const ADDRESS_KEYS = array(
		'category'     => 'product_cat',
		'product_type' => 'product_type',
		'stock_status' => 'stock_status',
		'brand'        => 'product_brand',
		'status'       => 'post_status',
		'date_from'    => 'date_from',
		'date_to'      => 'date_to',
		'price_min'    => 'price_min',
		'price_max'    => 'price_max',
		'orderby'      => 'orderby',
		'order'        => 'order',
	);

	/**
	 * The filters and sort in a Products list address, keyed as get_paginated_products() takes them.
	 *
	 * @param array $query Unslashed query values of the address.
	 * @return array Filter and sort values; '' where the address has none the list can use.
	 */
	public static function get_filters_from_address( $query ) {
		$filters = array();
		foreach ( self::ADDRESS_KEYS as $filter => $key ) {
			$filters[ $filter ] = isset( $query[ $key ] ) ? $query[ $key ] : '';
		}

		return self::sanitize_filters( $filters );
	}

	/**
	 * The search text, filters and sort in a Products list address that the list can use, keyed as in the address.
	 *
	 * @param array $query Unslashed query values of the address.
	 * @return array Address key => value; '' where the address has none.
	 */
	public static function get_address_values( $query ) {
		$values = array( 'search_by' => isset( $query['search_by'] ) ? sanitize_text_field( $query['search_by'] ) : '' );
		foreach ( self::get_filters_from_address( $query ) as $filter => $value ) {
			$values[ self::ADDRESS_KEYS[ $filter ] ] = $value;
		}

		return $values;
	}

	/**
	 * The terms the filter drawer offers for a taxonomy: those with published
	 * products and the one in use, which a link or a saved filter can name
	 * whatever it holds.
	 *
	 * @param string     $taxonomy Taxonomy.
	 * @param int|string $selected ID of the term in use, '' for none.
	 * @return \WP_Term[] Terms by name.
	 */
	public static function get_filter_terms( $taxonomy, $selected ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		$terms = is_wp_error( $terms ) ? array() : $terms;
		$term  = $selected ? get_term( (int) $selected, $taxonomy ) : null;

		if ( $term instanceof \WP_Term && ! in_array( $term->term_id, wp_list_pluck( $terms, 'term_id' ), true ) ) {
			$terms[] = $term;
			usort(
				$terms,
				static function ( $a, $b ) {
					return strnatcasecmp( $a->name, $b->name );
				}
			);
		}

		return $terms;
	}

	/**
	 * Blank out the filter values the list cannot use, so a bad link still shows a usable list.
	 *
	 * @param array $filters Filters array.
	 * @return array
	 */
	private static function sanitize_filters( $filters ) {
		$filters = wp_parse_args( $filters, array_fill_keys( array( 'category', 'product_type', 'stock_status', 'brand', 'status', 'date_from', 'date_to', 'price_min', 'price_max', 'orderby', 'order' ), '' ) );

		// Terms, product types and stock statuses can be gone by the time a link is opened again.
		foreach ( array(
			'category' => 'product_cat',
			'brand'    => 'product_brand',
		) as $key => $taxonomy ) {
			$term_id         = absint( $filters[ $key ] );
			$filters[ $key ] = $term_id > 0 && get_term( $term_id, $taxonomy ) instanceof \WP_Term ? $term_id : '';
		}

		$filters['product_type'] = in_array( $filters['product_type'], array_keys( wc_get_product_types() ), true ) ? $filters['product_type'] : '';
		$filters['stock_status'] = in_array( $filters['stock_status'], array_keys( wc_get_product_stock_status_options() ), true ) ? $filters['stock_status'] : '';

		$filters['status'] = ProductManager::is_allowed_status( $filters['status'] ) ? $filters['status'] : '';

		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			$filters[ $key ] = self::is_date( $filters[ $key ] ) ? $filters[ $key ] : '';
		}

		foreach ( array( 'price_min', 'price_max' ) as $key ) {
			$price           = is_numeric( $filters[ $key ] ) ? (float) $filters[ $key ] : -1;
			$filters[ $key ] = $price >= 0 && is_finite( $price ) ? wc_format_decimal( $price ) : '';
		}

		$filters['orderby'] = in_array( $filters['orderby'], self::SORT_COLUMNS, true ) ? $filters['orderby'] : '';
		$filters['order']   = 'desc' === $filters['order'] ? 'desc' : 'asc';
		if ( '' === $filters['orderby'] ) {
			$filters['order'] = '';
		}

		return $filters;
	}

	/**
	 * Whether a value is a calendar date written as YYYY-MM-DD.
	 *
	 * @param mixed $value Candidate date.
	 * @return bool
	 */
	private static function is_date( $value ) {
		return is_string( $value )
			&& preg_match( '/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Get paginated products with search functionality.
	 *
	 * @param int    $page Current page number.
	 * @param string $search_term Search term to filter products.
	 * @param array  $filters Filters array (category, product_type, stock_status, brand, status,
	 *                       the creation days date_from and date_to as YYYY-MM-DD, price_min, price_max).
	 * @return object
	 */
	public function get_paginated_products( $page = 1, $search_term = '', $filters = array() ) {
		// Get configuration from filters
		$statuses = apply_filters( 'storesuite_product_listing_post_statuses', array( 'publish', 'draft', 'pending', 'private', 'future' ) );
		$per_page = apply_filters( 'storesuite_products_per_page', 10 );
		$filters  = self::sanitize_filters( $filters );

		$query = array(
			'posts_per_page' => $per_page,
			'post_type'      => 'product',
			'post_status'    => $statuses,
			'paged'          => $page,
		);

		// Add search functionality (searches in title, content, excerpt, and SKU)
		if ( '' !== $search_term ) {
			$query['s'] = $search_term;

			// Add filter to extend search to SKU field
			add_filter(
				'posts_search',
				function ( $where ) use ( $search_term ) {
					return $this->extend_search_to_sku( $where, $search_term );
				},
				10,
				1
			);
		}

		// Apply filters (similar to WooCommerce admin)
		$query = $this->apply_product_filters( $query, $filters );

		if ( in_array( $filters['orderby'], array( 'title', 'date' ), true ) ) {
			// The ID keeps products with the same value in one order, so no page repeats or skips one.
			$query['orderby'] = array_fill_keys( array( $filters['orderby'], 'ID' ), $filters['order'] );
		}

		$sort_clauses = function ( $clauses ) use ( $filters ) {
			return $this->sort_by_product_value( $clauses, $filters['orderby'], $filters['order'] );
		};
		add_filter( 'posts_clauses', $sort_clauses );

		$price_where = function ( $where ) use ( $filters ) {
			return $where . $this->get_price_where( $filters['price_min'], $filters['price_max'] );
		};
		add_filter( 'posts_where', $price_where );

		$product_query = new \WP_Query( $query );

		remove_filter( 'posts_where', $price_where );
		remove_filter( 'posts_clauses', $sort_clauses );

		// Remove filter after query
		if ( '' !== $search_term ) {
			remove_all_filters( 'posts_search' );
		}

		return (object) array(
			'products'      => $product_query,
			'found_posts'   => $product_query->found_posts,
			'max_num_pages' => $product_query->max_num_pages,
			'current_page'  => $page,
			'per_page'      => $per_page,
			'search_term'   => $search_term,
			'filters'       => $filters,
		);
	}

	/**
	 * Apply product filters to query (similar to WooCommerce admin).
	 *
	 * @param array $query WP_Query arguments.
	 * @param array $filters Filters array.
	 * @return array Modified query arguments.
	 */
	private function apply_product_filters( $query, $filters ) {
		// Filter by category
		if ( ! empty( $filters['category'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => absint( $filters['category'] ),
			);
		}

		// Filter by brand
		if ( ! empty( $filters['brand'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => 'product_brand',
				'field'    => 'term_id',
				'terms'    => absint( $filters['brand'] ),
			);
		}

		// Filter by product type
		if ( ! empty( $filters['product_type'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => sanitize_text_field( $filters['product_type'] ),
			);
		}

		// Filter by stock status
		if ( ! empty( $filters['stock_status'] ) ) {
			$query['meta_query'][] = array(
				'key'     => '_stock_status',
				'value'   => sanitize_text_field( $filters['stock_status'] ),
				'compare' => '=',
			);
		}

		// Filter by product status, among the statuses the list shows
		if ( '' !== $filters['status'] ) {
			if ( ! array_intersect( array( $filters['status'], 'any' ), (array) $query['post_status'] ) ) {
				$query['post__in'] = array( 0 );
			}
			$query['post_status'] = $filters['status'];
		}

		// Filter by creation date, both days included
		if ( '' !== $filters['date_from'] || '' !== $filters['date_to'] ) {
			$query['date_query'] = array(
				array_filter(
					array(
						'after'     => $filters['date_from'],
						'before'    => $filters['date_to'],
						'inclusive' => true,
					)
				),
			);
		}

		// Set tax_query relation if multiple taxonomies
		if ( isset( $query['tax_query'] ) && count( $query['tax_query'] ) > 1 ) {
			$query['tax_query']['relation'] = 'AND';
		}

		return $query;
	}

	/**
	 * SQL condition for products whose price range overlaps the filter range.
	 *
	 * WooCommerce stores one `_price` row per price of a variable or grouped product, so the ranges
	 * overlap when some price reaches the minimum and some price stays within the maximum. An empty
	 * row is a product without a price, not a free one.
	 *
	 * @param string $min Minimum price, or ''.
	 * @param string $max Maximum price, or ''.
	 * @return string WHERE clause to append, or ''.
	 */
	private function get_price_where( $min, $max ) {
		global $wpdb;

		if ( '' !== $min && '' !== $max && (float) $min > (float) $max ) {
			return ' AND 1=0';
		}

		$has_price = " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS storesuite_price WHERE storesuite_price.post_id = {$wpdb->posts}.ID AND storesuite_price.meta_key = '_price' AND storesuite_price.meta_value <> '' AND CAST( storesuite_price.meta_value AS DECIMAL(19,4) )";
		$where     = '';

		if ( '' !== $min ) {
			$where .= $has_price . $wpdb->prepare( ' >= %f )', $min );
		}
		if ( '' !== $max ) {
			$where .= $has_price . $wpdb->prepare( ' <= %f )', $max );
		}

		return $where;
	}

	/**
	 * Order the query by a value WooCommerce keeps in the product meta.
	 *
	 * Products without the value come last in both directions, by name.
	 *
	 * @param string[] $clauses SQL clauses of the query.
	 * @param string   $orderby One of SORT_COLUMNS, or ''.
	 * @param string   $order   `asc` or `desc`.
	 * @return string[]
	 */
	private function sort_by_product_value( $clauses, $orderby, $order ) {
		global $wpdb;

		$direction = 'desc' === $order ? 'DESC' : 'ASC';

		if ( 'sku' === $orderby ) {
			$values = "SELECT post_id, MIN( meta_value ) AS value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value <> '' GROUP BY post_id";
		} elseif ( 'stock' === $orderby ) {
			// Only products that manage stock: a quantity can be left behind when that is switched off.
			$values = "SELECT stock.post_id, MIN( CAST( stock.meta_value AS DECIMAL(19,4) ) ) AS value FROM {$wpdb->postmeta} AS stock INNER JOIN {$wpdb->postmeta} AS manage ON manage.post_id = stock.post_id AND manage.meta_key = '_manage_stock' AND manage.meta_value = 'yes' WHERE stock.meta_key = '_stock' AND stock.meta_value <> '' GROUP BY stock.post_id";
		} elseif ( 'price' === $orderby ) {
			// A variable or grouped product has a row per price: take the lowest going up, the highest going down.
			$bound  = 'DESC' === $direction ? 'MAX' : 'MIN';
			$values = "SELECT post_id, {$bound}( CAST( meta_value AS DECIMAL(19,4) ) ) AS value FROM {$wpdb->postmeta} WHERE meta_key = '_price' AND meta_value <> '' GROUP BY post_id";
		} else {
			return $clauses;
		}

		$clauses['join']   .= " LEFT JOIN ( {$values} ) AS storesuite_sort ON storesuite_sort.post_id = {$wpdb->posts}.ID";
		$clauses['orderby'] = "storesuite_sort.value IS NULL, storesuite_sort.value {$direction}, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";

		return $clauses;
	}

	/**
	 * Extend product search to include SKU field.
	 *
	 * @param string $where SQL WHERE clause.
	 * @param string $search_term Search term.
	 * @return string Modified WHERE clause.
	 */
	private function extend_search_to_sku( $where, $search_term ) {
		global $wpdb;

		if ( empty( $where ) || '' === $search_term ) {
			return $where;
		}

		// Search for products by SKU
		$search_ids = array();
		$wild       = '%';
		$find       = $search_term;
		$like       = $wild . $wpdb->esc_like( $find ) . $wild;

		// Get product IDs that match the SKU
		$sku_to_id = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_sku' AND meta_value LIKE %s", $like ) );

		if ( $sku_to_id && count( $sku_to_id ) > 0 ) {
			$search_ids = array_filter( array_map( 'absint', $sku_to_id ) );
		}

		// Add product IDs to the WHERE clause with OR logic
		if ( count( $search_ids ) > 0 ) {
			$placeholders = implode( ',', array_fill( 0, count( $search_ids ), '%d' ) );
			$in_clause    = $wpdb->prepare( $placeholders, $search_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %d placeholder list built from the IDs being prepared.
			$where        = str_replace( ')))', ") OR ({$wpdb->posts}.ID IN ({$in_clause}))))", $where );
		}

		return $where;
	}
}
