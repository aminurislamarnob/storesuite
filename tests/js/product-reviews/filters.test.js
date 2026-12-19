/**
 * Product Reviews list filters: status tabs with counts, the star rating,
 * the product and the text search, all kept in the address, against a
 * mocked REST client.
 */
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	lookupProducts: jest.fn(),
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
	lookupProducts,
} = require( '../../../modules/product-reviews/src/lib/api' );
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;

const row = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product: { id: 11, name: 'Blue Hoodie', url: '' },
	rating: 1,
	excerpt: 'Seams split.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: false,
	...fields,
} );

const counts = {
	all: 12,
	pending: 3,
	approved: 9,
	spam: 1,
	trash: 0,
};

const page = ( items, total = items.length, totalPages = 1 ) => ( {
	items,
	total,
	total_pages: totalPages,
	counts,
} );

function open( search = '' ) {
	window.history.pushState( {}, '', base + search );
	return render( <ReviewList />, { wrapper: BrowserRouter } );
}

describe( 'Reviews list filters', () => {
	beforeAll( () => {
		// Radix Select measures and captures the pointer; jsdom does neither.
		window.HTMLElement.prototype.scrollIntoView = () => {};
		window.HTMLElement.prototype.hasPointerCapture = () => false;
		window.HTMLElement.prototype.releasePointerCapture = () => {};
	} );

	beforeEach( () => {
		jest.clearAllMocks();
		getReviews.mockResolvedValue( page( [ row() ], 45, 3 ) );
		lookupProducts.mockResolvedValue( [] );
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
	} );

	it( 'loads the list the address names', async () => {
		lookupProducts.mockResolvedValue( [ { id: 11, name: 'Blue Hoodie' } ] );
		open( '?status=pending&rating=1&product_id=11&q=seams&pg=2' );

		await screen.findByText( 'Ann Lee' );
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 2,
			per_page: 20,
			status: 'pending',
			rating: 1,
			product_id: 11,
			search: 'seams',
		} );
		expect(
			screen.getByRole( 'tab', { name: /Pending/ } )
		).toHaveAttribute( 'aria-selected', 'true' );
		expect(
			screen.getByRole( 'combobox', { name: 'Filter by rating' } )
		).toHaveTextContent( '1 star' );
		expect(
			screen.getByRole( 'searchbox', { name: 'Search reviews' } )
		).toHaveValue( 'seams' );
		await waitFor( () =>
			expect(
				screen.getByRole( 'combobox', { name: 'Filter by product' } )
			).toHaveValue( 'Blue Hoodie' )
		);
		expect( lookupProducts ).toHaveBeenCalledWith( { include: [ 11 ] } );
	} );

	it( 'shows a status tab with its count for each status', async () => {
		open();

		const tabs = await screen.findAllByRole( 'tab' );
		await waitFor( () =>
			expect( tabs.map( ( tab ) => tab.textContent ) ).toEqual( [
				'All12',
				'Pending3',
				'Approved9',
				'Spam1',
				'Trash0',
			] )
		);
		expect( screen.getByRole( 'tab', { name: /All/ } ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
	} );

	it( 'switches the status tab back to page 1', async () => {
		const user = userEvent.setup();
		open( '?pg=3&rating=2' );
		await screen.findByText( 'Ann Lee' );

		await user.click( screen.getByRole( 'tab', { name: /Spam/ } ) );

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				status: 'spam',
				rating: 2,
			} )
		);
		expect( window.location.search ).toBe( '?status=spam&rating=2' );
		expect( screen.getByRole( 'tab', { name: /Spam/ } ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
	} );

	it( 'filters by star rating', async () => {
		const user = userEvent.setup();
		open( '?pg=2' );
		await screen.findByText( 'Ann Lee' );

		await user.click(
			screen.getByRole( 'combobox', { name: 'Filter by rating' } )
		);
		expect(
			screen
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [
			'All ratings',
			'5 stars',
			'4 stars',
			'3 stars',
			'2 stars',
			'1 star',
		] );
		await user.click( screen.getByRole( 'option', { name: '1 star' } ) );

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				rating: 1,
			} )
		);
		expect( window.location.search ).toBe( '?rating=1' );
	} );

	it( 'searches a moment after typing stops', async () => {
		const user = userEvent.setup();
		open( '?status=pending&pg=2' );
		await screen.findByText( 'Ann Lee' );

		await user.type(
			screen.getByRole( 'searchbox', { name: 'Search reviews' } ),
			'zip'
		);

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				status: 'pending',
				search: 'zip',
			} )
		);
		expect( window.location.search ).toBe( '?status=pending&q=zip' );
		expect(
			getReviews.mock.calls.filter( ( [ args ] ) => args.search )
		).toHaveLength( 1 );
	} );

	it( 'filters by a product picked from the lookup', async () => {
		const user = userEvent.setup();
		lookupProducts.mockImplementation( ( { search } ) =>
			Promise.resolve(
				search === 'hood'
					? [
							{ id: 11, name: 'Blue Hoodie' },
							{ id: 14, name: 'Green Hoodie' },
						]
					: []
			)
		);
		open( '?pg=2' );
		await screen.findByText( 'Ann Lee' );

		const box = screen.getByRole( 'combobox', {
			name: 'Filter by product',
		} );
		await user.type( box, 'hood' );
		await user.click(
			await screen.findByRole( 'option', { name: 'Green Hoodie' } )
		);

		expect( lookupProducts ).toHaveBeenCalledWith( { search: 'hood' } );
		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				product_id: 14,
			} )
		);
		expect( window.location.search ).toBe( '?product_id=14' );
		expect( box ).toHaveValue( 'Green Hoodie' );
		expect( lookupProducts ).not.toHaveBeenCalledWith( {
			include: [ 14 ],
		} );

		await user.click(
			screen.getByRole( 'button', { name: 'Clear product filter' } )
		);
		await waitFor( () => expect( window.location.search ).toBe( '' ) );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 1,
			per_page: 20,
		} );
		expect( box ).toHaveValue( '' );
	} );

	it( 'picks a product with the keyboard', async () => {
		const user = userEvent.setup();
		lookupProducts.mockResolvedValue( [
			{ id: 11, name: 'Blue Hoodie' },
			{ id: 14, name: 'Green Hoodie' },
		] );
		open();
		await screen.findByText( 'Ann Lee' );

		const box = screen.getByRole( 'combobox', {
			name: 'Filter by product',
		} );
		await user.type( box, 'h' );
		await screen.findByRole( 'option', { name: 'Blue Hoodie' } );
		await user.keyboard( '{ArrowDown}{ArrowDown}{Enter}' );

		await waitFor( () =>
			expect( window.location.search ).toBe( '?product_id=14' )
		);
	} );

	it( 'shows the empty state when a filter matches nothing, with a way back', async () => {
		const user = userEvent.setup();
		getReviews.mockResolvedValue( {
			items: [],
			total: 0,
			total_pages: 0,
			counts: { all: 0, pending: 0, approved: 0, spam: 0, trash: 0 },
		} );
		open( '?status=spam&rating=3&q=nothing' );

		expect(
			await screen.findByText( 'No reviews match these filters' )
		).toBeInTheDocument();
		expect(
			screen.queryByText( 'No reviews yet' )
		).not.toBeInTheDocument();

		await user.click(
			screen.getByRole( 'button', { name: 'Clear filters' } )
		);

		await waitFor( () => expect( window.location.search ).toBe( '' ) );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 1,
			per_page: 20,
		} );
		expect(
			screen.getByRole( 'searchbox', { name: 'Search reviews' } )
		).toHaveValue( '' );
		expect(
			await screen.findByText( 'No reviews yet' )
		).toBeInTheDocument();
	} );

	it( 'goes back to the previous filters with the back button', async () => {
		const user = userEvent.setup();
		open( '?rating=4' );
		await screen.findByText( 'Ann Lee' );

		await user.click( screen.getByRole( 'tab', { name: /Pending/ } ) );
		await waitFor( () =>
			expect( window.location.search ).toBe( '?status=pending&rating=4' )
		);

		await act( async () => {
			window.history.back();
			await new Promise( ( resolve ) =>
				window.addEventListener( 'popstate', resolve, { once: true } )
			);
		} );

		await waitFor( () =>
			expect( getReviews ).toHaveBeenLastCalledWith( {
				page: 1,
				per_page: 20,
				rating: 4,
			} )
		);
		expect( screen.getByRole( 'tab', { name: /All/ } ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		expect(
			within(
				screen.getByRole( 'combobox', { name: 'Filter by rating' } )
			).getByText( '4 stars' )
		).toBeInTheDocument();
	} );

	it( 'ignores filter values it does not know', async () => {
		open( '?status=hold&rating=9&product_id=abc' );

		await screen.findByText( 'Ann Lee' );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 1,
			per_page: 20,
		} );
		expect( screen.getByRole( 'tab', { name: /All/ } ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
	} );
} );
