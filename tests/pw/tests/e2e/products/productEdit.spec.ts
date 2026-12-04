import { test, expect } from '../../../utils/test';
import { adminAuth, apiContext, createProductViaApi } from '../../../utils/apiUtils';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath, seed } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'a trashed product is unavailable from its old edit link', async ( { page } ) => {
	const product = await createProductViaApi( `Trashed draft ${ Date.now() }` );
	const api = await apiContext( adminAuth() );
	const endpoint = `/wp-json/wc/v3/products/${ product }`;
	try {
		const trashed = await api.delete( endpoint );
		expect( trashed.ok() ).toBe( true );
		await page.goto( `${ dashboardPath }/edit-product/${ product }/` );
		await expect( page.getByRole( 'heading', { name: 'Product unavailable' } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Back to Product List' } ) ).toBeVisible();
	} finally {
		await api.delete( `${ endpoint }?force=true` );
		await api.dispose();
	}
} );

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
	const search = main.getByRole( 'textbox', { name: 'Search Product' } );
	await search.fill( seed.products.hoodie.name );
	await search.press( 'Enter' );
	await main.getByRole( 'link', { name: seed.products.hoodie.name, exact: true } ).click();

	await expect( title ).toHaveValue( seed.products.hoodie.name );
	await expect( update ).toBeVisible();
} );
