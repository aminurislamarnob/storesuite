import { randomUUID } from 'node:crypto';
import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

const settingsPath = '/wp-json/storesuite/v1/settings';
const productsPath = '/wp-json/wc/v3/products';

test( 'a searched and filtered Products list keeps its filters on the next page and back', async ( { page } ) => {
	const api = await apiContext( adminAuth() );
	const run = randomUUID();
	const inStock = [ 'One', 'Two', 'Three' ].map( ( name ) => `Paged ${ name } ${ run }` );
	const soldOut = `Paged Sold Out ${ run }`;
	const productIds: number[] = [];
	// Shared site state: two rows per page here, put back afterwards.
	let previousPerPage: string | undefined;

	try {
		const settings = await parseJson< { storesuite_product_per_page?: string } >(
			await api.get( settingsPath )
		);
		previousPerPage = settings.storesuite_product_per_page ?? '';
		const update = await api.post( settingsPath, { data: { storesuite_product_per_page: '2' } } );
		expect( update.ok(), await update.text() ).toBeTruthy();

		for ( const name of [ ...inStock, soldOut ] ) {
			const response = await api.post( productsPath, {
				data: {
					name,
					type: 'simple',
					regular_price: '10',
					stock_status: name === soldOut ? 'outofstock' : 'instock',
				},
			} );
			expect( response.ok(), await response.text() ).toBeTruthy();
			productIds.push( ( await parseJson< { id: number } >( response ) ).id );
		}

		const main = page.getByRole( 'main' );
		const rows = main.getByRole( 'row' ).filter( { hasText: 'Paged' } );
		const pagination = main.locator( '.storesuite-pagination' );
		const keepsFilters = ( url: URL ) =>
			url.searchParams.get( 'search_by' ) === run &&
			url.searchParams.get( 'stock_status' ) === 'instock' &&
			url.hash === '';

		await page.goto( `${ dashboardPath }/products/` );
		const search = page.getByRole( 'textbox', { name: 'Search Product' } );
		await search.fill( run );
		await search.press( 'Enter' );
		await expect( page ).toHaveURL( ( url ) => url.searchParams.get( 'search_by' ) === run );
		await page.getByRole( 'button', { name: 'Filter', exact: true } ).click();
		const drawer = page.getByRole( 'dialog', { name: 'Filters', exact: true } );
		await drawer.getByRole( 'combobox', { name: 'Filter by stock status' } ).selectOption( 'instock' );
		await drawer.getByRole( 'button', { name: 'Filter Products' } ).click();
		await expect( page ).toHaveURL( keepsFilters );
		await expect( rows ).toHaveCount( 2 );
		const firstPage = await rows.allInnerTexts();

		await pagination.getByRole( 'link', { name: '2', exact: true } ).click();
		await expect( page ).toHaveURL( ( url ) => /\/products\/page\/2\/?$/.test( url.pathname ) && keepsFilters( url ) );
		await expect( search ).toHaveValue( run );
		await expect( rows ).toHaveCount( 1 );

		const shown = [ ...firstPage, ...( await rows.allInnerTexts() ) ].join( '\n' );
		for ( const name of inStock ) {
			expect( shown ).toContain( name );
		}
		expect( shown ).not.toContain( soldOut );

		await pagination.getByRole( 'link', { name: '1', exact: true } ).click();
		await expect( page ).toHaveURL( ( url ) => ! url.pathname.includes( '/page/2' ) && keepsFilters( url ) );
		await expect( rows ).toHaveCount( 2 );
	} finally {
		for ( const id of productIds ) {
			await api.delete( `${ productsPath }/${ id }?force=true` );
		}
		if ( previousPerPage !== undefined ) {
			await api.post( settingsPath, { data: { storesuite_product_per_page: previousPerPage } } );
		}
		await api.dispose();
	}
} );
