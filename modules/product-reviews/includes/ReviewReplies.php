<?php
/**
 * Product Reviews — store replies.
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
 * Writes the store's replies to a review through core.
 *
 * A reply is created through WordPress's new-comment path, so the built-in
 * emails go out as for a reply from WordPress admin. It is a plain comment by
 * the signed-in user with the review as its parent, and it is stored
 * approved whatever the site's moderation settings or the user's WordPress
 * capabilities are.
 */
class ReviewReplies {

	/**
	 * Check a reply's text: a string with something to read once tags and
	 * white space are gone.
	 *
	 * @param mixed $content Posted text.
	 * @return WP_Error|null A `storesuite_review_reply_invalid` error, or null
	 *                       when the text is valid.
	 */
	public static function validate( $content ) {
		if ( ReviewEditor::is_text( $content ) ) {
			return null;
		}

		return new WP_Error(
			'storesuite_review_reply_invalid',
			__( 'Write the reply text.', 'storesuite' ),
			array(
				'status' => 400,
				'params' => array( 'content' => __( 'Write the reply text.', 'storesuite' ) ),
			)
		);
	}

	/**
	 * Reply to a review as the signed-in user. Check the text with
	 * validate() first.
	 *
	 * @param WP_Comment $review  Review.
	 * @param string     $content Reply text.
	 * @return WP_Comment|WP_Error The saved reply.
	 */
	public static function create( WP_Comment $review, $content ) {
		$user = wp_get_current_user();
		$data = array(
			'comment_post_ID'      => (int) $review->comment_post_ID,
			'comment_parent'       => (int) $review->comment_ID,
			'user_id'              => (int) $user->ID,
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_author_url'   => $user->user_url,
			'comment_content'      => (string) $content,
			'comment_type'         => 'comment',
		);

		// Core exempts comment moderators from its flood check; staff who
		// may reply follow up as they need to. The duplicate check stays.
		add_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_comment_approved', array( self::class, 'approve' ), PHP_INT_MAX );

		try {
			$id = wp_new_comment( wp_slash( $data ), true );
		} finally {
			remove_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX );
			remove_filter( 'pre_comment_approved', array( self::class, 'approve' ), PHP_INT_MAX );
		}

		if ( is_wp_error( $id ) ) {
			return self::with_status( $id );
		}

		if ( ! $id ) {
			return self::write_failed();
		}

		return get_comment( $id );
	}

	/**
	 * Change a reply's text. Its status and author stay as they are. Check
	 * the text with validate() first.
	 *
	 * @param WP_Comment $reply   Reply.
	 * @param string     $content New text.
	 * @return WP_Comment|WP_Error The saved reply.
	 */
	public static function update( WP_Comment $reply, $content ) {
		$id     = (int) $reply->comment_ID;
		$result = wp_update_comment(
			array(
				'comment_ID'       => $id,
				'comment_content'  => wp_slash( (string) $content ),
				// Say the status explicitly: an edit never moderates the reply.
				'comment_approved' => $reply->comment_approved,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return self::with_status( $result );
		}

		return get_comment( $id );
	}

	/**
	 * Delete a reply permanently, not to the trash. Replies under it move up
	 * to its parent, so they stay in the review's thread.
	 *
	 * @param WP_Comment $reply Reply.
	 * @return true|WP_Error
	 */
	public static function delete( WP_Comment $reply ) {
		if ( ! wp_delete_comment( (int) $reply->comment_ID, true ) ) {
			return new WP_Error(
				'storesuite_review_reply_delete_failed',
				__( 'The reply could not be deleted.', 'storesuite' ),
				array( 'status' => 500 )
			);
		}

		return true;
	}

	/**
	 * `pre_comment_approved` while a reply is saved: approved, whatever the
	 * moderation settings decided. A refusal (WP_Error) still stands.
	 *
	 * @param int|string|WP_Error $approved The approval status so far.
	 * @return int|WP_Error
	 */
	public static function approve( $approved ) {
		return is_wp_error( $approved ) ? $approved : 1;
	}

	/**
	 * A refusal from core's new-comment path with an HTTP status: core gives
	 * some as a bare number (a duplicate is 409), which REST would answer
	 * as 500.
	 *
	 * @param WP_Error $error Refusal.
	 * @return WP_Error
	 */
	private static function with_status( WP_Error $error ) {
		$data = $error->get_error_data();

		if ( ! is_array( $data ) || empty( $data['status'] ) ) {
			$error->add_data( array( 'status' => is_int( $data ) && $data >= 400 ? $data : 400 ) );
		}

		return $error;
	}

	/**
	 * The error for a reply that could not be saved.
	 *
	 * @return WP_Error
	 */
	private static function write_failed() {
		return new WP_Error(
			'storesuite_review_reply_failed',
			__( 'The reply could not be saved.', 'storesuite' ),
			array( 'status' => 500 )
		);
	}
}
