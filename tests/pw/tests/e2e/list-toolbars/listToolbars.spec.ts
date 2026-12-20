import type { Locator } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

const lists = [
	{ endpoint: 'products', title: 'All Products', add: 'Add Product', search: 'Search Product' },
	{ endpoint: 'orders', title: 'Orders', add: 'Add Order', search: 'Search Order' },
	{ endpoint: 'coupons', title: 'Coupons', add: 'Add Coupon', search: 'Search Coupon' },
	{ endpoint: 'categories', title: 'Categories', add: 'Add Category', search: 'Search Category' },
	{ endpoint: 'tags', title: 'Tags', add: 'Add Tag', search: 'Search Tag' },
	{ endpoint: 'brands', title: 'Brands', add: 'Add Brand', search: 'Search Brand' },
	{ endpoint: 'attributes', title: 'Attributes', add: 'Add Attribute' },
];

async function expectBesideTitle( add: Locator, title: Locator ) {
	await expect( title ).toBeInViewport( { ratio: 1 } );
	const titleBox = ( await title.boundingBox() )!;
	const addBox = ( await add.boundingBox() )!;
	expect( addBox.x ).toBeGreaterThanOrEqual( titleBox.x + titleBox.width );
	expect( addBox.y ).toBeLessThan( titleBox.y + titleBox.height );
	expect( addBox.y + addBox.height ).toBeGreaterThan( titleBox.y );
}

for ( const [ width, height ] of [ [ 320, 720 ], [ 390, 844 ], [ 834, 900 ], [ 1024, 768 ], [ 1440, 900 ], [ 1536, 900 ] ] ) {
	test( `list Add and search controls fit at ${ width } px`, async ( { page } ) => {
		await page.setViewportSize( { width, height } );
		const main = page.getByRole( 'main' );

		for ( const list of lists ) {
			await test.step( list.title, async () => {
				await page.goto( `${ dashboardPath }/${ list.endpoint }/` );

				const add = main.getByRole( 'link', { name: list.add, exact: true } );
				await expect( add ).toBeInViewport( { ratio: 1 } );
				if ( width <= 1024 ) {
					const title = main.getByRole( 'heading', { name: list.title, exact: true } );
					await expectBesideTitle( add, title );
				}

				if ( list.search ) {
					await expect( main.getByRole( 'textbox', { name: list.search, exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Columns', exact: true } ) ).toBeInViewport( { ratio: 1 } );
				}

				if ( list.endpoint === 'products' ) {
					await expect( main.getByRole( 'link', { name: 'Import', exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Export', exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Saved filters', exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Filter', exact: true } ) ).toBeInViewport( { ratio: 1 } );
				} else if ( list.endpoint === 'orders' ) {
					const search = main.getByRole( 'search' );
					await expect( search.getByRole( 'combobox', { name: 'Search By' } ) ).toBeInViewport( { ratio: 1 } );
					await expect( search.getByRole( 'button', { name: 'Search', exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Saved filters', exact: true } ) ).toBeInViewport( { ratio: 1 } );
					await expect( main.getByRole( 'button', { name: 'Filter', exact: true } ) ).toBeInViewport( { ratio: 1 } );
				}
			} );
		}
	} );
}

test( 'Orders submits the search text with its chosen Search By criterion', async ( { page } ) => {
	await page.setViewportSize( { width: 320, height: 720 } );
	await page.goto( `${ dashboardPath }/orders/` );

	const search = page.getByRole( 'main' ).getByRole( 'search' );
	await search.getByRole( 'textbox', { name: 'Search Order' } ).fill( 'alice@example.com' );
	await search.getByRole( 'combobox', { name: 'Search By' } ).selectOption( { label: 'Customer Email' } );
	await search.getByRole( 'button', { name: 'Search', exact: true } ).click();

	await expect( page ).toHaveURL( ( url ) =>
		url.searchParams.get( 'search_by' ) === 'alice@example.com' &&
		url.searchParams.get( 'search-filter' ) === 'customer_email'
	);
	await expect( search.getByRole( 'textbox', { name: 'Search Order' } ) ).toHaveValue( 'alice@example.com' );
	await expect( search.getByRole( 'combobox', { name: 'Search By' } ) ).toHaveValue( 'customer_email' );
} );

for ( const colorScheme of [ 'light', 'dark' ] as const ) {
	test( `keyboard focus marks the list search field in ${ colorScheme } mode`, async ( { page } ) => {
		await page.emulateMedia( { colorScheme } );
		await page.goto( `${ dashboardPath }/coupons/` );

		await expect( page.getByRole( 'button', { name: 'Toggle dark mode' } ) )
			.toHaveAttribute( 'aria-pressed', colorScheme === 'dark' ? 'true' : 'false' );

		const search = page.getByRole( 'textbox', { name: 'Search Coupon' } );
		const style = () =>
			search.evaluate( ( input ) => {
				const controls = [];
				for ( let field: HTMLElement | null = input; field && field.tagName !== 'FORM'; field = field.parentElement ) {
					const { borderColor, boxShadow } = getComputedStyle( field );
					controls.push( { borderColor, boxShadow } );
				}
				return controls;
			} );
		const resting = await style();

		await page.getByRole( 'main' ).getByRole( 'combobox' ).focus();
		const apply = page.getByRole( 'main' ).getByRole( 'button', { name: 'Apply', exact: true } );
		if ( await apply.isEnabled() ) {
			await page.keyboard.press( 'Tab' );
		}
		await page.keyboard.press( 'Tab' );
		await expect( search ).toBeFocused();
		await expect
			.poll( async () => ( await style() ).some( ( field, index ) =>
				field.borderColor !== resting[ index ].borderColor &&
				field.boxShadow !== 'none' &&
				field.boxShadow !== resting[ index ].boxShadow
			) )
			.toBe( true );
	} );
}
