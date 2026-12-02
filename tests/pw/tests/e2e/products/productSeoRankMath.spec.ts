import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import {
	ADMIN_STATE,
	CUSTOMER_STATE,
	MANAGER_STATE,
} from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Rank Math SEO card on the product add/edit form.
 *
 * The card only exists while Rank Math is the dashboard SEO editor (the sole
 * active SEO plugin, or chosen in the StoreSuite settings when Yoast is also
 * active), so every test skips itself elsewhere. Provision with
 * E2E_WITH_RANK_MATH=true to exercise them.
 *
 * Rank Math grants its on-page capabilities to administrators only, so the
 * editing tests run as the administrator; the plain shop manager is the
 * restricted editor.
 */
const card = ( page: Page ) => page.locator( '#storesuite-rank-math-seo' );
const snippetTitle = ( page: Page ) =>
	card( page ).locator( '.storesuite-seo-snippet-title' );
const snippetDesc = ( page: Page ) =>
	card( page ).locator( '.storesuite-seo-snippet-desc' );

async function openAddForm( page: Page ) {
	await page.goto( `${ dashboardPath }/add-new-product/` );
	test.skip(
		( await card( page ).count() ) === 0,
		'Rank Math is not the dashboard SEO editor on this site.'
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

async function submitAndExpectSuccess( page: Page ) {
	await fillRequiredAcf( page );
	await page
		.locator( 'form#storesuite-add-product button[name="save_product"]' )
		.first()
		.click();

	// The form submits over AJAX and reports success via SweetAlert.
	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

/** Opens the edit form of the product with the given (unique) name. */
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

/** Creates a product from the add form, with optional Rank Math values, and opens its edit form. */
async function createProduct(
	page: Page,
	name: string,
	seo: { title?: string; description?: string; keywords?: string } = {}
) {
	await openAddForm( page );
	await page.locator( '#product_title' ).fill( name );
	if ( seo.keywords !== undefined ) {
		await page
			.locator( '#storesuite_rank_math_focus_keyword' )
			.fill( seo.keywords );
	}
	if ( seo.title !== undefined ) {
		await page.locator( '#storesuite_rank_math_title' ).fill( seo.title );
	}
	if ( seo.description !== undefined ) {
		await page
			.locator( '#storesuite_rank_math_description' )
			.fill( seo.description );
	}
	await submitAndExpectSuccess( page );
	await openEditForm( page, name );
}

/** Fetches the public product page of the edit form currently open and returns its HTML. */
async function fetchProductHtml( page: Page ) {
	const base = (
		await page.locator( '.storesuite-permalink-prefix' ).first().innerText()
	).trim();
	const slug = await page.locator( '#product_slug' ).inputValue();
	const response = await page.request.get( `${ base }${ slug }/` );
	expect( response.ok() ).toBe( true );
	return response.text();
}

function decodeEntities( text: string ) {
	return text
		.replace( /&#0?39;|&#x27;/g, "'" )
		.replace( /&quot;/g, '"' )
		.replace( /&#8211;/g, '–' )
		.replace( /&#8212;/g, '—' )
		.replace( /&amp;/g, '&' );
}

function documentTitle( html: string ) {
	const match = html.match( /<title>([^<]*)<\/title>/ );
	return match ? decodeEntities( match[ 1 ] ).trim() : '';
}

function metaDescription( html: string ) {
	const match = html.match( /<meta name="description" content="([^"]*)"/ );
	return match ? decodeEntities( match[ 1 ] ) : null;
}

/**
 * Rank Math's own editor data for a product, read from its wp-admin product
 * screen (the `rankMath` global its metabox is built from).
 */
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
			title: serp.title as string,
			description: serp.description as string,
			focusKeywords: serp.focusKeywords as string,
		};
	} );
	await admin.close();
	return values;
}

/**
 * Edits a product's Rank Math values the way Rank Math's own wp-admin editor
 * saves them (its `updateMeta` REST route), from its product screen.
 */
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

test.describe( 'product SEO (Rank Math) as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'general values persist, reach the product page and round-trip with Rank Math admin', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Product ${ runId }`;

		await createProduct( page, name, {
			keywords: 'e2e hoodie, fleece',
			title: `Handmade %title% ${ runId } %sep% %sitename%`,
			description: 'An e2e hoodie described for search engines.',
		} );

		await expect(
			page.locator( '#storesuite_rank_math_focus_keyword' )
		).toHaveValue( 'e2e hoodie,fleece' );
		await expect( page.locator( '#storesuite_rank_math_title' ) ).toHaveValue(
			`Handmade %title% ${ runId } %sep% %sitename%`
		);
		await expect(
			page.locator( '#storesuite_rank_math_description' )
		).toHaveValue( 'An e2e hoodie described for search engines.' );

		// The preview resolves the saved override exactly as the page does.
		const html = await fetchProductHtml( page );
		expect( documentTitle( html ) ).toContain(
			`Handmade ${ name } ${ runId }`
		);
		expect( documentTitle( html ) ).toBe(
			( await snippetTitle( page ).innerText() ).trim()
		);
		expect( metaDescription( html ) ).toBe(
			'An e2e hoodie described for search engines.'
		);

		// Rank Math's own editor sees the same values...
		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		const native = await readNativeValues( browser, productId );
		expect( native.title ).toBe(
			`Handmade %title% ${ runId } %sep% %sitename%`
		);
		expect( native.description ).toBe(
			'An e2e hoodie described for search engines.'
		);
		expect( native.focusKeywords ).toBe( 'e2e hoodie,fleece' );

		// ...and an edit made there shows up back in StoreSuite.
		await editNatively( browser, productId, {
			rank_math_title: `Edited in Rank Math ${ runId }`,
			rank_math_focus_keyword: 'edited keyword',
		} );
		await page.reload();
		await expect( page.locator( '#storesuite_rank_math_title' ) ).toHaveValue(
			`Edited in Rank Math ${ runId }`
		);
		await expect(
			page.locator( '#storesuite_rank_math_focus_keyword' )
		).toHaveValue( 'edited keyword' );
		await expect(
			page.locator( '#storesuite_rank_math_description' )
		).toHaveValue( 'An e2e hoodie described for search engines.' );
	} );

	test( 'clearing the overrides restores Rank Math’s templates', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Cleared ${ Date.now() }`;

		await createProduct( page, name, {
			title: 'Temporary override',
			description: 'Temporary description.',
			keywords: 'temporary',
		} );

		await page.locator( '#storesuite_rank_math_title' ).fill( '' );
		await page.locator( '#storesuite_rank_math_description' ).fill( '' );
		await page.locator( '#storesuite_rank_math_focus_keyword' ).fill( '' );
		await submitAndExpectSuccess( page );
		await page.reload();

		await expect( page.locator( '#storesuite_rank_math_title' ) ).toHaveValue(
			''
		);
		// The empty field shows the template it now inherits.
		await expect(
			page.locator( '#storesuite_rank_math_title' )
		).toHaveAttribute( 'placeholder', /%title%/ );

		const html = await fetchProductHtml( page );
		expect( documentTitle( html ) ).toContain( name );
		expect( documentTitle( html ) ).not.toContain( 'Temporary override' );
		expect( documentTitle( html ) ).toBe(
			( await snippetTitle( page ).innerText() ).trim()
		);
		expect( html ).not.toContain( 'Temporary description.' );

		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		const native = await readNativeValues( browser, productId );
		expect( native.title ).toBe( '' );
		expect( native.description ).toBe( '' );
	} );

	test( 'the Google preview follows the form and Rank Math’s fallbacks', async ( {
		page,
	} ) => {
		await openAddForm( page );

		// Empty override: Rank Math's product title template, resolved live.
		await page.locator( '#product_title' ).fill( 'Previewed Hoodie' );
		await expect( snippetTitle( page ) ).toContainText( 'Previewed Hoodie' );
		await expect( snippetTitle( page ) ).not.toContainText( '%' );

		// Empty description: Rank Math uses the short description first.
		await page
			.locator( '#product_short_description' )
			.fill( 'Soft short description.' );
		await expect( snippetDesc( page ) ).toContainText(
			'Soft short description.'
		);

		await page
			.locator( '#storesuite_rank_math_description' )
			.fill( 'Typed meta description.' );
		await expect( snippetDesc( page ) ).toHaveText(
			'Typed meta description.'
		);

		await page.locator( '#_sku' ).fill( 'HOOD-E2E' );
		await page
			.locator( '#storesuite_rank_math_title' )
			.fill( 'Buy %wc_sku%' );
		await expect( snippetTitle( page ) ).toHaveText( 'Buy HOOD-E2E' );

		// Insert variable writes Rank Math's single-percent syntax.
		await page.locator( '#storesuite_rank_math_title' ).fill( 'Buy' );
		const insert = card( page ).locator(
			'[data-seo-field="title"] .storesuite-seo-insert-variable'
		);
		await insert.click();
		await card( page )
			.locator( '.storesuite-seo-variable-menu [data-variable="title"]' )
			.click();
		await expect( page.locator( '#storesuite_rank_math_title' ) ).toHaveValue(
			/^Buy %title%/
		);
		await expect( snippetTitle( page ) ).toHaveText( 'Buy Previewed Hoodie' );

		// Typing % after a space opens the same menu, filtered by what follows.
		await page
			.locator( '#storesuite_rank_math_description' )
			.fill( 'From' );
		await page
			.locator( '#storesuite_rank_math_description' )
			.pressSequentially( ' %sitena' );
		await expect(
			card( page ).locator( '.storesuite-seo-variable-menu [role="option"]' )
		).toHaveCount( 1 );
		await page.keyboard.press( 'Enter' );
		await expect(
			page.locator( '#storesuite_rank_math_description' )
		).toHaveValue( /^From %sitename%/ );
	} );

	test( 'only one dashboard SEO editor is shown', async ( { page } ) => {
		await openAddForm( page );

		await expect( page.locator( '#storesuite-yoast-seo' ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'product SEO (Rank Math) for restricted users', () => {
	// The product is created by the administrator, who holds Rank Math's capabilities.
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without Rank Math capabilities sees no card and keeps the stored values', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Protected ${ Date.now() }`;

		await createProduct( page, name, {
			title: 'Protected SEO title',
			description: 'Protected meta description.',
		} );
		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, name );
		test.skip(
			( await card( managerPage ).count() ) > 0,
			'The shop manager holds Rank Math capabilities on this site.'
		);
		await managerPage
			.locator( '#product_title' )
			.fill( `${ name } renamed` );
		await submitAndExpectSuccess( managerPage );
		await manager.close();

		const native = await readNativeValues( browser, productId );
		expect( native.title ).toBe( 'Protected SEO title' );
		expect( native.description ).toBe( 'Protected meta description.' );
	} );

	test.describe( 'customers', () => {
		test.use( { storageState: CUSTOMER_STATE } );

		test( 'cannot reach the product SEO card', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/add-new-product/` );

			await expect( page ).not.toHaveURL( new RegExp( dashboardPath ) );
			await expect( card( page ) ).toHaveCount( 0 );
		} );
	} );
} );
