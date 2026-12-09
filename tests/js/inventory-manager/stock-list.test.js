/**
 * Inventory stock list: without Inventory edit the quantities, low-stock
 * amounts and backorders are plain text and there is no row selection or
 * bulk update; with it, one Save per stock-managed row sends what changed
 * and the row updates in place. Rows without stock management have no
 * quantity, and a bulk change says which rows it skipped. Against a mocked
 * REST client.
 */
import {
	fireEvent,
	render,
	screen,
	waitFor,
	within,
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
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
			low_stock_amount: '',
			low_stock: 2,
			backorders: 'no',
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
	low_stock_amount: '',
	low_stock: '',
	backorders: 'no',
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
	setStock,
	setStockStatus,
	bulkUpdate,
} = require( '../../../modules/inventory-manager/src/lib/api' );
const StockList =
	require( '../../../modules/inventory-manager/src/views/StockList' ).default;

describe( 'Inventory stock list', () => {
	beforeEach( () => {
		jest.clearAllMocks();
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

	it( 'opens on the one product named in the address until its filter is cleared', async () => {
		window.history.pushState( {}, '', '/?view=list&product_id=11' );
		getStock.mockResolvedValue( {
			...stock,
			product: { id: 11, name: 'Wool Scarf' },
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const chip = await screen.findByRole( 'group', {
			name: 'Product filter',
		} );
		expect( chip ).toHaveTextContent( /^Product:\s*Wool Scarf$/ );
		expect( getStock ).toHaveBeenLastCalledWith(
			expect.objectContaining( { product: 11 } )
		);

		getStock.mockResolvedValue( stock );
		fireEvent.click(
			within( chip ).getByRole( 'button', {
				name: 'Clear product filter',
			} )
		);

		await waitFor( () =>
			expect(
				screen.queryByRole( 'group', { name: 'Product filter' } )
			).not.toBeInTheDocument()
		);
		expect( getStock ).toHaveBeenLastCalledWith(
			expect.not.objectContaining( { product: 11 } )
		);
		expect( window.location.search ).toBe( '?view=list' );
		window.history.pushState( {}, '', '/' );
	} );

	it( 'filters by the stock status picked in its labelled filter', async () => {
		window.history.pushState( {}, '', '/?view=list&pg=2' );
		getStock.mockResolvedValue( { ...stock, total: 45, total_pages: 3 } );
		render( <StockList />, { wrapper: BrowserRouter } );
		await screen.findByText( 'Wool Scarf' );

		const filter = screen.getByRole( 'combobox', {
			name: 'Filter by stock status',
		} );
		expect( filter ).toHaveTextContent( 'All stock statuses' );
		fireEvent.keyDown( filter, { key: 'Enter' } );
		fireEvent.click(
			await screen.findByRole( 'option', { name: 'Out of stock' } )
		);
		await screen.findByText( 'Wool Scarf' );

		// A new filter starts again from page 1.
		expect( getStock ).toHaveBeenLastCalledWith(
			expect.objectContaining( { stock_status: 'outofstock', page: 1 } )
		);
		expect( filter ).toHaveTextContent( 'Out of stock' );
		expect( window.location.search ).toBe(
			'?view=list&stock_status=outofstock'
		);
		window.history.pushState( {}, '', '/' );
	} );

	it( 'shows a dash and no quantity input on a row without stock management', async () => {
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( { ...stock, items: [ unmanaged ] } );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Paper Card' ) ).closest( 'tr' );
		expect(
			within( row ).getByRole( 'combobox', { name: 'Stock status' } )
		).toHaveTextContent( 'Out of stock' );
		// SKU, quantity, threshold and backorders are all empty.
		expect(
			within( row ).getAllByRole( 'cell', { name: '—' } )
		).toHaveLength( 4 );
		expect(
			within( row ).queryByRole( 'spinbutton', {
				name: 'Stock quantity',
			} )
		).not.toBeInTheDocument();
		expect(
			within( row ).queryByRole( 'spinbutton', {
				name: 'Low stock amount',
			} )
		).not.toBeInTheDocument();
		expect(
			within( row ).queryByRole( 'combobox', { name: 'Backorders' } )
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

	it( "saves a row's quantity, low-stock amount and backorders with one Save", async () => {
		const user = userEvent.setup();
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		setStock.mockResolvedValue( {
			message: 'Stock updated.',
			item: {
				...stock.items[ 0 ],
				stock_qty: 3,
				low_stock_amount: 4,
				low_stock: 4,
				backorders: 'notify',
				is_low: true,
			},
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Wool Scarf' ) ).closest( 'tr' );
		await user.clear(
			within( row ).getByRole( 'spinbutton', { name: 'Stock quantity' } )
		);
		await user.type(
			within( row ).getByRole( 'spinbutton', { name: 'Stock quantity' } ),
			'3'
		);
		await user.type(
			within( row ).getByRole( 'spinbutton', {
				name: 'Low stock amount',
			} ),
			'4'
		);
		await user.click(
			within( row ).getByRole( 'combobox', { name: 'Backorders' } )
		);
		await user.click(
			screen.getByRole( 'option', { name: 'Allow, but notify customer' } )
		);
		await user.click(
			within( row ).getByRole( 'button', { name: 'Save' } )
		);

		expect( setStock ).toHaveBeenCalledTimes( 1 );
		expect( setStock ).toHaveBeenCalledWith( 11, {
			qty: '3',
			low_stock_amount: '4',
			backorders: 'notify',
		} );
		const saved = ( await screen.findByText( 'Wool Scarf' ) ).closest(
			'tr'
		);
		expect(
			await within( saved ).findByRole( 'spinbutton', {
				name: 'Low stock amount',
			} )
		).toHaveValue( 4 );
		expect(
			within( saved ).getByRole( 'combobox', { name: 'Backorders' } )
		).toHaveTextContent( 'Allow, but notify customer' );
		expect(
			within( saved ).getByRole( 'button', { name: 'Save' } )
		).toBeDisabled();
	} );

	it( 'shows the low-stock amount and backorders as plain text without edit', async () => {
		window.StoreSuiteInventory.can = [ 'view' ];
		getStock.mockResolvedValue( {
			...stock,
			items: [ { ...stock.items[ 0 ], backorders: 'notify' } ],
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Wool Scarf' ) ).closest( 'tr' );
		expect(
			within( row ).getByRole( 'cell', { name: '2' } )
		).toBeVisible();
		expect(
			within( row ).getByRole( 'cell', {
				name: 'Allow, but notify customer',
			} )
		).toBeVisible();
		expect(
			within( row ).queryByRole( 'spinbutton', {
				name: 'Low stock amount',
			} )
		).not.toBeInTheDocument();
		expect(
			within( row ).queryByRole( 'combobox', { name: 'Backorders' } )
		).not.toBeInTheDocument();
	} );

	it( "clears a row's own low-stock amount and then shows the store-wide number", async () => {
		const user = userEvent.setup();
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( {
			...stock,
			items: [
				{ ...stock.items[ 0 ], low_stock_amount: 8, low_stock: 8 },
			],
		} );
		setStock.mockResolvedValue( {
			message: 'Stock updated.',
			item: { ...stock.items[ 0 ], low_stock_amount: '', low_stock: 2 },
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const amount = await screen.findByRole( 'spinbutton', {
			name: 'Low stock amount',
		} );
		expect( amount ).toHaveValue( 8 );
		await user.clear( amount );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect( setStock ).toHaveBeenCalledWith( 11, { low_stock_amount: '' } );
		await waitFor( () =>
			expect(
				screen.getByRole( 'spinbutton', { name: 'Low stock amount' } )
			).toHaveAttribute( 'placeholder', '2' )
		);
		expect(
			screen.getByRole( 'spinbutton', { name: 'Low stock amount' } )
		).toHaveValue( null );
	} );

	it( "sends only what changed and updates the row's status in place", async () => {
		const user = userEvent.setup();
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		const soldOut = {
			...stock.items[ 0 ],
			stock_qty: 0,
			stock_status: 'outofstock',
			is_low: true,
		};
		getStock.mockResolvedValue( { ...stock, items: [ soldOut ] } );
		setStock.mockResolvedValue( {
			message: 'Stock updated.',
			item: {
				...soldOut,
				backorders: 'yes',
				stock_status: 'onbackorder',
			},
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const row = ( await screen.findByText( 'Wool Scarf' ) ).closest( 'tr' );
		expect(
			within( row ).getByRole( 'cell', { name: 'Out of stock' } )
		).toBeVisible();
		await user.click(
			within( row ).getByRole( 'combobox', { name: 'Backorders' } )
		);
		await user.click( screen.getByRole( 'option', { name: 'Allow' } ) );
		await user.click(
			within( row ).getByRole( 'button', { name: 'Save' } )
		);

		expect( setStock ).toHaveBeenCalledWith( 11, { backorders: 'yes' } );
		expect(
			await within( row ).findByRole( 'cell', { name: 'On backorder' } )
		).toBeVisible();
	} );

	it( 'updates the low-stock banner after a row save without reloading the list', async () => {
		const user = userEvent.setup();
		window.StoreSuiteInventory.can = [ 'view', 'edit' ];
		getStock.mockResolvedValue( { ...stock, totals: { low: 1 } } );
		setStock.mockResolvedValue( {
			message: 'Stock updated.',
			item: { ...stock.items[ 0 ], stock_qty: 1, is_low: true },
			totals: { low: 2 },
		} );
		render( <StockList />, { wrapper: BrowserRouter } );

		const banner = (
			await screen.findByText( /at or below their low-stock threshold/ )
		).parentElement;
		expect( banner ).toHaveTextContent( /^1product\(s\)/ );

		const quantity = screen.getByRole( 'spinbutton', {
			name: 'Stock quantity',
		} );
		await user.clear( quantity );
		await user.type( quantity, '1' );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () =>
			expect( banner ).toHaveTextContent( /^2product\(s\)/ )
		);
		expect( getStock ).toHaveBeenCalledTimes( 1 );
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
