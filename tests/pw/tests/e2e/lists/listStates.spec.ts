import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath, seed, users } from '../../../utils/testData';

test.use( { storageState: MANAGER_STATE } );

test( 'the Customer directory returns to the last available page after records are removed', async ( {
	page,
} ) => {
	let visitedPageTwo = false;
	await page.route(
		( url ) => url.pathname.endsWith( '/storesuite/v1/customers' ),
		async ( route ) => {
			const query = new URL( route.request().url() ).searchParams;
			if ( query.get( 'page' ) === '2' ) {
				visitedPageTwo = true;
				await route.fulfill( { json: { items: [], total: 1 } } );
				return;
			}
			if ( visitedPageTwo ) {
				await route.continue();
				return;
			}
			const response = await route.fetch();
			const data = await response.json();
			await route.fulfill( {
				response,
				json: { ...data, total: Number( query.get( 'per_page' ) ) + 1 },
			} );
		}
	);
	await page.goto( `${ dashboardPath }/customers/` );
	await page.getByRole( 'button', { name: 'Page 2', exact: true } ).click();
	await expect.poll( () => visitedPageTwo ).toBe( true );
	const region = page.getByRole( 'region', { name: 'Customer directory' } );
	await expect( region.getByRole( 'link' ).first() ).toBeVisible();
	await expect( region.getByText( 'No customers yet.' ) ).toBeHidden();
} );

test( 'a stale Inventory page returns to available rows without dropping the search', async ( {
	page,
} ) => {
	const product = seed.products.hoodie;
	await page.goto(
		`${ dashboardPath }/inventory/?search_by=${ product.sku }&paged=2`
	);
	const table = page.getByRole( 'table', { name: 'Inventory stock' } );
	await expect(
		table.getByRole( 'link', { name: product.name } )
	).toBeVisible();
	await expect( page ).toHaveURL(
		( url ) =>
			url.searchParams.get( 'search_by' ) === product.sku &&
			! url.searchParams.has( 'paged' )
	);
} );

test( 'the Customer directory can retry a failed search without losing the query', async ( {
	page,
} ) => {
	const region = page.getByRole( 'region', { name: 'Customer directory' } );
	const search = page.getByRole( 'searchbox', { name: 'Search customers' } );
	const match = users.customer.username;
	const routeList = ( url: URL ) =>
		url.pathname.endsWith( '/storesuite/v1/customers' ) &&
		url.searchParams.get( 'search' ) === match;
	let release!: () => void;
	const delay = new Promise< void >( ( resolve ) => {
		release = resolve;
	} );
	await page.route(
		routeList,
		async ( route ) => {
			await delay;
			await route.fulfill( {
				status: 503,
				json: { message: 'Customer directory unavailable.' },
			} );
		},
		{ times: 1 }
	);
	await page.goto( `${ dashboardPath }/customers/` );
	await expect( region ).toHaveAttribute( 'aria-busy', 'false' );

	await search.fill( match );
	try {
		await expect( region ).toHaveAttribute( 'aria-busy', 'true' );
		await expect(
			page.getByText( 'Loading customers…', { exact: true } )
		).toHaveCount( 1 );
	} finally {
		release();
	}
	await expect( region ).toHaveAttribute( 'aria-busy', 'false' );
	const retry = page.getByRole( 'button', { name: 'Retry', exact: true } );
	await expect( retry ).toBeVisible();
	await expect(
		page
			.getByText( 'Customer directory unavailable.' )
			.filter( { visible: true } )
			.first()
	).toBeVisible();
	await expect( region.getByRole( 'cell' ) ).toHaveCount( 0 );
	await expect(
		page.getByText( '0 customers', { exact: true } )
	).toBeHidden();

	const repeatedRead = page.waitForResponse( ( response ) =>
		routeList( new URL( response.url() ) )
	);
	await retry.press( 'Enter' );
	expect( ( await repeatedRead ).ok() ).toBeTruthy();
	await expect( search ).toHaveValue( match );
	await expect( region.getByRole( 'link' ).first() ).toBeVisible();
	await expect( retry ).toBeHidden();
} );

