/**
 * Product Reviews panel replies: users holding Reply answer a review, edit
 * and delete store replies; users holding Moderate moderate customer
 * replies. Against a mocked REST client.
 */
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BrowserRouter } from 'react-router-dom';

jest.mock( '../../../modules/product-reviews/src/lib/api', () => ( {
	getReviews: jest.fn(),
	getReview: jest.fn(),
	lookupProducts: jest.fn(),
	// The rating summary above the list never loads here.
	getRatingSummary: jest.fn( () => new Promise( () => {} ) ),
	setReviewStatus: jest.fn(),
	createReply: jest.fn(),
	updateReply: jest.fn(),
	deleteReply: jest.fn(),
} ) );

const base = '/dashboard/reviews/';

// The list and the panel read their config on each render.
window.StoreSuiteReviews = {
	perPage: 20,
	can: [ 'view', 'reply' ],
	reviewsEnabled: true,
	baseUrl: `http://localhost${ base }`,
	views: [ { key: 'list', label: 'All reviews' } ],
};
const {
	getReviews,
	getReview,
	setReviewStatus,
	createReply,
	updateReply,
	deleteReply,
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
	status: 'approved',
	verified: false,
	...fields,
} );

const thread = ( fields ) => ( {
	...row( fields ),
	content: 'Warm and soft. Would buy again.',
	replies: [],
	...fields,
} );

const reply = ( fields ) => ( {
	id: 41,
	parent: 31,
	author: 'Sam Staff',
	content: 'Thank you, Ann!',
	date: 'March 5, 2026',
	date_gmt: '2026-03-05T08:00:00+00:00',
	status: 'approved',
	is_store_reply: true,
	...fields,
} );

function open() {
	window.history.pushState( {}, '', base + '?review=31' );
	return render(
		<>
			<ReviewList />
			<Toaster />
		</>,
		{ wrapper: BrowserRouter }
	);
}

async function panel() {
	const dialog = await screen.findByRole( 'dialog', {
		name: 'Review by Ann Lee',
	} );
	await within( dialog ).findByText( 'Warm and soft. Would buy again.' );
	return dialog;
}

