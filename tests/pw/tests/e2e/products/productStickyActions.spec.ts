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
	for ( const viewport of [
		{ width: 1280, height: 800 },
		{ width: 390, height: 800 },
	] ) {
		test( `clicks beside the bar reach the form (${ viewport.width }px)`, async ( {
			page,
		} ) => {
			await page.setViewportSize( viewport );
			await page.goto( `${ dashboardPath }/add-new-product/` );

			const bar = page.locator( '#storesuite-product-sticky-actions' );
			const inner = bar.locator( '.storesuite-sticky-actions-inner' );

			// Dirty the form, then scroll its own Save button out of view.
			await page.locator( '#product_title' ).fill( 'Sticky bar check' );
			await page.evaluate( () =>
				window.scrollTo( 0, document.body.scrollHeight / 2 )
			);
			await expect( bar ).toHaveClass( /is-visible/ );
			await expect( inner ).toBeVisible();

			const outside = await page.evaluate( () => {
				const wrap = document
					.getElementById( 'storesuite-product-sticky-actions' )!
					.getBoundingClientRect();
				const box = document
					.querySelector(
						'#storesuite-product-sticky-actions .storesuite-sticky-actions-inner'
					)!
					.getBoundingClientRect();
				// Inside the wrapper, beside (or, on phones, just around) the bar.
				const x =
					box.left - wrap.left > 4 ? wrap.left + 2 : box.left + 2;
				const y =
					box.left - wrap.left > 4
						? box.top + box.height / 2
						: wrap.top + 1;
				const hit = document.elementFromPoint( x, y );
				return {
					inWrapper: y >= wrap.top && y <= wrap.bottom,
					onBar: !! hit?.closest( '.storesuite-sticky-actions' ),
				};
			} );
			expect( outside.inWrapper ).toBe( true );
			expect( outside.onBar ).toBe( false );

			// The bar's own buttons still take clicks.
			const save = bar.locator( 'button' ).last();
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
