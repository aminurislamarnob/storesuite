import type { Page, Response } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath, seed } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * The "Saved filters" menu in a list's toolbar. Read Only staff use it here:
 * it needs no more than permission to view the list.
 */
test.use( { storageState: STAFF_STATES.readOnly } );

const { hoodie, mug } = seed.products;

/** The Products list at an address with the given query, and its menu. */
async function openProducts( page: Page, query: Record< string, string > = {} ) {
	await page.goto( `${ dashboardPath }/products/?${ new URLSearchParams( query ) }` );

	const menu = page.getByRole( 'group', { name: 'Saved filters', exact: true } );
	return {
		button: page.getByRole( 'button', { name: 'Saved filters', exact: true } ),
		menu,
		name: menu.getByRole( 'textbox', { name: 'Name', exact: true } ),
		save: menu.getByRole( 'button', { name: 'Save current filters' } ),
		saved: ( name: string ) => menu.getByRole( 'link', { name, exact: true } ),
		remove: ( name: string ) => menu.getByRole( 'button', { name: `Delete saved filter ${ name }`, exact: true } ),
	};
}

/** Wait for the answer to one of the menu's requests. */
function answerTo( page: Page, action: string ): Promise< Response > {
	return page.waitForResponse(
		( response ) =>
			response.url().includes( 'admin-ajax.php' ) &&
			( response.request().postData() ?? '' ).includes( action )
	);
}

test.afterEach( async ( { page } ) => {
	const { button, menu } = await openProducts( page );
	await button.click();
	const remove = menu.getByRole( 'button', { name: /^Delete saved filter / } );
	for ( let left = await remove.count(); left > 0; left-- ) {
		await remove.first().click();
		await expect( remove ).toHaveCount( left - 1 );
	}
} );

test( 'the current search and sorting are saved, applied from the menu and deleted', async ( { page, browser } ) => {
	const query = { search_by: hoodie.name, orderby: 'price', order: 'desc' };

	await test.step( 'save', async () => {
		const list = await openProducts( page, query );
		await list.button.click();
		await expect( list.menu.getByText( 'No saved filters yet.' ) ).toBeVisible();
		await list.name.fill( 'Hoodies by price' );
		await list.save.click();

		await expect( list.saved( 'Hoodies by price' ) ).toHaveAttribute( 'aria-current', 'true' );
		await expect( list.menu.getByText( 'No saved filters yet.' ) ).toBeHidden();
		await expect( list.name ).toHaveValue( '' );
	} );

	await test.step( 'apply', async () => {
		const list = await openProducts( page );
		await list.button.click();
		await expect( list.save ).toHaveCount( 0 );
		await expect( list.saved( 'Hoodies by price' ) ).not.toHaveAttribute( 'aria-current' );
		await list.saved( 'Hoodies by price' ).click();

		await expect( page ).toHaveURL( ( url ) =>
			Object.entries( query ).every( ( [ key, value ] ) => url.searchParams.get( key ) === value )
		);
		await expect( listRow( page, hoodie.name ) ).toBeVisible();
		await expect( listRow( page, mug.name ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'columnheader', { name: 'Price', exact: true } ) ).toHaveAttribute( 'aria-sort', 'descending' );
		await list.button.click();
		await expect( list.saved( 'Hoodies by price' ) ).toHaveAttribute( 'aria-current', 'true' );
	} );

	await test.step( 'another user does not see it', async () => {
		const owner = await browser.newContext( { storageState: MANAGER_STATE } );
		const list = await openProducts( await owner.newPage(), query );
		await list.button.click();
		await expect( list.save ).toBeVisible();
		await expect( list.saved( 'Hoodies by price' ) ).toHaveCount( 0 );
		await owner.close();
	} );

	await test.step( 'delete', async () => {
		const list = await openProducts( page );
		await list.button.click();
		const answer = answerTo( page, 'storesuite_delete_list_filter' );
		await list.remove( 'Hoodies by price' ).click();
		expect( ( await ( await answer ).json() ).success ).toBe( true );
		await expect( list.saved( 'Hoodies by price' ) ).toHaveCount( 0 );
		await expect( list.menu.getByText( 'No saved filters yet.' ) ).toBeVisible();

		await page.reload();
		await list.button.click();
		await expect( list.saved( 'Hoodies by price' ) ).toHaveCount( 0 );
	} );
} );

test( 'a name that is taken is refused with a message and can be changed', async ( { page } ) => {
	const list = await openProducts( page, { search_by: hoodie.name } );
	await list.button.click();
	await list.name.fill( 'Mine' );
	await list.name.press( 'Enter' );
	await expect( list.saved( 'Mine' ) ).toBeVisible();

	await list.name.fill( 'mine' );
	await list.save.click();
	await expect( list.menu.getByRole( 'alert' ) ).toHaveText(
		'You already have a saved filter with this name on this list. Choose another name.'
	);
	await expect( list.name ).toHaveValue( 'mine' );
	await expect( list.menu.getByRole( 'listitem' ) ).toHaveCount( 1 );

	await list.name.fill( 'Mine too' );
	await list.save.click();
	await expect( list.saved( 'Mine too' ) ).toBeVisible();
	await expect( list.menu.getByRole( 'alert' ) ).toBeHidden();
} );

test( 'a change that could not be saved says so', async ( { page } ) => {
	const list = await openProducts( page, { search_by: hoodie.name } );
	await page.route(
		'**/admin-ajax.php',
		( route ) =>
			( route.request().postData() ?? '' ).includes( 'storesuite_save_list_filter' )
				? route.fulfill( { status: 403, body: '-1' } )
				: route.fallback()
	);
	await list.button.click();
	await list.name.fill( 'Hoodies' );
	await list.save.click();
	await expect( list.menu.getByRole( 'alert' ) ).toHaveText(
		'Your change could not be saved. Reload the page and try again.'
	);
	await page.unroute( '**/admin-ajax.php' );
} );

test( 'the Saved filters menu works with the keyboard and fits a phone', async ( { page } ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	const list = await openProducts( page, { search_by: hoodie.name } );

	await list.button.press( 'Enter' );
	await expect( list.button ).toHaveAttribute( 'aria-expanded', 'true' );
	await expect( list.menu ).toBeInViewport( { ratio: 1 } );

	await page.keyboard.press( 'Tab' );
	await expect( list.name ).toBeFocused();
	await page.keyboard.type( 'Hoodies' );
	await page.keyboard.press( 'Enter' );
	await expect( list.saved( 'Hoodies' ) ).toBeFocused();

	await page.keyboard.press( 'Tab' );
	await expect( list.remove( 'Hoodies' ) ).toBeFocused();
	await page.keyboard.press( 'Enter' );
	await expect( list.saved( 'Hoodies' ) ).toHaveCount( 0 );
	await expect( list.button ).toBeFocused();

	await list.name.focus();
	await page.keyboard.press( 'Escape' );
	await expect( list.menu ).toBeHidden();
	await expect( list.button ).toBeFocused();
} );
