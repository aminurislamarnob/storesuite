/**
 * Product Reviews rating summary above the list: the average, the number of
 * approved reviews, the stars and the pending count, store-wide or for the
 * product the list is filtered by, against a mocked REST client.
 */
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getRatingSummary: jest.fn(),
	lookupProducts: jest.fn(),
	getReview: jest.fn(),
	updateReview: jest.fn(),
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
	getRatingSummary,
	lookupProducts,
	getReview,
	updateReview,
} = require( '../../../modules/product-reviews/src/lib/api' );
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;

const row = {
	id: 31,
	author: 'Ann Lee',
	product: { id: 11, name: 'Blue Hoodie', url: '' },
	rating: 4,
	excerpt: 'Warm and soft.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'approved',
	verified: false,
};

const page = {
	items: [ row ],
	total: 1,
	total_pages: 1,
	counts: { all: 1, pending: 0, approved: 1, spam: 0, trash: 0 },
};

const summary = ( fields ) => ( {
	product: null,
	total: 12,
	average: 4.33,
	stars: { 5: 7, 4: 3, 3: 1, 2: 0, 1: 1 },
	pending: 3,
	...fields,
} );

function open( search = '' ) {
	window.history.pushState( {}, '', base + search );
	return render( <ReviewList />, { wrapper: BrowserRouter } );
}

// The star rows of the summary, as their text.
function starRows( region ) {
	return within(
		within( region ).getByRole( 'list', { name: 'Reviews by stars' } )
	)
		.getAllByRole( 'listitem' )
		.map( ( item ) => item.textContent );
}

