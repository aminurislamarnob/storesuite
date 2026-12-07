/**
 * Words shared by the reviews views: the name a review or reply goes by,
 * and a number of stars.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * The name a review or reply was written under, or "Anonymous".
 *
 * @param {Object} comment A review or reply, with `author`.
 * @return {string} Name.
 */
export function authorName( comment ) {
	return comment.author || __( 'Anonymous', 'storesuite' );
}

/**
 * "1 star", "4 stars".
 *
 * @param {number} stars Number of stars, 1 to 5.
 * @return {string} Label.
 */
export function starsLabel( stars ) {
	return sprintf(
		/* translators: %d: number of stars, 1 to 5. */
		_n( '%d star', '%d stars', stars, 'storesuite' ),
		stars
	);
}
