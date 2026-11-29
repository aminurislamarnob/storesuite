import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';
import { adminAuth, apiContext, parseJson } from '../../../utils/apiUtils';

/**
 * Rank Math's product-only General controls on the StoreSuite product form:
 * Pillar Content and the primary category.
 *
 * Like productSeoRankMath.spec.ts, every test skips itself unless Rank Math
 * is the dashboard SEO editor (provision with E2E_WITH_RANK_MATH=true). The
 * primary category tests also need Rank Math's primary taxonomy for products
 * to be Product categories (its default). They run as the administrator,
 * who holds Rank Math's on-page capabilities.
 */
const card = ( page: Page ) => page.locator( '#storesuite-rank-math-seo' );
const pillar = ( page: Page ) =>
	page.locator(
		'input[type="checkbox"]#storesuite_rank_math_pillar_content'
	);
const pillarSwitch = ( page: Page ) =>
	page.locator( 'label[for="storesuite_rank_math_pillar_content"]' );
const primary = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_primary_product_cat' );
const categories = ( page: Page ) => page.locator( '#product_category' );

async function openAddForm( page: Page ) {
	await page.goto( `${ dashboardPath }/add-new-product/` );
	test.skip(
		( await card( page ).count() ) === 0,
		'Rank Math is not the dashboard SEO editor on this site.'
	);
}

async function requirePrimaryCategory( page: Page ) {
	test.skip(
		( await primary( page ).count() ) === 0,
		'Rank Math has no primary taxonomy for products, or it is not Product categories.'
	);
}

/** The seeded ACF fixture is required. Fill it when the product form shows it. */
async function fillRequiredAcf( page: Page ) {
	const field = page.locator(
		'input[name="storesuite_acf[field_e2e_text]"]:not([type="hidden"])'
	);
	if ( ( await field.count() ) > 0 ) {
		await field.fill( 'Cotton' );
	}
}

async function submit( page: Page ) {
	await fillRequiredAcf( page );
	await page
		.locator( 'form#storesuite-add-product button[name="save_product"]' )
		.first()
		.click();
	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
}

async function submitAndExpectSuccess( page: Page ) {
	await submit( page );
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

async function openEditForm( page: Page, name: string ) {
	await page.goto( `${ dashboardPath }/products/` );
	const row = page.locator( 'tr' ).filter( { hasText: name } );
	const editUrl = await row
		.locator( 'a[href*="/edit-product/"]' )
		.first()
		.getAttribute( 'href' );
	expect( editUrl ).toBeTruthy();
	await page.goto( editUrl as string );
}

/** Creates product categories for one test through the WooCommerce REST API. */
async function createCategories( names: string[] ) {
	const api = await apiContext( adminAuth() );
	const ids: Record< string, string > = {};

	for ( const name of names ) {
		const response = await api.post( '/wp-json/wc/v3/products/categories', {
			data: { name },
		} );
		expect( response.ok() ).toBe( true );
		ids[ name ] = String(
			( await parseJson< { id: number } >( response ) ).id
		);
	}

	await api.dispose();
	return ids;
}

/** Selects exactly these categories in the (selectWoo-enhanced) category field. */
async function selectCategories( page: Page, ids: string[] ) {
	await categories( page ).selectOption( ids, { force: true } );
}

/** Primary category choices as `id:name`, "None" included. */
async function primaryChoices( page: Page ) {
	return primary( page )
		.locator( 'option' )
		.evaluateAll( ( options ) =>
			options.map(
				( option ) =>
					`${ ( option as HTMLOptionElement ).value }:${ (
						option.textContent || ''
					).trim() }`
			)
		);
}

/** Rank Math's own editor data for a product, from its wp-admin product screen. */
async function readNativeValues( browser: Browser, productId: string ) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( `/wp-admin/post.php?post=${ productId }&action=edit` );
	await page.waitForFunction(
		() => !! ( window as any ).rankMath?.assessor?.serpData
	);
	const values = await page.evaluate( () => {
		const serp = ( window as any ).rankMath.assessor.serpData;
		return {
			pillarContent: !! serp.pillarContent,
			primaryTerm: String( serp.primaryTerm || 0 ),
		};
	} );
	await admin.close();
	return values;
}

