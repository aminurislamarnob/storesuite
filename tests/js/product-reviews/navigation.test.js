/**
 * Reviews app: the sidebar's All reviews link opens the list in place,
 * against a mocked REST client.
 */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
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
	views: [ { key: 'list', label: 'All reviews' } ],
};
const {
	getReviews,
} = require( '../../../modules/product-reviews/src/lib/api' );
const App = require( '../../../modules/product-reviews/src/App' ).default;

describe( 'Reviews navigation', () => {
	let shell;

	beforeEach( () => {
		jest.clearAllMocks();
		getReviews.mockResolvedValue( { items: [], total: 0, total_pages: 0 } );

		shell = document.createElement( 'div' );
		shell.innerHTML = `
			<ul class="storesuite-dashboard-menu">
				<li class="has-submenu is-open">
					<a href="${ base }" class="active">Reviews</a>
					<ul class="submenu">
						<li><a href="${ base }" class="active" data-endpoint="reviews" data-view="list"><span>All reviews</span></a></li>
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
} );
