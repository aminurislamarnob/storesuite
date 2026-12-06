/**
 * REST helpers — thin wrappers around `@wordpress/api-fetch` for the
 * `storesuite/v1/reviews` routes. Root URL + nonce come from the config the
 * PHP enqueue provides on `window.StoreSuiteReviews`.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { config } from './config';

const cfg = config();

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
 * GET the rating summary of the store, or of one product:
 * `{ product, total, average, stars, pending }`. `product` is `{ id, name }`
 * or null, `total` counts approved reviews and `stars` maps 5 down to 1 to
 * how many of them give that many stars. A product that does not exist
 * rejects with the code `storesuite_review_product_not_found`.
 *
 * @param {Object} params Query args: `product_id`, or none for the store.
 * @return {Promise<Object>} The summary.
 */
export function getRatingSummary( params ) {
	return apiFetch( { path: addQueryArgs( `${ BASE }/summary`, params ) } );
}

/**
 * GET a page of the products that have reviews:
 * `{ items: [ { id, name, average_rating, review_count } ], total,
 * total_pages }`.
 *
 * @param {Object} params Query args (page, per_page, orderby
 *                        `review_count`|`average_rating`, order `asc`|`desc`).
 * @return {Promise<Object>} The page.
 */
export function getProductRatings( params ) {
	return apiFetch( { path: addQueryArgs( `${ BASE }/products`, params ) } );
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
 * DELETE a review in Spam or Trash for good, with its replies:
 * `{ id, deleted, pending_count }`. A review in any other status rejects
 * with the code `storesuite_review_not_deletable`.
 *
 * @param {number} id Review ID.
 * @return {Promise<Object>} The result.
 */
export function deleteReview( id ) {
	return apiFetch( {
		path: `${ BASE }/${ id }`,
		method: 'DELETE',
	} );
}

/**
 * POST a store reply to a review, written by the signed-in user. Resolves
 * with the review and its replies as getReview() returns it; empty text
 * rejects with the code `storesuite_review_reply_invalid`.
 *
 * @param {number} reviewId Review ID.
 * @param {string} content  Reply text.
 * @return {Promise<Object>} The review.
 */
export function createReply( reviewId, content ) {
	return apiFetch( {
		path: `${ BASE }/${ reviewId }/replies`,
		method: 'POST',
		data: { content },
	} );
}

/**
 * PUT a store reply's new text. Resolves with the review the reply is
 * under, as getReview() returns it.
 *
 * @param {number} id      Reply ID.
 * @param {string} content New text.
 * @return {Promise<Object>} The review.
 */
export function updateReply( id, content ) {
	return apiFetch( {
		path: `${ BASE }/replies/${ id }`,
		method: 'PUT',
		data: { content },
	} );
}

/**
 * DELETE a store reply permanently; the replies under it move up to its
 * parent. Resolves with the review the reply was under, as getReview()
 * returns it.
 *
 * @param {number} id Reply ID.
 * @return {Promise<Object>} The review.
 */
export function deleteReply( id ) {
	return apiFetch( {
		path: `${ BASE }/replies/${ id }`,
		method: 'DELETE',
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
