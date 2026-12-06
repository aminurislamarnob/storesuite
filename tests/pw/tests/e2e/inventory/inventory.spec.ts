import { randomUUID } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { seed } from '../../../utils/testData';
import { InventoryPage, inventoryPath } from './inventoryPage';

test.use( { storageState: MANAGER_STATE } );

const stockCheck = seed.inventory;
type StockCheckKey = keyof typeof stockCheck.products;

/**
 * The IDs of the inventory run's seeded products, looked up by SKU.
 *
 * @param api Administrator REST context.
 */
async function stockCheckIds( api: APIRequestContext ): Promise< Record< StockCheckKey, number > > {
	const ids = {} as Record< StockCheckKey, number >;
	for ( const [ key, product ] of Object.entries( stockCheck.products ) ) {
		const response = await api.get( `/wp-json/wc/v3/products?sku=${ product.sku }&_fields=id` );
		expect( response.ok(), await response.text() ).toBeTruthy();
		const [ found ] = await parseJson< Array< { id: number } > >( response );
		expect( found, `${ product.name } is seeded by bin/e2e-provision.sh` ).toBeTruthy();
		ids[ key as StockCheckKey ] = found.id;
	}
	return ids;
}

/**
 * Put the inventory run's products back to their seeded state.
 *
 * @param api Administrator REST context.
 * @param ids Product IDs by key.
 */
async function putBackStockCheck( api: APIRequestContext, ids: Record< StockCheckKey, number > ) {
	for ( const [ key, product ] of Object.entries( stockCheck.products ) ) {
		const response = await api.put( `/wp-json/wc/v3/products/${ ids[ key as StockCheckKey ] }`, {
			data: {
				backorders: 'no',
				low_stock_amount: null,
				...( product.stock === null
					? { manage_stock: false, stock_status: 'outofstock' }
					: { manage_stock: true, stock_quantity: product.stock } ),
			},
		} );
		expect( response.ok(), await response.text() ).toBeTruthy();
	}
}

