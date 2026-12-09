<?php
/**
 * Product Reviews — editing a review's text and stars.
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
 * Writes a review's text and star rating through core, as WordPress admin
 * does.
 */
class ReviewEditor {

	/**
	 * Check the changes asked for: at least one of them, text that is not
	 * empty, and a whole number of stars from 1 to 5. A change left out (or
	 * null) is not checked.
	 *
	 * @param array $changes {
	 *     @type mixed $content New text.
	 *     @type mixed $rating  New stars.
	 * }
	 * @return WP_Error|null A `storesuite_review_invalid` error with one
	 *                       message per failing field (data `params`: field
	 *                       => message), or null when the changes are valid.
	 */
	public static function validate( array $changes ) {
		$content = $changes['content'] ?? null;
		$rating  = $changes['rating'] ?? null;

		if ( null === $content && null === $rating ) {
			return new WP_Error(
				'storesuite_review_invalid',
				__( 'Send the review text, the rating or both.', 'storesuite' ),
				array( 'status' => 400 )
			);
		}

		$errors = array();

		if ( null !== $content && ! self::is_text( $content ) ) {
			$errors['content'] = __( 'Write the review text.', 'storesuite' );
		}

		if ( null !== $rating && null === self::stars( $rating ) ) {
			$errors['rating'] = __( 'Choose a rating from 1 to 5 stars.', 'storesuite' );
		}

		if ( ! $errors ) {
			return null;
		}

		return new WP_Error(
			'storesuite_review_invalid',
			implode( ' ', $errors ),
			array(
				'status' => 400,
				'params' => $errors,
			)
		);
	}

	/**
	 * Whether a value is review text: a string with something to read once
	 * tags and white space are gone.
	 *
	 * @param mixed $value Posted value.
	 * @return bool
	 */
	public static function is_text( $value ) {
		return is_string( $value ) && '' !== trim( wp_strip_all_tags( $value ) );
	}

	/**
	 * A posted star rating as a whole number from 1 to 5, or null for
	 * anything else (fractions, words, numbers out of range).
	 *
	 * @param mixed $value Posted value.
	 * @return int|null
	 */
	public static function stars( $value ) {
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$value = (int) $value;
		}

		return is_int( $value ) && $value >= 1 && $value <= 5 ? $value : null;
	}

	/**
	 * Change a review's text, its star rating, or both. A change left out
	 * keeps the stored value. Check the changes with validate() first.
	 *
	 * The rating goes in through wp_update_comment() so it is stored before
	 * the comment count update, whose `wp_update_comment_count` action runs
	 * WooCommerce's recalculation of the product's average rating and
	 * rating counts.
	 *
	 * @param WP_Comment $review  Review.
	 * @param array      $changes {
	 *     @type string $content New text.
	 *     @type int    $rating  New stars, 1 to 5.
	 * }
	 * @return WP_Comment|WP_Error The saved review.
	 */
	public static function update( WP_Comment $review, array $changes ) {
		$id   = (int) $review->comment_ID;
		$data = array(
			'comment_ID'       => $id,
			// Say the status explicitly: an edit never moderates the review.
			'comment_approved' => $review->comment_approved,
		);

		if ( isset( $changes['content'] ) ) {
			$data['comment_content'] = wp_slash( (string) $changes['content'] );
		}

		if ( isset( $changes['rating'] ) ) {
			$data['comment_meta'] = array( 'rating' => self::stars( $changes['rating'] ) );
		}

		$result = wp_update_comment( $data, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return get_comment( $id );
	}
}
