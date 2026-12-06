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