test( 'a store owner filters, sorts and edits the stock list, follows a history and exports', async ( { page } ) => {
	const { beanie, candle, kettle, lantern, mitten } = stockCheck.products;
	const api = await apiContext( adminAuth() );
	const ids = await stockCheckIds( api );
	const inventory = new InventoryPage( page );

	try {
		// A run that stopped half-way may have left a change behind.
		await putBackStockCheck( api, ids );
		await page.setViewportSize( { width: 1440, height: 900 } );
		await inventory.goto( { search_by: stockCheck.search } );
		await expect( inventory.productNames() ).toHaveText( [ beanie.name, candle.name, kettle.name, lantern.name, mitten.name ] );

		// 1. "Out of stock" holds the products marked so by hand, which keep no count.
		await inventory.pick( inventory.statusFilter, 'Out of stock' );
		await expect( page ).toHaveURL( /[?&]stock_status=outofstock(&|$)/ );
		await expect( inventory.productNames() ).toHaveText( [ beanie.name, candle.name, kettle.name, lantern.name ] );
		const beanieRow = inventory.stockRow( beanie.name );
		await expect( beanieRow.getByRole( 'combobox', { name: 'Stock status' } ) ).toHaveText( 'Out of stock' );
		// Stock, low threshold and backorders.
		await expect( beanieRow.getByRole( 'cell', { name: '—', exact: true } ) ).toHaveCount( 3 );

		// 2. Lowest stock first; the rows without a quantity come last.
		await inventory.sortHeading( 'Stock' ).getByRole( 'button' ).click();
		await expect( inventory.sortHeading( 'Stock' ) ).toHaveAttribute( 'aria-sort', 'ascending' );
		await expect( page ).toHaveURL( /[?&]sort=stock(&|$)/ );
		await expect( inventory.productNames() ).toHaveText( [ candle.name, lantern.name, beanie.name, kettle.name ] );

		// 3. A row without stock management takes its status by hand, in place.
		const kettleRow = inventory.stockRow( kettle.name );
		const kettleStatus = kettleRow.getByRole( 'combobox', { name: 'Stock status' } );
		await inventory.pick( kettleStatus, 'In stock' );
		await expect( page.getByText( 'Stock updated.', { exact: true } ) ).toBeVisible();
		await expect( kettleStatus ).toHaveText( 'In stock' );
		// Stock management stays off.
		await expect( kettleRow.getByRole( 'spinbutton' ) ).toHaveCount( 0 );

		// 4. A stock-managed row: quantity, low-stock amount and backorders in one Save.
		const lanternRow = inventory.stockRow( lantern.name );
		const quantity = lanternRow.getByRole( 'spinbutton', { name: 'Stock quantity' } );
		const lowStock = lanternRow.getByRole( 'spinbutton', { name: 'Low stock amount' } );
		const backorders = lanternRow.getByRole( 'combobox', { name: 'Backorders' } );
		const save = lanternRow.getByRole( 'button', { name: 'Save', exact: true } );
		await expect( lanternRow.getByText( 'Out of stock', { exact: true } ) ).toBeVisible();
		await quantity.fill( '5' );
		await lowStock.fill( '6' );
		await inventory.pick( backorders, 'Allow, but notify customer' );
		await save.click();
		// Updated in place from what was saved: in stock now.
		await expect( lanternRow.getByText( 'In stock', { exact: true } ) ).toBeVisible();
		await expect( quantity ).toHaveValue( '5' );
		await expect( lowStock ).toHaveValue( '6' );
		await expect( backorders ).toHaveText( 'Allow, but notify customer' );
		await expect( save ).toBeDisabled();

		// 5. Its history: the change in plain words, before → after.
		await lanternRow.getByRole( 'link', { name: `View history of ${ lantern.name }` } ).click();
		await expect( page ).toHaveURL( new RegExp( `[?&]view=log&product_id=${ ids.lantern }(&|$)` ) );
		await expect( inventory.logProductFilter ).toContainText( lantern.name );
		await expect( inventory.logRows().first().getByRole( 'cell' ) ).toHaveText( [
			/\S/,
			lantern.name,
			'0 → 5',
			'Manual edit',
			/.*/,
			/\S/,
		] );
		// The Kettle's status change is in the log, but not in the Lantern's history.
		await expect( inventory.log.getByRole( 'cell', { name: kettle.name, exact: true } ) ).toHaveCount( 0 );

		// 6. Back on the list, the search, filter and sort are kept and the
		// list is read again; the file holds exactly the rows they show.
		await page.goBack();
		await expect( inventory.statusFilter ).toHaveText( 'Out of stock' );
		await expect( inventory.sortHeading( 'Stock' ) ).toHaveAttribute( 'aria-sort', 'ascending' );
		await expect( inventory.productNames() ).toHaveText( [ candle.name, beanie.name ] );
		const csv = await inventory.exportCsv();
		expect( csv.filename ).toBe( 'storesuite-inventory.csv' );
		expect( csv.rows ).toEqual( [
			[ 'ID', 'Product', 'SKU', 'Type', 'Stock managed', 'Status', 'Stock', 'Low threshold', 'Backorders' ],
			[ String( ids.candle ), candle.name, candle.sku, 'Simple product', 'Yes', 'Out of stock', '0', String( seed.lowStockThreshold ), 'Do not allow' ],
			[ String( ids.beanie ), beanie.name, beanie.sku, 'Simple product', 'No', 'Out of stock', '', '', 'Do not allow' ],
		] );
	} finally {
		await putBackStockCheck( api, ids );
		await api.dispose();
	}
} );

test.describe( 'with Inventory view only', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'a staff member sees the stock list without edit controls or Export', async ( { page } ) => {
		const { beanie, mitten } = stockCheck.products;
		const inventory = new InventoryPage( page );
		await inventory.goto( { search_by: stockCheck.search } );

		const mittenRow = inventory.stockRow( mitten.name );
		const beanieRow = inventory.stockRow( beanie.name );
		await expect( mittenRow.getByRole( 'cell', { name: String( mitten.stock ), exact: true } ) ).toBeVisible();
		await expect( beanieRow.getByText( 'Out of stock', { exact: true } ) ).toBeVisible();

		// Nothing to change, select or download.
		await expect( inventory.stockTable.getByRole( 'spinbutton' ) ).toHaveCount( 0 );
		await expect( inventory.stockTable.getByRole( 'combobox' ) ).toHaveCount( 0 );
		await expect( inventory.stockTable.getByRole( 'checkbox' ) ).toHaveCount( 0 );
		await expect( inventory.stockTable.getByRole( 'button', { name: 'Save' } ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'combobox', { name: 'Bulk action' } ) ).toHaveCount( 0 );
		await expect( inventory.exportButton ).toHaveCount( 0 );

		// Looking around stays possible.
		await expect( inventory.statusFilter ).toBeVisible();
		await expect( inventory.sortHeading( 'Stock' ).getByRole( 'button' ) ).toBeVisible();
		await expect( beanieRow.getByRole( 'link', { name: `View history of ${ beanie.name }` } ) ).toBeVisible();
	} );
} );

