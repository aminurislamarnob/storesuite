import type { Page, Response } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath, seed } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * The "Columns" menu in a list's toolbar. Read Only staff use it here: it
 * needs no more than permission to view the list.
 */
test.use( { storageState: STAFF_STATES.readOnly } );

const product = seed.products.hoodie;

/** The Products list, filtered to one product, and its Columns menu. */
async function openProducts( page: Page ) {
	await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( product.name ) }` );

	return {
		header: ( name: string ) => page.getByRole( 'columnheader', { name, exact: true } ),
		row: listRow( page, product.name ),
		button: page.getByRole( 'button', { name: 'Columns', exact: true } ),
		menu: page.getByRole( 'group', { name: 'Columns to show' } ),
	};
}

/** Wait for the request that saves the column choice. */
function columnsSaved( page: Page ): Promise< Response > {
	return page.waitForResponse(
		( response ) =>
			response.url().includes( 'admin-ajax.php' ) &&
			( response.request().postData() ?? '' ).includes( 'storesuite_save_list_columns' )
	);
}

test.afterEach( async ( { page } ) => {
	const { button, menu } = await openProducts( page );
	const saved = columnsSaved( page );
	await button.click();
	await menu.getByRole( 'button', { name: 'Show all columns' } ).click();
	await saved;
} );

test( 'a hidden column disappears at once and stays hidden for that user on every device', async ( {
	page,
	browser,
} ) => {
	const list = await openProducts( page );
	await expect( list.header( 'SKU' ) ).toBeVisible();
	await expect( list.row.getByText( product.sku, { exact: true } ) ).toBeVisible();

	await list.button.click();
	let saved = columnsSaved( page );
	await list.menu.getByRole( 'checkbox', { name: 'SKU', exact: true } ).uncheck();
	await expect( list.header( 'SKU' ) ).toBeHidden();
	await expect( list.row.getByText( product.sku, { exact: true } ) ).toBeHidden();
	expect( ( await ( await saved ).json() ).success ).toBe( true );

	// The same user's next visit, in another browser.
	const device = await browser.newContext( { storageState: STAFF_STATES.readOnly } );
	const visit = await openProducts( await device.newPage() );
	await expect( visit.header( 'Name' ) ).toBeVisible();
	await expect( visit.header( 'SKU' ) ).toBeHidden();
	await visit.button.click();
	await expect( visit.menu.getByRole( 'checkbox', { name: 'SKU', exact: true } ) ).not.toBeChecked();
	await device.close();

	// Another user's list is as it was.
	const owner = await browser.newContext( { storageState: MANAGER_STATE } );
	const ownerList = await openProducts( await owner.newPage() );
	await expect( ownerList.header( 'SKU' ) ).toBeVisible();
	await owner.close();

	saved = columnsSaved( page );
	await list.menu.getByRole( 'checkbox', { name: 'SKU', exact: true } ).check();
	await expect( list.header( 'SKU' ) ).toBeVisible();
	await saved;
} );

test( 'the server sends hidden columns already hidden', async ( { page } ) => {
	const list = await openProducts( page );
	await list.button.click();
	const saved = columnsSaved( page );
	await list.menu.getByRole( 'checkbox', { name: 'Price', exact: true } ).uncheck();
	await saved;

	// Without the menu's script, only the server can have hidden them.
	await page.route( '**/column-manager.js*', ( route ) => route.abort() );
	const visit = await openProducts( page );
	await expect( visit.header( 'Name' ) ).toBeVisible();
	await expect( visit.header( 'Price' ) ).toBeHidden();
	await expect( visit.row.locator( 'td[data-title="Price"]' ) ).toBeHidden();
	await page.unroute( '**/column-manager.js*' );
} );

test( '"Show all columns" brings every column back and the Name column cannot be hidden', async ( {
	page,
} ) => {
	const list = await openProducts( page );
	await list.button.click();
	await expect( list.menu.getByRole( 'checkbox' ) ).toHaveCount( 8 );
	await expect( list.menu.getByRole( 'checkbox', { name: 'Name', exact: true } ) ).toBeDisabled();
	await expect( list.menu.getByRole( 'checkbox', { name: 'Name', exact: true } ) ).toBeChecked();

	for ( const name of [ 'Image', 'Category', 'Status', 'Type' ] ) {
		await list.menu.getByRole( 'checkbox', { name, exact: true } ).uncheck();
		await expect( list.header( name ) ).toBeHidden();
	}

	await list.menu.getByRole( 'button', { name: 'Show all columns' } ).click();
	for ( const name of [ 'Image', 'Name', 'Category', 'Status', 'SKU', 'Stock', 'Price', 'Type' ] ) {
		await expect( list.header( name ) ).toBeVisible();
		await expect( list.menu.getByRole( 'checkbox', { name, exact: true } ) ).toBeChecked();
	}

	// The choices are sent one at a time; the last one saved shows every column.
	await page.waitForLoadState( 'networkidle' );
	await page.reload();
	await expect( list.header( 'Image' ) ).toBeVisible();
	await expect( list.header( 'Type' ) ).toBeVisible();
} );

test( 'a choice that could not be saved says so', async ( { page } ) => {
	const list = await openProducts( page );
	await page.route(
		'**/admin-ajax.php',
		( route ) =>
			( route.request().postData() ?? '' ).includes( 'storesuite_save_list_columns' )
				? route.fulfill( { status: 403, body: '-1' } )
				: route.fallback()
	);
	await list.button.click();
	await list.menu.getByRole( 'checkbox', { name: 'Stock', exact: true } ).uncheck();
	await expect( list.menu.getByRole( 'alert' ) ).toHaveText(
		'Your choice could not be saved. Reload the page and try again.'
	);
	await page.unroute( '**/admin-ajax.php' );
} );

test( 'the Columns menu works with the keyboard and fits a phone', async ( { page } ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	const list = await openProducts( page );

	await list.button.press( 'Enter' );
	await expect( list.button ).toHaveAttribute( 'aria-expanded', 'true' );
	await expect( list.menu ).toBeInViewport( { ratio: 1 } );

	const saved = columnsSaved( page );
	await page.keyboard.press( 'Tab' );
	await expect( list.menu.getByRole( 'checkbox', { name: 'Image', exact: true } ) ).toBeFocused();
	await page.keyboard.press( 'Space' );
	await expect( list.row.locator( 'td[data-title="Image"]' ) ).toBeHidden();
	await saved;

	await page.keyboard.press( 'Escape' );
	await expect( list.menu ).toBeHidden();
	await expect( list.button ).toBeFocused();
} );
