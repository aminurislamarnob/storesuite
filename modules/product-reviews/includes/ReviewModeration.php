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
 * It fires no action: the REST controller fires the lifecycle actions, so
 * only changes made from the dashboard announce themselves.
 */
class ReviewModeration {

	/**
	 * Moderation action => what a change did, as the lifecycle actions name
	 * it: `storesuite_review_{done}` on a review,
	 * `storesuite_review_reply_{done}` on a customer reply.
	 */
	const ACTIONS = array(
		'approve'   => 'approved',
		'unapprove' => 'unapproved',
		'spam'      => 'spammed',
		'trash'     => 'trashed',
		'restore'   => 'restored',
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
	 * The actions the bulk route takes: every one but restore, which the
	 * dashboard offers on one review at a time.
	 *
	 * @return string[]
	 */
	public static function bulk_actions() {
		return array_keys( self::TARGETS );
	}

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

		if ( 'restore' === $action && ! ReviewRepository::is_spam_or_trash( $comment ) ) {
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

		return array(
			'changed' => true,
			'status'  => ReviewRepository::status_of( get_comment( $id ) ),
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