for ( const width of [ 320, 390, 834, 1440 ] ) {
	test( `a stock row's fields and Save fit the row at ${ width }px`, async ( { page } ) => {
		await page.setViewportSize( { width, height: 900 } );
		await page.goto( `${ inventoryPath }?search_by=${ seed.products.hoodie.sku }` );

		const product = page.getByRole( 'link', { name: seed.products.hoodie.name, exact: true } );
		const row = page.getByRole( 'row' ).filter( { has: product } );
		const quantity = row.getByRole( 'spinbutton', { name: 'Stock quantity' } );
		const fields = [
			quantity,
			row.getByRole( 'spinbutton', { name: 'Low stock amount' } ),
			row.getByRole( 'combobox', { name: 'Backorders' } ),
		];
		const save = row.getByRole( 'button', { name: 'Save', exact: true } );
		await expect( row.getByText( seed.products.hoodie.sku ) ).toBeVisible();
		await expect( row.getByText( 'In stock', { exact: true } ) ).toBeVisible();
		for ( const control of [ ...fields, save ] ) {
			await expect( control ).toBeVisible();
		}

		const rowBox = ( await row.boundingBox() )!;
		const productBox = ( await product.boundingBox() )!;
		const quantityBox = ( await quantity.boundingBox() )!;
		const saveBox = ( await save.boundingBox() )!;
		for ( const control of [ ...fields, save ] ) {
			const box = ( await control.boundingBox() )!;
			expect( box.x ).toBeGreaterThanOrEqual( rowBox.x );
			expect( box.x + box.width ).toBeLessThanOrEqual( rowBox.x + rowBox.width );
		}
		if ( width < 768 ) {
			// A card: every field on screen, the Save below them.
			for ( const control of [ ...fields, save ] ) {
				const box = ( await control.boundingBox() )!;
				expect( box.x + box.width ).toBeLessThanOrEqual( width );
			}
			expect( quantityBox.y ).toBeGreaterThan( productBox.y + productBox.height );
			expect( saveBox.y ).toBeGreaterThan( quantityBox.y + quantityBox.height );
		} else {
			// A table row: the Save ends the row, level with the quantity.
			expect( Math.abs( quantityBox.y - saveBox.y ) ).toBeLessThan( 2 );
			expect( saveBox.x ).toBeGreaterThan( quantityBox.x );
		}
	} );
}

test( 'on a phone a row without stock management has no empty Actions line, and statuses read as WooCommerce writes them', async ( { page } ) => {
	const { beanie, candle } = stockCheck.products;
	const inventory = new InventoryPage( page );
	await page.setViewportSize( { width: 390, height: 844 } );
	await inventory.goto( { search_by: stockCheck.search } );

	const beanieRow = inventory.stockRow( beanie.name );
	const candleRow = inventory.stockRow( candle.name );
	// As shown, not just as written in the page: "Out of stock", as in the
	// status select's options and WooCommerce.
	await expect( beanieRow.getByRole( 'combobox', { name: 'Stock status' } ) ).toHaveText( 'Out of stock', { useInnerText: true } );
	await expect( candleRow.getByText( 'Out of stock', { exact: true } ) ).toHaveText( 'Out of stock', { useInnerText: true } );

	// Each cell is a labelled line of the card. A row without stock
	// management has nothing to save, so no "Actions" line.
	await expect( candleRow.locator( 'td[data-title="Actions"]' ) ).toBeVisible();
	await expect( beanieRow.locator( 'td[data-title="Actions"]' ) ).toBeHidden();
	await expect( beanieRow.locator( 'td[data-title="Backorders"]' ) ).toBeVisible();
} );

test( 'Bulk stock updates require a selected row, an action, and a valid quantity', async ( { page } ) => {
	await page.goto( `${ inventoryPath }?search_by=${ seed.products.hoodie.sku }` );

	const apply = page.getByRole( 'button', { name: 'Apply', exact: true } );
	const row = page.getByRole( 'checkbox', { name: 'Select stock row', exact: true } );

	await expect( apply ).toBeDisabled();
	await row.check();
	await expect( apply ).toBeDisabled();

	const action = page.getByRole( 'combobox', { name: 'Bulk action' } );
	const quantity = page.getByRole( 'spinbutton', { name: 'Bulk quantity' } );
	await action.click();
	await page.getByRole( 'option', { name: 'Set stock to' } ).click();
	await expect( apply ).toBeDisabled();

	await quantity.fill( '0' );
	await expect( apply ).toBeEnabled();
	await quantity.fill( '-1' );
	await expect( apply ).toBeDisabled();
	await quantity.fill( '1.5' );
	await expect( apply ).toBeDisabled();

	await quantity.fill( '0' );
	for ( const operation of [ 'Increase by', 'Decrease by' ] ) {
		await action.click();
		await page.getByRole( 'option', { name: operation } ).click();
		await expect( apply ).toBeDisabled();
	}

	await quantity.fill( '2' );
	await expect( apply ).toBeEnabled();
	await action.click();
	await page.getByRole( 'option', { name: 'Bulk actions' } ).click();
	await expect( apply ).toBeDisabled();
} );