describe( 'Replies in the review panel', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		document.body.innerHTML = '';
		window.StoreSuiteReviews.can = [ 'view', 'reply' ];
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
		getReviews.mockResolvedValue( {
			items: [ row() ],
			total: 1,
			total_pages: 1,
		} );
		getReview.mockResolvedValue( thread() );
	} );

	it( 'posts a reply and shows it under the review without a page load', async () => {
		const user = userEvent.setup();
		createReply.mockResolvedValue( thread( { replies: [ reply() ] } ) );
		open();
		const dialog = await panel();

		const box = within( dialog ).getByRole( 'textbox', {
			name: 'Your reply',
		} );
		await user.type( box, 'Thank you, Ann!' );
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Post reply' } )
		);

		expect( createReply ).toHaveBeenCalledWith( 31, 'Thank you, Ann!' );
		const list = await within( dialog ).findByRole( 'list', {
			name: 'Replies',
		} );
		expect(
			within( list ).getByText( 'Thank you, Ann!' )
		).toBeInTheDocument();
		expect( within( list ).getByText( 'Sam Staff' ) ).toBeInTheDocument();
		expect( box ).toHaveValue( '' );
		expect(
			await screen.findByText( 'Reply posted.' )
		).toBeInTheDocument();
		expect( getReview ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the text and says why when a reply is refused', async () => {
		const user = userEvent.setup();
		createReply.mockRejectedValue( {
			code: 'comment_duplicate',
			message: 'Duplicate comment detected.',
		} );
		open();
		const dialog = await panel();

		const box = within( dialog ).getByRole( 'textbox', {
			name: 'Your reply',
		} );
		await user.type( box, 'Thank you, Ann!' );
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Post reply' } )
		);

		expect(
			await within( dialog ).findByRole( 'alert' )
		).toHaveTextContent( 'Duplicate comment detected.' );
		expect( box ).toHaveValue( 'Thank you, Ann!' );
	} );

	it( 'offers no reply box or reply controls without the Reply permission', async () => {
		window.StoreSuiteReviews.can = [ 'view', 'moderate', 'edit', 'delete' ];
		getReview.mockResolvedValue( thread( { replies: [ reply() ] } ) );
		open();
		const dialog = await panel();

		expect(
			within( dialog ).queryByRole( 'textbox', { name: 'Your reply' } )
		).not.toBeInTheDocument();
		const item = within(
			within( dialog ).getByRole( 'list', { name: 'Replies' } )
		).getByRole( 'listitem' );
		expect(
			within( item ).queryByRole( 'button', { name: /Edit/ } )
		).not.toBeInTheDocument();
		expect(
			within( item ).queryByRole( 'button', { name: /Delete/ } )
		).not.toBeInTheDocument();
	} );

	it( 'offers no reply box on a review in Spam or Trash', async () => {
		for ( const status of [ 'spam', 'trash' ] ) {
			getReview.mockResolvedValue( thread( { status } ) );
			const { unmount } = open();
			const dialog = await panel();

			expect(
				within( dialog ).queryByRole( 'textbox', {
					name: 'Your reply',
				} )
			).not.toBeInTheDocument();
			unmount();
		}
	} );

	it( 'edits a store reply in place', async () => {
		const user = userEvent.setup();
		getReview.mockResolvedValue( thread( { replies: [ reply() ] } ) );
		updateReply.mockResolvedValue(
			thread( {
				replies: [ reply( { content: 'Thanks a lot, Ann.' } ) ],
			} )
		);
		open();
		const dialog = await panel();

		await user.click(
			within( dialog ).getByRole( 'button', {
				name: 'Edit the reply by Sam Staff',
			} )
		);
		const box = within( dialog ).getByRole( 'textbox', {
			name: 'Edit reply',
		} );
		expect( box ).toHaveValue( 'Thank you, Ann!' );
		await user.clear( box );
		await user.type( box, 'Thanks a lot, Ann.' );
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Save reply' } )
		);

		expect( updateReply ).toHaveBeenCalledWith( 41, 'Thanks a lot, Ann.' );
		expect(
			await within( dialog ).findByText( 'Thanks a lot, Ann.' )
		).toBeInTheDocument();
		expect(
			within( dialog ).queryByRole( 'textbox', { name: 'Edit reply' } )
		).not.toBeInTheDocument();
		expect(
			await screen.findByText( 'Reply updated.' )
		).toBeInTheDocument();
	} );

	it( 'deletes a store reply after a confirmation', async () => {
		const user = userEvent.setup();
		getReview.mockResolvedValue(
			thread( {
				replies: [
					reply(),
					reply( {
						id: 42,
						author: 'Bo',
						content: 'Me too!',
						is_store_reply: false,
					} ),
				],
			} )
		);
		deleteReply.mockResolvedValue(
			thread( {
				replies: [
					reply( {
						id: 42,
						author: 'Bo',
						content: 'Me too!',
						is_store_reply: false,
					} ),
				],
			} )
		);
		open();
		const dialog = await panel();
		const deleteButton = within( dialog ).getByRole( 'button', {
			name: 'Delete the reply by Sam Staff',
		} );
		expect(
			within( dialog ).queryByRole( 'button', {
				name: 'Delete the reply by Bo',
			} )
		).not.toBeInTheDocument();

		// Cancel leaves the reply alone.
		await user.click( deleteButton );
		await user.click(
			within(
				await screen.findByRole( 'alertdialog', {
					name: 'Delete this reply permanently?',
				} )
			).getByRole( 'button', { name: 'Cancel' } )
		);
		await waitFor( () =>
			expect( screen.queryByRole( 'alertdialog' ) ).toBeNull()
		);
		expect( deleteReply ).not.toHaveBeenCalled();

		await user.click( deleteButton );
		await user.click(
			within( await screen.findByRole( 'alertdialog' ) ).getByRole(
				'button',
				{ name: 'Delete reply' }
			)
		);

		expect( deleteReply ).toHaveBeenCalledWith( 41 );
		await waitFor( () =>
			expect(
				within( dialog ).queryByText( 'Thank you, Ann!' )
			).not.toBeInTheDocument()
		);
		expect( within( dialog ).getByText( 'Me too!' ) ).toBeInTheDocument();
		expect(
			await screen.findByText( 'Reply deleted.' )
		).toBeInTheDocument();
	} );

	it( 'moderates a customer reply like a review', async () => {
		const user = userEvent.setup();
		window.StoreSuiteReviews.can = [ 'view', 'moderate' ];
		const customer = ( fields ) =>
			reply( {
				id: 42,
				author: 'Bo',
				content: 'Buy now!!!',
				status: 'pending',
				is_store_reply: false,
				...fields,
			} );
		getReview.mockResolvedValue(
			thread( { replies: [ reply(), customer() ] } )
		);
		setReviewStatus.mockResolvedValue( {
			id: 42,
			changed: true,
			status: 'spam',
			review: thread( {
				replies: [ reply(), customer( { status: 'spam' } ) ],
			} ),
			pending_count: 0,
		} );
		open();
		const dialog = await panel();
		const [ store, bo ] = within(
			within( dialog ).getByRole( 'list', { name: 'Replies' } )
		).getAllByRole( 'listitem' );

		expect(
			within( store ).queryByRole( 'group', { name: /Moderate/ } )
		).not.toBeInTheDocument();
		const group = within( bo ).getByRole( 'group', {
			name: 'Moderate the reply by Bo',
		} );
		expect(
			within( group )
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ 'Approve', 'Spam', 'Trash' ] );

		await user.click(
			within( group ).getByRole( 'button', { name: 'Spam' } )
		);

		expect( setReviewStatus ).toHaveBeenCalledWith( 42, 'spam' );
		expect(
			await screen.findByText( 'Reply marked as spam.' )
		).toBeInTheDocument();
		// The panel shows the thread as it is now, and the list loads again.
		const boNow = () =>
			within(
				within( dialog ).getByRole( 'list', { name: 'Replies' } )
			).getAllByRole( 'listitem' )[ 1 ];
		await waitFor( () =>
			expect(
				within( boNow() ).getByRole( 'button', { name: 'Restore' } )
			).toBeInTheDocument()
		);
		expect(
			within( boNow() ).getByText( 'Spam', { selector: 'span' } )
		).toBeInTheDocument();
		await waitFor( () => expect( getReviews ).toHaveBeenCalledTimes( 2 ) );
		expect( getReview ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'offers no permanent delete on a customer reply, and nothing without Moderate', async () => {
		window.StoreSuiteReviews.can = [ 'view', 'moderate', 'delete' ];
		getReview.mockResolvedValue(
			thread( {
				replies: [
					reply( {
						id: 42,
						author: 'Bo',
						status: 'spam',
						is_store_reply: false,
					} ),
				],
			} )
		);
		const { unmount } = open();
		let dialog = await panel();

		expect(
			within(
				within( dialog ).getByRole( 'group', {
					name: 'Moderate the reply by Bo',
				} )
			)
				.getAllByRole( 'button' )
				.map( ( button ) => button.textContent )
		).toEqual( [ 'Restore' ] );
		unmount();

		window.StoreSuiteReviews.can = [ 'view', 'reply', 'delete' ];
		open();
		dialog = await panel();
		expect(
			within( dialog ).queryByRole( 'group', {
				name: 'Moderate the reply by Bo',
			} )
		).not.toBeInTheDocument();
	} );

	it( 'leaves a store reply as it was when editing is cancelled', async () => {
		const user = userEvent.setup();
		getReview.mockResolvedValue( thread( { replies: [ reply() ] } ) );
		open();
		const dialog = await panel();

		await user.click(
			within( dialog ).getByRole( 'button', {
				name: 'Edit the reply by Sam Staff',
			} )
		);
		await user.type(
			within( dialog ).getByRole( 'textbox', { name: 'Edit reply' } ),
			' Changed.'
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);

		expect( updateReply ).not.toHaveBeenCalled();
		expect(
			within( dialog ).getByText( 'Thank you, Ann!' )
		).toBeInTheDocument();
	} );

	it( 'leaves the reply form, not the panel, on Escape', async () => {
		const user = userEvent.setup();
		getReview.mockResolvedValue( thread( { replies: [ reply() ] } ) );
		open();
		const dialog = await panel();

		await user.click(
			within( dialog ).getByRole( 'button', {
				name: 'Edit the reply by Sam Staff',
			} )
		);
		await user.type(
			within( dialog ).getByRole( 'textbox', { name: 'Edit reply' } ),
			' Changed.'
		);
		await user.keyboard( '{Escape}' );

		expect( dialog ).toBeInTheDocument();
		expect(
			within( dialog ).queryByRole( 'textbox', { name: 'Edit reply' } )
		).not.toBeInTheDocument();
		expect( updateReply ).not.toHaveBeenCalled();
		expect(
			within( dialog ).getByRole( 'button', {
				name: 'Edit the reply by Sam Staff',
			} )
		).toHaveFocus();
	} );
} );
