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
		expect( await screen.findByText( 'Reply posted.' ) ).toBeInTheDocument();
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
		expect( within( dialog ).getByText( 'Thank you, Ann!' ) ).toBeInTheDocument();
	} );
} );
