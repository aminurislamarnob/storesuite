<?php
/**
 * Product Reviews — ratings by product.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the rating data WooCommerce stores on each product: its average
 * rating (`_wc_average_rating`) and its number of approved reviews
 * (`_wc_review_count`), both recounted by WooCommerce on every review change.
 */
class ProductRatings {

	/**
	 * Sort key => the meta query clause the table is sorted by.
	 */
	const ORDERBY = array(
		'review_count'   => 'reviews',
		'average_rating' => 'rating',
	);

	/**
	 * A page of the products that have at least one review, with their
	 * average rating and review count. Products in any status but trash.
	 *
	 * @param array $args {
	 *     @type int    $page     Page number, from 1.
	 *     @type int    $per_page Rows per page.
	 *     @type string $orderby  An ORDERBY key; default `review_count`.
	 *     @type string $order    `asc` or `desc`; default `desc`.
	 * }
	 * @return array{items:array[],total:int,total_pages:int}
	 */
	public static function query( array $args ) {
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$orderby  = isset( self::ORDERBY[ $args['orderby'] ?? '' ] ) ? $args['orderby'] : 'review_count';
		$order    = 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';

		// Ties go to the other figure, highest first, then to the name, so
		// every product keeps its place from one page to the next.
		$sort = 'average_rating' === $orderby
			? array(
				'rating'  => $order,
				'reviews' => 'DESC',
			)
			: array(
				'reviews' => $order,
				'rating'  => 'DESC',
			);

		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page'         => $per_page,
				'paged'                  => $page,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The rating data lives in product meta.
					'reviews' => array(
						'key'     => '_wc_review_count',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'UNSIGNED',
					),
					'rating'  => array(
						'key'     => '_wc_average_rating',
						'compare' => 'EXISTS',
						'type'    => 'DECIMAL(3,2)',
					),
				),
				'orderby'                => $sort + array(
					'title' => 'ASC',
					'ID'    => 'ASC',
				),
			)
		);

		return array(
			'items'       => array_map( array( self::class, 'format_row' ), $query->posts ),
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * A product as a table row.
	 *
	 * @param \WP_Post $post Product post.
	 * @return array{id:int,name:string,average_rating:float,review_count:int}
	 */
	public static function format_row( $post ) {
		$id = (int) $post->ID;

		return array(
			'id'             => $id,
			'name'           => html_entity_decode( wp_strip_all_tags( (string) $post->post_title ), ENT_QUOTES, 'UTF-8' ),
			'average_rating' => round( (float) get_post_meta( $id, '_wc_average_rating', true ), 2 ),
			'review_count'   => (int) get_post_meta( $id, '_wc_review_count', true ),
		);
	}
}
