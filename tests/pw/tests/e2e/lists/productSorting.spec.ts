import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { adminAuth, apiContext, createProductViaApi } from '../../../utils/apiUtils';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Sorting the Products list by its column headings and from the filter drawer,
 * on products of this run only: every list is searched by the run's name.
 */
const run = `Sort run ${ Date.now() }`;
const names = {
	apron: `${ run } apron`,
	bowl: `${ run } bowl`,
	cup: `${ run } cup`,
	// No SKU, stock quantity or price: last in either direction.
	plate: `${ run } plate`,
};
const created: number[] = [];

test.beforeAll( async () => {
	const { apron, bowl, cup, plate } = names;
	created.push(
		await createProductViaApi( apron, {
			sku: `${ run } 3`,
			regular_price: '300',
			manage_stock: true,
			stock_quantity: 9,
			date_created: '2024-05-02T12:00:00',
		} ),
		await createProductViaApi( bowl, {
			sku: `${ run } 1`,
			regular_price: '20',
			manage_stock: true,
			stock_quantity: 10,
			date_created: '2024-05-03T12:00:00',
		} ),
		await createProductViaApi( cup, {
			sku: `${ run } 2`,
			regular_price: '10',
			manage_stock: true,
			stock_quantity: 8,
			date_created: '2024-05-01T12:00:00',
		} ),
		await createProductViaApi( plate, { regular_price: '', date_created: '2024-05-04T12:00:00' } )
	);
} );

test.afterAll( async () => {
	const api = await apiContext( adminAuth() );
	for ( const id of created ) {
		await api.delete( `/wp-json/wc/v3/products/${ id }?force=true` );
	}
	await api.dispose();
} );

/** Open the Products list of this run, with more query values when given. */
async function openList( page: Page, query: Record< string, string > = {} ) {
	const params = new URLSearchParams( { search_by: run, ...query } );
	await page.goto( `${ dashboardPath }/products/?${ params }` );
}

/** A column heading of the Products list. */
function heading( page: Page, name: string ) {
	return page.getByRole( 'columnheader', { name, exact: true } );
}

/** Check that the list shows exactly these products, in this order. */
async function expectOrder( page: Page, expected: string[] ) {
	await expect( page.locator( 'td.tbl-product-name a' ) ).toHaveText( expected );
}

test.describe( 'as a shop manager', () => {
	test.use( { storageState: MANAGER_STATE } );

	const { apron, bowl, cup, plate } = names;
	const columns: Array< [ string, string, string[], string[] ] > = [
		[ 'Name', 'title', [ apron, bowl, cup, plate ], [ plate, cup, bowl, apron ] ],
		[ 'SKU', 'sku', [ bowl, cup, apron, plate ], [ apron, cup, bowl, plate ] ],
		[ 'Stock', 'stock', [ cup, apron, bowl, plate ], [ bowl, apron, cup, plate ] ],
		[ 'Price', 'price', [ cup, bowl, apron, plate ], [ apron, bowl, cup, plate ] ],
	];

	for ( const [ label, key, ascending, descending ] of columns ) {
		test( `sorts the Products list by ${ label } from its heading`, async ( { page } ) => {
			await openList( page );
			await expect( heading( page, label ) ).not.toHaveAttribute( 'aria-sort' );

			await heading( page, label ).getByRole( 'link' ).click();
			await expect( page ).toHaveURL(
				( url ) => url.searchParams.get( 'orderby' ) === key && url.searchParams.get( 'order' ) === 'asc'
			);
			await expect( heading( page, label ) ).toHaveAttribute( 'aria-sort', 'ascending' );
			await expectOrder( page, ascending );

			await heading( page, label ).getByRole( 'link' ).click();
			await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'order' ) === 'desc' );
			await expect( heading( page, label ) ).toHaveAttribute( 'aria-sort', 'descending' );
			await expectOrder( page, descending );

			for ( const [ other ] of columns.filter( ( column ) => column[ 0 ] !== label ) ) {
				await expect( heading( page, other ) ).not.toHaveAttribute( 'aria-sort' );
			}
		} );
	}

	test( 'sorts by creation date from the filter drawer and keeps the filters and search', async ( { page } ) => {
		await openList( page, { post_status: 'publish', date_from: '2024-05-02', price_min: '5' } );
		await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
		const drawer = page.getByRole( 'dialog', { name: 'Filters', exact: true } );
		await expect( drawer.getByLabel( 'Sort by' ) ).toHaveValue( '' );
		await drawer.getByLabel( 'Sort by' ).selectOption( { label: 'Date created' } );
		await drawer.getByLabel( 'Sort direction' ).selectOption( { label: 'Ascending' } );
		await drawer.getByRole( 'button', { name: 'Filter Products' } ).click();

		const keepsFilters = ( url: URL ) =>
			url.searchParams.get( 'search_by' ) === run &&
			url.searchParams.get( 'post_status' ) === 'publish' &&
			url.searchParams.get( 'date_from' ) === '2024-05-02' &&
			url.searchParams.get( 'price_min' ) === '5';
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'orderby' ) === 'date' && keepsFilters( url ) );
		await expectOrder( page, [ apron, bowl ] );

		await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
		await expect( drawer.getByLabel( 'Sort by' ) ).toHaveValue( 'date' );
		await expect( drawer.getByLabel( 'Sort direction' ) ).toHaveValue( 'asc' );
		await drawer.getByRole( 'button', { name: 'Close' } ).click();

		await heading( page, 'Price' ).getByRole( 'link' ).click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'orderby' ) === 'price' && keepsFilters( url ) );
		await expectOrder( page, [ bowl, apron ] );
	} );

	test( 'sorts by creation date from the address and ignores a sort it does not know', async ( { page } ) => {
		await openList( page, { orderby: 'date', order: 'asc' } );
		await expectOrder( page, [ cup, apron, bowl, plate ] );

		await openList( page );
		const unsorted = await page.locator( 'td.tbl-product-name a' ).allInnerTexts();
		await openList( page, { orderby: 'rating', order: 'asc' } );
		await expectOrder( page, unsorted );
	} );
} );

test.describe( 'as staff who may only view products', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'sorts the Products list', async ( { page } ) => {
		await openList( page );
		await heading( page, 'Price' ).getByRole( 'link' ).click();
		await expectOrder( page, [ names.cup, names.bowl, names.apron, names.plate ] );
	} );
} );
