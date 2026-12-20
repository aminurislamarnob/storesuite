import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';

/**
 * The Orders filter drawer's creation date range and payment method.
 *
 * Orders are created through the WooCommerce REST API, which dates them now,
 * so the date checks work from each order's own creation day.
 */

type SeededOrder = { id: number; day: string };

async function createOrder( paymentMethod: string ): Promise< SeededOrder > {
	const api = await apiContext( adminAuth() );
	const response = await api.post( '/wp-json/wc/v3/orders', {
		data: {
			status: 'processing',
			payment_method: paymentMethod,
			billing: { first_name: 'Filter', last_name: 'Seeded' },
		},
	} );

	if ( ! response.ok() ) {
		throw new Error( `Order creation failed: ${ response.status() } ${ await response.text() }` );
	}

	const order = await parseJson< { id: number; date_created: string } >( response );
	await api.dispose();

	return { id: order.id, day: order.date_created.slice( 0, 10 ) };
}

/** The day `days` after a YYYY-MM-DD day. */
function shiftDay( day: string, days: number ): string {
	const date = new Date( `${ day }T00:00:00Z` );
	date.setUTCDate( date.getUTCDate() + days );
	return date.toISOString().slice( 0, 10 );
}

const orderLink = ( page: Page, order: SeededOrder ) =>
	page.getByRole( 'link', { name: `#${ order.id }`, exact: true } );

async function openDrawer( page: Page ) {
	await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
	const drawer = page.getByRole( 'dialog', { name: 'Filter Orders', exact: true } );
	await expect( drawer ).toBeVisible();
	return drawer;
}

test.describe( 'order filters', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'the payment method filter combines with the status filter', async ( { page } ) => {
		const cod = await createOrder( 'cod' );
		const bacs = await createOrder( 'bacs' );
		await page.goto( `${ dashboardPath }/orders/` );
		await expect( orderLink( page, bacs ) ).toBeVisible();

		let drawer = await openDrawer( page );
		await drawer.getByLabel( 'Payment Method' ).selectOption( 'cod' );
		await drawer.getByLabel( 'Order Status' ).selectOption( 'processing' );
		await drawer.getByRole( 'button', { name: 'Apply Filters' } ).click();

		await expect( page ).toHaveURL(
			( url ) =>
				url.searchParams.get( 'payment_method' ) === 'cod' &&
				url.searchParams.get( 'order_status' ) === 'processing'
		);
		await expect( orderLink( page, cod ) ).toBeVisible();
		await expect( orderLink( page, bacs ) ).toHaveCount( 0 );

		drawer = await openDrawer( page );
		await expect( drawer.getByLabel( 'Payment Method' ) ).toHaveValue( 'cod' );
		await drawer.getByRole( 'link', { name: 'Reset' } ).click();
		await expect( page ).toHaveURL( ( url ) => ! url.searchParams.has( 'payment_method' ) );
		await expect( orderLink( page, bacs ) ).toBeVisible();
	} );

	test( 'either end of the date range narrows the list', async ( { page } ) => {
		const order = await createOrder( 'cod' );
		await page.goto( `${ dashboardPath }/orders/` );

		let drawer = await openDrawer( page );
		await expect( drawer.locator( 'select[name="m"]' ) ).toHaveCount( 0 );
		await drawer.getByLabel( 'Created from' ).fill( order.day );
		await drawer.getByRole( 'button', { name: 'Apply Filters' } ).click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'date_from' ) === order.day );
		await expect( orderLink( page, order ) ).toBeVisible();

		const dayBefore = shiftDay( order.day, -1 );
		drawer = await openDrawer( page );
		await expect( drawer.getByLabel( 'Created from' ) ).toHaveValue( order.day );
		await drawer.getByLabel( 'Created from' ).fill( '' );
		await drawer.getByLabel( 'Created to' ).fill( dayBefore );
		await drawer.getByRole( 'button', { name: 'Apply Filters' } ).click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'date_to' ) === dayBefore );
		await expect( orderLink( page, order ) ).toHaveCount( 0 );
	} );

	test( 'the drawer keeps the search', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?search_by=Alice&search-filter=customers` );

		const drawer = await openDrawer( page );
		await drawer.getByLabel( 'Created from' ).fill( '2020-01-01' );
		await drawer.getByRole( 'button', { name: 'Apply Filters' } ).click();

		await expect( page ).toHaveURL(
			( url ) =>
				url.searchParams.get( 'search_by' ) === 'Alice' &&
				url.searchParams.get( 'search-filter' ) === 'customers' &&
				url.searchParams.get( 'date_from' ) === '2020-01-01'
		);
		await expect( page.getByRole( 'textbox', { name: 'Search Order' } ) ).toHaveValue( 'Alice' );
	} );

	test( 'an old month link opens the list with that month as its date range', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?m=202002` );

		await expect( page ).toHaveURL( /\/orders\/\?m=202002$/ );
		await expect( page.getByText( 'No order found!' ) ).toBeVisible();
		const drawer = await openDrawer( page );
		await expect( drawer.getByLabel( 'Created from' ) ).toHaveValue( '2020-02-01' );
		await expect( drawer.getByLabel( 'Created to' ) ).toHaveValue( '2020-02-29' );
	} );

	test( 'an invalid date and an unknown payment method are ignored', async ( { page } ) => {
		const order = await createOrder( 'cod' );
		await page.goto( `${ dashboardPath }/orders/?date_from=2026-02-30&payment_method=not-a-gateway` );

		await expect( orderLink( page, order ) ).toBeVisible();
		const drawer = await openDrawer( page );
		await expect( drawer.getByLabel( 'Created from' ) ).toHaveValue( '' );
		await expect( drawer.getByLabel( 'Payment Method' ) ).toHaveValue( '' );
	} );
} );

test.describe( 'order filters for staff with Orders view only', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'the date range and payment method filters work', async ( { page } ) => {
		const cod = await createOrder( 'cod' );
		const bacs = await createOrder( 'bacs' );
		await page.goto( `${ dashboardPath }/orders/` );

		const drawer = await openDrawer( page );
		await drawer.getByLabel( 'Created from' ).fill( cod.day );
		await drawer.getByLabel( 'Payment Method' ).selectOption( 'cod' );
		await drawer.getByRole( 'button', { name: 'Apply Filters' } ).click();

		await expect( orderLink( page, cod ) ).toBeVisible();
		await expect( orderLink( page, bacs ) ).toHaveCount( 0 );
	} );
} );
