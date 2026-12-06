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
	 * Cache key of the number of reviews waiting for approval.
	 */
	const PENDING_COUNT_CACHE_KEY = 'reviews_pending_count';

	/**
	 * A page of reviews, newest first.
	 *
	 * @param array $args {
	 *     @type int $page     Page number, from 1.
	 *     @type int $per_page Rows per page.
	 * }
	 * @return array{items:array[],total:int,total_pages:int}
	 */
	public static function query( array $args ) {
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		$vars  = self::review_query_args();
		$query = new WP_Comment_Query(
			array_merge(
				$vars,
				array(
					'orderby'       => 'comment_date_gmt',
					'order'         => 'DESC',
					'number'        => $per_page,
					'offset'        => ( $page - 1 ) * $per_page,
					'no_found_rows' => false,
				)
			)
		);

		// WordPress counts the matches only when the page has any.
		$total = $query->comments
			? (int) $query->found_comments
			: (int) ( new WP_Comment_Query() )->query( array_merge( $vars, array( 'count' => true ) ) );

		return array(
			'items'       => array_map( array( self::class, 'format_row' ), $query->comments ),
			'total'       => $total,
			'total_pages' => (int) ceil( $total / $per_page ),
		);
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
	 * Whether a reply is a store reply: written by a user with dashboard
	 * access (store owners and staff). Any other reply, a guest's included,
	 * is a customer reply.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return bool
	 */
	public static function is_store_reply( WP_Comment $reply ) {
		$user_id = (int) $reply->user_id;

		return $user_id > 0 && user_can( $user_id, storesuite_permission_cap( 'access_dashboard' ) );
	}

	/**
	 * How many reviews wait for approval: pending top-level reviews.
	 * Replies waiting for approval do not count. Cached.
	 *
	 * @return int
	 */
	public static function pending_count() {
		$cached = Cache::get( self::PENDING_COUNT_CACHE_KEY );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		$count = (int) ( new WP_Comment_Query() )->query(
			array_merge(
				self::review_query_args(),
				array(
					'status' => 'hold',
					'count'  => true,
				)
			)
		);

		Cache::set( self::PENDING_COUNT_CACHE_KEY, $count );

		return $count;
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
	}

	/**
	 * Forget the cached counts.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		Cache::delete( self::PENDING_COUNT_CACHE_KEY );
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
