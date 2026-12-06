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
 * GET a page of reviews: `{ items, total, total_pages, counts }`, where
 * `counts` holds the number of reviews in each status tab under the other
 * filters.
 *
 * @param {Object} params Query args (page, per_page, status, rating,
 *                        product_id, search).
 * @return {Promise<Object>} The page.
 */
export function getReviews( params ) {
	return apiFetch( { path: addQueryArgs( BASE, params ) } );
}

/**
 * GET products for the product filter: `[ { id, name } ]`.
 *
 * @param {Object} params Query args: `search` (name), or `include` (IDs).
 * @return {Promise<Array>} The products.
 */
export function lookupProducts( params ) {
	return apiFetch( {
		path: addQueryArgs( `${ BASE }/product-lookup`, params ),
	} );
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
 * POST a status change on one review: `{ id, changed, status, review,
 * pending_count }`, `review` being the review as getReview() returns it.
 *
 * @param {number} id     Review ID.
 * @param {string} action approve, unapprove, spam, trash or restore.
 * @return {Promise<Object>} The result.
 */
export function setReviewStatus( id, action ) {
	return apiFetch( {
		path: `${ BASE }/${ id }/status`,
		method: 'POST',
		data: { action },
	} );
}

/**
 * POST one status change on several reviews: `{ results, pending_count }`,
 * one result per review: `{ id, success, changed, status }` or `{ id,
 * success: false, code, message }`.
 *
 * @param {number[]} ids    Review IDs.
 * @param {string}   action approve, unapprove, spam or trash.
 * @return {Promise<Object>} The results.
 */
export function bulkReviewStatus( ids, action ) {
	return apiFetch( {
		path: `${ BASE }/bulk`,
		method: 'POST',
		data: { action, ids },
	} );
}
