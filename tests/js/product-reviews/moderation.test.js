/**
 * Product Reviews moderation: approve, unapprove, spam, trash and restore
 * from a row and from the review panel, and bulk changes on selected rows,
 * for users who hold Reviews moderate. After each action the list and its
 * tab counts load again, a toast reports the result and the sidebar badge
 * shows the new pending count. Against a mocked REST client.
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
} ) );

const base = '/dashboard/reviews/';

// The list reads its config on each render.
window.StoreSuiteReviews = {
	perPage: 20,
	can: [ 'view', 'moderate' ],
	reviewsEnabled: true,
	baseUrl: `http://localhost${ base }`,
	views: [ { key: 'list', label: 'All reviews' } ],
};
const {
	getReviews,
	getReview,
	getRatingSummary,
	setReviewStatus,
	bulkReviewStatus,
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

const counts = { all: 2, pending: 1, approved: 1, spam: 0, trash: 0 };

const page = ( items, pageCounts = counts ) => ( {
	items,
	total: items.length,
	total_pages: 1,
	counts: pageCounts,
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
 * The sidebar as the dashboard prints it, with a pending badge.
 *
 * @param {number} pending Reviews waiting for approval.
 */
function sidebar( pending ) {
	const nav = document.createElement( 'nav' );
	nav.innerHTML = `
		<ul class="storesuite-dashboard-menu">
			<li class="has-submenu is-open">
				<a href="${ base }"><span>Reviews</span> <span class="storesuite-menu-count"><span aria-hidden="true">${ pending }</span><span class="screen-reader-text">${ pending } reviews waiting for approval</span></span></a>
				<ul class="submenu"><li><a href="${ base }" data-endpoint="reviews" data-view="list"><span>All reviews</span></a></li></ul>
			</li>
		</ul>`;
	document.body.append( nav );
	return nav;
}

const badgeNumber = () =>
	document.querySelector( '.storesuite-menu-count [aria-hidden]' )
		?.textContent;

/**
 * The names of a row's moderation buttons (icon buttons, named by their
 * label).
 *
 * @param {Element} tableRow Row.
 * @return {string[]} Button names.
 */
function rowActions( tableRow ) {
	const group = within( tableRow ).queryByRole( 'group', {
		name: /Moderate/,
	} );
	return group
		? within( group )
				.getAllByRole( 'button' )
				.map(
					( button ) =>
						button.getAttribute( 'aria-label' ) ||
						button.textContent
				)
		: [];
}

const rowOf = async ( author ) =>
	( await screen.findByRole( 'button', { name: author } ) ).closest( 'tr' );

