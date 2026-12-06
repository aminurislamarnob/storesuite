<?php
/**
 * Product Reviews — review queries and row formatting.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use WP_Comment;
use WP_Comment_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads product reviews. A review is a top-level comment of type `review` on
 * a product; every other comment in its thread is a reply.
 */
class ReviewRepository {

	/**
	 * Characters of review text a list row shows.
	 */
	const EXCERPT_LENGTH = 140;

	/**
	 * WP_Comment_Query var that carries the list search to search_clause().
	 */
	const SEARCH_VAR = 'storesuite_review_search';

	/**
	 * Products a product lookup returns at most.
	 */
	const LOOKUP_LIMIT = 20;

	/**
	 * List status => WP_Comment_Query `status`. "All" is pending plus
	 * approved, as in WordPress admin.
	 */
	const STATUSES = array(
		'all'      => 'all',
		'pending'  => 'hold',
		'approved' => 'approve',
		'spam'     => 'spam',
		'trash'    => 'trash',
	);

	/**
	 * A page of reviews, newest first.
	 *
	 * @param array $args {
	 *     @type int    $page     Page number, from 1.
	 *     @type int    $per_page Rows per page.
	 *     @type string $status   A STATUSES key; default `all`.
	 * }
	 * @return array{items:array[],total:int,total_pages:int,counts:array<string,int>}
	 */
	public static function query( array $args ) {
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$status   = isset( self::STATUSES[ $args['status'] ?? '' ] ) ? $args['status'] : 'all';

		$vars   = self::filter_query_args( $args );
		$counts = self::status_counts( $vars );
		$query  = new WP_Comment_Query(
			array_merge(
				$vars,
				array(
					'status'        => self::STATUSES[ $status ],
					'orderby'       => 'comment_date_gmt',
					'order'         => 'DESC',
					'number'        => $per_page,
					'offset'        => ( $page - 1 ) * $per_page,
					'no_found_rows' => true,
				)
			)
		);

		return array(
			'items'       => array_map( array( self::class, 'format_row' ), $query->comments ),
			'total'       => $counts[ $status ],
			'total_pages' => (int) ceil( $counts[ $status ] / $per_page ),
			'counts'      => $counts,
		);
	}

	/**
	 * How many reviews each status tab holds under the other filters.
	 *
	 * @param array $vars WP_Comment_Query vars without a status.
	 * @return array<string,int> STATUSES key => count.
	 */
	private static function status_counts( array $vars ) {
		$counts = array();
		foreach ( self::STATUSES as $key => $status ) {
			if ( 'all' !== $key ) {
				$counts[ $key ] = (int) ( new WP_Comment_Query() )->query(
					array_merge(
						$vars,
						array(
							'status' => $status,
							'count'  => true,
						)
					)
				);
			}
		}

		return array( 'all' => $counts['pending'] + $counts['approved'] ) + $counts;
	}

	/**
	 * The WP_Comment_Query vars every review query starts from: top-level
	 * comments of type `review` on products. Naming the post type also keeps
	 * WooCommerce from hiding product comments from the query.
	 *
	 * @return array
	 */
	public static function review_query_args() {
		return array(
			'post_type' => 'product',
			'type'      => 'review',
			'parent'    => 0,
		);
	}

	/**
	 * The review query vars for the list filters other than the status.
	 *
	 * @param array $args {
	 *     @type int    $rating     Stars, 1 to 5; anything else means any rating.
	 *     @type int    $product_id Reviewed product; 0 means any product.
	 *     @type string $search     Text to find in the review, the reviewer
	 *                              name or the reviewer email.
	 * }
	 * @return array
	 */
	private static function filter_query_args( array $args ) {
		$vars       = self::review_query_args();
		$rating     = (int) ( $args['rating'] ?? 0 );
		$product_id = (int) ( $args['product_id'] ?? 0 );
		$search     = trim( (string) ( $args['search'] ?? '' ) );

		if ( $product_id > 0 ) {
			$vars['post_id'] = $product_id;
		}

		if ( '' !== $search ) {
			// Core's `search` also matches the reviewer URL and IP, so the
			// search is added by search_clause(). WordPress keys its query
			// cache on core vars only; the cache domain keeps each search
			// apart.
			$vars[ self::SEARCH_VAR ] = $search;
			$vars['cache_domain']     = 'storesuite_reviews_search_' . md5( $search );

			if ( ! has_filter( 'comments_clauses', array( self::class, 'search_clause' ) ) ) {
				add_filter( 'comments_clauses', array( self::class, 'search_clause' ), 10, 2 );
			}
		}

		if ( $rating >= 1 && $rating <= 5 ) {
			$vars['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Star rating filter; comment meta has no other index.
				array(
					'key'     => 'rating',
					'value'   => $rating,
					'compare' => '=',
					'type'    => 'NUMERIC',
				),
			);
		}

		return $vars;
	}

