import { randomUUID } from 'node:crypto';
import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createProductViaApi } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * The History page of the Edit History module, and its card on the product
 * edit page: an edit made in place on the Products list is listed with its
 * old and new value. Each test works on a product of its own.
 */

let productId: number;
let name: string;

test.beforeEach( async () => {
	name = `Edit history ${ randomUUID() }`;
	productId = await createProductViaApi( name );
} );

test.afterEach( async () => {
	const api = await apiContext( adminAuth() );
	await api.delete( `/wp-json/wc/v3/products/${ productId }?force=true` );
	await api.dispose();
} );

/** Change the test product's status in place on the Products list, from Online to Draft. */
async function draftInline( page: Page ) {
	await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
	const row = listRow( page, name );
	await row.getByRole( 'button', { name: `Edit status of ${ name }` } ).click();
	await row.getByRole( 'combobox', { name: 'Status' } ).selectOption( { label: 'Draft' } );
	await row.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( row.locator( 'td[data-title="Status"]' ) ).toHaveText( 'Draft' );
}

test.describe( 'as a store owner', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'finds an inline edit on the History page and opens its values', async ( { page } ) => {
		await draftInline( page );

		await page
			.getByRole( 'navigation', { name: 'Store dashboard navigation' } )
			.getByRole( 'link', { name: 'History', exact: true } )
			.click();
		await expect( page ).toHaveURL( new RegExp( `${ dashboardPath }/edit-history/?$` ) );
		await expect( page.getByText( 'This page lists inline edits and bulk edits only.' ) ).toBeVisible();

		const entry = listRow( page, name );
		await expect( entry ).toHaveCount( 1 );
		await expect( entry.getByText( 'Inline edit', { exact: true } ) ).toBeVisible();

		const change = entry.getByRole( 'listitem' );
		await expect( change ).toBeHidden();
		await entry.getByText( '1 change: Status' ).click();
		await expect( change ).toBeVisible();
		await expect( change.locator( 'del' ) ).toHaveText( 'Online' );
		await expect( change.locator( 'ins' ) ).toHaveText( 'Draft' );

		await entry.getByRole( 'link', { name } ).click();
		await expect( page ).toHaveURL( new RegExp( `/edit-product/${ productId }` ) );
	} );
} );

test.describe( 'the Edit History card on the product edit page', () => {
	/** The card; its title is the only heading named so. */
	const historyCard = ( page: Page ) =>
		page
			.getByRole( 'main' )
			.locator( '.storesuite-card' )
			.filter( { has: page.getByRole( 'heading', { name: 'Edit History', exact: true } ) } );

	test.describe( 'as a store owner', () => {
		test.use( { storageState: MANAGER_STATE } );

		test( 'lists the inline edits of the product and links to the History page', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/edit-product/${ productId }/` );
			const card = historyCard( page );
			await expect( card.getByText( 'Lists inline edits and bulk edits only' ) ).toBeVisible();
			await expect( card.getByText( 'No changes recorded yet.' ) ).toBeVisible();

			await draftInline( page );

			await page.goto( `${ dashboardPath }/edit-product/${ productId }/` );
			const change = card.getByRole( 'listitem' );
			await expect( change ).toHaveCount( 1 );
			await expect( change ).toContainText( 'Status' );
			await expect( change.locator( 'del' ) ).toHaveText( 'Online' );
			await expect( change.locator( 'ins' ) ).toHaveText( 'Draft' );
			await expect( change.locator( 'time' ) ).toBeVisible();

			await card.getByRole( 'link', { name: 'View full history' } ).click();
			await expect( page ).toHaveURL( new RegExp( `${ dashboardPath }/edit-history/?$` ) );
			await expect( listRow( page, name ) ).toBeVisible();
		} );

		test( 'is not on the add form', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/add-new-product/` );
			await expect( page.getByRole( 'main' ).getByRole( 'button', { name: 'Add Product' } ) ).toBeVisible();
			await expect( historyCard( page ) ).toHaveCount( 0 );
		} );
	} );

	test.describe( 'as Product Editor staff, without History view', () => {
		test.use( { storageState: STAFF_STATES.productEditor } );

		test( 'is not shown', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/edit-product/${ productId }/` );
			await expect( page.getByRole( 'main' ).getByRole( 'button', { name: 'Update Product' } ) ).toBeVisible();
			await expect( historyCard( page ) ).toHaveCount( 0 );
		} );
	} );
} );

test.describe( 'as Read Only staff', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'reads the history without a link to the edit page', async ( { page, browser } ) => {
		const owner = await browser.newContext( { storageState: MANAGER_STATE } );
		await draftInline( await owner.newPage() );
		await owner.close();

		await page.goto( `${ dashboardPath }/edit-history/` );
		const entry = listRow( page, name );
		await entry.getByText( '1 change: Status' ).click();
		await expect( entry.getByRole( 'listitem' ) ).toBeVisible();
		await expect( entry.getByRole( 'link' ) ).toHaveCount( 0 );
	} );
} );
