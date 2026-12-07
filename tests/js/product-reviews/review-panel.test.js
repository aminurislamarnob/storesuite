/**
 * Product Reviews panel: clicking a row opens the review with its replies on
 * the same page, the open review lives in the address as `review`, and
 * closing it leaves the list as it was. Against a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getReview: jest.fn(),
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
	getReview,
} = require( '../../../modules/product-reviews/src/lib/api' );
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;

const product = {
	id: 11,
	name: 'Blue Hoodie',
	url: 'https://shop.test/dashboard/edit-product/11',
};

const row = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product,
	rating: 4,
	excerpt: 'Warm and soft.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: true,
	...fields,
} );

const thread = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product,
	rating: 4,
	content: 'Warm and soft. Would buy again.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: true,
	replies: [],
	...fields,
} );

const page = ( items, total = items.length, totalPages = 1 ) => ( {
	items,
	total,
	total_pages: totalPages,
} );

function open( search = '' ) {
	window.history.pushState( {}, '', base + search );
	return render( <ReviewList />, { wrapper: BrowserRouter } );
}

describe( 'Review panel', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
		getReviews.mockResolvedValue(
			page( [ row(), row( { id: 32, author: 'Bo' } ) ], 45, 3 )
		);
		getReview.mockResolvedValue( thread() );
	} );

	it( 'opens the review clicked in the list on the same page', async () => {
		const user = userEvent.setup();
		open( '?pg=2' );

		const first = ( await screen.findByText( 'Ann Lee' ) ).closest( 'tr' );
		await user.click( within( first ).getByText( 'March 4, 2026' ) );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		expect(
			await within( panel ).findByText(
				'Warm and soft. Would buy again.'
			)
		).toBeInTheDocument();
		expect( getReview ).toHaveBeenCalledWith( 31 );
		expect( window.location.search ).toBe( '?pg=2&review=31' );

		// The list stays where it was: same page, not loaded again.
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
		expect( screen.getByText( 'Bo' ) ).toBeInTheDocument();
	} );

	it( 'opens the review from the reviewer button, for keyboard users', async () => {
		const user = userEvent.setup();
		open();

		await user.click( await screen.findByRole( 'button', { name: 'Bo' } ) );

		expect( window.location.search ).toBe( '?review=32' );
		expect( getReview ).toHaveBeenCalledWith( 32 );
	} );

	it( 'does not open the review when the product link in its row is followed', async () => {
		const user = userEvent.setup();
		open();

		const first = ( await screen.findByText( 'Ann Lee' ) ).closest( 'tr' );
		// jsdom cannot navigate; keep the link click on this page.
		first.addEventListener( 'click', ( event ) => event.preventDefault() );
		await user.click(
			within( first ).getByRole( 'link', { name: 'Blue Hoodie' } )
		);

		expect( window.location.search ).toBe( '' );
		expect( getReview ).not.toHaveBeenCalled();
	} );

	it( 'shows the stars, reviewer, date, status, verified owner mark and product link', async () => {
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		expect(
			await within( panel ).findByRole( 'img', {
				name: 'Rated 4 out of 5',
			} )
		).toBeInTheDocument();
		expect( within( panel ).getByText( 'Pending' ) ).toBeInTheDocument();
		expect(
			within( panel ).getByText( 'Verified owner' )
		).toBeInTheDocument();
		expect( within( panel ).getByText( 'March 4, 2026' ) ).toHaveAttribute(
			'datetime',
			'2026-03-04T09:30:00+00:00'
		);
		expect(
			within( panel ).getByRole( 'link', { name: 'Blue Hoodie' } )
		).toHaveAttribute(
			'href',
			'https://shop.test/dashboard/edit-product/11'
		);

		// The list loads behind the panel, its row marked as the open one.
		const other = ( await screen.findByText( 'Bo' ) ).closest( 'tr' );
		expect( other ).not.toHaveClass( 'is-open' );
		expect(
			screen
				.getByRole( 'button', { name: 'Ann Lee', hidden: true } )
				.closest( 'tr' )
		).toHaveClass( 'is-open' );
		expect( getReviews ).toHaveBeenCalledWith( { page: 1, per_page: 20 } );
	} );

	it( 'names the product without a link for users who may not edit products', async () => {
		getReview.mockResolvedValue(
			thread( {
				product: { id: 11, name: 'Blue Hoodie', url: '' },
				verified: false,
				rating: null,
				status: 'approved',
			} )
		);
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		expect(
			await within( panel ).findByText( 'Blue Hoodie' )
		).toBeInTheDocument();
		expect( within( panel ).queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect(
			within( panel ).queryByText( 'Verified owner' )
		).not.toBeInTheDocument();
		expect( within( panel ).getByText( 'No rating' ) ).toBeInTheDocument();
		expect( within( panel ).getByText( 'Approved' ) ).toBeInTheDocument();
	} );

	it( 'lists the replies in order, marking store and customer replies', async () => {
		getReview.mockResolvedValue(
			thread( {
				status: 'approved',
				replies: [
					{
						id: 41,
						parent: 31,
						author: 'Shop Team',
						content: 'Thank you, Ann!',
						date: 'March 5, 2026',
						date_gmt: '2026-03-05T08:00:00+00:00',
						status: 'approved',
						is_store_reply: true,
					},
					{
						id: 42,
						parent: 41,
						author: 'Bo',
						content: 'Buy now!!!',
						date: 'March 6, 2026',
						date_gmt: '2026-03-06T08:00:00+00:00',
						status: 'spam',
						is_store_reply: false,
					},
				],
			} )
		);
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		const list = within( panel ).getByRole( 'list', { name: 'Replies' } );
		const replies = within( list ).getAllByRole( 'listitem' );
		expect( replies ).toHaveLength( 2 );

		const [ store, customer ] = replies;
		expect( within( store ).getByText( 'Shop Team' ) ).toBeInTheDocument();
		expect(
			within( store ).getByText( 'Store reply' )
		).toBeInTheDocument();
		expect(
			within( store ).getByText( 'Thank you, Ann!' )
		).toBeInTheDocument();
		expect( within( store ).getByText( 'March 5, 2026' ) ).toHaveAttribute(
			'datetime',
			'2026-03-05T08:00:00+00:00'
		);
		expect( within( store ).getByText( 'Approved' ) ).toBeInTheDocument();

		expect( within( customer ).getByText( 'Bo' ) ).toBeInTheDocument();
		expect(
			within( customer ).getByText( 'Customer reply' )
		).toBeInTheDocument();
		expect(
			within( customer ).getByText( 'Buy now!!!' )
		).toBeInTheDocument();
		expect(
			within( customer ).getByText( 'March 6, 2026' )
		).toBeInTheDocument();
		expect( within( customer ).getByText( 'Spam' ) ).toBeInTheDocument();
	} );

	it( 'closes back to the same list page, keeping the other args', async () => {
		const user = userEvent.setup();
		open( '?pg=2&view=list&review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		await screen.findByText( 'Bo' );
		await user.click(
			within( panel ).getByRole( 'button', { name: 'Close' } )
		);

		await waitFor( () =>
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument()
		);
		// The list args follow the others, in a fixed order (lib/listState).
		expect( window.location.search ).toBe( '?view=list&pg=2' );
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
		expect( screen.getByText( 'Bo' ) ).toBeInTheDocument();
	} );

	it( 'closes on Escape and returns focus to the review button', async () => {
		const user = userEvent.setup();
		open( '?pg=2' );
		const trigger = await screen.findByRole( 'button', {
			name: 'Ann Lee',
		} );
		await user.click( trigger );

		await screen.findByRole( 'dialog', { name: 'Review by Ann Lee' } );
		await user.keyboard( '{Escape}' );

		await waitFor( () =>
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument()
		);
		expect( window.location.search ).toBe( '?pg=2' );
		await waitFor( () => expect( trigger ).toHaveFocus() );
	} );

	it( 'says so clearly when the address names a review that does not exist', async () => {
		getReview.mockRejectedValue( {
			code: 'storesuite_review_not_found',
			message:
				'This review does not exist, or it is not a product review.',
			data: { status: 404 },
		} );
		open( '?review=999' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review not found',
		} );
		expect(
			await within( panel ).findByText(
				/This review does not exist, or it is not a product review/
			)
		).toBeInTheDocument();
		expect(
			within( panel ).queryByRole( 'list', { name: 'Replies' } )
		).not.toBeInTheDocument();
		expect(
			within( panel ).queryByRole( 'button', { name: 'Retry' } )
		).not.toBeInTheDocument();
		// The list is still there behind it.
		expect( await screen.findByText( 'Bo' ) ).toBeInTheDocument();
	} );

	it( 'offers a retry when the review cannot be loaded', async () => {
		const user = userEvent.setup();
		getReview.mockRejectedValueOnce( new Error( 'Server down' ) );
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', { name: 'Review' } );
		expect(
			await within( panel ).findByText( 'Server down', {
				ignore: '.a11y-speak-region, script, style',
			} )
		).toBeInTheDocument();
		await user.click(
			within( panel ).getByRole( 'button', { name: 'Retry' } )
		);

		expect(
			await screen.findByRole( 'dialog', { name: 'Review by Ann Lee' } )
		).toBeInTheDocument();
		expect( getReview ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'says so when a review has no replies', async () => {
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		expect(
			await within( panel ).findByText( 'No replies yet.' )
		).toBeInTheDocument();
	} );
} );
