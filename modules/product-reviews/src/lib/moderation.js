/**
 * The moderation actions (POST reviews/{id}/status and reviews/bulk), their
 * names and what they report, shared by the row, the panel and the bulk
 * menu.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Action key → its button name and the toast after a change on one review.
 */
export const MODERATION = {
	approve: {
		label: __( 'Approve', 'storesuite' ),
		done: __( 'Review approved.', 'storesuite' ),
	},
	unapprove: {
		label: __( 'Unapprove', 'storesuite' ),
		done: __( 'Review unapproved. It is pending again.', 'storesuite' ),
	},
	spam: {
		label: __( 'Spam', 'storesuite' ),
		done: __( 'Review marked as spam.', 'storesuite' ),
	},
	trash: {
		label: __( 'Trash', 'storesuite' ),
		done: __( 'Review moved to the trash.', 'storesuite' ),
	},
	restore: {
		label: __( 'Restore', 'storesuite' ),
		done: __( 'Review restored.', 'storesuite' ),
	},
};

/**
 * The actions the bulk menu offers, in order.
 */
export const BULK_ACTIONS = [ 'approve', 'unapprove', 'spam', 'trash' ];

/**
 * The actions that fit a review in this status, in order.
 *
 * @param {string} status pending, approved, spam or trash.
 * @return {string[]} Action keys.
 */
export function actionsFor( status ) {
	switch ( status ) {
		case 'pending':
			return [ 'approve', 'spam', 'trash' ];
		case 'approved':
			return [ 'unapprove', 'spam', 'trash' ];
		case 'spam':
		case 'trash':
			return [ 'restore' ];
		default:
			return [];
	}
}

/**
 * Whether the current user may moderate reviews (the app config's `can`).
 *
 * @return {boolean} True with Reviews moderate.
 */
export function canModerate() {
	return ( window.StoreSuiteReviews?.can || [] ).includes( 'moderate' );
}

/**
 * The toast after a bulk change succeeded on some reviews.
 *
 * @param {string} action A BULK_ACTIONS key.
 * @param {number} count  Reviews it succeeded on.
 * @return {string} Message.
 */
export function bulkDoneMessage( action, count ) {
	switch ( action ) {
		case 'approve':
			return sprintf(
				/* translators: %d: number of reviews */
				_n(
					'%d review approved.',
					'%d reviews approved.',
					count,
					'storesuite'
				),
				count
			);
		case 'unapprove':
			return sprintf(
				/* translators: %d: number of reviews */
				_n(
					'%d review unapproved.',
					'%d reviews unapproved.',
					count,
					'storesuite'
				),
				count
			);
		case 'spam':
			return sprintf(
				/* translators: %d: number of reviews */
				_n(
					'%d review marked as spam.',
					'%d reviews marked as spam.',
					count,
					'storesuite'
				),
				count
			);
		default:
			return sprintf(
				/* translators: %d: number of reviews */
				_n(
					'%d review moved to the trash.',
					'%d reviews moved to the trash.',
					count,
					'storesuite'
				),
				count
			);
	}
}
