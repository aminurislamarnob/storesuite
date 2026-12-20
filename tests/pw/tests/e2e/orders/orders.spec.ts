import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';
import { createOrderViaApi } from '../../../utils/apiUtils';

test.use( { storageState: MANAGER_STATE } );

/**
 * Orders seeded by bin/e2e-provision.sh: Alice (processing), Bob
 * (completed), Carol (on-hold, via pos).
 */
test.describe( 'orders list', () => {
	test( 'shows the seeded orders with their customers', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );

		const rows = page.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' );
		expect( await rows.count() ).toBeGreaterThanOrEqual( 3 );

		for ( const name of [ 'Alice', 'Bob', 'Carol' ] ) {
			await expect( rows.filter( { hasText: name } ).first() ).toBeVisible();
		}
	} );

	test( 'status filter narrows the list', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?order_status=completed` );

		const rows = page.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' );

		await expect( rows.filter( { hasText: 'Bob' } ).first() ).toBeVisible();
		await expect( rows.filter( { hasText: 'Alice' } ) ).toHaveCount( 0 );
	} );

	test( 'sales channel filter narrows the list', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/?order_channel=pos` );

		const rows = page.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' );

		await expect( rows.filter( { hasText: 'Carol' } ).first() ).toBeVisible();
		await expect( rows.filter( { hasText: 'Alice' } ) ).toHaveCount( 0 );
	} );

	test( 'Apply requires a selected order and a bulk action', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );

		const apply = page.getByRole( 'button', { name: 'Apply', exact: true } );
		const action = page.locator( '#bulk-action-selector-top' );
		const selectAll = page.getByRole( 'checkbox', { name: 'Select all' } );
		const rows = page.locator( 'input[name="bulk_order_ids[]"]' );

		await expect( apply ).toBeDisabled();
		await selectAll.focus();
		await page.keyboard.press( 'Space' );
		await expect( rows.first() ).toBeChecked();
		await expect( rows.last() ).toBeChecked();
		await expect( apply ).toBeDisabled();

		await action.selectOption( 'mark_completed' );
		await expect( apply ).toBeEnabled();
		await action.selectOption( '-1' );
		await expect( apply ).toBeDisabled();

		await selectAll.uncheck();
		await action.selectOption( 'mark_completed' );
		await expect( apply ).toBeDisabled();
		await rows.first().check();
		await expect( apply ).toBeEnabled();
		await rows.first().uncheck();
		await expect( apply ).toBeDisabled();
	} );

	test( 'bulk action marks an order completed', async ( { page } ) => {
		// Own data: a fresh processing order created through the WC REST API,
		// so this spec stays idempotent across runs.
		const orderId = await createOrderViaApi( 'processing' );

		await page.goto( `${ dashboardPath }/orders/` );

		const row = page
			.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' )
			.filter( { hasText: `#${ orderId }` } );
		await expect( row ).toHaveCount( 1 );

		await row.locator( 'input[name="bulk_order_ids[]"]' ).check();

		// The action select and Apply button live in the toolbar, associated
		// with the POST form through their form="..." attribute.
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'mark_completed' );
		await page.locator( 'button#doaction' ).click();

		// The handler redirects back to the orders list.
		await page.waitForURL( /\/orders\// );
		await expect(
			page
				.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' )
				.filter( { hasText: `#${ orderId }` } )
		).toContainText( /completed/i );
	} );

	test( 'bulk actions report what changed and keep the search', async ( { page } ) => {
		const orderId = await createOrderViaApi( 'processing' );
		const notice = page.getByRole( 'main' ).getByRole( 'status' );
		const row = page
			.locator( '.my-storesuite-tbl tbody tr.storesuite-list-row' )
			.filter( { hasText: `#${ orderId }` } );
		const apply = async ( action: string ) => {
			await row.locator( 'input[name="bulk_order_ids[]"]' ).check();
			await page.locator( '#bulk-action-selector-top' ).selectOption( action );
			await page.locator( 'button#doaction' ).click();
		};
		const expectSearchKept = async () => {
			const params = new URL( page.url() ).searchParams;
			expect( params.get( 'search_by' ) ).toBe( String( orderId ) );
			expect( params.get( 'search-filter' ) ).toBe( 'order_id' );
		};

		await page.goto( `${ dashboardPath }/orders/?search_by=${ orderId }&search-filter=order_id` );
		await expect( row ).toHaveCount( 1 );
		await expect( notice ).toHaveCount( 0 );

		await apply( 'mark_completed' );
		// The Edit History module may add its Undo button to the notice.
		await expect( notice ).toContainText( /^\s*1 order updated\.(\s|$)/ );
		await expect( row ).toContainText( /completed/i );
		await expectSearchKept();

		// The result is for one page load only: it leaves the address once the page has loaded.
		await expect( page ).not.toHaveURL( /[?&]updated=/ );
		await page.reload();
		await expect( row ).toHaveCount( 1 );
		await expect( notice ).toHaveCount( 0 );
		await expectSearchKept();

		// The order already is completed, so the same action changes nothing.
		await apply( 'mark_completed' );
		await expect( notice ).toHaveText( /^\s*1 order skipped\.\s*$/ );
		await expectSearchKept();

		await apply( 'trash' );
		await expect( notice ).toHaveText( /^\s*1 order moved to trash\.\s*$/ );
		await expect( row ).toHaveCount( 0 );
		await expectSearchKept();

		await page.goto( `${ dashboardPath }/orders/` );
		await expect( notice ).toHaveCount( 0 );
	} );
} );
