import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'coupon save focuses the first error and retains amount instructions as errors clear', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	await page.goto( `${ dashboardPath }/add-new-coupon/` );

	const code = page.getByRole( 'textbox', { name: 'Coupon Code' } );
	const amount = page.getByRole( 'spinbutton', { name: 'Coupon Amount' } );
	const create = page.getByRole( 'button', { name: 'Create Coupon' } );
	const save = page.getByRole( 'button', { name: 'Save', exact: true } );

	await create.click();
	await expect( code ).toBeFocused();
	await expect( code ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( code ).toHaveAccessibleDescription(
		/Coupon code is required/
	);
	await expect( page.getByText( 'Coupon code is required.' ) ).toBeVisible();
	await expect( amount ).toHaveAccessibleDescription(
		/Value of the coupon.*Coupon amount is required/
	);

	await code.fill( '  ' );
	await expect( code ).toHaveAttribute( 'aria-invalid', 'true' );
	await page.getByRole( 'link', { name: 'Generate coupon code' } ).click();
	await expect( code ).not.toHaveAttribute( 'aria-invalid' );
	await expect( page.getByText( 'Coupon code is required.' ) ).toHaveCount(
		0
	);

	await amount.fill( '-1' );
	await save.click();
	await expect( amount ).toBeFocused();
	await expect( amount ).toBeInViewport( { ratio: 1 } );
	await expect( amount ).toHaveAccessibleDescription(
		/Value of the coupon.*greater than or equal to 0/
	);

	await amount.fill( '5' );
	await expect( amount ).not.toHaveAttribute( 'aria-invalid' );
	await expect( amount ).toHaveAccessibleDescription(
		'Value of the coupon.'
	);
} );
