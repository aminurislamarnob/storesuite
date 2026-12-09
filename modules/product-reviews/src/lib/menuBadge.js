/**
 * The Reviews sidebar badge: the number of reviews waiting for approval,
 * printed by DashboardMenu::render_count() on page load. A moderation
 * response reports the new number as `pending_count`; this keeps the badge
 * in step without a page load.
 */
import { _n, sprintf } from '@wordpress/i18n';

/**
 * The Reviews item's own link: the parent of the submenu link the sidebar
 * marks with `data-endpoint="reviews"`.
 *
 * @return {Element|null} The link, or null when the sidebar has none.
 */
function reviewsLink() {
	const item = document
		.querySelector( 'a[data-endpoint="reviews"]' )
		?.closest( 'li.has-submenu' );

	return item
		? Array.from( item.children ).find(
				( child ) => child.tagName === 'A'
			) || null
		: null;
}

/**
 * Show a new pending count on the Reviews menu item: update the badge,
 * create it when the first review starts waiting, remove it at zero.
 *
 * @param {number} count Reviews waiting for approval.
 */
export function setPendingBadge( count ) {
	const link = reviewsLink();
	if ( ! link ) {
		return;
	}

	let badge = link.querySelector( '.storesuite-menu-count' );
	if ( ! ( count > 0 ) ) {
		badge?.remove();
		return;
	}

	if ( ! badge ) {
		badge = document.createElement( 'span' );
		badge.className = 'storesuite-menu-count';
		const number = document.createElement( 'span' );
		number.setAttribute( 'aria-hidden', 'true' );
		const label = document.createElement( 'span' );
		label.className = 'screen-reader-text';
		badge.append( number, label );

		const title = Array.from( link.children ).find(
			( child ) => child.tagName === 'SPAN'
		);
		if ( title ) {
			title.after( badge );
		} else {
			link.append( badge );
		}
	}

	const number = Number( count ).toLocaleString();
	badge.querySelector( '[aria-hidden]' ).textContent = number;
	badge.querySelector( '.screen-reader-text' ).textContent = sprintf(
		/* translators: %s: number of reviews */
		_n(
			'%s review waiting for approval',
			'%s reviews waiting for approval',
			count,
			'storesuite'
		),
		number
	);
}
