/**
 * REST helpers — thin wrappers around @wordpress/api-fetch for the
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
// it) and `backorders`. Answers with the fresh item and the low-stock total.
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

/**
 * Download the stock list as CSV through the authorized REST route, as the
 * Customer CRM export does: every item the search, filters and sort name.
 *
 * @param {Object} params Search, filters and sort (`orderby`, `order`).
 */
export async function downloadStock( params ) {
	const response = await apiFetch( {
		path: addQueryArgs( `${ BASE }/export`, params ),
		parse: false,
	} );
	const url = URL.createObjectURL( await response.blob() );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = 'storesuite-inventory.csv';
	document.body.appendChild( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}
