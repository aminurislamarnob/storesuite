import { render, screen } from '@testing-library/react';

/**
 * The dashboard config reads its global at import time, so each case loads
 * the component fresh with the given permissions.
 *
 * @param {Object|undefined} permissions Area => actions, or nothing.
 * @return {Function} The QuickActions component.
 */
const loadQuickActions = ( permissions ) => {
	let QuickActions;

	jest.isolateModules( () => {
		global.storeSuiteDashboardConfig = {
			dashboardUrl: 'https://shop.test/dashboard',
			...( permissions ? { permissions } : {} ),
		};
		QuickActions =
			require( '../../../src/dashboard/components/quick-actions' ).default;
	} );

	return QuickActions;
};

const labels = () =>
	screen.getAllByRole( 'link' ).map( ( link ) => link.textContent.trim() );

describe( 'dashboard quick actions', () => {
	afterEach( () => {
		delete global.storeSuiteDashboardConfig;
	} );

	it( 'offers staff only the actions they hold', () => {
		const QuickActions = loadQuickActions( {
			orders: [ 'view' ],
			products: [ 'view', 'create' ],
		} );
		render( <QuickActions /> );

		expect( labels() ).toEqual( [
			'All Products',
			'Add Product',
			'View Orders',
			'Account',
		] );
	} );

	it( 'offers every action without a permissions map', () => {
		const QuickActions = loadQuickActions();
		render( <QuickActions /> );

		expect( labels() ).toHaveLength( 8 );
	} );
} );
