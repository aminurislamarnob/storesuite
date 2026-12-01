import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import config from './config';

const base = '/storesuite/v1/customers';

if ( config.wcApiRoot ) {
	apiFetch.use( apiFetch.createRootURLMiddleware( config.wcApiRoot ) );
}
if ( config.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
}

export const fetchCustomers = ( query ) =>
	apiFetch( { path: addQueryArgs( base, query ) } );

export const fetchCustomer = ( id ) =>
	apiFetch( { path: `${ base }/${ id }` } );

export const fetchCustomerOrders = ( id, page ) =>
	apiFetch( { path: addQueryArgs( `${ base }/${ id }/orders`, { page } ) } );

export const createCustomer = ( data ) =>
	apiFetch( { path: base, method: 'POST', data } );

export const updateCustomer = ( id, data ) =>
	apiFetch( { path: `${ base }/${ id }`, method: 'PUT', data } );

export const fetchTags = () => apiFetch( { path: `${ base }/tags` } );

export const fetchNotes = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/notes` } );

export const addNote = ( id, note ) =>
	apiFetch( {
		path: `${ base }/${ id }/notes`,
		method: 'POST',
		data: { note },
	} );

export const deleteNote = ( id ) =>
	apiFetch( { path: `${ base }/notes/${ id }`, method: 'DELETE' } );

export const fetchCustomerTags = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/tags` } );

export const setCustomerTags = ( id, tags ) =>
	apiFetch( {
		path: `${ base }/${ id }/tags`,
		method: 'PUT',
		data: { tags },
	} );

/**
 * Download the complete filtered directory through the authorized REST route.
 *
 * @param {Object} filters Directory filters.
 */
export async function downloadCustomers( filters ) {
	const response = await apiFetch( {
		path: addQueryArgs( `${ base }/export`, filters ),
		parse: false,
	} );
	const url = URL.createObjectURL( await response.blob() );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = 'storesuite-customers.csv';
	document.body.appendChild( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}
