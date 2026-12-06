/**
 * Inventory stock list: without Inventory edit the quantities are plain
 * text and there is no row selection or bulk update, against a mocked REST
 * client.
 */
import { render, screen } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/inventory-manager/src/lib/api', () => ( {
	getStock: jest.fn(),
	setStock: jest.fn(),
	bulkUpdate: jest.fn(),
	getLog: jest.fn(),
} ) );

const stock = {
	items: [
		{
			id: 11,
			name: 'Wool Scarf',
			sku: 'WS-1',
			stock_status: 'instock',
			stock_qty: 14,
			low_stock: 2,
			is_low: false,
			edit_url: 'https://shop.test/dashboard/edit-product/11',
		},
	],
	total: 1,
	total_pages: 1,
	totals: { low: 0 },
};

// The list reads the actions from its config on each render.
window.StoreSuiteInventory = { perPage: 20, can: [ 'view' ] };
const {
	getStock,
} = require( '../../../modules/inventory-manager/src/lib/api' );
const StockList =
	require( '../../../modules/inventory-manager/src/views/StockList' ).default;

describe( 'Inventory stock list', () => {
	beforeEach( () => {
		getStock.mockResolvedValue( stock );
	} );

	it( 'is read-only for a view-only staff member', async () => {
		window.StoreSuiteInventory.can = [ 'view' ];
		render( <StockList />, { wrapper: BrowserRouter } );

		expect( await screen.findByText( 'Wool Scarf' ) ).toBeVisible();
		expect( screen.getByRole( 'cell', { name: '14' } ) ).toBeVisible();
		expect(
			screen.queryByRole( 'spinbutton', { name: 'Stock quantity' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Save' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'checkbox', { name: 'Select stock row' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'combobox', { name: 'Bulk action' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'spinbutton', { name: 'Bulk quantity' } )
		).not.toBeInTheDocument();
	} );

	// WordPress redirects `?paged=` away on the dashboard, so the page number
	// lives in `pg` and survives a reload or a shared link (#328).
	it( 'opens on the page named in the address', async () => {
		getStock.mockResolvedValue( { ...stock, total: 45, total_pages: 3 } );
		window.history.pushState( {}, '', '/?view=list&pg=2' );
		render( <StockList />, { wrapper: BrowserRouter } );

		await screen.findByText( 'Wool Scarf' );
		expect( getStock ).toHaveBeenLastCalledWith(
			expect.objectContaining( { page: 2 } )
		);
		window.history.pushState( {}, '', '/' );
	} );

	it( 'offers stock editing and bulk updates with edit', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		render( <StockList />, { wrapper: BrowserRouter } );

		await screen.findByText( 'Wool Scarf' );
		expect(
			screen.getByRole( 'spinbutton', { name: 'Stock quantity' } )
		).toHaveValue( 14 );
		expect(
			screen.getByRole( 'checkbox', { name: 'Select stock row' } )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'combobox', { name: 'Bulk action' } )
		).toBeInTheDocument();
	} );
} );
