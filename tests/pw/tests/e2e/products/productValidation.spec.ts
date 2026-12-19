import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: ADMIN_STATE } );

test( 'product save reports required and out-of-range fields together in form order', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 834, height: 900 } );
	await page.goto( `${ dashboardPath }/add-new-product/` );
	const title = page.getByRole( 'textbox', { name: 'Product Title' } );
	const limit = page.getByRole( 'spinbutton', { name: 'Download limit' } );

	await page.getByRole( 'button', { name: 'Add Product' } ).click();
	await expect( title ).toBeFocused();
	await expect( title ).toHaveAccessibleDescription(
		'Please enter product title.'
	);

	await page.locator( 'label[for="_downloadable"]' ).click();
	await limit.fill( '-2' );
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( title ).toBeFocused();
	await expect( limit ).toHaveAccessibleDescription(
		/Leave blank for unlimited re-downloads.*greater than or equal to 0/
	);

	await title.fill( 'Product validation example' );
	await expect( title ).not.toHaveAttribute( 'aria-invalid' );
	await expect( limit ).toHaveAttribute( 'aria-invalid', 'true' );
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( limit ).toBeFocused();
	await expect( limit ).toBeInViewport( { ratio: 1 } );

	await limit.clear();
	await expect( limit ).not.toHaveAttribute( 'aria-invalid' );
	await expect( limit ).toHaveAccessibleDescription(
		'Leave blank for unlimited re-downloads.'
	);
} );
