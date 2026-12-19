<?php
/**
 * Product Reviews — review queries and row formatting.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use PluginizeLab\StoreSuite\Cache;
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
	 * The product statuses the module reads: any but trash and auto-draft.
	 */
	const PRODUCT_STATUSES = array( 'publish', 'private', 'draft', 'pending', 'future' );

	/**
	 * Cache key of the number of reviews waiting for approval.
	 */
	const PENDING_COUNT_CACHE_KEY = 'reviews_pending_count';

	/**
	 * Cache key of how the store is rated.
	 */
	const SUMMARY_CACHE_KEY = 'reviews_summary';

	/**
	 * Comment meta that marks a reply posted from the dashboard.
	 */
	const STORE_REPLY_META = '_storesuite_store_reply';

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
			'post_status'            => self::PRODUCT_STATUSES,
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
	 * The review with this ID: a top-level comment of type `review` on a
	 * product, whatever its status. Any other comment, a reply included, is
	 * not a review.
	 *
	 * @param int $id Comment ID.
	 * @return WP_Comment|null
	 */
	public static function find( $id ) {
		$comment = $id > 0 ? get_comment( $id ) : null;

		if ( ! $comment instanceof WP_Comment
			|| 'review' !== $comment->comment_type
			|| 0 !== (int) $comment->comment_parent
			|| 'product' !== get_post_type( (int) $comment->comment_post_ID )
		) {
			return null;
		}

		return $comment;
	}

	/**
	 * The reply with this ID: a comment in a review's thread (a reply to the
	 * review or to one of its replies), whatever its status or author.
	 *
	 * @param int $id Comment ID.
	 * @return WP_Comment|null
	 */
	public static function find_reply( $id ) {
		$comment = $id > 0 ? get_comment( $id ) : null;

		if ( ! $comment instanceof WP_Comment || 0 === (int) $comment->comment_parent ) {
			return null;
		}

		return self::review_of_reply( $comment ) ? $comment : null;
	}

	/**
	 * The review whose thread a reply is in: the top of its chain of
	 * parents, when that is a review on the same product.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return WP_Comment|null
	 */
	public static function review_of_reply( WP_Comment $reply ) {
		$comment = $reply;
		$seen    = array( (int) $reply->comment_ID => true );

		while ( (int) $comment->comment_parent > 0 ) {
			$parent_id = (int) $comment->comment_parent;
			$comment   = isset( $seen[ $parent_id ] ) ? null : get_comment( $parent_id );

			if ( ! $comment instanceof WP_Comment || (int) $comment->comment_post_ID !== (int) $reply->comment_post_ID ) {
				return null;
			}
			$seen[ $parent_id ] = true;
		}

		return $comment === $reply ? null : self::find( (int) $comment->comment_ID );
	}

	/**
	 * A review as the review panel shows it: the list row's fields, the
	 * whole text and every reply under it. Write routes answer with it, so
	 * the panel and the review's list row can both follow a change.
	 *
	 * @param WP_Comment $review Review.
	 * @return array
	 */
	public static function format_thread( WP_Comment $review ) {
		$thread = self::format_row( $review );

		$thread['content'] = self::plain_text( $review->comment_content );
		$thread['replies'] = array_map( array( self::class, 'format_reply' ), self::replies_of( $review ) );

		return $thread;
	}

	/**
	 * Every reply in a review's thread, replies to replies included, in any
	 * status, oldest first.
	 *
	 * @param WP_Comment $review Review.
	 * @return WP_Comment[]
	 */
	public static function replies_of( WP_Comment $review ) {
		$replies = array();
		$parents = array( (int) $review->comment_ID );
		$seen    = array( (int) $review->comment_ID => true );

		while ( $parents ) {
			$children = get_comments(
				array(
					'post_id'       => (int) $review->comment_post_ID,
					'post_type'     => 'product',
					'parent__in'    => $parents,
					'status'        => 'any',
					'no_found_rows' => true,
				)
			);

			$parents = array();
			foreach ( $children as $child ) {
				$id = (int) $child->comment_ID;
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				$parents[]   = $id;
				$replies[]   = $child;
			}
		}

		usort(
			$replies,
			static function ( WP_Comment $a, WP_Comment $b ) {
				return array( $a->comment_date_gmt, (int) $a->comment_ID ) <=> array( $b->comment_date_gmt, (int) $b->comment_ID );
			}
		);

		return $replies;
	}

	/**
	 * A reply as the review panel shows it.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return array{id:int,parent:int,author:string,content:string,date:string,date_gmt:string,status:string,is_store_reply:bool}
	 */
	public static function format_reply( WP_Comment $reply ) {
		return array(
			'id'             => (int) $reply->comment_ID,
			'parent'         => (int) $reply->comment_parent,
			'author'         => self::plain_text( $reply->comment_author ),
			'content'        => self::plain_text( $reply->comment_content ),
			'date'           => self::display_date( $reply ),
			'date_gmt'       => self::iso_date_gmt( $reply ),
			'status'         => self::status_of( $reply ),
			'is_store_reply' => self::is_store_reply( $reply ),
		);
	}

	/**
	 * Whether a reply is a store reply: posted from the dashboard (it carries
	 * STORE_REPLY_META, so it stays the store's after its author loses
	 * dashboard access or the account is deleted), or written anywhere else
	 * by a user who has dashboard access now (store owners and staff, such
	 * as a reply from WordPress admin). Any other reply, a guest's included,
	 * is a customer reply.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return bool
	 */
	public static function is_store_reply( WP_Comment $reply ) {
		if ( get_comment_meta( (int) $reply->comment_ID, self::STORE_REPLY_META, true ) ) {
			return true;
		}

		$user_id = (int) $reply->user_id;

		return $user_id > 0 && user_can( $user_id, storesuite_permission_cap( 'access_dashboard' ) );
	}

	/**
	 * How many reviews wait for approval: pending top-level reviews.
	 * Replies waiting for approval do not count. The store's number is
	 * cached.
	 *
	 * @param int $product_id Only this product's reviews; 0 for the store's.
	 * @return int
	 */
	public static function pending_count( $product_id = 0 ) {
		$product_id = max( 0, (int) $product_id );

		if ( ! $product_id ) {
			$cached = Cache::get( self::PENDING_COUNT_CACHE_KEY );

			if ( false !== $cached ) {
				return (int) $cached;
			}
		}

		$vars = array_merge(
			self::review_query_args(),
			array(
				'status' => 'hold',
				'count'  => true,
			)
		);
		if ( $product_id ) {
			$vars['post_id'] = $product_id;
		}

		$count = (int) ( new WP_Comment_Query() )->query( $vars );

		if ( ! $product_id ) {
			Cache::set( self::PENDING_COUNT_CACHE_KEY, $count );
		}

		return $count;
	}

	/**
	 * The rating summary of the store or of one product: the approved
	 * reviews, their average rating and how many give each number of stars,
	 * 5 down to 1, plus the reviews waiting for approval apart.
	 *
	 * @param int $product_id A product, or 0 for the whole store.
	 * @return array{product:array{id:int,name:string}|null,total:int,average:float,stars:array<int,int>,pending:int}|null
	 *         Null when the ID is not a product's.
	 */
	public static function summary( $product_id = 0 ) {
		$product_id = max( 0, (int) $product_id );
		$ratings    = $product_id ? self::product_ratings( $product_id ) : self::store_ratings();

		if ( null === $ratings ) {
			return null;
		}

		return $ratings + array( 'pending' => self::pending_count( $product_id ) );
	}

	/**
	 * How a product is rated, from the rating data WooCommerce keeps on it
	 * (`_wc_review_count`, `_wc_average_rating`, `_wc_rating_count`).
	 *
	 * @param int $product_id Product ID.
	 * @return array{product:array{id:int,name:string},total:int,average:float,stars:array<int,int>}|null
	 *         Null when the ID is not a product's.
	 */
	private static function product_ratings( $product_id ) {
		$product = 'product' === get_post_type( $product_id ) ? wc_get_product( $product_id ) : null;

		if ( ! $product ) {
			return null;
		}

		$counts = $product->get_rating_counts();
		$stars  = array();
		foreach ( array( 5, 4, 3, 2, 1 ) as $star ) {
			$stars[ $star ] = (int) ( $counts[ $star ] ?? 0 );
		}

		return array(
			'product' => array(
				'id'   => (int) $product->get_id(),
				'name' => self::plain_text( $product->get_name() ),
			),
			'total'   => (int) $product->get_review_count(),
			'average' => round( (float) $product->get_average_rating(), 2 ),
			'stars'   => $stars,
		);
	}

	/**
	 * How the store is rated: the approved reviews, their average rating and
	 * how many give each number of stars, 5 down to 1. A review without
	 * stars counts as a review but not in the average or the stars. Cached.
	 *
	 * @return array{product:null,total:int,average:float,stars:array<int,int>}
	 */
	private static function store_ratings() {
		$cached = Cache::get( self::SUMMARY_CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$approved = array_merge(
			self::review_query_args(),
			array(
				'status' => 'approve',
				'count'  => true,
			)
		);

		$stars = array();
		foreach ( array( 5, 4, 3, 2, 1 ) as $star ) {
			$stars[ $star ] = (int) ( new WP_Comment_Query() )->query(
				array_merge(
					$approved,
					array(
						'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Star rating; comment meta has no other index. The result is cached.
							array(
								'key'     => 'rating',
								'value'   => $star,
								'compare' => '=',
								'type'    => 'NUMERIC',
							),
						),
					)
				)
			);
		}

		$ratings = array(
			'product' => null,
			'total'   => (int) ( new WP_Comment_Query() )->query( $approved ),
			'average' => self::average_of( $stars ),
			'stars'   => $stars,
		);

		Cache::set( self::SUMMARY_CACHE_KEY, $ratings );

		return $ratings;
	}

	/**
	 * The average of a star distribution, to two decimals as WooCommerce
	 * stores a product's; 0 without any stars.
	 *
	 * @param array<int,int> $stars Stars => number of reviews.
	 * @return float
	 */
	private static function average_of( array $stars ) {
		$rated = array_sum( $stars );
		$sum   = 0;
		foreach ( $stars as $star => $count ) {
			$sum += $star * $count;
		}

		return $rated > 0 ? round( $sum / $rated, 2 ) : 0.0;
	}

	/**
	 * Clear the cached counts after any comment change, wherever it is made:
	 * the dashboard, wp-admin or the store front. Called from Module::boot().
	 *
	 * @return void
	 */
	public static function register_cache_busting() {
		$hooks = array(
			'wp_insert_comment',
			'edit_comment',
			// Status changes, including spam, trash, restore and permanent delete.
			'transition_comment_status',
			// A product's comments follow it to the trash and back.
			'trashed_post_comments',
			'untrashed_post_comments',
		);

		foreach ( $hooks as $hook ) {
			add_action( $hook, array( self::class, 'clear_cache' ) );
		}

		// Stars given, changed or removed, e.g. the store front adds them
		// after the review is saved.
		foreach ( array( 'added_comment_meta', 'updated_comment_meta', 'deleted_comment_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'clear_cache_on_rating' ), 10, 3 );
		}
	}

	/**
	 * Forget the cached counts when a comment's stars change.
	 *
	 * @param int|int[] $meta_id    Meta ID(s).
	 * @param int       $comment_id Comment ID.
	 * @param string    $meta_key   Meta key.
	 * @return void
	 */
	public static function clear_cache_on_rating( $meta_id, $comment_id, $meta_key ) {
		if ( 'rating' === $meta_key ) {
			self::clear_cache();
		}
	}

	/**
	 * Forget the cached counts.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		Cache::delete( self::PENDING_COUNT_CACHE_KEY );
		Cache::delete( self::SUMMARY_CACHE_KEY );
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
			'date'     => self::display_date( $comment ),
			'date_gmt' => self::iso_date_gmt( $comment ),
			'status'   => self::status_of( $comment ),
			'verified' => (bool) wc_review_is_from_verified_owner( $id ),
		);
	}

	/**
	 * When a comment was written, in the site's date format.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return string
	 */
	private static function display_date( WP_Comment $comment ) {
		return date_i18n( get_option( 'date_format' ), strtotime( $comment->comment_date ) );
	}

	/**
	 * When a comment was written, as an ISO 8601 UTC time.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return string
	 */
	private static function iso_date_gmt( WP_Comment $comment ) {
		return gmdate( 'c', strtotime( $comment->comment_date_gmt . ' UTC' ) );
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
	 * Whether a comment is in Spam or Trash: it takes no reply, it may be
	 * restored, and a review there may be deleted for good.
	 *
	 * @param WP_Comment $comment Comment.
	 * @return bool
	 */
	public static function is_spam_or_trash( WP_Comment $comment ) {
		return in_array( self::status_of( $comment ), array( 'spam', 'trash' ), true );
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
	 * Stored text as plain text: no tags, entities decoded.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_text( $text ) {
		return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
	}
}
