import { randomUUID } from 'node:crypto';
import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * Undoing an order bulk status change, from the Orders list's result notice
 * and from the History page. Each test finds its own orders by the last name
 * of their customer.
 */

let customer: string;

test.beforeEach( () => {
	customer = `Undo${ randomUUID().replace( /-/g, '' ) }`;
} );

/** Create an order of the test's customer. */
async function createOrder( status: string ): Promise< number > {
	const api = await apiContext( adminAuth() );
	const response = await api.post( '/wp-json/wc/v3/orders', {
		data: { status, billing: { first_name: 'Api', last_name: customer } },
	} );
	expect( response.ok(), await response.text() ).toBeTruthy();
	const { id } = await parseJson< { id: number } >( response );
	await api.dispose();
	return id;
}

/** The stored status of an order, read through the WooCommerce REST API. */
async function storedStatus( id: number ) {
	const api = await apiContext( adminAuth() );
	const { status } = await parseJson< { status: string } >( await api.get( `/wp-json/wc/v3/orders/${ id }` ) );
	await api.dispose();
	return status;
}

const notice = ( page: Page ) => page.getByRole( 'main' ).getByRole( 'status' );

const orderRow = ( page: Page, id: number ) =>
	listRow( page, page.getByRole( 'link', { name: `#${ id }`, exact: true } ) );

/** Set all the test's orders to Completed from the Orders list. */
async function completeTogether( page: Page ) {
	await page.goto( `${ dashboardPath }/orders/?search_by=${ customer }&search-filter=customers` );
	const main = page.getByRole( 'main' );
	await main.getByRole( 'checkbox', { name: 'Select all' } ).check();
	await main.getByRole( 'combobox', { name: 'Bulk actions' } ).selectOption( 'mark_completed' );
	await main.getByRole( 'button', { name: 'Apply', exact: true } ).click();
	await expect( notice( page ) ).toContainText( 'updated.' );
}

/** Confirm the Undo dialog, which warns of emails and stock, and close its result. */
async function confirmUndo( page: Page, message: string ) {
	const dialog = page.getByRole( 'dialog' ).filter( { hasText: /Undo this edit|reverted/ } );
	await expect( dialog ).toContainText( 'Each order goes back to its old status' );
	await expect( dialog ).toContainText( 'emails and stock changes for that status run again' );
	await dialog.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( dialog ).toContainText( message );
	await Promise.all( [ page.waitForEvent( 'load' ), dialog.getByRole( 'button', { name: 'OK' } ).click() ] );
}

test.describe( 'as a store owner', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'undoes a bulk status change from the result notice', async ( { page } ) => {
		const processing = await createOrder( 'processing' );
		const onHold = await createOrder( 'on-hold' );
		await completeTogether( page );
		await expect( notice( page ) ).toContainText( '2 orders updated.' );
		await expect( orderRow( page, onHold ).locator( 'td[data-title="Status"]' ) ).toHaveText( /completed/i );

		await notice( page ).getByRole( 'button', { name: /^Undo the edit of Order #/ } ).click();
		await confirmUndo( page, '2 changes reverted, 0 skipped.' );

		// Back on the same list, without the notice.
		expect( new URL( page.url() ).searchParams.get( 'search_by' ) ).toBe( customer );
		await expect( orderRow( page, processing ).locator( 'td[data-title="Status"]' ) ).toHaveText( /processing/i );
		await expect( orderRow( page, onHold ).locator( 'td[data-title="Status"]' ) ).toHaveText( /on hold/i );
		await expect( notice( page ) ).toHaveCount( 0 );

		await page.goto( `${ dashboardPath }/order-details/${ onHold }/` );
		await expect( page.getByText( 'Status restored from edit history.' ) ).toBeVisible();
	} );

	test( 'undoes a bulk status change from the History page and keeps a newer status', async ( { page } ) => {
		const untouched = await createOrder( 'processing' );
		const changed = await createOrder( 'processing' );
		await completeTogether( page );
		const api = await apiContext( adminAuth() );
		await api.put( `/wp-json/wc/v3/orders/${ changed }`, { data: { status: 'cancelled' } } );
		await api.dispose();

		await page.goto( `${ dashboardPath }/edit-history/` );
		const entry = listRow( page, page.getByText( 'Bulk status change', { exact: true } ) ).filter( {
			has: page.getByRole( 'link', { name: `Order #${ untouched }`, exact: true, includeHidden: true } ),
		} );
		await entry.getByRole( 'button', { name: 'Undo' } ).click();
		await confirmUndo( page, '1 change reverted, 1 skipped.' );

		await expect( entry.getByText( 'Undone', { exact: true } ) ).toBeVisible();
		await expect( entry.getByRole( 'button', { name: 'Undo' } ) ).toHaveCount( 0 );
		expect( await storedStatus( untouched ) ).toBe( 'processing' );
		expect( await storedStatus( changed ) ).toBe( 'cancelled' );
	} );
} );

test.describe( 'as Order Fulfiller staff, with Orders edit but not refund', () => {
	test.use( { storageState: STAFF_STATES.orderFulfiller } );

	test( 'undoes their own bulk status change', async ( { page } ) => {
		const order = await createOrder( 'processing' );
		await completeTogether( page );

		await notice( page ).getByRole( 'button', { name: /^Undo/ } ).click();
		await confirmUndo( page, '1 change reverted, 0 skipped.' );

		expect( await storedStatus( order ) ).toBe( 'processing' );
	} );

	test( 'is offered no Undo that would refund an order', async ( { page } ) => {
		await createOrder( 'refunded' );
		await completeTogether( page );

		await expect( notice( page ) ).toContainText( '1 order updated.' );
		await expect( notice( page ).getByRole( 'button' ) ).toHaveCount( 0 );
	} );
} );
