import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import config from './config';

const base = '/storesuite/v1/employees';

if ( config.apiRoot ) {
	apiFetch.use( apiFetch.createRootURLMiddleware( config.apiRoot ) );
}
if ( config.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
}

export const fetchEmployees = ( query ) =>
	apiFetch( { path: addQueryArgs( base, query ) } );

export const createEmployee = ( data ) =>
	apiFetch( { path: base, method: 'POST', data } );

export const updateEmployee = ( id, data ) =>
	apiFetch( { path: `${ base }/${ id }`, method: 'PUT', data } );

export const removeEmployee = ( id ) =>
	apiFetch( { path: `${ base }/${ id }`, method: 'DELETE' } );

export const resendInvite = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/invite`, method: 'POST' } );

export const fetchRoles = () => apiFetch( { path: `${ base }/roles` } );

export const createRole = ( data ) =>
	apiFetch( { path: `${ base }/roles`, method: 'POST', data } );

export const updateRole = ( slug, data ) =>
	apiFetch( { path: `${ base }/roles/${ slug }`, method: 'PUT', data } );

export const deleteRole = ( slug ) =>
	apiFetch( { path: `${ base }/roles/${ slug }`, method: 'DELETE' } );

export const fetchActivity = ( query ) =>
	apiFetch( { path: addQueryArgs( `${ base }/activity`, query ) } );
