import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

const lists = [
	{
		endpoint: 'products',
		drawerName: 'Filters',
		field: 'Filter by product type',
		value: 'simple',
		parameter: 'product_type',
		apply: 'Filter Products',
	},
	{
		endpoint: 'orders',
		drawerName: 'Filter Orders',
		field: 'Order Status',
		value: 'processing',
		parameter: 'order_status',
		apply: 'Apply Filters',
	},
];

for ( const { width, height, colorScheme } of [
	{ width: 390, height: 844, colorScheme: 'dark' },
	{ width: 834, height: 900, colorScheme: 'light' },
	{ width: 1024, height: 768, colorScheme: 'light' },
	{ width: 1440, height: 900, colorScheme: 'light' },
	{ width: 1536, height: 900, colorScheme: 'light' },
] as const ) {
	for ( const list of lists ) {
		test( `${ list.endpoint } filter drawer supports keyboard navigation at ${ width } px`, async ( { page } ) => {
			await page.setViewportSize( { width, height } );
			await page.emulateMedia( { colorScheme } );
			await page.goto( `${ dashboardPath }/${ list.endpoint }/` );

			const filter = page.getByRole( 'button', { name: 'Filter', exact: true } );
			const drawer = page.getByRole( 'dialog', { name: list.drawerName, exact: true } );
			const close = drawer.getByRole( 'button', { name: 'Close', exact: true } );
			const reset = drawer.getByRole( 'link', { name: 'Reset', exact: true } );

			if ( list.endpoint === 'products' ) {
				await expect( page.getByRole( 'button', { name: 'Export', exact: true } ) ).toBeVisible();
			}
			await expect( drawer ).toBeHidden();
			await expect( filter ).toHaveAttribute( 'aria-expanded', 'false' );

			await filter.press( 'Enter' );
			await expect( filter ).toHaveAttribute( 'aria-expanded', 'true' );
			await expect( close ).toBeFocused();
			await expect( close ).toBeInViewport();

			await page.keyboard.press( 'Shift+Tab' );
			await expect( reset ).toBeFocused();
			await page.keyboard.press( 'Tab' );
			await expect( close ).toBeFocused();

			await page.keyboard.press( 'Escape' );
			await expect( drawer ).toBeHidden();
			await expect( filter ).toHaveAttribute( 'aria-expanded', 'false' );
			await expect( filter ).toBeFocused();

			await page.keyboard.press( 'Space' );
			await expect( close ).toBeFocused();
			await page.keyboard.press( 'Enter' );
			await expect( drawer ).toBeHidden();
			await expect( filter ).toHaveAttribute( 'aria-expanded', 'false' );
			await expect( filter ).toBeFocused();
		} );
	}
}

for ( const list of lists ) {
	test( `${ list.endpoint } filter drawer applies and resets filters`, async ( { page } ) => {
		const search = list.endpoint === 'products' ? '?search_by=0' : '';
		await page.goto( `${ dashboardPath }/${ list.endpoint }/${ search }` );

		const filter = page.getByRole( 'button', { name: 'Filter', exact: true } );
		const drawer = page.getByRole( 'dialog', { name: list.drawerName, exact: true } );
		const field = drawer.getByRole( 'combobox', { name: list.field, exact: true } );

		await filter.click();
		await field.selectOption( list.value );
		await drawer.getByRole( 'button', { name: list.apply } ).click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( list.parameter ) === list.value );
		if ( search ) {
			await expect(
				page.getByRole( 'textbox', { name: 'Search Product' } )
			).toHaveValue( '0' );
		}

		await filter.click();
		await expect( field ).toHaveValue( list.value );
		await drawer.getByRole( 'link', { name: 'Reset' } ).click();
		await expect( page ).toHaveURL( ( url ) => ! url.searchParams.has( list.parameter ) );

		await filter.click();
		await expect( field ).toHaveValue( '' );
	} );
}

test( 'Product Export announces its dialog and restores focus when dismissed', async ( {
	page,
} ) => {
	await page.goto( `${ dashboardPath }/products/` );
	const exportButton = page.getByRole( 'button', {
		name: 'Export',
		exact: true,
	} );
	await expect( exportButton ).toHaveAttribute(
		'aria-controls',
		'storesuite-product-export-modal'
	);
	await expect( exportButton ).toHaveAttribute( 'aria-expanded', 'false' );
	await exportButton.press( 'Enter' );
	await expect( exportButton ).toHaveAttribute( 'aria-expanded', 'true' );
	await expect( page.getByRole( 'dialog' ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await expect( exportButton ).toHaveAttribute( 'aria-expanded', 'false' );
	await expect( exportButton ).toBeFocused();
} );
