/**
 * Reviews app: the sidebar's links switch between All reviews and Ratings
 * by product in place, and a product in the ratings table opens the list
 * filtered to it, against a mocked REST client.
 */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getProductRatings: jest.fn(),
	lookupProducts: jest.fn(),
	// The rating summary above the list never loads here.
	getRatingSummary: jest.fn( () => new Promise( () => {} ) ),
} ) );

const base = '/dashboard/reviews/';

// The app reads its config when it loads.
window.StoreSuiteReviews = {
	perPage: 20,
	can: [ 'view' ],
	reviewsEnabled: true,
	baseUrl: `http://localhost${ base }`,
	views: [
		{ key: 'list', label: 'All reviews' },
		{ key: 'ratings', label: 'Ratings by product' },
	],
};
const {
	getReviews,
	getProductRatings,
	lookupProducts,
} = require( '../../../modules/product-reviews/src/lib/api' );
const App = require( '../../../modules/product-reviews/src/App' ).default;

describe( 'Reviews navigation', () => {
	let shell;

	beforeEach( () => {
		jest.clearAllMocks();
		getReviews.mockResolvedValue( { items: [], total: 0, total_pages: 0 } );
		getProductRatings.mockResolvedValue( {
			items: [
				{
					id: 11,
					name: 'Blue Hoodie',
					average_rating: 4.33,
					review_count: 3,
				},
			],
			total: 1,
			total_pages: 1,
		} );
		lookupProducts.mockResolvedValue( [ { id: 11, name: 'Blue Hoodie' } ] );

		shell = document.createElement( 'div' );
		shell.innerHTML = `
			<ul class="storesuite-dashboard-menu">
				<li class="has-submenu is-open">
					<a href="${ base }" class="active">Reviews</a>
					<ul class="submenu">
						<li><a href="${ base }" class="active" data-endpoint="reviews" data-view="list"><span>All reviews</span></a></li>
						<li><a href="${ base }?view=ratings" data-endpoint="reviews" data-view="ratings"><span>Ratings by product</span></a></li>
					</ul>
				</li>
			</ul>
			<h3 class="storesuite-page-main-title">All reviews</h3>`;
		document.body.appendChild( shell );
		window.scrollTo = jest.fn();
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	afterEach( () => {
		shell.remove();
	} );

	const title = () =>
		document.querySelector( '.storesuite-page-main-title' ).textContent;
	const sidebarLink = ( view ) =>
		document.querySelector( `a[data-view="${ view }"]` );

	it( 'opens the list, and goes back to its first page from the sidebar in place', async () => {
		window.history.pushState( {}, '', `${ base }?pg=2` );
		render( <App />, { wrapper: BrowserRouter } );

		expect(
			await screen.findByText( 'No reviews yet' )
		).toBeInTheDocument();
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 2,
			per_page: 20,
		} );

		fireEvent.click(
			screen.getByText( 'All reviews', { selector: 'span' } )
		);

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
			} )
		);
		expect( window.location.search ).toBe( '' );
	} );

	it( 'switches to Ratings by product and back without loading the page', async () => {
		window.history.pushState( {}, '', base );
		render( <App />, { wrapper: BrowserRouter } );
		await screen.findByText( 'No reviews yet' );

		fireEvent.click(
			screen.getByText( 'Ratings by product', { selector: 'span' } )
		);

		expect( await screen.findByText( 'Blue Hoodie' ) ).toBeInTheDocument();
		expect( window.location.search ).toBe( '?view=ratings' );
		expect( title() ).toBe( 'Ratings by product' );
		expect( sidebarLink( 'ratings' ) ).toHaveClass( 'active' );
		expect( sidebarLink( 'list' ) ).not.toHaveClass( 'active' );

		fireEvent.click(
			screen.getByText( 'All reviews', { selector: 'span' } )
		);

		expect(
			await screen.findByText( 'No reviews yet' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe( '' );
		expect( title() ).toBe( 'All reviews' );
		expect( sidebarLink( 'list' ) ).toHaveClass( 'active' );
	} );

	it( 'opens the reviews of a product from the ratings table in place', async () => {
		window.history.pushState( {}, '', `${ base }?view=ratings` );
		render( <App />, { wrapper: BrowserRouter } );

		fireEvent.click(
			await screen.findByRole( 'link', { name: 'Blue Hoodie' } )
		);

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				product_id: 11,
			} )
		);
		expect( window.location.search ).toBe( '?product_id=11' );
		expect( title() ).toBe( 'All reviews' );
		expect( sidebarLink( 'list' ) ).toHaveClass( 'active' );
	} );
} );