/** Saves Rank Math meta the way its own wp-admin editor does (its `updateMeta` REST route). */
async function editNatively(
	browser: Browser,
	productId: string,
	meta: Record< string, string >
) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( `/wp-admin/post.php?post=${ productId }&action=edit` );
	await page.waitForFunction( () => !! ( window as any ).wp?.apiFetch );
	await page.evaluate(
		( { id, values } ) =>
			( window as any ).wp.apiFetch( {
				path: '/rankmath/v1/updateMeta',
				method: 'POST',
				data: {
					objectID: Number( id ),
					objectType: 'post',
					meta: values,
				},
			} ),
		{ id: productId, values: meta }
	);
	await admin.close();
}

/** Fetches the public page of the product whose edit form is open. */
async function fetchProductHtml( page: Page ) {
	const base = (
		await page.locator( '.storesuite-permalink-prefix' ).first().innerText()
	).trim();
	const slug = await page.locator( '#product_slug' ).inputValue();
	const response = await page.request.get( `${ base }${ slug }/` );
	expect( response.ok() ).toBe( true );
	return response.text();
}

/** Names in the page's BreadcrumbList JSON-LD, or null when Rank Math prints none. */
function breadcrumbNames( html: string ): string[] | null {
	const scripts = html.match(
		/<script[^>]+application\/ld\+json[^>]*>([\s\S]*?)<\/script>/g
	);
	for ( const script of scripts || [] ) {
		const json = script.replace( /^<script[^>]*>|<\/script>$/g, '' );
		const graph = ( JSON.parse( json )[ '@graph' ] || [] ) as any[];
		const list = graph.find(
			( node ) => node[ '@type' ] === 'BreadcrumbList'
		);
		if ( list ) {
			return ( list.itemListElement || [] ).map(
				( item: any ) => item.item?.name || item.name
			);
		}
	}
	return null;
}

const productId = ( page: Page ) =>
	page.locator( 'input[name="product_id"]' ).inputValue();

