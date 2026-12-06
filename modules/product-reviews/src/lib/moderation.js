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
	// DELETE reviews/{id}, after a confirmation; needs Reviews delete.
	delete: {
		label: __( 'Delete permanently', 'storesuite' ),
		done: __( 'Review deleted permanently.', 'storesuite' ),
	},
};

/**
 * Status action → the toast after a change on a customer reply. A reply is
 * moderated through the same status route; it is never deleted from here.
 */
export const REPLY_MODERATION = {
	approve: __( 'Reply approved.', 'storesuite' ),
	unapprove: __( 'Reply unapproved. It is pending again.', 'storesuite' ),
	spam: __( 'Reply marked as spam.', 'storesuite' ),
	trash: __( 'Reply moved to the trash.', 'storesuite' ),
	restore: __( 'Reply restored.', 'storesuite' ),
};

/**
 * The actions the bulk menu offers, in order.
 */
export const BULK_ACTIONS = [ 'approve', 'unapprove', 'spam', 'trash' ];

/**
 * The actions that fit a review in this status and that the user holds, in
 * order. Status changes need Reviews moderate; "Delete permanently", only on
 * a review in Spam or Trash, needs Reviews delete.
 *
 * @param {string}   status pending, approved, spam or trash.
 * @param {string[]} can    The user's Reviews actions; the app config's
 *                          `can` by default.
 * @return {string[]} Action keys.
 */
export function actionsFor( status, can = userActions() ) {
	const moderate = can.includes( 'moderate' );

	switch ( status ) {
		case 'pending':
			return moderate ? [ 'approve', 'spam', 'trash' ] : [];
		case 'approved':
			return moderate ? [ 'unapprove', 'spam', 'trash' ] : [];
		case 'spam':
		case 'trash':
			return [
				...( moderate ? [ 'restore' ] : [] ),
				...( can.includes( 'delete' ) ? [ 'delete' ] : [] ),
			];
		default:
			return [];
	}
}

/**
 * The user's Reviews actions (the app config's `can`).
 *
 * @return {string[]} Action keys.
 */
function userActions() {
	return window.StoreSuiteReviews?.can || [];
}

/**
 * Whether the current user may moderate reviews (the app config's `can`).
 *
 * @return {boolean} True with Reviews moderate.
 */
export function canModerate() {
	return userActions().includes( 'moderate' );
}

/**
 * Whether the current user may delete reviews permanently (the app config's
 * `can`).
 *
 * @return {boolean} True with Reviews delete.
 */
export function canDelete() {
	return userActions().includes( 'delete' );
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