	/**
	 * Limit a review query that carries a list search to the reviews whose
	 * text, reviewer name or reviewer email contains it.
	 *
	 * @param array            $clauses Query clauses.
	 * @param WP_Comment_Query $query   Query.
	 * @return array
	 */
	public static function search_clause( $clauses, $query ) {
		$search = $query->query_vars[ self::SEARCH_VAR ] ?? '';

		if ( ! is_string( $search ) || '' === $search ) {
			return $clauses;
		}

		global $wpdb;

		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$sql  = $wpdb->prepare(
			"({$wpdb->comments}.comment_content LIKE %s OR {$wpdb->comments}.comment_author LIKE %s OR {$wpdb->comments}.comment_author_email LIKE %s)",
			$like,
			$like,
			$like
		);

		$clauses['where'] = '' === trim( (string) $clauses['where'] ) ? $sql : $clauses['where'] . ' AND ' . $sql;

		return $clauses;
	}

	/**
	 * Products for the list's product filter, by name: only their ID and
	 * name. Any product that is not trashed, never a variation.
	 *
	 * @param string $search  Words to find in the product name.
	 * @param int[]  $ids     Only these product IDs, e.g. to name the
	 *                        product a filter already holds.
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function lookup_products( $search = '', array $ids = array() ) {
		$args = array(
			'post_type'              => 'product',
			'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page'         => self::LOOKUP_LIMIT,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$search = trim( (string) $search );
		if ( '' !== $search ) {
			$args['s']              = $search;
			$args['search_columns'] = array( 'post_title' );
		}

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( $ids ) {
			$args['post__in'] = $ids;
		}

		return array_map(
			static function ( $post ) {
				return array(
					'id'   => (int) $post->ID,
					'name' => self::plain_text( $post->post_title ),
				);
			},
			( new \WP_Query( $args ) )->posts
		);
	}

	/**
	 * A review as a list row.
	 *
	 * @param WP_Comment $comment Review.
	 * @return array{id:int,author:string,product:array{id:int,name:string,url:string},rating:int|null,excerpt:string,date:string,date_gmt:string,status:string,verified:bool}
	 */
	public static function format_row( WP_Comment $comment ) {
		$id     = (int) $comment->comment_ID;
		$rating = (int) get_comment_meta( $id, 'rating', true );

		return array(
			'id'       => $id,
			'author'   => self::plain_text( $comment->comment_author ),
			'product'  => self::product_of( (int) $comment->comment_post_ID ),
			'rating'   => $rating >= 1 && $rating <= 5 ? $rating : null,
			'excerpt'  => self::excerpt( $comment->comment_content ),
			'date'     => date_i18n( get_option( 'date_format' ), strtotime( $comment->comment_date ) ),
			'date_gmt' => gmdate( 'c', strtotime( $comment->comment_date_gmt . ' UTC' ) ),
			'status'   => self::status_of( $comment ),
			'verified' => (bool) wc_review_is_from_verified_owner( $id ),
		);
	}

	/**
	 * The review's status: pending, approved, spam or trash.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return string
	 */
	public static function status_of( WP_Comment $comment ) {
		switch ( (string) $comment->comment_approved ) {
			case '1':
				return 'approved';
			case 'spam':
				return 'spam';
			case 'trash':
				return 'trash';
			default:
				return 'pending';
		}
	}

	/**
	 * The reviewed product: its name and, for users who may edit products,
	 * its page in the dashboard.
	 *
	 * @param int $product_id Product ID.
	 * @return array{id:int,name:string,url:string}
	 */
	private static function product_of( $product_id ) {
		$product = wc_get_product( $product_id );

		return array(
			'id'   => $product_id,
			'name' => $product ? self::plain_text( $product->get_name() ) : '#' . $product_id,
			'url'  => $product && storesuite_current_user_can( 'products', 'edit' )
				? storesuite_get_navigation_url( 'edit-product' ) . $product_id
				: '',
		);
	}

	/**
	 * The start of a review's text, as plain text.
	 *
	 * @param string $content Comment content.
	 * @return string
	 */
	private static function excerpt( $content ) {
		$text = trim( preg_replace( '/\s+/u', ' ', self::plain_text( $content ) ) );

		if ( mb_strlen( $text ) <= self::EXCERPT_LENGTH ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, self::EXCERPT_LENGTH );
		$space = mb_strrpos( $cut, ' ' );

		return rtrim( false !== $space ? mb_substr( $cut, 0, $space ) : $cut, ' .,;:' ) . '…';
	}

	/**
	 * Stored comment text as plain text: no tags, entities decoded.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain_text( $text ) {
		return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
	}
}
