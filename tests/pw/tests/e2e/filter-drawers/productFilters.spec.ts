import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { adminAuth, apiContext, createProductViaApi } from '../../../utils/apiUtils';
import { MANAGER_STATE, STAFF_STATES } from '../../../utils/authStates';
import { listRow } from '../../../utils/listRows';
import { dashboardPath } from '../../../utils/testData';

/**
 * The status, creation date and price filters of the Products filter drawer,
 * on products of this run only: every list is searched by the run's name.
 */
const run = `Filter run ${ Date.now() }`;
const products = {
	online: `${ run } online`,
	draft: `${ run } draft`,
	old: `${ run } old`,
	variable: `${ run } variable`,
};
const created: number[] = [];

test.beforeAll( async () => {
	created.push( await createProductViaApi( products.online, { regular_price: '15' } ) );
	created.push( await createProductViaApi( products.draft, { regular_price: '95', status: 'draft' } ) );
	created.push(
		await createProductViaApi( products.old, { regular_price: '200', date_created: '2024-05-10T12:00:00' } )
	);

	const variable = await createProductViaApi( products.variable, {
		type: 'variable',
		attributes: [ { name: 'Size', options: [ 'S', 'L' ], visible: true, variation: true } ],
	} );
	created.push( variable );

	const api = await apiContext( adminAuth() );
	for ( const [ option, price ] of [ [ 'S', '20' ], [ 'L', '80' ] ] ) {
		const variation = await api.post( `/wp-json/wc/v3/products/${ variable }/variations`, {
			data: { regular_price: price, attributes: [ { name: 'Size', option } ] },
		} );
		expect( variation.ok() ).toBe( true );
	}
	await api.dispose();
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

/** Open the filter drawer and return its fields and buttons. */
async function openDrawer( page: Page ) {
	await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
	const drawer = page.getByRole( 'dialog', { name: 'Filters', exact: true } );
	await expect( drawer ).toBeVisible();

	return {
		type: drawer.getByLabel( 'Filter by product type' ),
		status: drawer.getByLabel( 'Filter by status' ),
		from: drawer.getByLabel( 'Created from' ),
		to: drawer.getByLabel( 'Created to' ),
		min: drawer.getByLabel( /^Minimum price/ ),
		max: drawer.getByLabel( /^Maximum price/ ),
		apply: drawer.getByRole( 'button', { name: 'Filter Products' } ),
		reset: drawer.getByRole( 'link', { name: 'Reset' } ),
	};
}

/** Check that the list shows exactly these products of the run. */
async function expectListed( page: Page, names: string[] ) {
	for ( const name of Object.values( products ) ) {
		await expect( listRow( page, name ) ).toHaveCount( names.includes( name ) ? 1 : 0 );
	}
}

test.describe( 'as a shop manager', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'filters the Products list by status, creation date and price', async ( { page } ) => {
		await openList( page );
		await expectListed( page, Object.values( products ) );

		await test.step( 'by status', async () => {
			const drawer = await openDrawer( page );
			await expect( drawer.status.getByRole( 'option' ) ).toHaveText( [
				'All Statuses',
				'Online',
				'Pending Review',
				'Draft',
				'Private',
			] );
			await drawer.status.selectOption( 'draft' );
			await drawer.apply.click();
			await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'post_status' ) === 'draft' );
			await expectListed( page, [ products.draft ] );
		} );

		await test.step( 'by creation date', async () => {
			await openList( page );
			const drawer = await openDrawer( page );
			await drawer.from.fill( '2024-05-10' );
			await drawer.to.fill( '2024-05-10' );
			await drawer.apply.click();
			await expect( page ).toHaveURL(
				( url ) =>
					url.searchParams.get( 'date_from' ) === '2024-05-10' &&
					url.searchParams.get( 'date_to' ) === '2024-05-10'
			);
			await expectListed( page, [ products.old ] );
		} );

		await test.step( 'by a price range that lies between two variation prices', async () => {
			await openList( page );
			const drawer = await openDrawer( page );
			await drawer.min.fill( '40' );
			await drawer.max.fill( '60.50' );
			await drawer.apply.click();
			await expect( page ).toHaveURL(
				( url ) => url.searchParams.get( 'price_min' ) === '40' && url.searchParams.get( 'price_max' ) === '60.50'
			);
			await expectListed( page, [ products.variable ] );
		} );
	} );

	test( 'combines the filters, shows them when the drawer is reopened and resets them', async ( { page } ) => {
		await openList( page );
		let drawer = await openDrawer( page );
		await drawer.type.selectOption( 'simple' );
		await drawer.status.selectOption( 'publish' );
		await drawer.from.fill( '2024-05-11' );
		await drawer.max.fill( '100' );
		await drawer.apply.click();
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'search_by' ) === run );
		await expectListed( page, [ products.online ] );

		drawer = await openDrawer( page );
		await expect( drawer.type ).toHaveValue( 'simple' );
		await expect( drawer.status ).toHaveValue( 'publish' );
		await expect( drawer.from ).toHaveValue( '2024-05-11' );
		await expect( drawer.to ).toHaveValue( '' );
		await expect( drawer.min ).toHaveValue( '' );
		await expect( drawer.max ).toHaveValue( '100' );

		await drawer.reset.click();
		await expect( page ).toHaveURL( ( url ) => url.search === '' || url.search === '?' );
		drawer = await openDrawer( page );
		for ( const field of [ drawer.type, drawer.status, drawer.from, drawer.to, drawer.min, drawer.max ] ) {
			await expect( field ).toHaveValue( '' );
		}
	} );

	test( 'ignores filter values it cannot use', async ( { page } ) => {
		await openList( page, {
			post_status: 'trash',
			date_from: '2024-02-30',
			date_to: 'yesterday',
			price_min: '-5',
			price_max: 'cheap',
		} );
		await expectListed( page, Object.values( products ) );
	} );
} );

test.describe( 'as staff who may only view products', () => {
	test.use( { storageState: STAFF_STATES.readOnly } );

	test( 'filters the Products list', async ( { page } ) => {
		await openList( page );
		const drawer = await openDrawer( page );
		await drawer.status.selectOption( 'draft' );
		await drawer.min.fill( '90' );
		await drawer.apply.click();
		await expectListed( page, [ products.draft ] );
	} );
} );
