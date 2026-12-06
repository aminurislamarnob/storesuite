<?php
/**
 * Product Reviews — status changes.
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
 * Changes a review's status through WordPress's own comment functions, so
 * WooCommerce recounts the product's rating data and the built-in emails go
 * out as they do from WordPress admin. The module sends no email itself.
 *
 * Each change fires its lifecycle action, `( int $comment_id, WP_Comment
 * $comment )`, the comment as it is after the change. Changes made anywhere
 * else (wp-admin, the store front) fire none.
 */
class ReviewModeration {

	/**
	 * Moderation action => the lifecycle action a change fires.
	 */
	const ACTIONS = array(
		'approve'   => 'storesuite_review_approved',
		'unapprove' => 'storesuite_review_unapproved',
		'spam'      => 'storesuite_review_spammed',
		'trash'     => 'storesuite_review_trashed',
		'restore'   => 'storesuite_review_restored',
	);

	/**
	 * The status each action other than restore leads to.
	 */
	const TARGETS = array(
		'approve'   => 'approved',
		'unapprove' => 'pending',
		'spam'      => 'spam',
		'trash'     => 'trash',
	);

	/**
	 * Apply a moderation action to a comment. A comment already in the
	 * status the action leads to is left alone and reported unchanged.
	 *
	 * @param WP_Comment $comment Comment.
	 * @param string     $action  An ACTIONS key.
	 * @return array{changed:bool,status:string}|WP_Error
	 */
	public static function apply( WP_Comment $comment, $action ) {
		$id     = (int) $comment->comment_ID;
		$before = ReviewRepository::status_of( $comment );

		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return new WP_Error(
				'storesuite_review_unknown_action',
				__( 'Unknown review action.', 'storesuite' ),
				array( 'status' => 400 )
			);
		}

		if ( 'restore' === $action && ! in_array( $before, array( 'spam', 'trash' ), true ) ) {
			return new WP_Error(
				'storesuite_review_not_restorable',
				__( 'Only a review in Spam or Trash can be restored.', 'storesuite' ),
				array( 'status' => 409 )
			);
		}

		if ( isset( self::TARGETS[ $action ] ) && self::TARGETS[ $action ] === $before ) {
			return array(
				'changed' => false,
				'status'  => $before,
			);
		}

		// With the trash switched off, WordPress deletes instead of trashing;
		// permanent delete is not a moderation action.
		if ( 'trash' === $action && ! EMPTY_TRASH_DAYS ) {
			return new WP_Error(
				'storesuite_review_trash_disabled',
				__( 'The trash is switched off on this site, so the review cannot be moved to it.', 'storesuite' ),
				array( 'status' => 409 )
			);
		}

		if ( ! self::write( $id, $action, $before ) ) {
			return new WP_Error(
				'storesuite_review_status_failed',
				__( 'The review status could not be changed.', 'storesuite' ),
				array( 'status' => 500 )
			);
		}

		$changed = get_comment( $id );

		/**
		 * Fires after a review's status was changed from the dashboard:
		 * `storesuite_review_approved`, `storesuite_review_unapproved`,
		 * `storesuite_review_spammed`, `storesuite_review_trashed` or
		 * `storesuite_review_restored`.
		 *
		 * @param int        $comment_id Comment ID.
		 * @param WP_Comment $comment    The comment after the change.
		 */
		do_action( self::ACTIONS[ $action ], $id, $changed );

		return array(
			'changed' => true,
			'status'  => ReviewRepository::status_of( $changed ),
		);
	}

	/**
	 * Change the status through WordPress's own comment functions, as its
	 * comments REST controller does.
	 *
	 * @param int    $id     Comment ID.
	 * @param string $action An ACTIONS key.
	 * @param string $before The status before the change.
	 * @return bool Whether the change was written.
	 */
	private static function write( $id, $action, $before ) {
		switch ( $action ) {
			case 'approve':
				return true === wp_set_comment_status( $id, 'approve' );
			case 'unapprove':
				return true === wp_set_comment_status( $id, 'hold' );
			case 'spam':
				return wp_spam_comment( $id );
			case 'trash':
				return wp_trash_comment( $id );
			case 'restore':
				// Back to the status WordPress kept from before.
				return 'spam' === $before ? wp_unspam_comment( $id ) : wp_untrash_comment( $id );
		}

		return false;
	}
}
