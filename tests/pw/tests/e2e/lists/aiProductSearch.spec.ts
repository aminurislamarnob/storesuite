import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { adminAuth, apiContext, createProductViaApi } from '../../../utils/apiUtils';
import { ADMIN_STATE, MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { listRow } from '../../../utils/listRows';
import { dashboardPath } from '../../../utils/testData';

/**
 * AI product search on the Products list: a sentence opens the list with the
 * matching filters. The answers come from the provisioning script's fake
 * generator (E2E_WITH_FAKE_AI=true), so the specs skip themselves without it;
 * with a real provider connected instead, a search would spend credits.
 */
const run = `AI search run ${ Date.now() }`;
const products = {
	wanted: `${ run } wanted`,
	cheaper: `${ run } cheaper`,
	inStock: `${ run } in stock`,
	expensive: `${ run } expensive`,
};
const created: number[] = [];

test.beforeAll( async () => {
	created.push(
		await createProductViaApi( products.wanted, { regular_price: '9', stock_status: 'outofstock' } ),
		await createProductViaApi( products.cheaper, { regular_price: '3', stock_status: 'outofstock' } ),
		await createProductViaApi( products.inStock, { regular_price: '9' } ),
		await createProductViaApi( products.expensive, { regular_price: '40', stock_status: 'outofstock' } )
	);
} );

test.afterAll( async () => {
	const api = await apiContext( adminAuth() );
	for ( const id of created ) {
		await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
	}
	await api.dispose();
} );

/** Open the Products list, skip without the fake generator, and return the search box. */
async function openSearch( page: Page ) {
	await page.goto( `${ dashboardPath }/products/` );
	test.skip(
		! ( await page.evaluate( () => Boolean( ( window as any ).StoreSuiteE2EFakeAI ) ) ),
		'The fake AI generator is not installed (E2E_WITH_FAKE_AI=true).'
	);

	const box = page.getByRole( 'search', { name: 'AI product search' } );
	return {
		box,
		sentence: box.getByRole( 'textbox', { name: 'What are you looking for?' } ),
		submit: box.getByRole( 'button', { name: 'Search with AI' } ),
		message: box.getByRole( 'status' ),
	};
}

/** Whether the list address holds exactly these query values. */
function holds( url: URL, query: Record< string, string > ) {
	const params = Object.fromEntries( url.searchParams );
	return Object.keys( params ).length === Object.keys( query ).length &&
		Object.entries( query ).every( ( [ key, value ] ) => params[ key ] === value );
}

test.describe( 'as a shop manager', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'a sentence opens the Products list with ordinary filters', async ( { page } ) => {
		const search = await openSearch( page );
		await search.sentence.fill( `out-of-stock "${ run }" under $10, cheapest first` );
		await search.submit.click();

		await expect( page ).toHaveURL( ( url ) =>
			holds( url, {
				search_by: run,
				stock_status: 'outofstock',
				price_max: '10',
				orderby: 'price',
				order: 'asc',
			} )
		);
		const names = page.locator( 'td.tbl-product-name a' );
		await expect( names ).toHaveText( [ products.cheaper, products.wanted ] );

		await test.step( 'the filter drawer shows the filters', async () => {
			await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
			const drawer = page.getByRole( 'dialog', { name: 'Filters', exact: true } );
			await expect( drawer.getByLabel( 'Filter by stock status' ) ).toHaveValue( 'outofstock' );
			await expect( drawer.getByLabel( /^Maximum price/ ) ).toHaveValue( '10' );
			await expect( drawer.getByLabel( 'Sort by' ) ).toHaveValue( 'price' );
		} );

		await test.step( 'the address can be opened again', async () => {
			await page.reload();
			await expect( names ).toHaveText( [ products.cheaper, products.wanted ] );
		} );
	} );

	test( 'says what to do when there are no filters or no answer', async ( { page } ) => {
		const search = await openSearch( page );
		const address = page.url();

		await search.sentence.fill( 'something nice' );
		await search.sentence.press( 'Enter' );
		await expect( search.message ).toContainText( 'Try naming a category, brand' );
		await expect( search.sentence ).toBeFocused();
		await expect( search.sentence ).toHaveValue( 'something nice' );

		await search.sentence.fill( 'hoodies while the provider is down' );
		await search.submit.click();
		await expect( search.message ).toContainText( 'Please try again' );
		expect( page.url() ).toBe( address );

		await search.sentence.fill( `"${ products.inStock }"` );
		await search.submit.click();
		await expect( page ).toHaveURL( ( url ) => holds( url, { search_by: products.inStock } ) );
		await expect( listRow( page, products.inStock ) ).toBeVisible();
	} );

	test( 'a site administrator can switch the search off', async ( { page, browser } ) => {
		const search = await openSearch( page );
		await expect( search.box ).toBeVisible();

		const admin = await browser.newContext( { storageState: ADMIN_STATE } );
		const settings = await admin.newPage();
		const setSearch = async ( on: boolean ) => {
			await settings.goto( '/wp-admin/admin.php?page=storesuite#/settings/ai' );
			const toggle = settings.getByRole( 'checkbox', { name: 'AI product search' } );
			await expect( toggle ).toBeVisible();
			if ( ( await toggle.isChecked() ) !== on ) {
				await toggle.click();
				const saved = settings.waitForResponse(
					( response ) => response.url().includes( 'storesuite/v1/settings' ) && response.request().method() === 'POST'
				);
				await settings.getByRole( 'button', { name: 'Save Changes' } ).click();
				expect( ( await saved ).ok() ).toBe( true );
			}
		};

		try {
			await setSearch( false );
			await page.reload();
			await expect( page.getByRole( 'textbox', { name: 'Search Product', exact: true } ) ).toBeVisible();
			await expect( search.box ).toHaveCount( 0 );
		} finally {
			await setSearch( true );
			await admin.close();
		}
	} );
} );

test.describe( 'as staff who may only view products', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'searches the Products list', async ( { page } ) => {
		const search = await openSearch( page );
		await search.sentence.fill( `out-of-stock "${ run }" under $10` );
		await search.submit.click();

		await expect( listRow( page, products.wanted ) ).toBeVisible();
		await expect( listRow( page, products.cheaper ) ).toBeVisible();
		await expect( listRow( page, products.inStock ) ).toHaveCount( 0 );
		await expect( listRow( page, products.expensive ) ).toHaveCount( 0 );
	} );
} );
