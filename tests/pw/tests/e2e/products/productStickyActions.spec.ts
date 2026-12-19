import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: ADMIN_STATE } );

/** The seeded ACF fixture is required. Fill it when the product form shows it. */
async function fillRequiredAcf( page: Page ) {
	const field = page.locator( 'input[name="storesuite_acf[field_e2e_text]"]:not([type="hidden"])' );
	if ( ( await field.count() ) > 0 ) {
		await field.fill( 'Cotton' );
	}
}

/**
 * The floating "Unsaved Changes" bar of the product form. Its wrapper spans
 * the whole content width; only the bar itself may take clicks, so the form
 * beside it stays usable.
 */
test.describe( 'product form sticky save bar', () => {
	test( 'a failed variation save keeps the product actions available for retry', async ( {
		page,
	} ) => {
		const api = await apiContext( adminAuth() );
		const productResponse = await api.post( '/wp-json/wc/v3/products', {
			data: {
				name: `Variable product ${ Date.now() }`,
				type: 'variable',
				attributes: [ { name: 'Color', variation: true, options: [ 'Blue' ] } ],
			},
		} );
		expect( productResponse.ok() ).toBe( true );
		const { id } = await parseJson< { id: number } >( productResponse );
		try {
			const variationResponse = await api.post(
				`/wp-json/wc/v3/products/${ id }/variations`,
				{
					data: {
						regular_price: '10',
						downloadable: true,
						attributes: [ { name: 'Color', option: 'Blue' } ],
					},
				}
			);
			expect( variationResponse.ok() ).toBe( true );

			await page.goto( `${ dashboardPath }/edit-product/${ id }/` );
			const row = page.locator( '.storesuite-variation-row' );
			await row.getByRole( 'link', { name: 'Edit variation' } ).click();
			const price = row.getByRole( 'textbox', { name: /Regular price/ } );
			await expect( price ).toHaveValue( '10' );
			const actions = page.getByRole( 'group', { name: 'Unsaved changes' } );
			const save = actions.getByRole( 'button', { name: 'Save' } );
			await expect( actions ).toBeHidden();

			const title = page.getByRole( 'textbox', { name: 'Product Title' } );
			const originalTitle = await title.inputValue();
			await title.fill( 'Temporary title' );
			await expect( actions ).toBeVisible();
			await title.fill( originalTitle );
			await expect( actions ).toBeHidden();

			const downloadLimit = row.getByRole( 'spinbutton', {
				name: 'Download limit',
			} );
			await downloadLimit.fill( '-2' );
			await row.getByRole( 'link', { name: 'Edit variation' } ).click();
			await expect( downloadLimit ).toBeHidden();
			await save.click();
			await expect( downloadLimit ).toBeFocused();
			await expect( downloadLimit ).toHaveAttribute(
				'aria-invalid',
				'true'
			);
			await downloadLimit.clear();
			await expect( downloadLimit ).not.toHaveAttribute(
				'aria-invalid',
				'true'
			);

			let rejectVariationSave = true;
			await page.route( '**/wp-admin/admin-ajax.php', async ( route ) => {
				const post = route.request().postData() || '';
				if ( rejectVariationSave && post.includes( 'storesuite_save_variations' ) ) {
					rejectVariationSave = false;
					await route.fulfill( { json: { success: false, data: { message: 'Variation save failed.' } } } );
					return;
				}
				await route.continue();
			} );

			await fillRequiredAcf( page );
			await price.fill( '12' );
			await save.click();
			const dialog = page.getByRole( 'dialog' );
			await expect( dialog ).toContainText( 'Variation save failed.' );
			await dialog.getByRole( 'button', { name: 'OK' } ).click();
			await expect( price ).toHaveValue( '12' );
			await expect( save ).toBeEnabled();
			await expect( save ).toBeVisible();
			await save.click();
			await expect( dialog ).toContainText( /success/i );
			await dialog.getByRole( 'button', { name: 'OK' } ).click();
			await expect( actions ).toBeHidden();
			await page.reload();
			await row.getByRole( 'link', { name: 'Edit variation' } ).click();
			await expect( price ).toHaveValue( '12' );
		} finally {
			await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
			await api.dispose();
		}
	} );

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
		try {
			await title.fill( name );
			await expect( save ).toBeVisible();
			await title.clear();
			await expect( save ).toBeHidden();
			await title.fill( name );
			await fillRequiredAcf( page );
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
		} finally {
			const api = await apiContext( adminAuth() );
			const result = await api.get( '/wp-json/wc/v3/products', { params: { search: name } } );
			if ( result.ok() ) {
				const products = await parseJson< Array< { id: number; name: string } > >( result );
				const product = products.find( ( item ) => item.name === name );
				if ( product ) {
					await api.delete( `/wp-json/wc/v3/products/${ product.id }?force=true` );
				}
			}
			await api.dispose();
		}
	} );

	test( 'older Product form overrides still toggle the sticky bar and discard edits', async ( {
		page,
	} ) => {
		await page.addInitScript( () => {
			document.addEventListener( 'DOMContentLoaded', () => {
				const form = document.querySelector( '#storesuite-add-product' )!;
				const actions = form.querySelector< HTMLElement >(
					'[data-storesuite-dirty-actions]'
				)!;
				const save = actions.querySelector< HTMLButtonElement >(
					'[data-storesuite-save]'
				)!;
				const discard = actions.querySelector(
					'[data-storesuite-discard]'
				)!;
				form.removeAttribute( 'data-storesuite-dirty-form' );
				form.removeAttribute( 'data-storesuite-dirty-exclude' );
				form.querySelector( '[data-storesuite-form-submit]' )!.removeAttribute( 'data-storesuite-form-submit' );
				actions.id = 'storesuite-product-sticky-actions';
				actions.removeAttribute( 'data-storesuite-dirty-actions' );
				actions.setAttribute( 'aria-hidden', 'true' );
				actions.hidden = false;
				save.removeAttribute( 'data-storesuite-save' );
				save.classList.add( 'storesuite-sticky-save' );
				save.type = 'submit';
				discard.removeAttribute( 'data-storesuite-discard' );
				discard.classList.add( 'storesuite-sticky-discard' );
			} );
		} );

		await page.goto( `${ dashboardPath }/add-new-product/` );
		const title = page.getByRole( 'textbox', { name: 'Product Title' } );
		const actions = page.locator( '#storesuite-product-sticky-actions' );
		await expect( actions ).toHaveAttribute( 'hidden', '' );
		await title.fill( 'Unsaved legacy form change' );
		await expect( actions ).toBeVisible();
		await actions.getByRole( 'button', { name: 'Discard' } ).click();
		await expect( title ).toHaveValue( '' );
		await expect( actions ).toBeHidden();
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
