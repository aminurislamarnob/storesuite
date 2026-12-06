/**
 * Ratings by product: the table of products with reviews, its sort and page
 * kept in the address, and the link from a product to its reviews, against
 * a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getProductRatings: jest.fn(),
} ) );

const base = '/dashboard/reviews/';

// The view reads its config on each render.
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
	getProductRatings,
} = require( '../../../modules/product-reviews/src/lib/api' );
const RatingsByProduct =
	require( '../../../modules/product-reviews/src/views/RatingsByProduct' ).default;

// Notices are also spoken through an off-screen live region.
const notice = { ignore: '.a11y-speak-region, script, style' };

const page = ( items, total = items.length, totalPages = 1 ) => ( {
	items,
	total,
	total_pages: totalPages,
} );

const HOODIE = {
	id: 11,
	name: 'Blue Hoodie',
	average_rating: 4.33,
	review_count: 3,
};
const CAP = { id: 12, name: 'Cap', average_rating: 5, review_count: 1 };

function open( search = '?view=ratings' ) {
	window.history.pushState( {}, '', base + search );
	return render( <RatingsByProduct />, { wrapper: BrowserRouter } );
}

const request = ( args = {} ) => ( {
	page: 1,
	per_page: 20,
	orderby: 'review_count',
	order: 'desc',
	...args,
} );

describe( 'Ratings by product', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	it( 'lists each product with its average rating and review count, most reviews first', async () => {
		getProductRatings.mockResolvedValue( page( [ HOODIE, CAP ] ) );
		open();

		const hoodie = ( await screen.findByText( 'Blue Hoodie' ) ).closest(
			'tr'
		);
		expect( within( hoodie ).getByText( '4.33' ) ).toBeInTheDocument();
		expect( within( hoodie ).getByText( '3' ) ).toBeInTheDocument();

		const cap = screen.getByText( 'Cap' ).closest( 'tr' );
		expect( within( cap ).getByText( '5.00' ) ).toBeInTheDocument();
		expect( within( cap ).getByText( '1' ) ).toBeInTheDocument();

		expect( getProductRatings ).toHaveBeenCalledWith( request() );
		expect(
			screen.getByRole( 'columnheader', { name: /Reviews/ } )
		).toHaveAttribute( 'aria-sort', 'descending' );
		expect(
			screen.getByRole( 'columnheader', { name: /Average rating/ } )
		).not.toHaveAttribute( 'aria-sort' );
	} );

	it( 'links each product to the reviews list filtered to it', async () => {
		getProductRatings.mockResolvedValue( page( [ HOODIE ] ) );
		open();

		expect(
			await screen.findByRole( 'link', { name: 'Blue Hoodie' } )
		).toHaveAttribute( 'href', `http://localhost${ base }?product_id=11` );
	} );

	it( 'sorts by average rating both ways and by fewest reviews, keeping the sort in the address', async () => {
		const user = userEvent.setup();
		getProductRatings.mockResolvedValue( page( [ HOODIE, CAP ] ) );
		open();
		await screen.findByText( 'Blue Hoodie' );

		await user.click(
			screen.getByRole( 'button', { name: /Average rating/ } )
		);
		await waitFor( () =>
			expect( getProductRatings ).toHaveBeenLastCalledWith(
				request( { orderby: 'average_rating', order: 'desc' } )
			)
		);
		expect( window.location.search ).toBe( '?view=ratings&sort=rating' );
		expect(
			screen.getByRole( 'columnheader', { name: /Average rating/ } )
		).toHaveAttribute( 'aria-sort', 'descending' );

		await user.click(
			screen.getByRole( 'button', { name: /Average rating/ } )
		);
		await waitFor( () =>
			expect( getProductRatings ).toHaveBeenLastCalledWith(
				request( { orderby: 'average_rating', order: 'asc' } )
			)
		);
		expect( window.location.search ).toBe(
			'?view=ratings&sort=rating&dir=asc'
		);
		expect(
			screen.getByRole( 'columnheader', { name: /Average rating/ } )
		).toHaveAttribute( 'aria-sort', 'ascending' );

		// Back to the review count: most reviews first, then fewest.
		await user.click( screen.getByRole( 'button', { name: /Reviews/ } ) );
		await waitFor( () =>
			expect( window.location.search ).toBe( '?view=ratings' )
		);
		await user.click( screen.getByRole( 'button', { name: /Reviews/ } ) );
		await waitFor( () =>
			expect( getProductRatings ).toHaveBeenLastCalledWith(
				request( { order: 'asc' } )
			)
		);
		expect( window.location.search ).toBe( '?view=ratings&dir=asc' );
	} );

	it( 'reads the sort and page from the address', async () => {
		getProductRatings.mockResolvedValue( page( [ CAP ], 45, 3 ) );
		open( '?view=ratings&sort=rating&dir=asc&pg=2' );

		await screen.findByText( 'Cap' );
		expect( getProductRatings ).toHaveBeenLastCalledWith(
			request( { page: 2, orderby: 'average_rating', order: 'asc' } )
		);
	} );

	it( 'keeps the page number in the address, and starts again from page 1 on a new sort', async () => {
		const user = userEvent.setup();
		getProductRatings.mockResolvedValue( page( [ HOODIE ], 45, 3 ) );
		open();
		await screen.findByText( 'Blue Hoodie' );

		await user.click( screen.getByRole( 'button', { name: '3' } ) );
		await waitFor( () =>
			expect( getProductRatings ).toHaveBeenLastCalledWith(
				request( { page: 3 } )
			)
		);
		expect( window.location.search ).toBe( '?view=ratings&pg=3' );

		await user.click(
			screen.getByRole( 'button', { name: /Average rating/ } )
		);
		await waitFor( () =>
			expect( window.location.search ).toBe( '?view=ratings&sort=rating' )
		);
	} );

	it( 'says so when no product has a review yet', async () => {
		getProductRatings.mockResolvedValue( page( [] ) );
		open();

		expect(
			await screen.findByText( 'No ratings yet' )
		).toBeInTheDocument();
	} );

	it( 'offers a retry when the table cannot be loaded', async () => {
		const user = userEvent.setup();
		getProductRatings.mockRejectedValueOnce( new Error( 'Server down' ) );
		getProductRatings.mockResolvedValueOnce( page( [ HOODIE ] ) );
		open();

		expect(
			await screen.findByText( 'Server down', notice )
		).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Retry' } ) );
		expect( await screen.findByText( 'Blue Hoodie' ) ).toBeInTheDocument();
	} );
} );
