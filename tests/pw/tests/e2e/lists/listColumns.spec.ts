import { test, expect } from '../../../utils/test';
import { STAFF_STATES } from '../../../utils/authStates';
import { isPluginActive } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';
import { columnsSaved, openList, showAllColumns } from './columnsMenu';

/**
 * The "Columns" menu on the Orders, Coupons, Categories, Tags and Brands
 * lists, for Read Only staff. How the menu itself behaves is covered on the
 * Products list in columnManager.spec.ts.
 */
test.use( { storageState: STAFF_STATES.readOnly } );

/**
 * Each list's columns in table order, the one that is always shown, the one
 * the test hides (`cell` is its label on the phone cards) and a row that is
 * always there.
 */
const lists = [
	{
		endpoint: 'orders',
		columns: [ 'Order', 'Status', 'Order Total', 'Total Items', 'Customer', 'Billing Phone', 'Date' ],
		locked: 'Order',
		hide: 'Order Total',
		cell: 'Total',
		query: '?order_status=processing',
		row: seed.orderCustomer,
	},
	{
		endpoint: 'coupons',
		columns: [ 'Code', 'Type', 'Amount', 'Description', 'Usage / Limit', 'Expiry Date', 'Status' ],
		locked: 'Code',
		hide: 'Amount',
		cell: 'Amount',
		query: `?search_by=${ seed.coupon }`,
		row: seed.coupon,
	},
	{
		endpoint: 'categories',
		columns: [ 'Image', 'Name', 'Description', 'Parent', 'Slug', 'Count' ],
		locked: 'Name',
		hide: 'Slug',
		cell: 'Slug',
		query: '?search_by=Uncategorized',
		row: 'Uncategorized',
	},
	// The seeded site may have no tag or brand, so only the headers are checked.
	{
		endpoint: 'tags',
		columns: [ 'Name', 'Description', 'Slug', 'Count' ],
		locked: 'Name',
		hide: 'Slug',
		cell: 'Slug',
		query: '',
		row: '',
	},
	{
		endpoint: 'brands',
		columns: [ 'Image', 'Name', 'Description', 'Parent', 'Slug', 'Count' ],
		locked: 'Name',
		hide: 'Parent',
		cell: 'Parent',
		query: '',
		row: '',
	},
];

let hasTracking = false;

test.beforeAll( async () => {
	hasTracking = await isPluginActive( 'woo-advanced-shipment-tracking' );
} );

for ( const { endpoint, columns, locked, hide, cell, query, row } of lists ) {
	test.describe( `the ${ endpoint } list`, () => {
		test.afterEach( async ( { page } ) => {
			await showAllColumns( page, endpoint );
		} );

		test( `hides its own columns and keeps ${ locked }`, async ( { page } ) => {
			const list = await openList( page, endpoint, query );

			await list.button.click();
			await expect( list.menu.locator( 'label' ) ).toHaveText(
				endpoint === 'orders' && hasTracking ? [ ...columns, 'Shipment Tracking' ] : columns
			);
			await expect( list.menu.getByRole( 'checkbox', { name: locked, exact: true } ) ).toBeDisabled();
			for ( const name of columns ) {
				await expect( list.header( name ) ).toBeVisible();
				await expect( list.menu.getByRole( 'checkbox', { name, exact: true } ) ).toBeChecked();
			}

			const saved = columnsSaved( page );
			await list.menu.getByRole( 'checkbox', { name: hide, exact: true } ).uncheck();
			await expect( list.header( hide ) ).toBeHidden();
			expect( ( await ( await saved ).json() ).success ).toBe( true );

			await page.reload();
			for ( const name of columns ) {
				await expect( list.header( name ) ).toBeVisible( { visible: name !== hide } );
			}
			if ( row ) {
				const item = listRow( page, row ).first();
				await expect( item ).toBeVisible();
				await expect( item.locator( `td[data-title="${ cell }"]` ) ).toBeHidden();
			}
		} );
	} );
}

test.describe( 'the orders list beside the others', () => {
	test.afterEach( async ( { page } ) => {
		await showAllColumns( page, 'orders' );
	} );

	test( 'a column hidden on it stays on the coupons list', async ( { page } ) => {
		const orders = await openList( page, 'orders' );
		const saved = columnsSaved( page );
		await orders.button.click();
		await orders.menu.getByRole( 'checkbox', { name: 'Status', exact: true } ).uncheck();
		await saved;

		const coupons = await openList( page, 'coupons' );
		await expect( coupons.header( 'Status' ) ).toBeVisible();

		await openList( page, 'orders' );
		await expect( orders.header( 'Order' ) ).toBeVisible();
		await expect( orders.header( 'Status' ) ).toBeHidden();
	} );

	test( 'its shipment tracking column can be hidden', async ( { page } ) => {
		test.skip( ! hasTracking, 'Advanced Shipment Tracking is not active on this site.' );

		const orders = await openList( page, 'orders' );
		const cell = page.locator( 'tbody td[data-title="Shipment Tracking"]' ).first();
		await expect( orders.header( 'Shipment Tracking' ) ).toBeVisible();
		await expect( cell ).toBeVisible();

		const saved = columnsSaved( page );
		await orders.button.click();
		await orders.menu.getByRole( 'checkbox', { name: 'Shipment Tracking', exact: true } ).uncheck();
		await expect( orders.header( 'Shipment Tracking' ) ).toBeHidden();
		await expect( cell ).toBeHidden();
		await saved;

		await page.reload();
		await expect( orders.header( 'Order' ) ).toBeVisible();
		await expect( orders.header( 'Shipment Tracking' ) ).toBeHidden();
	} );
} );

test( 'the attribute list has no Columns menu', async ( { page } ) => {
	await page.goto( `${ dashboardPath }/attributes/` );
	await expect( page.getByRole( 'table' ) ).toBeVisible();
	await expect( page.getByRole( 'button', { name: 'Columns', exact: true } ) ).toHaveCount( 0 );
} );
