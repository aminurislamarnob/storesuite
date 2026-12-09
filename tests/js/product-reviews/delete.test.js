/**
 * Product Reviews permanent delete: a review in Spam or Trash offers "Delete
 * permanently" to users who hold Reviews delete, with or without Reviews
 * moderate, and is deleted only after a confirmation. Against a mocked REST
 * client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getReview: jest.fn(),
	lookupProducts: jest.fn(),
	getRatingSummary: jest.fn( () => new Promise( () => {} ) ),
	setReviewStatus: jest.fn(),
	bulkReviewStatus: jest.fn(),
	deleteReview: jest.fn(),
} ) );

const base = '/dashboard/reviews/';

// The list reads its config on each render.
window.StoreSuiteReviews = {
	perPage: 20,
	can: [ 'view', 'moderate', 'delete' ],
	reviewsEnabled: true,
	baseUrl: `http://localhost${ base }`,
	views: [ { key: 'list', label: 'All reviews' } ],
};
const {
	getReviews,
	getReview,
	deleteReview,
} = require( '../../../modules/product-reviews/src/lib/api' );
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;
const {
	Toaster,
} = require( '../../../modules/product-reviews/src/components/ui/sonner' );

const product = { id: 11, name: 'Blue Hoodie', url: '' };

const row = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product,
	rating: 4,
	excerpt: 'Warm and soft.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: false,
	...fields,
} );

const thread = ( fields ) => ( {
	...row( fields ),
	content: 'Warm and soft. Would buy again.',
	replies: [],
	...fields,
} );

const counts = { all: 2, pending: 1, approved: 1, spam: 1, trash: 1 };

const page = ( items ) => ( {
	items,
	total: items.length,
	total_pages: 1,
	counts,
} );

function open( search = '' ) {
	window.history.pushState( {}, '', base + search );
	return render(
		<>
			<ReviewList />
			<Toaster />
		</>,
		{ wrapper: BrowserRouter }
	);
}

/**
 * The actions in a row's dropdown, including while the panel is open.
 *
 * @param {Element} tableRow Row.
 * @return {string[]} Button names.
 */
function rowActions( tableRow ) {
	const menu = within( tableRow ).queryByRole( 'list', { hidden: true } );
	return menu
		? within( menu )
				.getAllByRole( 'button', { hidden: true } )
				.map( ( button ) => button.textContent )
		: [];
}

const rowOf = async ( author ) =>
	( await screen.findByRole( 'button', { name: author } ) ).closest( 'tr' );

