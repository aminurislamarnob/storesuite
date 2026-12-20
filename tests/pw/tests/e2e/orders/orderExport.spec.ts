import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createOrderViaApi, createProductViaApi, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';

/**
 * The Orders list's Export dialog: it builds a CSV file of the orders that
 * match the chosen statuses and dates, and downloads it. The button is shown
 * per role in access/staffRoles.spec.ts.
 */

/** Yesterday, so that the site's time zone makes no difference. */
const YESTERDAY = new Date( Date.now() - 24 * 60 * 60 * 1000 ).toISOString().slice( 0, 10 );

/**
 * Open the Export dialog on the Orders list.
 *
 * @param page The page.
 */
async function openDialog( page: Page ) {
	await page.goto( `${ dashboardPath }/orders/` );
	await page.getByRole( 'button', { name: 'Export', exact: true } ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Export orders to a CSV file' } );
	await expect( dialog ).toBeVisible();

	return dialog;
}

for ( const [ who, storageState ] of [
	[ 'a store owner', MANAGER_STATE ],
	[ 'Shop Manager staff', STAFF_STATES.shopManager ],
] ) {
	test.describe( who, () => {
		test.use( { storageState } );

		test( 'downloads the orders of the chosen status and dates', async ( { page } ) => {
			const api = await apiContext( adminAuth() );
			const run = randomUUID();
			const mug = `Export Mug ${ run }`;
			const orderIds: number[] = [];
			let productId = 0;

			try {
				productId = await createProductViaApi( mug, { sku: `EXP-${ run }` } );
				for ( const [ status, name ] of [
					[ 'failed', 'Older' ],
					[ 'failed', 'Newer' ],
					[ 'cancelled', 'Cancelled' ],
				] ) {
					const response = await api.post( '/wp-json/wc/v3/orders', {
						data: {
							status,
							billing: { first_name: name, last_name: run },
							line_items: [ { product_id: productId, quantity: 2 } ],
						},
					} );
					expect( response.ok(), await response.text() ).toBeTruthy();
					orderIds.push( ( await parseJson< { id: number } >( response ) ).id );
				}

				const dialog = await openDialog( page );
				await dialog.getByLabel( 'Which order statuses should be exported?' ).selectOption( { label: 'Failed' } );
				await dialog.getByLabel( 'Created from' ).fill( YESTERDAY );
				const download = page.waitForEvent( 'download' );
				await dialog.getByRole( 'button', { name: 'Generate CSV' } ).click();
				const file = await download;

				expect( file.suggestedFilename() ).toMatch( /^storesuite-order-export-\d{4}-\d{2}-\d{2}\.csv$/ );
				const [ header, ...rows ] = ( await readFile( await file.path(), 'utf8' ) ).trim().split( '\n' );
				expect( header ).toContain( '"Order ID","Order number",Status' );

				// One row per order, newest first, with its products in one cell.
				const mine = rows.filter( ( row ) => row.includes( run ) );
				expect( mine ).toHaveLength( 2 );
				expect( mine[ 0 ] ).toContain( `${ orderIds[ 1 ] },` );
				expect( mine[ 1 ] ).toContain( `${ orderIds[ 0 ] },` );
				expect( mine[ 0 ] ).toContain( `${ mug } [EXP-${ run }] × 2` );

				// The dialog closes by itself once the download has started.
				await expect( dialog ).toBeHidden();
			} finally {
				for ( const id of orderIds ) {
					await api.delete( `/wp-json/wc/v3/orders/${ id }?force=true` );
				}
				if ( productId ) {
					await api.delete( `/wp-json/wc/v3/products/${ productId }?force=true` );
				}
				await api.dispose();
			}
		} );
	} );
}

test.describe( 'the Export dialog', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'puts only the chosen columns in the file, in the standard order', async ( { page } ) => {
		const dialog = await openDialog( page );
		const columns = dialog.getByLabel( 'Which columns should be exported?' );
		await expect( columns.locator( 'option' ) ).toHaveCount( 40 );

		await columns.selectOption( [ { label: 'Currency' }, { label: 'Order ID' }, { label: 'Billing city' } ] );
		// No order is this old, so the file is built in one step.
		await dialog.getByLabel( 'Created to' ).fill( '2000-01-01' );
		const download = page.waitForEvent( 'download' );
		await dialog.getByRole( 'button', { name: 'Generate CSV' } ).click();

		const content = await readFile( await ( await download ).path(), 'utf8' );
		expect( content.replace( '\uFEFF', '' ).trim() ).toBe( '"Order ID","Billing city",Currency' );
	} );

	test( 'says why an export was refused and stays open until Escape', async ( { page } ) => {
		await page.route( '**/admin-ajax.php', ( route ) =>
			( route.request().postData() ?? '' ).includes( 'action=storesuite_order_export' )
				? route.fulfill( { status: 400, json: { success: false, data: { error: 'Refused for this test.' } } } )
				: route.continue()
		);

		const dialog = await openDialog( page );
		const submit = dialog.getByRole( 'button', { name: 'Generate CSV' } );
		await submit.click();

		await expect( page.getByText( 'Refused for this test.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'OK', exact: true } ).click();
		await expect( dialog ).toBeVisible();
		await expect( submit ).toBeEnabled();
		await expect( submit ).toBeFocused();

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
	} );

	test( 'sends one export at a time, and Escape gives it up', async ( { page } ) => {
		let requests = 0;
		// Never answered.
		await page.route( '**/admin-ajax.php', ( route ) => {
			if ( ! ( route.request().postData() ?? '' ).includes( 'action=storesuite_order_export' ) ) {
				return route.continue();
			}
			requests++;
		} );

		const dialog = await openDialog( page );
		const submit = dialog.getByRole( 'button', { name: 'Generate CSV' } );
		const progress = dialog.getByRole( 'progressbar', { name: 'Export progress' } );
		await expect( progress ).toBeHidden();
		await submit.click();
		await expect( submit ).toBeDisabled();
		await expect( progress ).toBeVisible();
		await page.keyboard.press( 'Enter' );
		await dialog.getByLabel( 'Created from' ).press( 'Enter' );
		expect( requests ).toBe( 1 );

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await page.getByRole( 'button', { name: 'Export', exact: true } ).click();
		await expect( submit ).toBeEnabled();
		await expect( progress ).toBeHidden();
	} );

	test( 'gives focus back to its button when dismissed', async ( { page } ) => {
		const dialog = await openDialog( page );
		const button = page.locator( '[aria-controls="storesuite-order-export-modal"]:visible' );
		await expect( button ).toHaveAttribute( 'aria-expanded', 'true' );

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( button ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( button ).toBeFocused();
	} );
} );

test.describe( 'the bulk action Export', () => {
	test.use( { storageState: MANAGER_STATE } );

	/**
	 * Choose Export in the bulk menu and apply it.
	 *
	 * @param page The page.
	 */
	const applyExport = async ( page: Page ) => {
		await page.getByRole( 'combobox', { name: 'Bulk actions' } ).selectOption( { label: 'Export' } );
		await page.getByRole( 'button', { name: 'Apply', exact: true } ).click();
	};

	test( 'exports exactly the ticked orders, or all of them once the selection is cleared', async ( { page } ) => {
		const orderIds = [
			await createOrderViaApi( 'failed' ),
			await createOrderViaApi( 'failed' ),
			await createOrderViaApi( 'failed' ),
		];
		const ticked = [ orderIds[ 2 ], orderIds[ 0 ] ];
		const dialog = page.getByRole( 'dialog', { name: 'Export orders to a CSV file' } );
		const notice = dialog.getByText( 'Selected orders to export: 2.' );
		const statuses = dialog.getByLabel( 'Which order statuses should be exported?' );
		const row = ( id: number ) => page.locator( `input[name="bulk_order_ids[]"][value="${ id }"]` );

		try {
			await page.goto( `${ dashboardPath }/orders/?order_status=failed` );
			for ( const id of ticked ) {
				await row( id ).check();
			}
			await applyExport( page );

			await expect( notice ).toBeVisible();
			for ( const field of [ statuses, dialog.getByLabel( 'Created from' ), dialog.getByLabel( 'Created to' ) ] ) {
				await expect( field ).toBeDisabled();
			}

			const download = page.waitForEvent( 'download' );
			await dialog.getByRole( 'button', { name: 'Generate CSV' } ).click();
			const rows = ( await readFile( await ( await download ).path(), 'utf8' ) ).trim().split( '\n' ).slice( 1 );
			expect( rows.map( ( line ) => Number( line.split( ',' )[ 0 ] ) ) ).toEqual( ticked );
			await expect( dialog ).toBeHidden();

			await applyExport( page );
			await dialog.getByRole( 'button', { name: 'clear your selection' } ).click();
			await expect( notice ).toBeHidden();
			await expect( statuses ).toBeEnabled();
			await expect( row( ticked[ 0 ] ) ).not.toBeChecked();

			const request = page.waitForRequest( ( sent ) => ( sent.postData() ?? '' ).includes( 'action=storesuite_order_export' ) );
			await dialog.getByRole( 'button', { name: 'Generate CSV' } ).click();
			expect( new URLSearchParams( ( await request ).postData() ?? '' ).has( 'order_ids' ) ).toBe( false );
		} finally {
			const api = await apiContext( adminAuth() );
			for ( const id of orderIds ) {
				await api.delete( `/wp-json/wc/v3/orders/${ id }?force=true` );
			}
			await api.dispose();
		}
	} );

	test( 'asks for at least one order when none is ticked', async ( { page } ) => {
		await page.goto( `${ dashboardPath }/orders/` );
		await applyExport( page );

		await expect( page.getByText( 'Choose at least one order to export.' ) ).toBeVisible();
		await expect( page.getByRole( 'dialog', { name: 'Export orders to a CSV file' } ) ).toBeHidden();
	} );
} );