test( 'Movement log keeps its columns and hints when horizontal scrolling is needed', async ( { page } ) => {
	await page.setViewportSize( { width: 1440, height: 900 } );
	await page.goto( `${ inventoryPath }?view=log` );

	const table = page.getByRole( 'table' );
	const columns = table.getByRole( 'columnheader' );
	const hint = page.getByText( 'Scroll horizontally to see all columns.' );
	await expect( columns ).toHaveText( [ 'When', 'Product', 'Change', 'Type', 'Reference', 'By' ] );
	await expect( hint ).toBeHidden();

	for ( const width of [ 834, 390, 320, 1440 ] ) {
		await page.setViewportSize( { width, height: 900 } );

		if ( width < 768 ) {
			await expect( hint ).toBeVisible();
			const scrollArea = page.getByRole( 'region', { name: 'Movement log' } );
			await scrollArea.focus();
			const initialOffset = await scrollArea.evaluate( ( element ) => element.scrollLeft );
			await page.keyboard.press( 'ArrowRight' );
			await expect.poll( () => scrollArea.evaluate( ( element ) => element.scrollLeft ) ).toBeGreaterThan( initialOffset );
		} else {
			await expect( hint ).toBeHidden();
		}

		const boxes = await columns.evaluateAll( ( cells ) =>
			cells.map( ( cell ) => {
				const { x, y } = cell.getBoundingClientRect();
				return { x, y };
			} )
		);
		expect( boxes[ 5 ].x ).toBeGreaterThan( boxes[ 0 ].x );
		expect( boxes[ 5 ].y ).toBe( boxes[ 0 ].y );
	}
} );

test( 'a quantity saved from a phone updates its stock row only', async ( { page } ) => {
	const api = await apiContext( adminAuth() );
	const productIds: number[] = [];
	const prefix = `Inventory-${ randomUUID() }`;
	const targetName = `${ prefix } Target`;
	const otherName = `${ prefix } Other`;

	async function seedProduct( name: string, quantity: number ) {
		const response = await api.post( '/wp-json/wc/v3/products', {
			data: {
				name,
				type: 'simple',
				regular_price: '10',
				manage_stock: true,
				stock_quantity: quantity,
				low_stock_amount: 7,
			},
		} );
		expect( response.ok(), await response.text() ).toBeTruthy();
		productIds.push( ( await parseJson< { id: number } >( response ) ).id );
	}

	function stockRow( name: string ) {
		return page.getByRole( 'row' ).filter( {
			has: page.getByRole( 'link', { name, exact: true } ),
		} );
	}

	try {
		await seedProduct( targetName, 12 );
		await seedProduct( otherName, 20 );
		await page.setViewportSize( { width: 320, height: 720 } );
		await page.goto( `${ inventoryPath }?search_by=${ encodeURIComponent( prefix ) }` );

		const target = stockRow( targetName );
		const quantity = target.getByRole( 'spinbutton', { name: 'Stock quantity' } );
		const save = target.getByRole( 'button', { name: 'Save', exact: true } );
		const otherQuantity = stockRow( otherName ).getByRole( 'spinbutton', { name: 'Stock quantity' } );
		await expect( target.getByRole( 'spinbutton', { name: 'Low stock amount' } ) ).toHaveValue( '7' );
		await expect( quantity ).toHaveValue( '12' );
		await expect( otherQuantity ).toHaveValue( '20' );

		await quantity.fill( '5' );
		await save.click();
		await expect( page.getByText( 'Stock updated.', { exact: true } ) ).toBeVisible();
		await expect( save ).toBeDisabled();
		await expect( quantity ).toHaveValue( '5' );
		await expect( otherQuantity ).toHaveValue( '20' );

		await page.reload();
		await expect( quantity ).toHaveValue( '5' );
		await expect( otherQuantity ).toHaveValue( '20' );
	} finally {
		await Promise.all( productIds.map( ( id ) => api.delete( `/wp-json/wc/v3/products/${ id }?force=true` ) ) );
		await api.dispose();
	}
} );