test.describe( 'product Pillar Content and primary category (Rank Math)', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'Pillar Content persists on create and edit and round-trips with Rank Math admin', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Pillar ${ Date.now() }`;

		await openAddForm( page );
		await expect( pillar( page ) ).not.toBeChecked();
		await page.locator( '#product_title' ).fill( name );
		await pillarSwitch( page ).click();
		await submitAndExpectSuccess( page );

		await openEditForm( page, name );
		await expect( pillar( page ) ).toBeChecked();
		const id = await productId( page );
		expect( ( await readNativeValues( browser, id ) ).pillarContent ).toBe(
			true
		);

		await pillarSwitch( page ).click();
		await submitAndExpectSuccess( page );
		await page.reload();
		await expect( pillar( page ) ).not.toBeChecked();
		expect( ( await readNativeValues( browser, id ) ).pillarContent ).toBe(
			false
		);

		await editNatively( browser, id, { rank_math_pillar_content: 'on' } );
		await page.reload();
		await expect( pillar( page ) ).toBeChecked();
	} );

	test( 'the primary category offers only the categories selected on the form, saved or not', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Primary ${ runId }`;
		const cats = await createCategories( [
			`E2E Hoodies ${ runId }`,
			`E2E Sale ${ runId }`,
			`E2E Unused ${ runId }`,
		] );
		const hoodies = cats[ `E2E Hoodies ${ runId }` ];
		const sale = cats[ `E2E Sale ${ runId }` ];

		await openAddForm( page );
		await requirePrimaryCategory( page );
		await page.locator( '#product_title' ).fill( name );

		// Nothing selected yet: only "None".
		expect( await primaryChoices( page ) ).toEqual( [ '0:None' ] );

		await selectCategories( page, [ hoodies, sale ] );
		expect( await primaryChoices( page ) ).toEqual( [
			'0:None',
			`${ hoodies }:E2E Hoodies ${ runId }`,
			`${ sale }:E2E Sale ${ runId }`,
		] );

		// Removing the chosen category from the form falls back to "None".
		await primary( page ).selectOption( sale );
		await selectCategories( page, [ hoodies ] );
		await expect( primary( page ) ).toHaveValue( '0' );
		expect( await primaryChoices( page ) ).not.toContain(
			`${ sale }:E2E Sale ${ runId }`
		);

		await selectCategories( page, [ hoodies, sale ] );
		await primary( page ).selectOption( sale );
		await submitAndExpectSuccess( page );

		await openEditForm( page, name );
		await expect( primary( page ) ).toHaveValue( sale );
		const id = await productId( page );
		expect( ( await readNativeValues( browser, id ) ).primaryTerm ).toBe(
			sale
		);

		// Where Rank Math prints breadcrumbs, the trail follows the primary category.
		const crumbs = breadcrumbNames( await fetchProductHtml( page ) );
		if ( crumbs ) {
			expect( crumbs ).toContain( `E2E Sale ${ runId }` );
			expect( crumbs ).not.toContain( `E2E Hoodies ${ runId }` );
		}

		// A primary category chosen in Rank Math admin shows up in StoreSuite.
		await editNatively( browser, id, {
			rank_math_primary_product_cat: hoodies,
		} );
		await page.reload();
		await expect( primary( page ) ).toHaveValue( hoodies );

		// Choosing "None" clears it.
		await primary( page ).selectOption( '0' );
		await submitAndExpectSuccess( page );
		expect( ( await readNativeValues( browser, id ) ).primaryTerm ).toBe(
			'0'
		);
	} );

	test( 'removing the primary category from the product clears it', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Primary Removed ${ runId }`;
		const cats = await createCategories( [
			`E2E Coats ${ runId }`,
			`E2E Clearance ${ runId }`,
		] );
		const coats = cats[ `E2E Coats ${ runId }` ];
		const clearance = cats[ `E2E Clearance ${ runId }` ];

		await openAddForm( page );
		await requirePrimaryCategory( page );
		await page.locator( '#product_title' ).fill( name );
		await selectCategories( page, [ coats, clearance ] );
		await primary( page ).selectOption( clearance );
		await submitAndExpectSuccess( page );

		await openEditForm( page, name );
		await selectCategories( page, [ coats ] );
		await expect( primary( page ) ).toHaveValue( '0' );
		await submitAndExpectSuccess( page );

		await page.reload();
		await expect( primary( page ) ).toHaveValue( '0' );
		expect(
			( await readNativeValues( browser, await productId( page ) ) )
				.primaryTerm
		).toBe( '0' );
	} );

	test( 'a primary category the product does not have is refused', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Primary Refused ${ runId }`;
		const cats = await createCategories( [
			`E2E Shirts ${ runId }`,
			`E2E Elsewhere ${ runId }`,
		] );
		const shirts = cats[ `E2E Shirts ${ runId }` ];
		const elsewhere = cats[ `E2E Elsewhere ${ runId }` ];

		await openAddForm( page );
		await requirePrimaryCategory( page );
		await page.locator( '#product_title' ).fill( name );
		await selectCategories( page, [ shirts ] );
		await primary( page ).selectOption( shirts );
		await submitAndExpectSuccess( page );

		await openEditForm( page, name );
		// Submit a category the form never offered, as a tampered request would.
		await primary( page ).evaluate( ( select, value ) => {
			const option = document.createElement( 'option' );
			option.value = value;
			option.textContent = 'Injected';
			select.appendChild( option );
			( select as HTMLSelectElement ).value = value;
		}, elsewhere );
		await submit( page );
		await expect( page.locator( '.swal2-popup' ) ).toContainText(
			'The primary category must be one of those selected for this product.'
		);

		expect(
			( await readNativeValues( browser, await productId( page ) ) )
				.primaryTerm
		).toBe( shirts );
	} );
} );
