/**
 * Inventory movement log: plain-word types, and the type and product
 * filters kept in the address, against a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/inventory-manager/src/lib/api', () => ( {
	getStock: jest.fn(),
	setStock: jest.fn(),
	bulkUpdate: jest.fn(),
	getLog: jest.fn(),
} ) );

// The log reads its config when it loads.
window.StoreSuiteInventory = {
	logPerPage: 30,
	can: [ 'view' ],
	logTypes: [
		{ key: 'manual', label: 'Manual edit' },
		{ key: 'bulk', label: 'Bulk update' },
		{ key: 'order_reduce', label: 'Order placed' },
	],
};
const { getLog } = require( '../../../modules/inventory-manager/src/lib/api' );
const StockLog =
	require( '../../../modules/inventory-manager/src/views/StockLog' ).default;

const movement = ( overrides = {} ) => ( {
	id: 1,
	product_id: 11,
	product_name: 'Wool Scarf',
	qty_before: 14,
	qty_after: 12,
	change_type: 'order_reduce',
	change_type_label: 'Order placed',
	reference: '#1001',
	user_name: 'System',
	created_at: 'December 6, 2026 10:00 am',
	...overrides,
} );

const logPage = ( items, extra = {} ) => ( {
	items,
	total: items.length,
	total_pages: items.length ? 1 : 0,
	product: null,
	...extra,
} );

const renderLog = ( address ) => {
	window.history.replaceState( null, '', address );
	return render( <StockLog />, { wrapper: BrowserRouter } );
};

describe( 'Inventory movement log', () => {
	beforeAll( () => {
		// Radix Select captures the pointer and scrolls its options, which
		// jsdom does not do.
		Element.prototype.hasPointerCapture = () => false;
		Element.prototype.releasePointerCapture = () => {};
		Element.prototype.scrollIntoView = () => {};
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	beforeEach( () => {
		jest.clearAllMocks();
	} );

	afterEach( () => {
		window.history.replaceState( null, '', '/' );
	} );

	it( 'names each movement type in plain words', async () => {
		getLog.mockResolvedValue( logPage( [ movement() ] ) );
		renderLog( '/?view=log' );

		expect( await screen.findByText( 'Order placed' ) ).toBeVisible();
		expect( screen.queryByText( 'order_reduce' ) ).not.toBeInTheDocument();
	} );

	it( 'shows a status change as the old and new status', async () => {
		getLog.mockResolvedValue(
			logPage( [
				movement( {
					qty_before: null,
					qty_after: null,
					status_before: 'In stock',
					status_after: 'Out of stock',
					change_type: 'status',
					change_type_label: 'Status change',
					reference: null,
					user_name: 'Shop Manager',
				} ),
			] )
		);
		renderLog( '/?view=log' );

		const row = ( await screen.findByText( 'Status change' ) ).closest(
			'tr'
		);
		expect(
			within( row ).getByRole( 'cell', {
				name: 'In stock → Out of stock',
			} )
		).toBeVisible();
		expect(
			within( row ).getByRole( 'cell', { name: 'Shop Manager' } )
		).toBeVisible();
	} );

	it( 'narrows the log to one type and keeps it in the address', async () => {
		const user = userEvent.setup();
		getLog.mockResolvedValue( logPage( [ movement() ] ) );
		renderLog( '/?view=log' );
		await screen.findByText( 'Order placed' );

		await user.click(
			screen.getByRole( 'combobox', { name: 'Filter by type' } )
		);
		await user.click(
			screen.getByRole( 'option', { name: 'Manual edit' } )
		);

		await waitFor( () =>
			expect( getLog ).toHaveBeenLastCalledWith(
				expect.objectContaining( { type: 'manual', page: 1 } )
			)
		);
		expect( window.location.search ).toBe( '?view=log&type=manual' );
	} );

	it( 'opens with the filters in the address and names the product', async () => {
		getLog.mockResolvedValue(
			logPage(
				[
					movement( {
						change_type: 'bulk',
						change_type_label: 'Bulk update',
					} ),
				],
				{ product: { id: 11, name: 'Wool Scarf' } }
			)
		);
		renderLog( '/?view=log&type=bulk&product_id=11' );

		const filter = await screen.findByRole( 'group', {
			name: 'Product filter',
		} );
		expect( within( filter ).getByText( 'Wool Scarf' ) ).toBeVisible();
		expect( getLog ).toHaveBeenCalledTimes( 1 );
		expect( getLog ).toHaveBeenCalledWith(
			expect.objectContaining( { type: 'bulk', product: 11 } )
		);
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by type' } )
		).toHaveTextContent( 'Bulk update' );
	} );

	it( 'clears the product filter and keeps the type', async () => {
		const user = userEvent.setup();
		getLog.mockResolvedValue(
			logPage( [ movement() ], {
				product: { id: 11, name: 'Wool Scarf' },
			} )
		);
		renderLog( '/?view=log&type=order_reduce&product_id=11' );
		await screen.findByRole( 'group', { name: 'Product filter' } );

		getLog.mockResolvedValue( logPage( [ movement() ] ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Clear product filter' } )
		);

		await waitFor( () =>
			expect( getLog ).toHaveBeenLastCalledWith(
				expect.objectContaining( { type: 'order_reduce', product: 0 } )
			)
		);
		expect( window.location.search ).toBe( '?view=log&type=order_reduce' );
		expect(
			screen.queryByRole( 'group', { name: 'Product filter' } )
		).not.toBeInTheDocument();
	} );

	it( 'ignores a type in the address it does not know', async () => {
		getLog.mockResolvedValue( logPage( [] ) );
		renderLog( '/?view=log&type=nonsense' );

		expect(
			await screen.findByText( 'No stock movements recorded yet.' )
		).toBeInTheDocument();
		expect( getLog ).toHaveBeenCalledWith(
			expect.objectContaining( { type: '' } )
		);
	} );
} );