describe( 'Rating summary', () => {
	beforeEach( () => {
		jest.resetAllMocks();
		window.StoreSuiteReviews.can = [ 'view' ];
		getReviews.mockResolvedValue( page );
		getRatingSummary.mockResolvedValue( summary() );
		lookupProducts.mockResolvedValue( [] );
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	it( 'shows how the store is rated, with the reviews waiting for approval apart', async () => {
		open();

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
		} );
		expect(
			await within( region ).findByText( '4.3' )
		).toBeInTheDocument();
		expect(
			within( region ).getByText( 'Store rating' )
		).toBeInTheDocument();
		expect(
			within( region ).getByText( '12 approved reviews' )
		).toBeInTheDocument();
		expect( starRows( region ) ).toEqual( [
			'5 stars7',
			'4 stars3',
			'3 stars1',
			'2 stars0',
			'1 star1',
		] );
		expect(
			within( region ).getByText( '3 reviews waiting for approval' )
		).toBeInTheDocument();
		expect( getRatingSummary ).toHaveBeenCalledWith( {} );
	} );

	it( 'shows the numbers of the product the list is filtered by', async () => {
		const user = userEvent.setup();
		lookupProducts.mockResolvedValue( [ { id: 11, name: 'Blue Hoodie' } ] );
		getRatingSummary.mockImplementation( ( params ) =>
			Promise.resolve(
				params.product_id === 11
					? summary( {
							product: { id: 11, name: 'Blue Hoodie' },
							total: 2,
							average: 4.5,
							stars: { 5: 1, 4: 1, 3: 0, 2: 0, 1: 0 },
							pending: 1,
						} )
					: summary()
			)
		);
		open( '?product_id=11' );

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
		} );
		expect(
			await within( region ).findByText( 'Ratings for Blue Hoodie' )
		).toBeInTheDocument();
		expect( within( region ).getByText( '4.5' ) ).toBeInTheDocument();
		expect(
			within( region ).getByText( '2 approved reviews' )
		).toBeInTheDocument();
		expect( starRows( region ) ).toEqual( [
			'5 stars1',
			'4 stars1',
			'3 stars0',
			'2 stars0',
			'1 star0',
		] );
		expect(
			within( region ).getByText( '1 review waiting for approval' )
		).toBeInTheDocument();
		expect( getRatingSummary ).toHaveBeenCalledWith( { product_id: 11 } );

		await user.click(
			await screen.findByRole( 'button', {
				name: 'Clear product filter',
			} )
		);

		expect(
			await within( region ).findByText( 'Store rating' )
		).toBeInTheDocument();
		expect(
			within( region ).getByText( '12 approved reviews' )
		).toBeInTheDocument();
		expect( getRatingSummary ).toHaveBeenLastCalledWith( {} );
	} );

	it( 'says there are no ratings yet when no review is approved', async () => {
		getRatingSummary.mockResolvedValue(
			summary( {
				total: 0,
				average: 0,
				stars: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 },
				pending: 2,
			} )
		);
		open();

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
		} );
		expect(
			await within( region ).findByText( 'No ratings yet' )
		).toBeInTheDocument();
		expect( within( region ).queryByText( '0.0' ) ).not.toBeInTheDocument();
		expect(
			within( region ).getByText( '0 approved reviews' )
		).toBeInTheDocument();
		expect( starRows( region ) ).toEqual( [
			'5 stars0',
			'4 stars0',
			'3 stars0',
			'2 stars0',
			'1 star0',
		] );
		expect(
			within( region ).getByText( '2 reviews waiting for approval' )
		).toBeInTheDocument();
	} );

	it( 'loads again whenever the list loads again', async () => {
		const user = userEvent.setup();
		getReviews.mockRejectedValueOnce( new Error( 'Server down' ) );
		getRatingSummary.mockResolvedValueOnce( summary() );
		getRatingSummary.mockResolvedValueOnce(
			summary( { total: 13, pending: 2 } )
		);
		open();

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
		} );
		await within( region ).findByText( '12 approved reviews' );

		await user.click(
			await screen.findByRole( 'button', { name: 'Retry' } )
		);

		expect(
			await within( region ).findByText( '13 approved reviews' )
		).toBeInTheDocument();
		expect(
			within( region ).getByText( '2 reviews waiting for approval' )
		).toBeInTheDocument();
		expect( getRatingSummary ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'loads again after a review is edited in the panel', async () => {
		const user = userEvent.setup();
		window.StoreSuiteReviews.can = [ 'view', 'edit' ];
		getReview.mockResolvedValue( {
			...row,
			content: 'Warm and soft.',
			replies: [],
		} );
		updateReview.mockResolvedValue( {
			...row,
			rating: 5,
			content: 'Warm and soft.',
			replies: [],
		} );
		getRatingSummary.mockResolvedValueOnce( summary() );
		getRatingSummary.mockResolvedValueOnce(
			summary( {
				average: 4.42,
				stars: { 5: 8, 4: 2, 3: 1, 2: 0, 1: 1 },
			} )
		);
		open( '?review=31' );

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
			hidden: true,
		} );
		await within( region ).findByText( '4.3' );

		const dialog = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		await user.click(
			await within( dialog ).findByRole( 'button', {
				name: 'Edit review',
			} )
		);
		await user.click(
			within(
				within( dialog ).getByRole( 'group', { name: 'Rating' } )
			).getByRole( 'radio', { name: '5 stars' } )
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		);

		expect(
			await within( region ).findByText( '4.4' )
		).toBeInTheDocument();
		expect( getRatingSummary ).toHaveBeenCalledTimes( 2 );
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the list when the summary cannot be loaded, with a way to try again', async () => {
		const user = userEvent.setup();
		getRatingSummary.mockRejectedValueOnce( new Error( 'Server down' ) );
		open();

		const region = await screen.findByRole( 'region', {
			name: 'Rating summary',
		} );
		expect(
			await within( region ).findByText(
				'The rating summary could not be loaded.'
			)
		).toBeInTheDocument();
		expect( await screen.findByText( 'Ann Lee' ) ).toBeInTheDocument();

		await user.click(
			within( region ).getByRole( 'button', { name: 'Try again' } )
		);

		expect(
			await within( region ).findByText( '12 approved reviews' )
		).toBeInTheDocument();
		expect(
			within( region ).queryByText(
				'The rating summary could not be loaded.'
			)
		).not.toBeInTheDocument();
	} );
} );
