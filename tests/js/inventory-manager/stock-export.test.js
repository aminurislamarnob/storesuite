/**
 * Inventory stock list Export button: shown only with Inventory export, and
 * downloads the list as the screen shows it (search, filters and sort, not
 * just the page on screen). Against a mocked REST client.
 */
import { fireEvent, render, screen } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';
import { Toaster } from '../../../modules/inventory-manager/src/components/ui/sonner';

jest.mock( '../../../modules/inventory-manager/src/lib/api', () => ( {
	getStock: jest.fn(),
	setStock: jest.fn(),
	setStockStatus: jest.fn(),
	bulkUpdate: jest.fn(),
	getLog: jest.fn(),
	downloadStock: jest.fn(),
} ) );

const stock = {
	items: [
		{
			id: 11,
			name: 'Wool Scarf',
			sku: 'WS-1',
			type: 'simple',
			managed: true,
			stock_status: 'instock',
			stock_qty: 14,
			low_stock: 2,
			low_stock_amount: '',
			backorders: 'no',
			is_low: false,
			edit_url: 'https://shop.test/dashboard/edit-product/11',
		},
	],
	total: 45,
	total_pages: 3,
	totals: { low: 0 },
};

// The list reads the actions from its config on each render.
window.StoreSuiteInventory = { perPage: 20, can: [ 'view' ] };
const {
	getStock,
	downloadStock,
} = require( '../../../modules/inventory-manager/src/lib/api' );
const StockList =
	require( '../../../modules/inventory-manager/src/views/StockList' ).default;

function renderList() {
	return render(
		<>
			<StockList />
			<Toaster />
		</>,
		{ wrapper: BrowserRouter }
	);
}

describe( 'Inventory stock list export', () => {
	beforeEach( () => {
		getStock.mockResolvedValue( stock );
		downloadStock.mockReset();
	} );

	afterEach( () => {
		window.history.pushState( {}, '', '/' );
	} );

	it( 'offers no Export button without Inventory export', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		renderList();

		await screen.findByText( 'Wool Scarf' );
		expect(
			screen.queryByRole( 'button', { name: 'Export CSV' } )
		).not.toBeInTheDocument();
	} );

	it( 'downloads every item matching the search, filters and sort on screen', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'export' ];
		window.history.pushState(
			{},
			'',
			'/?view=list&search_by=wool&stock_status=instock&low_only=1&sort=stock&dir=desc&pg=2'
		);
		downloadStock.mockResolvedValue();
		renderList();
		await screen.findByText( 'Wool Scarf' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Export CSV' } ) );

		// No page: the file holds every page.
		expect( downloadStock ).toHaveBeenCalledWith( {
			search: 'wool',
			stock_status: 'instock',
			low_only: true,
			orderby: 'stock',
			order: 'desc',
		} );
		expect(
			await screen.findByText( 'CSV download started.' )
		).toBeInTheDocument();
	} );

	it( 'downloads only the product the list is filtered to', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'export' ];
		window.history.pushState( {}, '', '/?view=list&product_id=11' );
		downloadStock.mockResolvedValue();
		renderList();
		await screen.findByText( 'Wool Scarf' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Export CSV' } ) );

		expect( downloadStock ).toHaveBeenCalledWith(
			expect.objectContaining( { product: 11 } )
		);
		expect(
			await screen.findByText( 'CSV download started.' )
		).toBeInTheDocument();
	} );

	it( 'says so when the download fails', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'export' ];
		downloadStock.mockRejectedValue( {
			message: 'Sorry, you are not allowed to do that.',
		} );
		renderList();
		await screen.findByText( 'Wool Scarf' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Export CSV' } ) );

		expect(
			await screen.findByText( 'Sorry, you are not allowed to do that.' )
		).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: 'Export CSV' } )
		).toBeEnabled();
	} );
} );
