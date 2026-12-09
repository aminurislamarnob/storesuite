/**
 * Inventory app: the sidebar's Stock list and Movement log links switch
 * the view in place through React Router, against a mocked REST client.
 */
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/inventory-manager/src/lib/api', () => ( {
	getStock: jest.fn(),
	setStock: jest.fn(),
	bulkUpdate: jest.fn(),
	getLog: jest.fn(),
} ) );

const base = '/dashboard/inventory/';

// The app reads its config when it loads.
window.StoreSuiteInventory = {
	perPage: 20,
	logPerPage: 30,
	can: [ 'view' ],
	baseUrl: `http://localhost${ base }`,
	views: [
		{ key: 'list', label: 'Stock list' },
		{ key: 'log', label: 'Movement log' },
	],
};
const { getStock, getLog } = require( '../../../modules/inventory-manager/src/lib/api' );
const App = require( '../../../modules/inventory-manager/src/App' ).default;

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

describe( 'Inventory navigation', () => {
	let shell;

	// The server-rendered dashboard around the app: the sidebar with the
	// Inventory items, the page title and the breadcrumb.
	beforeEach( () => {
		jest.clearAllMocks();
		getStock.mockResolvedValue( stock );
		getLog.mockResolvedValue( { items: [], total: 0, total_pages: 0 } );

		shell = document.createElement( 'div' );
		shell.className = 'my-storesuite-container';
		shell.innerHTML = `
			<nav aria-label="Sidebar">
				<ul class="storesuite-dashboard-menu">
					<li class="has-submenu is-open">
						<a href="${ base }" class="active">Inventory</a>
						<ul class="submenu">
							<li><a href="${ base }" class="active" data-endpoint="inventory" data-view="list"><span>Stock list</span></a></li>
							<li><a href="${ base }?view=log" class="" data-endpoint="inventory" data-view="log"><span>Movement log</span></a></li>
						</ul>
					</li>
				</ul>
			</nav>
			<h3 class="storesuite-page-main-title">Stock list</h3>
			<nav class="storesuite-dashboard-braedcrumb"><ul><li><span>Stock list</span></li></ul></nav>`;
		document.body.appendChild( shell );
		window.scrollTo = jest.fn();
		// The tables watch their width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	afterEach( () => {
		shell.remove();
		window.history.replaceState( null, '', '/' );
	} );

	const renderApp = () =>
		render(
			<BrowserRouter>
				<App />
			</BrowserRouter>
		);

	const sidebarLink = ( name ) =>
		within( screen.getByRole( 'navigation', { name: 'Sidebar' } ) ).getByRole(
			'link',
			{ name }
		);
	const title = () => document.querySelector( '.storesuite-page-main-title' );
	const highlighted = () =>
		[ ...shell.querySelectorAll( '.submenu a.active' ) ].map(
			( link ) => link.textContent
		);

	// Click a link; false when the app followed it in place.
	const leftToBrowser = ( link ) => {
		let prevented = false;
		const watch = ( event ) => {
			prevented = event.defaultPrevented;
			event.preventDefault();
		};
		window.addEventListener( 'click', watch );
		act( () => {
			fireEvent.click( link );
		} );
		window.removeEventListener( 'click', watch );
		return ! prevented;
	};

	it( 'opens the movement log in place and comes back with the filters', async () => {
		window.history.replaceState( null, '', `${ base }?search_by=WS-1` );
		renderApp();
		await screen.findByText( 'Wool Scarf' );
		// The list keeps its filters in the address.
		await waitFor( () =>
			expect( window.location.search ).toBe( '?search_by=WS-1&view=list' )
		);

		expect( leftToBrowser( sidebarLink( 'Movement log' ) ) ).toBe( false );

		expect(
			await screen.findByText( 'No stock movements recorded yet.' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe( '?view=log' );
		expect( title() ).toHaveTextContent( 'Movement log' );
		expect( highlighted() ).toEqual( [ 'Movement log' ] );
		expect( title() ).toHaveFocus();

		act( () => window.history.back() );

		expect( await screen.findByText( 'Wool Scarf' ) ).toBeInTheDocument();
		expect( title() ).toHaveTextContent( 'Stock list' );
		expect( highlighted() ).toEqual( [ 'Stock list' ] );
		expect( getStock ).toHaveBeenLastCalledWith(
			expect.objectContaining( { search: 'WS-1' } )
		);
	} );

	it( "opens a row's history in place, filtered to that product", async () => {
		getLog.mockResolvedValue( {
			items: [],
			total: 0,
			total_pages: 0,
			product: { id: 11, name: 'Wool Scarf' },
		} );
		window.history.replaceState( null, '', base );
		renderApp();
		await screen.findByText( 'Wool Scarf' );

		expect(
			leftToBrowser(
				screen.getByRole( 'link', {
					name: 'View history of Wool Scarf',
				} )
			)
		).toBe( false );

		const filter = await screen.findByRole( 'group', {
			name: 'Product filter',
		} );
		expect( within( filter ).getByText( 'Wool Scarf' ) ).toBeVisible();
		expect( getLog ).toHaveBeenLastCalledWith(
			expect.objectContaining( { product: 11 } )
		);
		expect( window.location.search ).toBe( '?view=log&product_id=11' );
		expect( title() ).toHaveTextContent( 'Movement log' );
	} );

	it( 'starts the stock list afresh from its sidebar link', async () => {
		window.history.replaceState( null, '', `${ base }?search_by=WS-1` );
		renderApp();
		await screen.findByText( 'Wool Scarf' );
		expect( getStock ).toHaveBeenCalledTimes( 1 );

		expect( leftToBrowser( sidebarLink( 'Stock list' ) ) ).toBe( false );

		await waitFor( () =>
			expect( getStock ).toHaveBeenLastCalledWith(
				expect.objectContaining( { search: '' } )
			)
		);
		expect( window.location.search ).toBe( '?view=list' );
		expect(
			screen.getByPlaceholderText( 'Search product or SKU' )
		).toHaveValue( '' );
	} );
} );
