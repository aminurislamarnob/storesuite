/**
 * REST helpers — thin wrappers around `@wordpress/api-fetch` for the
 * `storesuite/v1/reviews` routes. Root URL + nonce come from the config the
 * PHP enqueue provides on `window.StoreSuiteReviews`.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const cfg = window.StoreSuiteReviews || {};

apiFetch.use( apiFetch.createRootURLMiddleware( cfg.root || '/wp-json/' ) );
if ( cfg.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( cfg.nonce ) );
}

const BASE = '/storesuite/v1/reviews';

/**
 * GET a page of reviews: `{ items, total, total_pages }`.
 *
 * @param {Object} params Query args (page, per_page).
 * @return {Promise<Object>} The page.
 */
export function getReviews( params ) {
	return apiFetch( { path: addQueryArgs( BASE, params ) } );
}

/**
 * GET one review with its replies. A missing review rejects with the code
 * `storesuite_review_not_found`.
 *
 * @param {number} id Review ID.
 * @return {Promise<Object>} The review, with `content` and `replies`.
 */
export function getReview( id ) {
	return apiFetch( { path: `${ BASE }/${ id }` } );
}

/**
 * PUT a review's new text, stars or both. Resolves with the saved review as
 * getReview() returns it; invalid changes reject with the code
 * `storesuite_review_invalid` and a message to show.
 *
 * @param {number} id      Review ID.
 * @param {Object} changes `{ content?: string, rating?: number }`.
 * @return {Promise<Object>} The saved review.
 */
export function updateReview( id, changes ) {
	return apiFetch( {
		path: `${ BASE }/${ id }`,
		method: 'PUT',
		data: changes,
	} );
}
