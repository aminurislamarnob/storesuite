/**
 * Inventory stock list: without Inventory edit the quantities are plain
 * text and there is no row selection or bulk update; rows without stock
 * management have no quantity, and a bulk change says which rows it
 * skipped. Against a mocked REST client.
 */
import { fireEvent, render, screen, within } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';
import { Toaster } from '../../../modules/inventory-manager/src/components/ui/sonner';

jest.mock( '../../../modules/inventory-manager/src/lib/api', () => ( {
	getStock: jest.fn(),
	setStock: jest.fn(),
	setStockStatus: jest.fn(),
	bulkUpdate: jest.fn(),
	getLog: jest.fn(),
} ) );

const stock = {
	items: [
		{
			id: 11,
			name: 'Wool Scarf',
			sku: 'WS-1',
			managed: true,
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

// A product marked out of stock by hand, without stock management.
const unmanaged = {
	id: 12,
	name: 'Paper Card',
	sku: '',
	managed: false,
	stock_status: 'outofstock',
	stock_qty: '',
	low_stock: '',
	is_low: false,
	edit_url: 'https://shop.test/dashboard/edit-product/12',
};

// jsdom has none of the element methods the bulk action select calls when it
// opens.
Element.prototype.scrollIntoView = jest.fn();
Element.prototype.hasPointerCapture = jest.fn( () => false );
Element.prototype.releasePointerCapture = jest.fn();

// The list reads the actions from its config on each render.
window.StoreSuiteInventory = { perPage: 20, can: [ 'view' ] };
const {
	getStock,
	setStockStatus,
	bulkUpdate,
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

	describe( 'sorting', () => {
		afterEach( () => {
			window.history.pushState( {}, '', '/' );
		} );

		it( 'sorts by stock, lowest first, then highest first', async () => {
			window.history.pushState( {}, '', '/?view=list&low_only=1&pg=2' );
			getStock.mockResolvedValue( {
				...stock,
				total: 45,
				total_pages: 3,
			} );
			render( <StockList />, { wrapper: BrowserRouter } );
			await screen.findByText( 'Wool Scarf' );

			const stockHeader = screen.getByRole( 'columnheader', {
				name: 'Stock',
			} );
			fireEvent.click(
				within( stockHeader ).getByRole( 'button', { name: 'Stock' } )
			);
			await screen.findByText( 'Wool Scarf' );

			// A new sort starts again from page 1 and keeps the filters.
			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( {
					orderby: 'stock',
					order: 'asc',
					low_only: true,
					page: 1,
				} )
			);
			expect( stockHeader ).toHaveAttribute( 'aria-sort', 'ascending' );
			expect(
				screen.getByRole( 'columnheader', { name: 'Product' } )
			).not.toHaveAttribute( 'aria-sort' );
			expect( window.location.search ).toBe(
				'?view=list&low_only=1&sort=stock'
			);

			fireEvent.click(
				within( stockHeader ).getByRole( 'button', { name: 'Stock' } )
			);
			await screen.findByText( 'Wool Scarf' );

			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( { orderby: 'stock', order: 'desc' } )
			);
			expect( stockHeader ).toHaveAttribute( 'aria-sort', 'descending' );
			expect( window.location.search ).toBe(
				'?view=list&low_only=1&sort=stock&dir=desc'
			);
		} );

		it( 'lists by product name A to Z until the heading reverses it', async () => {
			render( <StockList />, { wrapper: BrowserRouter } );
			await screen.findByText( 'Wool Scarf' );

			const productHeader = screen.getByRole( 'columnheader', {
				name: 'Product',
			} );
			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( { orderby: 'name', order: 'asc' } )
			);
			expect( productHeader ).toHaveAttribute( 'aria-sort', 'ascending' );
			expect(
				screen.getByRole( 'columnheader', { name: 'Stock' } )
			).not.toHaveAttribute( 'aria-sort' );

			fireEvent.click(
				within( productHeader ).getByRole( 'button', {
					name: 'Product',
				} )
			);
			await screen.findByText( 'Wool Scarf' );

			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( { orderby: 'name', order: 'desc' } )
			);
			expect( productHeader ).toHaveAttribute(
				'aria-sort',
				'descending'
			);
			expect( window.location.search ).toBe( '?view=list&dir=desc' );
		} );

		it( 'opens on the sort and filters named in the address', async () => {
			window.history.pushState(
				{},
				'',
				'/?view=list&search_by=wool&stock_status=instock&low_only=1&sort=stock&dir=desc'
			);
			render( <StockList />, { wrapper: BrowserRouter } );
			await screen.findByText( 'Wool Scarf' );

			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( {
					search: 'wool',
					stock_status: 'instock',
					low_only: true,
					orderby: 'stock',
					order: 'desc',
				} )
			);
			expect(
				screen.getByRole( 'columnheader', { name: 'Stock' } )
			).toHaveAttribute( 'aria-sort', 'descending' );
		} );
	} );

	it( 'shows a dash and no quantity input on a row without stock management', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( { ...stock, items: [ unmanaged ] } );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Paper Card' ) ).closest( 'tr' );
		expect(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } )
		).toHaveTextContent( 'Out of stock' );
		// SKU, quantity and threshold are all empty.
		expect(
			within( row ).getAllByRole( 'cell', { name: '—' } )
		).toHaveLength( 3 );
		expect(
			within( row ).queryByRole( 'spinbutton', {
				name: 'Stock quantity',
			} )
		).not.toBeInTheDocument();
		expect(
			within( row ).queryByRole( 'button', { name: 'Save' } )
		).not.toBeInTheDocument();
		// It can still be picked for a bulk change, which skips it.
		expect(
			within( row ).getByRole( 'checkbox', { name: 'Select stock row' } )
		).toBeInTheDocument();
		// Its movement history is still one click away (#305).
		expect(
			within( row ).getByRole( 'link', {
				name: 'View history of Paper Card',
			} )
		).toHaveAttribute( 'href', expect.stringContaining( 'product_id=12' ) );
	} );

	it( 'changes the status of a row without stock management in place', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockClear();
		getStock.mockResolvedValue( { ...stock, items: [ unmanaged ] } );
		setStockStatus.mockResolvedValue( {
			message: 'Stock updated.',
			item: { ...unmanaged, stock_status: 'onbackorder' },
		} );
		render(
			<>
				<StockList />
				<Toaster />
			</>,
			{ wrapper: BrowserRouter }
		);

		const row = ( await screen.findByText( 'Paper Card' ) ).closest( 'tr' );
		fireEvent.keyDown(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } ),
			{ key: 'Enter' }
		);
		fireEvent.click(
			await screen.findByRole( 'option', { name: 'On backorder' } )
		);

		expect( await screen.findByText( 'Stock updated.' ) ).toBeVisible();
		expect( setStockStatus ).toHaveBeenCalledWith( 12, 'onbackorder' );
		expect(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } )
		).toHaveTextContent( 'On backorder' );
		// Updated in place: the list is not loaded again.
		expect( getStock ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the old status when the change is refused', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( { ...stock, items: [ unmanaged ] } );
		setStockStatus.mockRejectedValue(
			new Error( 'The stock status of this product follows its stock quantity.' )
		);
		render(
			<>
				<StockList />
				<Toaster />
			</>,
			{ wrapper: BrowserRouter }
		);

		const row = ( await screen.findByText( 'Paper Card' ) ).closest( 'tr' );
		fireEvent.keyDown(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } ),
			{ key: 'Enter' }
		);
		fireEvent.click(
			await screen.findByRole( 'option', { name: 'In stock' } )
		);

		expect(
			await screen.findByText(
				'The stock status of this product follows its stock quantity.'
			)
		).toBeVisible();
		expect(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } )
		).toHaveTextContent( 'Out of stock' );
	} );

	it( 'shows the status of a row without stock management as text without edit', async () => {
		window.StoreSuiteInventory.can = [ 'view' ];
		getStock.mockResolvedValue( { ...stock, items: [ unmanaged ] } );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Paper Card' ) ).closest( 'tr' );
		expect(
			within( row ).getByRole( 'cell', { name: 'Out of stock' } )
		).toBeVisible();
		expect(
			within( row ).queryByRole( 'combobox', { name: 'Stock status' } )
		).not.toBeInTheDocument();
	} );

	it( 'offers stock editing and bulk updates with edit', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		render( <StockList />, { wrapper: BrowserRouter } );

		await screen.findByText( 'Wool Scarf' );
		// WooCommerce derives a stock-managed row's status from its quantity.
		expect(
			screen.getByRole( 'cell', { name: 'In stock' } )
		).toBeVisible();
		expect(
			screen.queryByRole( 'combobox', { name: 'Stock status' } )
		).not.toBeInTheDocument();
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

	it( 'says how many rows a bulk change skipped', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( {
			...stock,
			items: [ stock.items[ 0 ], unmanaged ],
			total: 2,
		} );
		bulkUpdate.mockResolvedValue( {
			message:
				'1 product updated. 1 skipped because its stock is not managed.',
			updated: 1,
			skipped: 1,
		} );
		render(
			<>
				<StockList />
				<Toaster />
			</>,
			{ wrapper: BrowserRouter }
		);

		await screen.findByText( 'Paper Card' );
		fireEvent.click(
			screen.getByRole( 'checkbox', { name: 'Select all stock rows' } )
		);
		fireEvent.keyDown(
			screen.getByRole( 'combobox', { name: 'Bulk action' } ),
			{ key: 'Enter' }
		);
		fireEvent.click(
			await screen.findByRole( 'option', { name: 'Increase by' } )
		);
		fireEvent.change(
			screen.getByRole( 'spinbutton', { name: 'Bulk quantity' } ),
			{ target: { value: '2' } }
		);
		fireEvent.click( screen.getByRole( 'button', { name: 'Apply' } ) );
		fireEvent.click(
			within( await screen.findByRole( 'alertdialog' ) ).getByRole(
				'button',
				{ name: 'Apply' }
			)
		);

		expect(
			await screen.findByText(
				'1 product updated. 1 skipped because its stock is not managed.'
			)
		).toBeVisible();
		expect( bulkUpdate ).toHaveBeenCalledWith( [ 11, 12 ], 'increase', 2 );
	} );
} );
