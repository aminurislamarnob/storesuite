import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: ADMIN_STATE } );

/**
 * The floating "Unsaved Changes" bar of the product form. Its wrapper spans
 * the whole content width; only the bar itself may take clicks, so the form
 * beside it stays usable.
 */
test.describe( 'product form sticky save bar', () => {
	test( 'saving a dirty product uses the existing validation and saves the product', async ( {
		page,
	} ) => {
		await page.goto( `${ dashboardPath }/add-new-product/` );
		const title = page.getByRole( 'textbox', { name: 'Product Title' } );
		const description = page.getByRole( 'textbox', {
			name: 'Short Description',
		} );
		const save = page.getByRole( 'button', { name: 'Save', exact: true } );
		const discard = page.getByRole( 'button', { name: 'Discard' } );
		await expect(
			page.getByRole( 'button', { name: 'Add Product' } )
		).toBeVisible();
		await expect( save ).toBeHidden();

		await description.fill( 'Unsaved description' );
		await save.click();
		await expect(
			page.getByText( 'Please enter product title.' )
		).toBeVisible();
		await Promise.all( [ page.waitForEvent( 'load' ), discard.click() ] );
		await expect( description ).toHaveValue( '' );
		await expect( save ).toBeHidden();

		const name = `Sticky actions product ${ Date.now() }`;
		await title.fill( name );
		await expect( save ).toBeVisible();
		await title.clear();
		await expect( save ).toBeHidden();
		await title.fill( name );
		await save.click();
		const confirmation = page.getByRole( 'dialog' );
		await expect( confirmation ).toContainText( /success/i );
		await confirmation.getByRole( 'button', { name: 'OK' } ).click();
		await expect( title ).toHaveValue( '' );
		await expect( save ).toBeHidden();

		await page.goto( `${ dashboardPath }/products/` );
		await expect(
			page.getByRole( 'row' ).filter( { hasText: name } )
		).toHaveCount( 1 );
	} );

	for ( const viewport of [
		{ width: 1280, height: 800 },
		{ width: 834, height: 900 },
		{ width: 390, height: 800 },
	] ) {
		test( `clicks beside the bar reach the form (${ viewport.width }px)`, async ( {
			page,
		} ) => {
			await page.setViewportSize( viewport );
			await page.goto( `${ dashboardPath }/add-new-product/` );

			const bar = page.getByRole( 'group', { name: 'Unsaved changes' } );

			// Dirty the form, then scroll its own Save button out of view.
			await page
				.getByRole( 'textbox', { name: 'Product Title' } )
				.fill( 'Sticky bar check' );
			await page.evaluate( () =>
				window.scrollTo( 0, document.body.scrollHeight / 2 )
			);
			await expect( bar ).toBeInViewport( { ratio: 1 } );

			const blocksPointer = await bar.evaluate( ( group ) => {
				const box = group.getBoundingClientRect();
				const hit = document.elementFromPoint(
					box.right + 8,
					box.top + box.height / 2
				);
				return hit === group.parentElement || group.contains( hit );
			} );
			expect( blocksPointer ).toBe( false );

			// The bar's own buttons still take clicks.
			const save = bar.getByRole( 'button', {
				name: 'Save',
				exact: true,
			} );
			const point = await save.evaluate( ( button ) => {
				const box = button.getBoundingClientRect();
				const hit = document.elementFromPoint(
					box.left + box.width / 2,
					box.top + box.height / 2
				);
				return !! hit && button.contains( hit );
			} );
			expect( point ).toBe( true );
		} );
	}
} );
