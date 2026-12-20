import { randomUUID } from 'node:crypto';
import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createProductViaApi, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * The History page of the Edit History module, and its card on the product
 * edit page: an edit made in place on the Products list is listed with its
 * old and new value, and can be undone from its confirmation or from the
 * History page. So is a bulk edit, which its result dialog offers to undo.
 * Each test works on products of its own.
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

/** A product as stored, read through the WooCommerce REST API. */
async function storedProduct( id: number ) {
	const api = await apiContext( adminAuth() );
	const product = await parseJson< { status: string; featured: boolean } >( await api.get( `/wp-json/wc/v3/products/${ id }` ) );
	await api.dispose();
	return product;
}

/** The stored status of the test product. */
const storedStatus = async () => ( await storedProduct( productId ) ).status;

/** The confirmation toast in the corner. */
function toast( page: Page, message: string ): Locator {
	return page.getByRole( 'alert' ).filter( { hasText: message } );
}

/** Undo an entry of the History page and close the message with its result. */
async function undoFromHistory( page: Page, entry: Locator, message: string ) {
	await entry.getByRole( 'button', { name: `Undo the edit of ${ name }` } ).click();
	const dialog = page.getByRole( 'dialog' );
	await expect( dialog ).toContainText( 'Undo this edit?' );
	await dialog.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( dialog ).toContainText( message );
	await Promise.all( [ page.waitForEvent( 'load' ), dialog.getByRole( 'button', { name: 'OK' } ).click() ] );
}

