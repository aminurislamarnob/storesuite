/* global expect, it, jest */

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import ModulesSettings from '../../../src/Components/ModulesSettings';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock(
	'@wordpress/notices',
	() => {
		// eslint-disable-next-line import/no-extraneous-dependencies -- WordPress provides the data store.
		const { createReduxStore, register } = require( '@wordpress/data' );
		const store = createReduxStore( 'core/notices', {
			reducer: ( state = {} ) => state,
			actions: {
				createSuccessNotice: () => ( { type: 'TEST_NOTICE' } ),
				createErrorNotice: () => ( { type: 'TEST_NOTICE' } ),
			},
		} );
		register( store );
		return { store };
	},
	{ virtual: true }
);

it( 'asks before deactivating Employee Manager and respects cancellation', async () => {
	apiFetch.mockResolvedValueOnce( [
		{ slug: 'employee-manager', name: 'Employee Manager', active: true },
	] );
	const user = userEvent.setup();
	render( <ModulesSettings /> );

	const toggle = await screen.findByRole( 'checkbox', { name: 'Active' } );
	await user.click( toggle );
	expect( screen.getByText( /staff will lose access/i ) ).toBeVisible();
	await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
	expect( toggle ).toBeChecked();
	expect( apiFetch ).toHaveBeenCalledTimes( 1 );

	apiFetch.mockResolvedValueOnce( { active: false } );
	await user.click( toggle );
	await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
	expect( apiFetch ).toHaveBeenLastCalledWith( {
		method: 'POST',
		path: '/storesuite/v1/modules/employee-manager/deactivate',
	} );
} );
