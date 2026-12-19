/**
 * Product Reviews list: rows, the empty state, pagination kept in the
 * address and the notice when WooCommerce reviews are off, against a mocked
 * REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	// The rating summary above the list never loads here.
	getRatingSummary: jest.fn( () => new Promise( () => {} ) ),
} ) );

const base = '/dashboard/reviews/';

// The list reads its config on each render.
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
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;

const row = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product: {
		id: 11,
		name: 'Blue Hoodie',
		url: 'https://shop.test/dashboard/edit-product/11',
	},
	rating: 4,
	excerpt: 'Warm and soft.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: true,
	...fields,
} );

// Notices are also spoken through an off-screen live region.
const notice = { ignore: '.a11y-speak-region, script, style' };

const page = ( items, total = items.length, totalPages = 1 ) => ( {
	items,
	total,
	total_pages: totalPages,
} );

function open( search = '' ) {
	window.history.pushState( {}, '', base + search );
	return render( <ReviewList />, { wrapper: BrowserRouter } );
}

describe( 'Reviews list', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		window.StoreSuiteReviews.reviewsEnabled = true;
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	it( 'shows each review with its product, stars, date and status', async () => {
		getReviews.mockResolvedValue(
			page( [
				row(),
				row( {
					id: 32,
					author: 'Bo',
					product: { id: 12, name: 'Cap', url: '' },
					rating: null,
					status: 'approved',
					verified: false,
				} ),
			] )
		);
		open();

		const first = ( await screen.findByText( 'Ann Lee' ) ).closest( 'tr' );
		expect(
			within( first ).getByRole( 'link', { name: 'Blue Hoodie' } )
		).toHaveAttribute(
			'href',
			'https://shop.test/dashboard/edit-product/11'
		);
		expect(
			within( first ).getByRole( 'img', { name: 'Rated 4 out of 5' } )
		).toBeInTheDocument();
		expect(
			within( first ).queryByText( 'Warm and soft.' )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'columnheader', {
				name: 'Review',
				exact: true,
			} )
		).not.toBeInTheDocument();
		expect(
			within( first ).getByText( 'March 4, 2026' )
		).toBeInTheDocument();
		expect( within( first ).getByText( 'Pending' ) ).toBeInTheDocument();
		expect(
			within( first ).getByText( 'Verified owner' )
		).toBeInTheDocument();

		const second = screen.getByText( 'Bo' ).closest( 'tr' );
		expect(
			within( second ).queryByRole( 'link' )
		).not.toBeInTheDocument();
		expect( within( second ).getByText( 'Cap' ) ).toBeInTheDocument();
		expect( within( second ).getByText( 'No rating' ) ).toBeInTheDocument();
		expect( within( second ).getByText( 'Approved' ) ).toBeInTheDocument();
		expect(
			within( second ).queryByText( 'Verified owner' )
		).not.toBeInTheDocument();

		expect( getReviews ).toHaveBeenCalledWith( { page: 1, per_page: 20 } );
	} );

	it( 'says so when there are no reviews', async () => {
		getReviews.mockResolvedValue( page( [] ) );
		open();

		expect(
			await screen.findByText( 'No reviews yet' )
		).toBeInTheDocument();
	} );

	it( 'keeps the page number in the address', async () => {
		const user = userEvent.setup();
		getReviews.mockResolvedValue( page( [ row() ], 45, 3 ) );
		open( '?pg=2' );

		await screen.findByText( 'Ann Lee' );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 2,
			per_page: 20,
		} );

		await user.click( screen.getByRole( 'button', { name: '3' } ) );
		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 3,
				per_page: 20,
			} )
		);
		expect( window.location.search ).toBe( '?pg=3' );

		await user.click( screen.getByRole( 'button', { name: '1' } ) );
		await waitFor( () => expect( window.location.search ).toBe( '' ) );
	} );

	it( 'tells staff when new reviews are switched off in WooCommerce', async () => {
		window.StoreSuiteReviews.reviewsEnabled = false;
		getReviews.mockResolvedValue( page( [ row() ] ) );
		open();

		expect(
			await screen.findByText(
				/New reviews are switched off in WooCommerce/,
				notice
			)
		).toBeInTheDocument();
		expect( await screen.findByText( 'Ann Lee' ) ).toBeInTheDocument();
	} );

	it( 'offers a retry when the list cannot be loaded', async () => {
		const user = userEvent.setup();
		getReviews.mockRejectedValueOnce( new Error( 'Server down' ) );
		getReviews.mockResolvedValueOnce( page( [ row() ] ) );
		open();

		expect(
			await screen.findByText( 'Server down', notice )
		).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Retry' } ) );
		expect( await screen.findByText( 'Ann Lee' ) ).toBeInTheDocument();
	} );
} );