describe( 'Deleting a review permanently', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		document.body.innerHTML = '';
		window.StoreSuiteReviews.can = [ 'view', 'moderate', 'delete' ];
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
		// Sonner reads the colour scheme.
		window.matchMedia = () => ( {
			matches: false,
			addEventListener() {},
			removeEventListener() {},
			addListener() {},
			removeListener() {},
		} );
		getReviews.mockResolvedValue(
			page( [
				row(),
				row( { id: 32, author: 'Bo', status: 'approved' } ),
				row( { id: 33, author: 'Cy', status: 'spam' } ),
				row( { id: 34, author: 'Di', status: 'trash' } ),
			] )
		);
		getReview.mockResolvedValue( thread() );
	} );

	it( 'is offered on reviews in Spam or Trash to users who hold Delete', async () => {
		open();

		expect( rowActions( await rowOf( 'Ann Lee' ) ) ).toEqual( [
			'View',
			'Approve',
			'Spam',
			'Trash',
		] );
		expect( rowActions( await rowOf( 'Bo' ) ) ).toEqual( [
			'View',
			'Unapprove',
			'Spam',
			'Trash',
		] );
		expect( rowActions( await rowOf( 'Cy' ) ) ).toEqual( [
			'View',
			'Restore',
			'Delete permanently',
		] );
		expect( rowActions( await rowOf( 'Di' ) ) ).toEqual( [
			'View',
			'Restore',
			'Delete permanently',
		] );
	} );

	it( 'is offered without Reviews moderate, which alone brings the status changes and the bulk menu', async () => {
		window.StoreSuiteReviews.can = [ 'view', 'delete' ];
		getReview.mockResolvedValue( thread( { id: 33, status: 'spam' } ) );
		open( '?review=33' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		await within( panel ).findByText( 'Warm and soft. Would buy again.' );
		expect(
			within( panel )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toContain( 'Delete permanently' );
		expect(
			within( panel ).queryByRole( 'button', { name: 'Restore' } )
		).toBeNull();

		const rowNamed = ( author ) =>
			screen
				.getByRole( 'button', { name: author, hidden: true } )
				.closest( 'tr' );
		expect( rowActions( rowNamed( 'Ann Lee' ) ) ).toEqual( [ 'View' ] );
		expect( rowActions( rowNamed( 'Bo' ) ) ).toEqual( [ 'View' ] );
		expect( rowActions( rowNamed( 'Cy' ) ) ).toEqual( [
			'View',
			'Delete permanently',
		] );
		expect(
			screen.queryAllByRole( 'checkbox', { hidden: true } )
		).toHaveLength( 0 );
		expect(
			screen.queryByRole( 'combobox', {
				name: 'Bulk action',
				hidden: true,
			} )
		).toBeNull();
	} );

	it( 'asks for a confirmation, then deletes the review and reloads the list', async () => {
		const user = userEvent.setup();
		deleteReview.mockResolvedValue( {
			id: 33,
			deleted: true,
			pending_count: 1,
		} );
		open( '?status=spam' );

		const cy = await rowOf( 'Cy' );
		const actions = within( cy ).getByRole( 'button', {
			name: 'Actions for Cy',
		} );
		await user.click( actions );
		await user.click(
			within( cy ).getByRole( 'button', { name: 'Delete permanently' } )
		);

		const confirm = await screen.findByRole( 'alertdialog', {
			name: 'Delete this review permanently?',
		} );
		expect( confirm ).toHaveTextContent(
			'The review by Cy and every reply under it will be deleted. This cannot be undone.'
		);
		expect( deleteReview ).not.toHaveBeenCalled();

		await user.click(
			within( confirm ).getByRole( 'button', { name: 'Cancel' } )
		);
		await waitFor( () =>
			expect( screen.queryByRole( 'alertdialog' ) ).toBeNull()
		);
		expect( deleteReview ).not.toHaveBeenCalled();

		await waitFor( () => expect( actions ).toHaveFocus() );
		await user.click( actions );
		await user.click(
			within( cy ).getByRole( 'button', { name: 'Delete permanently' } )
		);
		getReviews.mockResolvedValue(
			page( [ row( { id: 34, author: 'Di', status: 'spam' } ) ] )
		);
		await user.click(
			within( await screen.findByRole( 'alertdialog' ) ).getByRole(
				'button',
				{ name: 'Delete permanently' }
			)
		);

		expect( deleteReview ).toHaveBeenCalledTimes( 1 );
		expect( deleteReview ).toHaveBeenCalledWith( 33 );
		expect(
			await screen.findByText( 'Review deleted permanently.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect( screen.queryByRole( 'button', { name: 'Cy' } ) ).toBeNull()
		);
		expect( getReviews ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'says so when the delete fails and leaves the list as it was', async () => {
		const user = userEvent.setup();
		deleteReview.mockRejectedValue( {
			code: 'storesuite_forbidden',
			message: 'Permission denied',
		} );
		open();

		const di = within( await rowOf( 'Di' ) );
		await user.click(
			di.getByRole( 'button', { name: 'Actions for Di' } )
		);
		await user.click(
			di.getByRole( 'button', {
				name: 'Delete permanently',
			} )
		);
		await user.click(
			within( await screen.findByRole( 'alertdialog' ) ).getByRole(
				'button',
				{ name: 'Delete permanently' }
			)
		);

		expect( deleteReview ).toHaveBeenCalledWith( 34 );
		expect(
			await screen.findByText( 'Permission denied' )
		).toBeInTheDocument();
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
		expect(
			screen.getByRole( 'button', { name: 'Di' } )
		).toBeInTheDocument();
	} );

	it( 'closes the panel of the review it deleted', async () => {
		const user = userEvent.setup();
		getReview.mockResolvedValue(
			thread( { id: 33, author: 'Cy', status: 'spam' } )
		);
		deleteReview.mockResolvedValue( {
			id: 33,
			deleted: true,
			pending_count: 1,
		} );
		open( '?status=spam&review=33' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Cy',
		} );
		await user.click(
			await within( panel ).findByRole( 'button', {
				name: 'Delete permanently',
			} )
		);
		getReviews.mockResolvedValue( page( [] ) );
		await user.click(
			within(
				await screen.findByRole( 'alertdialog', {
					name: 'Delete this review permanently?',
				} )
			).getByRole( 'button', { name: 'Delete permanently' } )
		);

		expect( deleteReview ).toHaveBeenCalledWith( 33 );
		expect(
			await screen.findByText( 'Review deleted permanently.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect( screen.queryByRole( 'dialog' ) ).toBeNull()
		);
		expect( window.location.search ).toBe( '?status=spam' );
		await waitFor( () => expect( getReviews ).toHaveBeenCalledTimes( 2 ) );
		expect( getReview ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'is not offered without Reviews delete', async () => {
		window.StoreSuiteReviews.can = [ 'view', 'moderate', 'edit', 'reply' ];
		getReview.mockResolvedValue( thread( { id: 34, status: 'trash' } ) );
		open( '?review=34' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		await within( panel ).findByRole( 'button', { name: 'Restore' } );
		expect(
			within( panel ).queryByText( 'Delete permanently' )
		).toBeNull();
		const di = screen
			.getByRole( 'button', { name: 'Di', hidden: true } )
			.closest( 'tr' );
		expect( rowActions( di ) ).toEqual( [ 'View', 'Restore' ] );
	} );
} );
