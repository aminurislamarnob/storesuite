import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'a shop manager can discard and save coupon edits on a phone', async ( {
	page,
} ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	await page.goto( `${ dashboardPath }/add-new-coupon/` );

	const code = page.getByRole( 'textbox', { name: 'Coupon Code' } );
	const amount = page.getByRole( 'spinbutton', { name: 'Coupon Amount' } );
	const save = page.getByRole( 'button', { name: 'Save', exact: true } );
	const discard = page.getByRole( 'button', { name: 'Discard' } );
	await expect(
		page.getByRole( 'button', { name: 'Create Coupon' } )
	).toBeVisible();
	await expect( save ).toBeHidden();

	await page.getByRole( 'link', { name: 'Generate coupon code' } ).click();
	await expect( code ).not.toHaveValue( '' );
	await expect( discard ).toBeInViewport( { ratio: 1 } );
	await save.click();
	await expect( page.getByText( 'Coupon amount is required' ) ).toBeVisible();
	await Promise.all( [ page.waitForEvent( 'load' ), discard.click() ] );
	await expect( code ).toHaveValue( '' );
	await expect( discard ).toBeHidden();

	const uniqueCode = `e2e-sticky-${ Date.now() }`;
	await code.fill( uniqueCode );
	await amount.fill( '5' );
	await page
		.getByRole( 'spinbutton', { name: 'Limit Usage to X Items' } )
		.click();
	await page.keyboard.type( '1' );
	await expect( save ).toBeInViewport( { ratio: 1 } );
	await save.click();
	await expect( page ).toHaveURL( /\/coupons\// );
	await expect(
		page.getByRole( 'row' ).filter( { hasText: uniqueCode } )
	).toHaveCount( 1 );
} );
