/**
 * REST helpers — thin wrappers around @wordpress/api-fetch for the four
 * inventory endpoints. Root URL + nonce come from the localized config the
 * PHP enqueue provides on `window.StoreSuiteInventory`.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const cfg = window.StoreSuiteInventory || {};

apiFetch.use( apiFetch.createRootURLMiddleware( cfg.root || '/wp-json/' ) );
if ( cfg.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( cfg.nonce ) );
}

const BASE = '/storesuite/v1/inventory';

// GET the paginated stock list.
export function getStock( params ) {
	return apiFetch( { path: addQueryArgs( BASE, params ) } );
}

// POST changes to one item: any of `qty`, `low_stock_amount` (empty clears
// it) and `backorders`. Answers with the fresh item.
export function setStock( id, changes ) {
	return apiFetch( {
		path: `${ BASE }/${ id }/stock`,
		method: 'POST',
		data: changes,
	} );
}

// POST a new stock status for one item without stock management.
export function setStockStatus( id, stockStatus ) {
	return apiFetch( {
		path: `${ BASE }/${ id }/stock`,
		method: 'POST',
		data: { stock_status: stockStatus },
	} );
}

// POST a bulk change (set / increase / decrease) across selected items.
export function bulkUpdate( ids, op, qty ) {
	return apiFetch( {
		path: `${ BASE }/bulk`,
		method: 'POST',
		data: { ids, op, qty },
	} );
}

// GET the movement log.
export function getLog( params ) {
	return apiFetch( { path: addQueryArgs( `${ BASE }/log`, params ) } );
}
