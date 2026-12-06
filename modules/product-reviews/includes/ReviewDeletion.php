<?php
/**
 * Product Reviews — permanent delete.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use WP_Comment;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deletes a review for good, with every reply under it, through WordPress's
 * own comment functions. Only a review in Spam or Trash may go; permanent
 * delete is a Reviews delete permission, apart from moderation. The REST
 * handler fires `storesuite_review_deleted` after a delete.
 */
class ReviewDeletion {

	/**
	 * The statuses a review may be deleted from.
	 */
	const DELETABLE_STATUSES = array( 'spam', 'trash' );

	/**
	 * Delete a review permanently. Only a review in Spam or Trash.
	 *
	 * @param WP_Comment $review Review.
	 * @return true|WP_Error
	 */
	public static function delete( WP_Comment $review ) {
		if ( ! in_array( ReviewRepository::status_of( $review ), self::DELETABLE_STATUSES, true ) ) {
			return new WP_Error(
				'storesuite_review_not_deletable',
				__( 'Only a review in Spam or Trash can be deleted permanently.', 'storesuite' ),
				array( 'status' => 409 )
			);
		}

		if ( ! self::delete_thread( $review ) ) {
			return new WP_Error(
				'storesuite_review_delete_failed',
				__( 'The review could not be deleted.', 'storesuite' ),
				array( 'status' => 500 )
			);
		}

		return true;
	}

	/**
	 * Delete one reply for good. The replies under it stay: WordPress moves
	 * them up to the deleted reply's parent, so a customer's answer to a
	 * store reply is never lost with it.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return bool Whether it was deleted.
	 */
	public static function delete_reply( WP_Comment $reply ) {
		return (bool) wp_delete_comment( (int) $reply->comment_ID, true );
	}

	/**
	 * Delete a review for good with every reply under it, in any status.
	 * The replies go first, deepest first: WordPress moves the replies of a
	 * deleted comment up to its parent, so a review deleted on its own would
	 * leave its replies behind as comments of their own on the product.
	 *
	 * @param WP_Comment $comment A review.
	 * @return bool Whether everything was deleted.
	 */
	public static function delete_thread( WP_Comment $comment ) {
		foreach ( self::deepest_first( ReviewRepository::replies_of( $comment ) ) as $reply ) {
			if ( ! wp_delete_comment( (int) $reply->comment_ID, true ) ) {
				return false;
			}
		}

		return (bool) wp_delete_comment( (int) $comment->comment_ID, true );
	}

	/**
	 * Replies ordered so a reply always comes before the one it answers.
	 *
	 * @param WP_Comment[] $replies Every reply in one thread.
	 * @return WP_Comment[]
	 */
	private static function deepest_first( array $replies ) {
		$parents = array();
		foreach ( $replies as $reply ) {
			$parents[ (int) $reply->comment_ID ] = (int) $reply->comment_parent;
		}

		// How many replies sit between each reply and the comment the thread
		// starts from.
		$depths = array();
		foreach ( $parents as $id => $parent ) {
			$depth = 0;
			$seen  = array( $id => true );
			while ( isset( $parents[ $parent ] ) && ! isset( $seen[ $parent ] ) ) {
				$seen[ $parent ] = true;
				$parent          = $parents[ $parent ];
				++$depth;
			}
			$depths[ $id ] = $depth;
		}

		usort(
			$replies,
			static function ( WP_Comment $a, WP_Comment $b ) use ( $depths ) {
				return $depths[ (int) $b->comment_ID ] <=> $depths[ (int) $a->comment_ID ];
			}
		);

		return $replies;
	}
}