describe( 'Review moderation', () => {
	beforeAll( () => {
		// Radix Select measures and captures the pointer; jsdom does neither.
		window.HTMLElement.prototype.scrollIntoView = () => {};
		window.HTMLElement.prototype.hasPointerCapture = () => false;
		window.HTMLElement.prototype.releasePointerCapture = () => {};
	} );

	beforeEach( () => {
		jest.clearAllMocks();
		document.body.innerHTML = '';
		window.StoreSuiteReviews.can = [ 'view', 'moderate' ];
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

	it( 'offers the actions that fit each review status', async () => {
		open();

		expect( rowActions( await rowOf( 'Ann Lee' ) ) ).toEqual( [
			'Approve',
			'Spam',
			'Trash',
		] );
		expect( rowActions( await rowOf( 'Bo' ) ) ).toEqual( [
			'Unapprove',
			'Spam',
			'Trash',
		] );
		expect( rowActions( await rowOf( 'Cy' ) ) ).toEqual( [ 'Restore' ] );
		expect( rowActions( await rowOf( 'Di' ) ) ).toEqual( [ 'Restore' ] );
	} );

	it( 'approves a review from its row, then reloads the list, its counts and the badge', async () => {
		const user = userEvent.setup();
		sidebar( 3 );
		setReviewStatus.mockResolvedValue( {
			id: 31,
			changed: true,
			status: 'approved',
			review: thread( { status: 'approved' } ),
			pending_count: 2,
		} );
		open( '?status=pending' );

		const ann = await rowOf( 'Ann Lee' );
		getReviews.mockResolvedValue(
			page( [ row( { id: 32, author: 'Bo' } ) ], {
				...counts,
				pending: 0,
				approved: 2,
			} )
		);
		await user.click(
			within( ann ).getByRole( 'button', { name: 'Approve' } )
		);

		expect( setReviewStatus ).toHaveBeenCalledWith( 31, 'approve' );
		expect(
			await screen.findByText( 'Review approved.' )
		).toBeInTheDocument();
		await waitFor( () =>
			expect(
				screen.queryByRole( 'button', { name: 'Ann Lee' } )
			).toBeNull()
		);
		expect( getReviews ).toHaveBeenCalledTimes( 2 );
		expect( getReviews ).toHaveBeenLastCalledWith( {
			page: 1,
			per_page: 20,
			status: 'pending',
		} );
		expect(
			screen.getByRole( 'tab', { name: /Approved/ } )
		).toHaveTextContent( 'Approved2' );
		expect( badgeNumber() ).toBe( '2' );
		// The rating summary above the list loads again too.
		expect( getRatingSummary ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'says so when a change fails and leaves the list as it was', async () => {
		const user = userEvent.setup();
		sidebar( 3 );
		setReviewStatus.mockRejectedValue( {
			code: 'storesuite_forbidden',
			message: 'Permission denied',
		} );
		open();

		await user.click(
			within( await rowOf( 'Bo' ) ).getByRole( 'button', {
				name: 'Spam',
			} )
		);

		expect( setReviewStatus ).toHaveBeenCalledWith( 32, 'spam' );
		expect(
			await screen.findByText( 'Permission denied' )
		).toBeInTheDocument();
		expect( getReviews ).toHaveBeenCalledTimes( 1 );
		expect( badgeNumber() ).toBe( '3' );
	} );

	it( 'changes the selected reviews together from the bulk menu', async () => {
		const user = userEvent.setup();
		sidebar( 3 );
		bulkReviewStatus.mockResolvedValue( {
			results: [
				{ id: 31, success: true, changed: true, status: 'trash' },
				{ id: 33, success: true, changed: true, status: 'trash' },
			],
			pending_count: 2,
		} );
		open();

		const apply = screen.getByRole( 'button', { name: 'Apply' } );
		await user.click(
			within( await rowOf( 'Ann Lee' ) ).getByRole( 'checkbox', {
				name: 'Select the review by Ann Lee',
			} )
		);
		await user.click(
			within( await rowOf( 'Cy' ) ).getByRole( 'checkbox', {
				name: 'Select the review by Cy',
			} )
		);
		expect( apply ).toBeDisabled();
		expect( window.location.search ).toBe( '' );

		await user.click(
			screen.getByRole( 'combobox', { name: 'Bulk action' } )
		);
		expect(
			screen
				.getAllByRole( 'option' )
				.map( ( option ) => option.textContent )
		).toEqual( [ 'Approve', 'Unapprove', 'Spam', 'Trash' ] );
		await user.click( screen.getByRole( 'option', { name: 'Trash' } ) );
		await user.click( apply );

		expect( bulkReviewStatus ).toHaveBeenCalledWith( [ 31, 33 ], 'trash' );
		expect(
			await screen.findByText( '2 reviews moved to the trash.' )
		).toBeInTheDocument();
		await waitFor( () => expect( getReviews ).toHaveBeenCalledTimes( 2 ) );
		expect( badgeNumber() ).toBe( '2' );
		await waitFor( () =>
			expect(
				screen
					.getAllByRole( 'checkbox' )
					.filter(
						( box ) =>
							box.getAttribute( 'aria-checked' ) !== 'false'
					)
			).toHaveLength( 0 )
		);
	} );

	it( 'selects every review on the page at once', async () => {
		const user = userEvent.setup();
		bulkReviewStatus.mockResolvedValue( { results: [], pending_count: 0 } );
		open();

		await rowOf( 'Ann Lee' );
		await user.click(
			screen.getByRole( 'checkbox', {
				name: 'Select all reviews on this page',
			} )
		);
		await user.click(
			screen.getByRole( 'combobox', { name: 'Bulk action' } )
		);
		await user.click( screen.getByRole( 'option', { name: 'Approve' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Apply' } ) );

		expect( bulkReviewStatus ).toHaveBeenCalledWith(
			[ 31, 32, 33, 34 ],
			'approve'
		);
	} );

	// Reviews delete alone is in delete.test.js: it brings the actions column.
	it( 'offers no moderation, bulk menu or row checkboxes without Reviews moderate', async () => {
		window.StoreSuiteReviews.can = [ 'view', 'reply', 'edit' ];
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		await within( panel ).findByText( 'Warm and soft. Would buy again.' );
		expect(
			within( panel ).queryByRole( 'group', { name: /Moderate/ } )
		).toBeNull();
		expect(
			within( panel ).queryByRole( 'button', { name: 'Approve' } )
		).toBeNull();

		const ann = screen
			.getByRole( 'button', { name: 'Ann Lee', hidden: true } )
			.closest( 'tr' );
		expect( rowActions( ann ) ).toEqual( [] );
		expect(
			screen.queryAllByRole( 'checkbox', { hidden: true } )
		).toHaveLength( 0 );
		expect(
			screen.queryByRole( 'combobox', {
				name: 'Bulk action',
				hidden: true,
			} )
		).toBeNull();
		expect(
			screen.queryByRole( 'columnheader', {
				name: 'Actions',
				hidden: true,
			} )
		).toBeNull();
	} );

	it( 'moderates the review open in the panel', async () => {
		const user = userEvent.setup();
		sidebar( 3 );
		setReviewStatus.mockResolvedValue( {
			id: 31,
			changed: true,
			status: 'spam',
			review: thread( { status: 'spam' } ),
			pending_count: 2,
		} );
		open( '?review=31' );

		const panel = await screen.findByRole( 'dialog', {
			name: 'Review by Ann Lee',
		} );
		const group = await within( panel ).findByRole( 'group', {
			name: 'Moderate the review by Ann Lee',
		} );
		expect(
			within( group )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ 'Approve', 'Spam', 'Trash' ] );

		await user.click(
			within( group ).getByRole( 'button', { name: 'Spam' } )
		);

		expect( setReviewStatus ).toHaveBeenCalledWith( 31, 'spam' );
		expect(
			await screen.findByText( 'Review marked as spam.' )
		).toBeInTheDocument();
		// The panel shows the review as it is now, and stays open.
		await waitFor( () =>
			expect(
				within( panel ).getByRole( 'button', { name: 'Restore' } )
			).toBeInTheDocument()
		);
		expect( within( panel ).getByText( 'Spam' ) ).toBeInTheDocument();
		expect( getReview ).toHaveBeenCalledTimes( 1 );
		expect( window.location.search ).toBe( '?review=31' );
		await waitFor( () => expect( getReviews ).toHaveBeenCalledTimes( 2 ) );
		expect( badgeNumber() ).toBe( '2' );
	} );

	it( 'names each review a bulk change failed on', async () => {
		const user = userEvent.setup();
		bulkReviewStatus.mockResolvedValue( {
			results: [
				{ id: 31, success: true, changed: true, status: 'approved' },
				{
					id: 32,
					success: false,
					code: 'storesuite_review_not_found',
					message: 'This review does not exist.',
				},
			],
			pending_count: 0,
		} );
		open();

		await user.click(
			within( await rowOf( 'Ann Lee' ) ).getByRole( 'checkbox' )
		);
		await user.click(
			within( await rowOf( 'Bo' ) ).getByRole( 'checkbox' )
		);
		await user.click(
			screen.getByRole( 'combobox', { name: 'Bulk action' } )
		);
		await user.click( screen.getByRole( 'option', { name: 'Approve' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Apply' } ) );

		expect(
			await screen.findByText( '1 review approved.' )
		).toBeInTheDocument();
		expect(
			await screen.findByText( '1 review could not be changed.' )
		).toBeInTheDocument();
		expect(
			screen.getByText( 'Bo: This review does not exist.' )
		).toBeInTheDocument();
	} );
} );
