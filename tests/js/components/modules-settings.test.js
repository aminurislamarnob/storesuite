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

it( 'asks before deactivating a module that warns and respects cancellation', async () => {
	apiFetch.mockResolvedValueOnce( [
		{
			slug: 'customer-crm',
			name: 'Customer CRM',
			active: true,
			deactivation_warning:
				'Customer notes stay saved but are hidden until you reactivate Customer CRM.',
		},
	] );
	const user = userEvent.setup();
	render( <ModulesSettings /> );

	const toggle = await screen.findByRole( 'checkbox', { name: 'Active' } );
	await user.click( toggle );
	expect(
		screen.getByRole( 'dialog', { name: 'Deactivate Customer CRM?' } )
	).toBeVisible();
	expect( screen.getByText( /customer notes stay saved/i ) ).toBeVisible();
	await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
	expect( toggle ).toBeChecked();
	expect( apiFetch ).toHaveBeenCalledTimes( 1 );

	apiFetch.mockResolvedValueOnce( { active: false } );
	await user.click( toggle );
	await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
	expect( apiFetch ).toHaveBeenLastCalledWith( {
		method: 'POST',
		path: '/storesuite/v1/modules/customer-crm/deactivate',
	} );
} );

it( 'deactivates a module without a warning straight away', async () => {
	apiFetch.mockResolvedValueOnce( [
		{
			slug: 'inventory-manager',
			name: 'Inventory Manager',
			active: true,
			deactivation_warning: '',
		},
	] );
	const user = userEvent.setup();
	render( <ModulesSettings /> );

	apiFetch.mockResolvedValueOnce( { active: false } );
	await user.click(
		await screen.findByRole( 'checkbox', { name: 'Active' } )
	);
	expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	expect( apiFetch ).toHaveBeenLastCalledWith( {
		method: 'POST',
		path: '/storesuite/v1/modules/inventory-manager/deactivate',
	} );
} );

it( 'renders icon-only video guide and documentation links in the card header when URLs are present', async () => {
	apiFetch.mockResolvedValueOnce( [
		{
			slug: 'customers',
			name: 'Customer CRM',
			active: true,
			has_settings: true,
			settings_route: '/settings/customers',
			video_url:
				'https://www.youtube.com/watch?v=5u2DEPj_6PY&list=PLRXm-XxYUr5g',
			doc_url: 'https://storesuite.dev/docs/customers/',
		},
		{
			slug: 'plain',
			name: 'Plain Module',
			active: true,
			has_settings: false,
			video_url: '',
			doc_url: '',
		},
	] );
	render( <ModulesSettings /> );

	const videoLink = await screen.findByRole( 'link', {
		name: 'Watch Customer CRM video guide',
	} );
	expect( videoLink ).toHaveAttribute(
		'href',
		'https://www.youtube.com/watch?v=5u2DEPj_6PY&list=PLRXm-XxYUr5g'
	);
	expect( videoLink ).toHaveAttribute( 'target', '_blank' );
	expect( videoLink ).toHaveAttribute( 'rel', 'noopener noreferrer' );
	expect(
		videoLink.closest( '.storesuite-module-card__head' )
	).not.toBeNull();
	expect( videoLink ).not.toHaveClass( 'is-secondary' );

	const docLink = screen.getByRole( 'link', {
		name: 'Read Customer CRM documentation',
	} );
	expect( docLink ).toHaveAttribute(
		'href',
		'https://storesuite.dev/docs/customers/'
	);
	expect( docLink ).toHaveAttribute( 'target', '_blank' );
	expect( docLink ).toHaveAttribute( 'rel', 'noopener noreferrer' );
	expect( docLink.closest( '.storesuite-module-card__head' ) ).not.toBeNull();
	expect( docLink ).not.toHaveClass( 'is-secondary' );

	expect(
		screen.queryByRole( 'link', { name: 'Watch Plain Module video guide' } )
	).not.toBeInTheDocument();
	expect(
		screen.queryByRole( 'link', {
			name: 'Read Plain Module documentation',
		} )
	).not.toBeInTheDocument();
} );
