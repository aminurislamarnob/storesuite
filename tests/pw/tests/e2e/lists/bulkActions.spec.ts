import { randomUUID } from 'node:crypto';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

for ( const { list, option } of [
	{ list: 'products', option: 'Edit' },
	{ list: 'coupons', option: 'Edit' },
	{ list: 'categories', option: 'Delete' },
] ) {
	test( `${ list } Apply responds to selection in its toolbar and table`, async ( { page } ) => {
		await page.goto( `${ dashboardPath }/${ list }/` );

		const main = page.getByRole( 'main' );
		const action = main.getByRole( 'combobox', { name: 'Bulk actions' } );
		const apply = main.getByRole( 'button', { name: 'Apply', exact: true } );
		const selectAll = main.getByRole( 'checkbox', { name: 'Select all' } );
		const row = main.getByRole( 'checkbox', { name: 'Select item' } ).first();

		await expect( apply ).toBeDisabled();
		await action.selectOption( { label: option } );
		await expect( apply ).toBeDisabled();
		await selectAll.check();
		await expect( row ).toBeChecked();
		await expect( apply ).toBeEnabled();
		await action.selectOption( { label: 'Bulk actions' } );
		await expect( apply ).toBeDisabled();
		await action.selectOption( { label: option } );
		await expect( apply ).toBeEnabled();
		await selectAll.uncheck();
		await expect( apply ).toBeDisabled();
		await row.check();
		await expect( apply ).toBeEnabled();
		await row.uncheck();
		await expect( apply ).toBeDisabled();
	} );
}

test( 'bulk controls work with an existing category template override', async ( { page } ) => {
	await page.addInitScript( () => {
		document.addEventListener( 'DOMContentLoaded', () => {
			document.querySelector( '.storesuite-toolbar-bulk' )?.classList.remove( 'storesuite-toolbar-bulk' );
		} );
	} );
	await page.goto( `${ dashboardPath }/categories/` );
	await expect( page.locator( '.storesuite-toolbar-bulk' ) ).toHaveCount( 0 );

	const main = page.getByRole( 'main' );
	const apply = main.getByRole( 'button', { name: 'Apply', exact: true } );
	await expect( apply ).toBeDisabled();
	await main
		.getByRole( 'combobox', { name: 'Bulk actions' } )
		.selectOption( { label: 'Delete' } );
	await main.getByRole( 'checkbox', { name: 'Select all' } ).check();
	await expect( main.getByRole( 'checkbox', { name: 'Select item' } ).first() ).toBeChecked();
	await expect( apply ).toBeEnabled();
} );

test( 'removing the selected tag updates bulk action readiness', async ( { page } ) => {
	const api = await apiContext( adminAuth() );
	const name = `Bulk actions ${ randomUUID() }`;
	const tagPath = '/wp-json/wc/v3/products/tags';
	let tagId: number | undefined;

	try {
		const response = await api.post( tagPath, { data: { name } } );
		expect( response.ok(), await response.text() ).toBeTruthy();
		tagId = ( await parseJson< { id: number } >( response ) ).id;

		await page.goto( `${ dashboardPath }/tags/?search_by=${ encodeURIComponent( name ) }` );

		const main = page.getByRole( 'main' );
		const apply = main.getByRole( 'button', { name: 'Apply', exact: true } );
		const selectAll = main.getByRole( 'checkbox', { name: 'Select all' } );
		const row = main.getByRole( 'row' ).filter( { has: page.getByRole( 'link', { name, exact: true } ) } );
		const action = main.getByRole( 'combobox' );

		await expect( apply ).toBeDisabled();
		await selectAll.check();
		await expect( row.getByRole( 'checkbox' ) ).toBeChecked();
		await expect( apply ).toBeDisabled();
		await action.selectOption( { label: 'Delete' } );
		await expect( apply ).toBeEnabled();

		await row.getByRole( 'button', { name: `Actions for ${ name }` } ).click();
		await row.getByRole( 'button', { name: 'Delete', exact: true } ).click();
		await page.getByRole( 'button', { name: 'Yes, delete it!' } ).click();
		await page.getByRole( 'button', { name: 'OK', exact: true } ).click();
		await expect( row ).toHaveCount( 0 );
		await expect( selectAll ).not.toBeChecked();
		await expect( apply ).toBeDisabled();
	} finally {
		if ( tagId ) {
			await api.delete( `${ tagPath }/${ tagId }?force=true` );
		}
		await api.dispose();
	}
} );

test( 'a bulk result in the Products address is shown once', async ( { page } ) => {
	await page.goto( `${ dashboardPath }/products/?product_type=simple&updated=2` );

	const notice = page.getByRole( 'main' ).getByRole( 'status' );
	await expect( notice ).toHaveText( /^\s*2 products updated\.\s*$/ );

	// The product bulk actions reload the list, which must not repeat the last result.
	await page.reload();
	await expect( page.locator( '.my-storesuite-tbl' ) ).toBeVisible();
	await expect( notice ).toHaveCount( 0 );
	expect( new URL( page.url() ).searchParams.get( 'product_type' ) ).toBe( 'simple' );
} );