test.describe( 'as a store owner', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'undoes an inline edit from its confirmation, in place', async ( { page } ) => {
		await draftInline( page );
		const row = listRow( page, name );
		await row.getByRole( 'checkbox' ).check( { force: true } );
		await page.evaluate( () => document.body.setAttribute( 'data-same-page', '' ) );

		await toast( page, 'Product updated.' ).getByRole( 'button', { name: 'Undo' } ).click();

		await expect( row.locator( 'td[data-title="Status"]' ) ).toHaveText( 'Online' );
		await expect( row.getByRole( 'checkbox' ) ).toBeChecked();
		await expect( toast( page, '1 change reverted, 0 skipped.' ) ).toBeVisible();
		await expect( page.locator( 'body[data-same-page]' ) ).toHaveCount( 1 );
		expect( await storedStatus() ).toBe( 'publish' );
	} );

	test( 'undoes an entry from the History page once', async ( { page } ) => {
		await draftInline( page );
		await page.goto( `${ dashboardPath }/edit-history/` );
		await undoFromHistory( page, listRow( page, name ), '1 change reverted, 0 skipped.' );

		const entries = listRow( page, name );
		await expect( entries ).toHaveCount( 2 );
		await expect( entries.nth( 0 ).locator( '.storesuite-badge' ) ).toHaveText( [ 'Undo' ] );
		await expect( entries.nth( 1 ).locator( '.storesuite-badge' ) ).toHaveText( [ 'Inline edit', 'Undone' ] );
		await expect( entries.nth( 1 ).getByRole( 'button' ) ).toHaveCount( 0 );
		expect( await storedStatus() ).toBe( 'publish' );
	} );

	test( 'keeps a value that was changed again since', async ( { page } ) => {
		await draftInline( page );
		const api = await apiContext( adminAuth() );
		await api.put( `/wp-json/wc/v3/products/${ productId }`, { data: { status: 'private' } } );
		await api.dispose();

		await page.goto( `${ dashboardPath }/edit-history/` );
		await undoFromHistory( page, listRow( page, name ), '0 changes reverted, 1 skipped.' );

		await expect( listRow( page, name ) ).toHaveCount( 1 );
		expect( await storedStatus() ).toBe( 'private' );
	} );

	test( 'finds an inline edit on the History page and opens its values', async ( { page } ) => {
		await draftInline( page );

		await page
			.getByRole( 'navigation', { name: 'Store dashboard navigation' } )
			.getByRole( 'link', { name: 'History', exact: true } )
			.click();
		await expect( page ).toHaveURL( new RegExp( `${ dashboardPath }/edit-history/?$` ) );
		await expect( page.getByText( 'This page lists inline edits, bulk edits and undos of them only.' ) ).toBeVisible();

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
			await expect( card.getByText( 'Lists inline edits, bulk edits and undos of them only' ) ).toBeVisible();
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
		await expect( entry.getByRole( 'button', { name: /Undo/ } ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'as Product Editor staff', () => {
	test.use( { storageState: STAFF_STATES.productEditor } );

	test( 'undoes their own edit without seeing the history', async ( { page } ) => {
		await draftInline( page );
		await toast( page, 'Product updated.' ).getByRole( 'button', { name: 'Undo' } ).click();
		await expect( toast( page, '1 change reverted, 0 skipped.' ) ).toBeVisible();
		expect( await storedStatus() ).toBe( 'publish' );

		await page.goto( `${ dashboardPath }/edit-history/` );
		await expect( page.getByText( 'Permission denied' ) ).toBeVisible();
	} );
} );

test.describe( 'a bulk edit of two products', () => {
	let secondId: number;

	test.beforeEach( async () => {
		secondId = await createProductViaApi( `${ name } second` );
	} );

	test.afterEach( async () => {
		const api = await apiContext( adminAuth() );
		await api.delete( `/wp-json/wc/v3/products/${ secondId }?force=true` );
		await api.dispose();
	} );

	/** The Status cells of both products on the Products list. */
	const statusCells = ( page: Page ) => listRow( page, name ).locator( 'td[data-title="Status"]' );

	/** Set both products to Draft and Featured in the bulk edit popup; returns the dialog with the result. */
	async function bulkEdit( page: Page ) {
		await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
		await expect( statusCells( page ) ).toHaveText( [ 'Online', 'Online' ] );

		const main = page.getByRole( 'main' );
		await main.getByRole( 'checkbox', { name: 'Select all' } ).check( { force: true } );
		await main.getByRole( 'combobox', { name: 'Bulk actions' } ).selectOption( { label: 'Edit' } );
		await main.getByRole( 'button', { name: 'Apply', exact: true } ).click();

		const popup = page.getByRole( 'dialog', { name: 'Bulk edit products' } );
		await popup.getByRole( 'combobox', { name: 'Status', exact: true } ).selectOption( { label: 'Draft' } );
		await popup.getByRole( 'combobox', { name: 'Featured' } ).selectOption( { label: 'Yes' } );
		await popup.getByRole( 'button', { name: 'Update' } ).click();

		const result = page.getByRole( 'dialog' ).filter( { hasText: /Bulk update complete|Undo finished/ } );
		await expect( result ).toContainText( '2 products updated.' );
		expect( await storedProduct( secondId ) ).toMatchObject( { status: 'draft', featured: true } );
		return result;
	}

	test.describe( 'as a store owner', () => {
		test.use( { storageState: MANAGER_STATE } );

		test( 'is undone from its result dialog, which then reloads the list', async ( { page } ) => {
			const result = await bulkEdit( page );

			await result.getByRole( 'button', { name: 'Undo' } ).click();
			await expect( result ).toContainText( '4 changes reverted, 0 skipped.' );
			await expect( result ).toContainText( 'Fields that other plugins add to bulk edit are not covered.' );
			await expect( result.getByRole( 'button', { name: 'Undo' } ) ).toHaveCount( 0 );
			await Promise.all( [ page.waitForEvent( 'load' ), result.getByRole( 'button', { name: 'OK' } ).click() ] );

			await expect( statusCells( page ) ).toHaveText( [ 'Online', 'Online' ] );
			for ( const id of [ productId, secondId ] ) {
				expect( await storedProduct( id ) ).toMatchObject( { status: 'publish', featured: false } );
			}
		} );

		test( 'is one entry of the History page, with the changes of both products', async ( { page } ) => {
			const result = await bulkEdit( page );
			await Promise.all( [ page.waitForEvent( 'load' ), result.getByRole( 'button', { name: 'OK' } ).click() ] );
			await expect( statusCells( page ) ).toHaveText( [ 'Draft', 'Draft' ] );

			await page.goto( `${ dashboardPath }/edit-history/` );
			const entry = listRow( page, name );
			await expect( entry ).toHaveCount( 1 );
			await expect( entry.locator( '.storesuite-badge' ) ).toHaveText( [ 'Bulk edit' ] );
			await entry.getByText( '4 changes: Status, Featured' ).click();
			await expect( entry.getByRole( 'listitem' ) ).toHaveCount( 4 );
			await expect( entry.getByRole( 'link', { name: `${ name } second` } ) ).toBeVisible();
		} );
	} );

	test.describe( 'as Product Editor staff', () => {
		test.use( { storageState: STAFF_STATES.productEditor } );

		test( 'is undone by its author without seeing the history', async ( { page } ) => {
			const result = await bulkEdit( page );

			await result.getByRole( 'button', { name: 'Undo' } ).click();
			await expect( result ).toContainText( '4 changes reverted, 0 skipped.' );
			expect( await storedStatus() ).toBe( 'publish' );
		} );
	} );
} );
