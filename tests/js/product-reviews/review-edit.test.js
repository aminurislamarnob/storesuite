/**
 * Product Reviews panel: users holding the Edit permission change a review's
 * text and stars from the panel, and the panel and the list row follow the
 * saved review. Against a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getReview: jest.fn(),
	updateReview: jest.fn(),
	// The rating summary above the list never loads here.
	getRatingSummary: jest.fn( () => new Promise( () => {} ) ),
} ) );

const base = '/dashboard/reviews/';

// The list and the panel read their config on each render.
window.StoreSuiteReviews = {
	perPage: 20,
	can: [ 'view', 'edit' ],
	reviewsEnabled: true,
	baseUrl: `http://localhost${ base }`,
	views: [ { key: 'list', label: 'All reviews' } ],
};
const {
	getReviews,
	getReview,
	updateReview,
} = require( '../../../modules/product-reviews/src/lib/api' );
const ReviewList =
	require( '../../../modules/product-reviews/src/views/ReviewList' ).default;

const product = { id: 11, name: 'Blue Hoodie', url: '' };

const row = ( fields ) => ( {
	id: 31,
	author: 'Ann Lee',
	product,
	rating: 2,
	excerpt: 'Lovley hodie.',
	date: 'March 4, 2026',
	date_gmt: '2026-03-04T09:30:00+00:00',
	status: 'pending',
	verified: false,
	...fields,
} );

const thread = ( fields ) => ( {
	...row(),
	content: 'Lovley hodie.',
	replies: [],
	...fields,
} );

function open( search = '?review=31' ) {
	window.history.pushState( {}, '', base + search );
	return render( <ReviewList />, { wrapper: BrowserRouter } );
}

async function panel() {
	const dialog = await screen.findByRole( 'dialog', {
		name: 'Review by Ann Lee',
	} );
	await within( dialog ).findByText( 'Lovley hodie.' );
	return dialog;
}

describe( 'Editing a review', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		window.StoreSuiteReviews.can = [ 'view', 'edit' ];
		// The table watches its width; jsdom has no layout to watch.
		window.ResizeObserver = class {
			observe() {}
			disconnect() {}
		};
		getReviews.mockResolvedValue( {
			items: [ row(), row( { id: 32, author: 'Bo', excerpt: 'Meh.' } ) ],
			total: 2,
			total_pages: 1,
		} );
		getReview.mockResolvedValue( thread() );
	} );

	it( 'offers Edit only to users who hold the Edit permission', async () => {
		window.StoreSuiteReviews.can = [
			'view',
			'moderate',
			'reply',
			'delete',
		];
		const { unmount } = open();

		const withoutEdit = await panel();
		expect(
			within( withoutEdit ).queryByRole( 'button', { name: /edit/i } )
		).not.toBeInTheDocument();
		unmount();

		window.StoreSuiteReviews.can = [ 'view', 'edit' ];
		open();

		const withEdit = await panel();
		expect(
			within( withEdit ).getByRole( 'button', { name: 'Edit review' } )
		).toBeInTheDocument();
	} );

	it( 'saves new text and stars, and the panel and the list row show them', async () => {
		const user = userEvent.setup();
		updateReview.mockResolvedValue(
			thread( {
				rating: 5,
				content: 'Lovely hoodie.\n\nWarm too.',
				excerpt: 'Lovely hoodie. Warm too.',
			} )
		);
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);

		const text = within( dialog ).getByRole( 'textbox', {
			name: 'Review text',
		} );
		expect( text ).toHaveValue( 'Lovley hodie.' );
		const stars = within( dialog ).getByRole( 'group', {
			name: 'Rating',
		} );
		expect(
			within( stars ).getByRole( 'radio', { name: '2 stars' } )
		).toBeChecked();

		await user.clear( text );
		await user.type( text, 'Lovely hoodie.{Enter}{Enter}Warm too.' );
		await user.click(
			within( stars ).getByRole( 'radio', { name: '5 stars' } )
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		);

		expect( updateReview ).toHaveBeenCalledWith( 31, {
			content: 'Lovely hoodie.\n\nWarm too.',
			rating: 5,
		} );

		// The panel shows the saved review, out of the form.
		await waitFor( () =>
			expect(
				within( dialog ).queryByRole( 'textbox' )
			).not.toBeInTheDocument()
		);
		expect(
			within( dialog ).getByText( /Lovely hoodie\.\s+Warm too\./ )
		).toBeInTheDocument();
		expect(
			within( dialog ).getByRole( 'img', { name: 'Rated 5 out of 5' } )
		).toBeInTheDocument();

		// So does its row in the list; the list is not loaded again.
		const listRow = screen
			.getByRole( 'button', { name: 'Ann Lee', hidden: true } )
			.closest( 'tr' );
		expect(
			within( listRow ).getByText( 'Lovely hoodie. Warm too.' )
		).toBeInTheDocument();
		expect(
			within( listRow ).getByRole( 'img', {
				name: 'Rated 5 out of 5',
				hidden: true,
			} )
		).toBeInTheDocument();
		expect( getReviews ).toHaveBeenCalledTimes( 1 );

		const other = screen
			.getByRole( 'button', { name: 'Bo', hidden: true } )
			.closest( 'tr' );
		expect( within( other ).getByText( 'Meh.' ) ).toBeInTheDocument();
	} );

	it( 'refuses empty text with a clear message, without saving', async () => {
		const user = userEvent.setup();
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);
		const text = within( dialog ).getByRole( 'textbox', {
			name: 'Review text',
		} );
		await user.clear( text );
		await user.type( text, '   ' );
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		);

		expect( within( dialog ).getByRole( 'alert' ) ).toHaveTextContent(
			'Write the review text.'
		);
		expect( text ).toHaveAttribute( 'aria-invalid', 'true' );
		expect( updateReview ).not.toHaveBeenCalled();
	} );

	it( 'shows what the server refused and keeps the form open', async () => {
		const user = userEvent.setup();
		updateReview.mockRejectedValue( {
			code: 'storesuite_review_invalid',
			message: 'Choose a rating from 1 to 5 stars.',
			data: { status: 400 },
		} );
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);
		await user.click(
			within( dialog ).getByRole( 'radio', { name: '4 stars' } )
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		);

		expect(
			await within( dialog ).findByRole( 'alert' )
		).toHaveTextContent( 'Choose a rating from 1 to 5 stars.' );
		expect(
			within( dialog ).getByRole( 'radio', { name: '4 stars' } )
		).toBeChecked();
		expect(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		).toBeEnabled();
		// Nothing was saved, so the list row is as it was.
		const listRow = screen
			.getByRole( 'button', { name: 'Ann Lee', hidden: true } )
			.closest( 'tr' );
		expect(
			within( listRow ).getByRole( 'img', {
				name: 'Rated 2 out of 5',
				hidden: true,
			} )
		).toBeInTheDocument();
	} );

	it( 'sends only what changed, so stored markup survives a star change', async () => {
		const user = userEvent.setup();
		updateReview.mockResolvedValue( thread( { rating: 4 } ) );
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);
		await user.click(
			within( dialog ).getByRole( 'radio', { name: '4 stars' } )
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save changes' } )
		);

		expect( updateReview ).toHaveBeenCalledWith( 31, { rating: 4 } );
	} );

	it( 'cancels without saving', async () => {
		const user = userEvent.setup();
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);
		await user.type(
			within( dialog ).getByRole( 'textbox', { name: 'Review text' } ),
			' Edited'
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);

		expect(
			within( dialog ).queryByRole( 'textbox' )
		).not.toBeInTheDocument();
		expect(
			within( dialog ).getByText( 'Lovley hodie.' )
		).toBeInTheDocument();
		expect( updateReview ).not.toHaveBeenCalled();
		// The panel stays open on the review.
		expect( window.location.search ).toBe( '?review=31' );
		// Keyboard users land back on the button they started from.
		expect(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		).toHaveFocus();
	} );

	it( 'leaves the form, not the panel, on Escape', async () => {
		const user = userEvent.setup();
		open();

		const dialog = await panel();
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		);
		await user.type(
			within( dialog ).getByRole( 'textbox', { name: 'Review text' } ),
			' Edited'
		);
		await user.keyboard( '{Escape}' );

		expect(
			within( dialog ).queryByRole( 'textbox' )
		).not.toBeInTheDocument();
		expect( updateReview ).not.toHaveBeenCalled();
		expect( dialog ).toBeInTheDocument();
		expect( window.location.search ).toBe( '?review=31' );
		expect(
			within( dialog ).getByRole( 'button', { name: 'Edit review' } )
		).toHaveFocus();

		// Once out of the form, Escape closes the panel as before.
		await user.keyboard( '{Escape}' );
		await waitFor( () =>
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument()
		);
		expect( window.location.search ).toBe( '' );
	} );
} );
