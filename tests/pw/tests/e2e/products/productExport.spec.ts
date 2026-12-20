import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * The Products list's Export dialog. The button is shown per role in
 * access/staffRoles.spec.ts; the files themselves are covered by PHPUnit.
 */
test.use( { storageState: MANAGER_STATE } );

const dialogOf = ( page: Page ) => page.getByRole( 'dialog', { name: 'Export products to a CSV file' } );

test( 'the bulk action Export asks for at least one product when none is ticked', async ( { page } ) => {
	await page.goto( `${ dashboardPath }/products/` );
	await page.getByRole( 'combobox', { name: 'Bulk actions' } ).selectOption( { label: 'Export' } );
	await page.getByRole( 'button', { name: 'Apply', exact: true } ).click();

	await expect( page.getByText( 'Choose at least one product to export.' ) ).toBeVisible();
	await expect( dialogOf( page ) ).toBeHidden();
} );

test( 'the bulk action Export says how many products are ticked', async ( { page } ) => {
	await page.goto( `${ dashboardPath }/products/` );
	const boxes = page.locator( 'input[name="bulk_product_ids[]"]' );

	for ( const [ index, sentence ] of [ 'You are about to export 1 product.', 'You are about to export 2 products.' ].entries() ) {
		await boxes.nth( index ).check( { force: true } );
		await page.getByRole( 'combobox', { name: 'Bulk actions' } ).selectOption( { label: 'Export' } );
		await page.getByRole( 'button', { name: 'Apply', exact: true } ).click();
		await expect( dialogOf( page ) ).toContainText( `${ sentence } To export all products, clear your selection.` );
		await page.keyboard.press( 'Escape' );
		await expect( dialogOf( page ) ).toBeHidden();
	}
} );

test( 'the dialog says why an export was refused and stays open until Escape', async ( { page } ) => {
	let requests = 0;
	let answer = () => {};
	const answered = new Promise< void >( ( resolve ) => ( answer = resolve ) );
	await page.route( '**/admin-ajax.php', async ( route ) => {
		if ( ! ( route.request().postData() ?? '' ).includes( 'action=storesuite_product_export' ) ) {
			return route.continue();
		}
		requests++;
		await answered;
		return route.fulfill( { status: 400, json: { success: false, data: { error: 'Refused for this test.' } } } );
	} );
	await page.goto( `${ dashboardPath }/products/` );
	await page.getByRole( 'button', { name: 'Export', exact: true } ).click();
	const submit = dialogOf( page ).getByRole( 'button', { name: 'Generate CSV' } );
	const progress = dialogOf( page ).getByRole( 'progressbar', { name: 'Export progress' } );
	await expect( progress ).toBeHidden();
	await submit.click();
	await expect( submit ).toBeDisabled();
	await expect( progress ).toBeVisible();
	await page.keyboard.press( 'Enter' );
	answer();

	await expect( page.getByText( 'Refused for this test.' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'OK', exact: true } ).click();
	await expect( submit ).toBeEnabled();
	await expect( submit ).toBeFocused();
	await expect( progress ).toBeHidden();
	expect( requests ).toBe( 1 );

	await page.keyboard.press( 'Escape' );
	await expect( dialogOf( page ) ).toBeHidden();
} );
