import { randomUUID } from 'node:crypto';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';
import { ReviewsPage } from './reviewsPage';

/**
 * The Reviews page end to end (Product Reviews module): open the list,
 * filter it, open a review, approve it, reply to it, and see the rating
 * summary and the Team activity log follow. bin/e2e-provision.sh seeds the
 * reviews (`seed.reviews`); the spec puts the pending one back to pending
 * first and deletes its own reply afterwards, so it can run again.
 */

const { product, pending } = seed.reviews;

type Review = {
	id: number;
	status: string;
	replies?: { id: number; content: string }[];
};

test.use( { storageState: MANAGER_STATE } );

let reviewId = 0;
const replyText = `Thank you, Petra. We have sent you a replacement. (${ randomUUID() })`;

test.beforeAll( async () => {
	const api = await apiContext( adminAuth() );
	const list = await api.get( '/wp-json/storesuite/v1/reviews', { params: { search: pending.email } } );
	expect( list.ok(), await list.text() ).toBeTruthy();
	const { items } = await parseJson< { items: Review[] } >( list );
	expect( items, 'bin/e2e-provision.sh seeds the pending review' ).toHaveLength( 1 );

	reviewId = items[ 0 ].id;
	// An earlier run approved it.
	if ( items[ 0 ].status !== 'pending' ) {
		const reset = await api.post( `/wp-json/storesuite/v1/reviews/${ reviewId }/status`, {
			data: { action: 'unapprove' },
		} );
		expect( reset.ok(), await reset.text() ).toBeTruthy();
	}
	await api.dispose();
} );

test.afterAll( async () => {
	if ( ! reviewId ) {
		return;
	}
	const api = await apiContext( adminAuth() );
	const review = await parseJson< Review >( await api.get( `/wp-json/storesuite/v1/reviews/${ reviewId }` ) );
	for ( const reply of review.replies ?? [] ) {
		if ( reply.content === replyText ) {
			await api.delete( `/wp-json/storesuite/v1/reviews/replies/${ reply.id }` );
		}
	}
	await api.dispose();
} );

test( 'approving and replying to a pending review updates the list, the rating summary and the activity log', async ( { page } ) => {
	const reviews = new ReviewsPage( page );

	await test.step( 'open the reviews list', async () => {
		await reviews.goto();
		await expect( reviews.table ).toBeVisible();
		await expect( reviews.summary.getByRole( 'heading', { name: 'Store rating' } ) ).toBeVisible();
	} );

	await test.step( 'filter it to the pending reviews of one product', async () => {
		await reviews.filterByProduct( product );
		await expect( page ).toHaveURL( /[?&]product_id=\d+/ );
		await expect( reviews.summary.getByRole( 'heading', { name: `Ratings for ${ product }` } ) ).toBeVisible();
		await expect( reviews.summary ).toContainText( '4.5' );
		await expect( reviews.summary ).toContainText( '2 approved reviews' );
		await expect( reviews.summary ).toContainText( '1 review waiting for approval' );
		await expect( reviews.starCount( 2 ) ).toHaveText( '0' );

		await reviews.tab( 'Pending' ).click();
		await expect( page ).toHaveURL( /[?&]status=pending/ );
		await expect( reviews.rows() ).toHaveCount( 1 );
		await expect( reviews.row( pending.author ) ).toContainText( product );
	} );

	const panel = await test.step( 'open the review', async () => {
		const opened = await reviews.openReview( pending.author );
		await expect( page ).toHaveURL( new RegExp( `[?&]review=${ reviewId }` ) );
		await expect( opened ).toContainText( pending.content );
		await expect( opened.getByText( 'Pending', { exact: true } ) ).toBeVisible();
		return opened;
	} );

	await test.step( 'approve it', async () => {
		await reviews.moderate( pending.author, 'Approve' );
		await expect( reviews.toast( 'Review approved.' ) ).toBeVisible();
		await expect( panel.getByText( 'Approved', { exact: true } ) ).toBeVisible();
	} );

	await test.step( 'post a reply', async () => {
		await reviews.reply( pending.author, replyText );
		await expect( reviews.toast( 'Reply posted.' ) ).toBeVisible();
		await expect( panel.getByRole( 'list', { name: 'Replies' } ) ).toContainText( replyText );
		await expect( panel.getByRole( 'textbox', { name: 'Your reply' } ) ).toHaveValue( '' );
	} );

	await test.step( 'see the rating summary and the list follow', async () => {
		await reviews.closePanel( pending.author );
		await expect( page ).not.toHaveURL( /[?&]review=/ );
		await expect( reviews.summary ).toContainText( '3.7' );
		await expect( reviews.summary ).toContainText( '3 approved reviews' );
		await expect( reviews.summary ).toContainText( '0 reviews waiting for approval' );
		await expect( reviews.starCount( 2 ) ).toHaveText( '1' );
		// The Pending tab no longer holds the approved review.
		await expect( reviews.rows() ).toHaveCount( 0 );
		await expect( page.getByText( 'No reviews match these filters' ) ).toBeVisible();
	} );

	await test.step( 'find the approval in the Team activity log, filtered by action', async () => {
		await page.goto( `${ dashboardPath }/employees/?view=activity&action=review.approve` );
		await expect( page.getByRole( 'combobox', { name: 'Filter by action' } ) ).toHaveValue( 'review.approve' );
		const entry = page
			.getByRole( 'row' )
			.filter( { hasText: `approved the review by ${ pending.author } on "${ product }"` } )
			.first();
		await expect( entry ).toBeVisible();
		await expect( entry ).toContainText( 'Review approved' );
	} );
} );