test( 'the Customer directory distinguishes an empty store from a search with no matches', async ( {
	page,
} ) => {
	await page.route(
		( url ) =>
			url.pathname.endsWith( '/storesuite/v1/customers' ) &&
			! url.searchParams.get( 'search' ),
		( route ) => route.fulfill( { json: { items: [], total: 0 } } ),
		{ times: 1 }
	);
	await page.goto( `${ dashboardPath }/customers/` );
	const region = page.getByRole( 'region', { name: 'Customer directory' } );
	await expect( region.getByText( 'No customers yet.' ) ).toBeVisible();

	await page
		.getByRole( 'searchbox', { name: 'Search customers' } )
		.fill( 'missing-customer-276' );
	await expect( region.getByText( 'No matching customers.' ) ).toBeVisible();
	await expect( region.getByText( 'No customers yet.' ) ).toBeHidden();
} );

test( 'the Inventory Stock list exposes loading and retries the current search and filters', async ( {
	page,
} ) => {
	const product = seed.products.hoodie;
	const routeList = ( url: URL ) =>
		url.pathname.endsWith( '/storesuite/v1/inventory' ) &&
		url.searchParams.get( 'search' ) === product.sku &&
		url.searchParams.get( 'stock_status' ) === 'instock';
	let release!: () => void;
	const delay = new Promise< void >( ( resolve ) => {
		release = resolve;
	} );
	await page.route(
		routeList,
		async ( route ) => {
			await delay;
			await route.fulfill( {
				status: 503,
				json: { message: 'Inventory stock unavailable.' },
			} );
		},
		{ times: 1 }
	);
	await page.goto(
		`${ dashboardPath }/inventory/?search_by=${ product.sku }&stock_status=instock`
	);
	const table = page.getByRole( 'table', { name: 'Inventory stock' } );
	try {
		await expect( table ).toHaveAttribute( 'aria-busy', 'true' );
		await expect(
			page.getByRole( 'status' ).filter( { hasText: 'Loading stock…' } )
		).toHaveCount( 1 );
	} finally {
		release();
	}
	await expect( table ).toHaveAttribute( 'aria-busy', 'false' );
	const retry = page.getByRole( 'button', { name: 'Retry', exact: true } );
	await expect( retry ).toBeVisible();
	await expect(
		page
			.getByText( 'Inventory stock unavailable.' )
			.filter( { visible: true } )
			.first()
	).toBeVisible();
	await expect( table.getByRole( 'cell' ) ).toHaveCount( 0 );

	const repeatedRead = page.waitForResponse( ( response ) =>
		routeList( new URL( response.url() ) )
	);
	await retry.press( 'Enter' );
	expect( ( await repeatedRead ).ok() ).toBeTruthy();
	await expect(
		page.getByPlaceholder( 'Search product or SKU' )
	).toHaveValue( product.sku );
	await expect(
		table.getByRole( 'link', { name: product.name } )
	).toBeVisible();
	await expect( retry ).toBeHidden();
} );

test( 'the Inventory Stock list distinguishes an empty collection from a search with no matches', async ( {
	page,
} ) => {
	await page.route(
		( url ) =>
			url.pathname.endsWith( '/storesuite/v1/inventory' ) &&
			! url.searchParams.get( 'search' ),
		( route ) =>
			route.fulfill( {
				json: {
					items: [],
					total: 0,
					total_pages: 0,
					totals: { low: 0 },
				},
			} ),
		{ times: 1 }
	);
	await page.goto( `${ dashboardPath }/inventory/` );
	const table = page.getByRole( 'table', { name: 'Inventory stock' } );
	await expect(
		table.getByText( 'No stock-managed products yet.' )
	).toBeVisible();

	await page
		.getByPlaceholder( 'Search product or SKU' )
		.fill( 'missing-stock-276' );
	await expect(
		table.getByText( 'No matching stock-managed products.' )
	).toBeVisible();
	await expect(
		table.getByText( 'No stock-managed products yet.' )
	).toBeHidden();
} );

test( 'the Product List explains a completed search with no matches', async ( {
	page,
} ) => {
	await page.goto( `${ dashboardPath }/products/` );
	const search = page.getByRole( 'textbox', { name: 'Search Product' } );
	await search.fill( 'missing-product-276' );
	await search.press( 'Enter' );

	await expect(
		page.getByRole( 'heading', { name: 'No matching products.' } )
	).toBeVisible();
	await expect(
		page.getByText( 'Try a different search or change the filters.' )
	).toBeVisible();
	await expect(
		page.getByRole( 'heading', { name: 'No products yet.' } )
	).toBeHidden();
} );
