import { randomUUID } from 'node:crypto';
import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createProductViaApi, parseJson } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';

/**
 * Editing the Status and SKU cells of the Products list in place. Each test
 * works on a product of its own.
 */

let productId: number;
let name: string;

test.beforeEach( async () => {
	name = `Inline edit ${ randomUUID() }`;
	productId = await createProductViaApi( name );
} );

test.afterEach( async () => {
	const api = await apiContext( adminAuth() );
	await api.delete( `/wp-json/wc/v3/products/${ productId }?force=true` );
	await api.dispose();
} );

/** The stored product, read back through the WooCommerce REST API. */
async function storedProduct() {
	const api = await apiContext( adminAuth() );
	const product = await parseJson< { status: string; sku: string } >(
		await api.get( `/wp-json/wc/v3/products/${ productId }` )
	);
	await api.dispose();
	return product;
}

/** Open the Products list on the test's product and return the parts of its row. */
async function openList( page: Page ) {
	await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
	const row = listRow( page, name );
	await expect( row ).toBeVisible();

	return {
		row,
		statusCell: row.locator( 'td[data-title="Status"]' ),
		skuCell: row.locator( 'td[data-title="SKU"]' ),
		editStatus: row.getByRole( 'button', { name: `Edit status of ${ name }` } ),
		editSku: row.getByRole( 'button', { name: `Edit SKU of ${ name }` } ),
		status: row.getByRole( 'combobox', { name: 'Status' } ),
		sku: row.getByRole( 'textbox', { name: 'SKU' } ),
	};
}

test.describe( 'as a store owner', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'changes the status by clicking the cell, and keeps the row selected', async ( { page } ) => {
		const list = await openList( page );
		await list.row.getByRole( 'checkbox', { name: 'Select item' } ).check();

		await list.statusCell.getByText( 'Online' ).click();
		await expect( list.status ).toBeFocused();
		await expect( list.status ).toHaveValue( 'publish' );
		await expect( list.status.locator( 'option' ) ).toHaveText( [ 'Online', 'Draft', 'Pending Review', 'Private' ] );

		await list.status.selectOption( { label: 'Draft' } );
		await list.row.getByRole( 'button', { name: 'Save', exact: true } ).click();

		await expect( list.statusCell ).toHaveText( 'Draft' );
		await expect( list.status ).toHaveCount( 0 );
		await expect( list.row.getByRole( 'checkbox', { name: 'Select item' } ) ).toBeChecked();
		expect( ( await storedProduct() ).status ).toBe( 'draft' );
	} );

	test( 'opens, saves and cancels with the keyboard', async ( { page } ) => {
		const list = await openList( page );
		const sku = `INLINE-${ randomUUID() }`;

		await list.editSku.focus();
		await page.keyboard.press( 'Enter' );
		await expect( list.sku ).toBeFocused();
		await page.keyboard.type( sku );
		await page.keyboard.press( 'Enter' );
		await expect( list.skuCell ).toHaveText( sku );
		await expect( list.editSku ).toBeFocused();
		expect( ( await storedProduct() ).sku ).toBe( sku );

		await page.keyboard.press( 'Enter' );
		await expect( list.sku ).toHaveValue( sku );
		await page.keyboard.type( 'TYPO' );
		await page.keyboard.press( 'Escape' );
		await expect( list.skuCell ).toHaveText( sku );
		await expect( list.editSku ).toBeFocused();

		// An empty SKU is accepted.
		await page.keyboard.press( 'Enter' );
		await list.sku.fill( '' );
		await page.keyboard.press( 'Enter' );
		await expect( list.skuCell ).toHaveText( '–' );
		expect( ( await storedProduct() ).sku ).toBe( '' );
	} );

	test( 'clicking elsewhere cancels', async ( { page } ) => {
		const list = await openList( page );

		await list.skuCell.click();
		await list.sku.fill( 'NOT-SAVED' );
		await page.getByRole( 'columnheader', { name: 'Name', exact: true } ).click();
		await expect( list.sku ).toHaveCount( 0 );
		await expect( list.skuCell ).toHaveText( '–' );

		await list.skuCell.click();
		await list.statusCell.click();
		await expect( list.sku ).toHaveCount( 0 );
		await expect( list.status ).toBeFocused();
		expect( ( await storedProduct() ).sku ).toBe( '' );
	} );

	test( 'a refused SKU shows why and puts the old value back', async ( { page } ) => {
		const list = await openList( page );

		await list.skuCell.click();
		await list.sku.fill( seed.products.hoodie.sku );
		await page.keyboard.press( 'Enter' );

		const dialog = page.getByRole( 'dialog' );
		await expect( dialog ).toContainText( `Another product already uses the SKU "${ seed.products.hoodie.sku }".` );
		await dialog.getByRole( 'button', { name: 'OK', exact: true } ).click();
		await expect( list.skuCell ).toHaveText( '–' );
		await expect( list.sku ).toHaveCount( 0 );
		expect( ( await storedProduct() ).sku ).toBe( '' );
	} );
} );

test.describe( 'as staff who may only view products', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'the cells do not open', async ( { page } ) => {
		const list = await openList( page );

		await expect( list.editStatus ).toHaveCount( 0 );
		await expect( list.editSku ).toHaveCount( 0 );
		await list.statusCell.click();
		await list.skuCell.click();
		await expect( list.status ).toHaveCount( 0 );
		await expect( list.sku ).toHaveCount( 0 );
	} );
} );

test.describe( 'as a Product Editor', () => {
	test.use( { storageState: STAFF_STATES.productEditor } );

	test( 'changes the status in place', async ( { page } ) => {
		const list = await openList( page );

		await list.editStatus.click();
		await list.status.selectOption( { label: 'Private' } );
		await page.keyboard.press( 'Enter' );
		await expect( list.statusCell ).toHaveText( 'Private' );
		expect( ( await storedProduct() ).status ).toBe( 'private' );
	} );
} );
