import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath, seed } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'a shop manager can return to Product List from a stale edit link and open an existing product', async ( {
	page,
} ) => {
	await page.goto( `${ dashboardPath }/edit-product/2147483647/` );
	const main = page.getByRole( 'main' );
	const title = main.getByRole( 'textbox', { name: 'Product Title' } );
	const update = main.getByRole( 'button', { name: 'Update Product' } );

	await expect( main.getByRole( 'heading', { name: 'Product unavailable' } ) ).toBeVisible();
	await expect( title ).toHaveCount( 0 );
	await expect( update ).toHaveCount( 0 );

	await main.getByRole( 'link', { name: 'Back to Product List' } ).click();
	await expect( page ).toHaveURL( `${ dashboardPath }/products/` );
	await main.getByRole( 'link', { name: seed.products.hoodie.name, exact: true } ).click();

	await expect( title ).toHaveValue( seed.products.hoodie.name );
	await expect( update ).toBeVisible();
} );
