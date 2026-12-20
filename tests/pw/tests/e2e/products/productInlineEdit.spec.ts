import { randomUUID } from 'node:crypto';
import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, createProductViaApi, parseJson } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';
import { listRow } from '../../../utils/listRows';
import { InventoryPage } from '../inventory/inventoryPage';

/**
 * Editing the Status, SKU, Price and Stock cells of the Products list in
 * place. Each test works on a product of its own.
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
	const product = await parseJson< {
		status: string;
		sku: string;
		regular_price: string;
		sale_price: string;
		stock_quantity: number | null;
		stock_status: string;
	} >( await api.get( `/wp-json/wc/v3/products/${ productId }` ) );
	await api.dispose();
	return product;
}

/** Change the test's product through the WooCommerce REST API. */
async function updateProduct( data: Record< string, unknown > ) {
	const api = await apiContext( adminAuth() );
	const response = await api.put( `/wp-json/wc/v3/products/${ productId }`, { data } );
	expect( response.ok(), await response.text() ).toBe( true );
	await api.dispose();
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
		priceCell: row.locator( 'td[data-title="Price"]' ),
		stockCell: row.locator( 'td[data-title="Stock"]' ),
		editStatus: row.getByRole( 'button', { name: `Edit status of ${ name }` } ),
		editSku: row.getByRole( 'button', { name: `Edit SKU of ${ name }` } ),
		editPrice: row.getByRole( 'button', { name: `Edit price of ${ name }` } ),
		editStockQuantity: row.getByRole( 'button', { name: `Edit stock quantity of ${ name }` } ),
		editStockStatus: row.getByRole( 'button', { name: `Edit stock status of ${ name }` } ),
		status: row.getByRole( 'combobox', { name: 'Status', exact: true } ),
		sku: row.getByRole( 'textbox', { name: 'SKU' } ),
		regularPrice: row.getByRole( 'textbox', { name: 'Regular price' } ),
		salePrice: row.getByRole( 'textbox', { name: 'Sale price' } ),
		stockQuantity: row.getByRole( 'spinbutton', { name: 'Stock quantity' } ),
		stockStatus: row.getByRole( 'combobox', { name: 'Stock status' } ),
		save: row.getByRole( 'button', { name: 'Save', exact: true } ),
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
		await page.getByRole( 'columnheader', { name: 'Category', exact: true } ).click();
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

	test( 'sets the regular and sale price together', async ( { page } ) => {
		const list = await openList( page );

		await list.priceCell.click();
		await expect( list.regularPrice ).toBeFocused();
		await expect( list.regularPrice ).toHaveValue( '10' );
		await expect( list.salePrice ).toHaveValue( '' );
		await page.keyboard.type( '24.50' );
		await page.keyboard.press( 'Tab' );
		await expect( list.salePrice ).toBeFocused();
		await page.keyboard.type( '19.99' );
		await page.keyboard.press( 'Enter' );

		await expect( list.regularPrice ).toHaveCount( 0 );
		await expect( list.priceCell ).toContainText( '24.50' );
		await expect( list.priceCell ).toContainText( '19.99' );
		await expect( list.editPrice ).toBeFocused();
		expect( await storedProduct() ).toMatchObject( { regular_price: '24.50', sale_price: '19.99' } );
	} );

	test( 'a refused price shows why and puts the old prices back', async ( { page } ) => {
		const list = await openList( page );
		const dialog = page.getByRole( 'dialog' );

		await list.priceCell.click();
		await list.salePrice.fill( '10' );
		await list.save.click();
		await expect( dialog ).toContainText( 'The sale price must be lower than the regular price.' );
		await dialog.getByRole( 'button', { name: 'OK', exact: true } ).click();
		await expect( list.regularPrice ).toHaveCount( 0 );
		await expect( list.priceCell ).toContainText( '10' );

		await list.priceCell.click();
		await list.regularPrice.fill( '12abc' );
		await page.keyboard.press( 'Enter' );
		await expect( dialog ).toContainText( '"12abc" is not a valid price.' );
		await dialog.getByRole( 'button', { name: 'OK', exact: true } ).click();

		expect( await storedProduct() ).toMatchObject( { regular_price: '10', sale_price: '' } );
	} );

	test( 'the Stock cell takes a quantity where the product manages stock, and the movement log records it', async ( { page } ) => {
		await updateProduct( { manage_stock: true, stock_quantity: 5 } );
		const list = await openList( page );

		await expect( list.editStockStatus ).toHaveCount( 0 );
		await list.stockCell.click();
		await expect( list.stockQuantity ).toBeFocused();
		await expect( list.stockQuantity ).toHaveValue( '5' );
		await list.stockQuantity.fill( '12' );
		await page.keyboard.press( 'Enter' );
		await expect( list.stockCell ).toContainText( 'In stock(12)' );

		// An empty quantity is refused, and the old one stays.
		await list.stockCell.click();
		await list.stockQuantity.fill( '' );
		await list.save.click();
		const dialog = page.getByRole( 'dialog' );
		await expect( dialog ).toContainText( 'Enter a valid stock quantity.' );
		await dialog.getByRole( 'button', { name: 'OK', exact: true } ).click();
		await expect( list.stockCell ).toContainText( 'In stock(12)' );
		expect( ( await storedProduct() ).stock_quantity ).toBe( 12 );

		const inventory = new InventoryPage( page );
		await inventory.goto( { view: 'log', product_id: String( productId ) } );
		await expect( inventory.logRows().first() ).toContainText( name );
		await expect( inventory.logRows().first().getByRole( 'cell', { name: '5 → 12', exact: true } ) ).toBeVisible();
	} );

	test( 'the Stock cell takes a stock status where the product does not manage stock', async ( { page } ) => {
		const list = await openList( page );

		await expect( list.editStockQuantity ).toHaveCount( 0 );
		await list.stockCell.click();
		await expect( list.stockStatus ).toBeFocused();
		await expect( list.stockStatus ).toHaveValue( 'instock' );
		await list.stockStatus.selectOption( { label: 'Out of stock' } );
		await list.save.click();

		await expect( list.stockCell ).toHaveText( 'Out of stock' );
		expect( ( await storedProduct() ).stock_status ).toBe( 'outofstock' );
	} );

	test( 'opening and closing an editor moves nothing on the page', async ( { page } ) => {
		test.slow();
		// With a sale price, a long SKU and a quantity; the beforeEach product has none of them.
		const other = await createProductViaApi( `${ name } with a sale and a longer name`, {
			sku: `LONG-SKU-${ randomUUID() }`,
			regular_price: '1299.99',
			sale_price: '999.99',
			manage_stock: true,
			stock_quantity: 12,
		} );

		/** Where every header, row and cell of the list is, and how far its surroundings scroll. */
		const layout = () =>
			page.evaluate( () => {
				const table = document.querySelector( '.my-storesuite-product-list-table' ) as HTMLElement;
				const scroller = table.parentElement as HTMLElement;
				return {
					// Without the table's head on phones, which is not drawn there.
					boxes: Array.from( table.querySelectorAll( 'th, tr, td' ) )
						.map( ( element ) => element.getBoundingClientRect() )
						.filter( ( box ) => box.width )
						.map( ( { x, y, width, height } ) => [ x, y + window.scrollY, width, height ].map( Math.round ).join( ' ' ) ),
					scroll: [ scroller.scrollWidth, scroller.scrollHeight, document.documentElement.scrollWidth, document.documentElement.scrollHeight ],
				};
			} );

		try {
			// Cards, a table that scrolls sideways, and one that fits.
			for ( const width of [ 375, 820, 1280, 1440, 1920 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.goto( `${ dashboardPath }/products/?search_by=${ encodeURIComponent( name ) }` );
				const rows = page.locator( '.single-product-item' );
				await expect( rows ).toHaveCount( 2 );

				for ( const theme of [ 'light', 'dark' ] ) {
					await page.evaluate( ( value ) => document.documentElement.setAttribute( 'data-theme', value ), theme );

					for ( const row of await rows.all() ) {
						for ( const column of [ 'Status', 'SKU', 'Stock', 'Price' ] ) {
							const where = `${ column } at ${ width }px, ${ theme }`;
							const cell = row.locator( `td[data-title="${ column }"]` );
							const edit = cell.getByRole( 'button', { name: /^Edit / } );
							await edit.scrollIntoViewIfNeeded();
							const before = await layout();

							await edit.click();
							const save = cell.getByRole( 'button', { name: 'Save', exact: true } );
							await expect( save, where ).toBeVisible();
							expect( await layout(), `${ where }, open` ).toEqual( before );
							// Nothing of the editor is cut off by the list's frame.
							await expect( save, where ).toBeInViewport( { ratio: 1 } );
							await expect( cell.locator( '.storesuite-form-control' ).first(), where ).toBeInViewport( { ratio: 1 } );

							await page.keyboard.press( 'Escape' );
							await expect( save, where ).toHaveCount( 0 );
							expect( await layout(), `${ where }, closed` ).toEqual( before );
						}
					}
				}
			}
		} finally {
			const api = await apiContext( adminAuth() );
			await api.delete( `/wp-json/wc/v3/products/${ other }?force=true` );
			await api.dispose();
		}
	} );

	test( 'the Price and Stock cells of a variable product do not open', async ( { page } ) => {
		await updateProduct( { type: 'variable' } );
		const list = await openList( page );

		await expect( list.editStatus ).toHaveCount( 1 );
		await expect( list.editPrice ).toHaveCount( 0 );
		await expect( list.editStockQuantity ).toHaveCount( 0 );
		await expect( list.editStockStatus ).toHaveCount( 0 );
		await list.priceCell.click();
		await expect( list.regularPrice ).toHaveCount( 0 );
		await list.stockCell.click();
		await expect( list.stockStatus ).toHaveCount( 0 );
	} );
} );

test.describe( 'as staff who may only view products', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'the cells do not open', async ( { page } ) => {
		const list = await openList( page );

		await expect( list.editStatus ).toHaveCount( 0 );
		await expect( list.editSku ).toHaveCount( 0 );
		await expect( list.editPrice ).toHaveCount( 0 );
		await expect( list.editStockStatus ).toHaveCount( 0 );
		await list.statusCell.click();
		await list.skuCell.click();
		await list.priceCell.click();
		await list.stockCell.click();
		await expect( list.status ).toHaveCount( 0 );
		await expect( list.sku ).toHaveCount( 0 );
		await expect( list.regularPrice ).toHaveCount( 0 );
		await expect( list.stockStatus ).toHaveCount( 0 );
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
