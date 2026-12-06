import { randomUUID } from 'node:crypto';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath, seed } from '../../../utils/testData';

const inventoryPath = `${ dashboardPath }/inventory/`;

test.use( { storageState: MANAGER_STATE } );

for ( const width of [ 320, 390, 834, 1440 ] ) {
	test( `a stock row's fields and Save fit the row at ${ width }px`, async ( { page } ) => {
		await page.setViewportSize( { width, height: 900 } );
		await page.goto( `${ inventoryPath }?search_by=${ seed.products.hoodie.sku }` );

		const product = page.getByRole( 'link', { name: seed.products.hoodie.name } );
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
