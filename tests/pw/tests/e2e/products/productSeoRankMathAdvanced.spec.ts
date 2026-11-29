import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE, MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Advanced tab of the Rank Math SEO card on the product add/edit form:
 * robots meta, advanced robots meta, canonical URL and breadcrumb title.
 *
 * Rank Math shows its Advanced tab only in Advanced Mode and to users with
 * its `onpage_advanced` capability (administrators by default), so every
 * test skips itself where the tab is absent. Provision with
 * E2E_WITH_RANK_MATH=true and keep Rank Math in Advanced Mode. The
 * breadcrumb test also needs Rank Math breadcrumbs switched on.
 */

const card = ( page: Page ) => page.locator( '#storesuite-rank-math-seo' );
const advancedTab = ( page: Page ) =>
	page.locator( '#storesuite-rank-math-seo-tab-advanced' );
const robotsMode = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_robots-mode' );
const advancedMode = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_advanced_robots-mode' );
const robotsIndex = ( page: Page, value: 'index' | 'noindex' ) =>
	page.locator(
		`input[name="storesuite_rank_math_robots[index]"][value="${ value }"]`
	);
const robotsDirective = ( page: Page, directive: string ) =>
	page.locator( `input[name="storesuite_rank_math_robots[${ directive }]"]` );
const advancedToggle = ( page: Page, directive: string ) =>
	page.locator(
		`input[name="storesuite_rank_math_advanced_robots[${ directive }][enabled]"]`
	);
const advancedValue = ( page: Page, directive: string ) =>
	page.locator( `#storesuite_rank_math_advanced_robots-${ directive }` );
const canonicalField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_canonical_url' );
const crumbField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_breadcrumb_title' );

/**
 * Opens the add form and its Advanced tab, skipping where the tab is absent.
 * @param page
 */
async function openAddFormAdvanced( page: Page ) {
	await page.goto( `${ dashboardPath }/add-new-product/` );
	test.skip(
		( await card( page ).count() ) === 0,
		'Rank Math is not the dashboard SEO editor on this site.'
	);
	test.skip(
		( await advancedTab( page ).count() ) === 0,
		'Rank Math’s Advanced tab is not available (Advanced Mode off or no onpage_advanced capability).'
	);
	await advancedTab( page ).click();
}

/**
 * The seeded ACF fixture is required. Fill it when the product form shows it.
 * @param page
 */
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

	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

/**
 * Opens the edit form of the product with the given (unique) name.
 * @param page
 * @param name
 */
async function openEditForm( page: Page, name: string ) {
	await page.goto( `${ dashboardPath }/products/` );
	const editUrl = await page
		.locator( 'tr' )
		.filter( { hasText: name } )
		.locator( 'a[href*="/edit-product/"]' )
		.first()
		.getAttribute( 'href' );
	expect( editUrl ).toBeTruthy();
	await page.goto( editUrl as string );
}

/**
 * Sets an explicit robots meta: index or noindex plus the ticked directives.
 * @param page
 * @param index
 * @param directives
 */
async function setCustomRobots(
	page: Page,
	index: 'index' | 'noindex',
	directives: string[]
) {
	await robotsMode( page ).selectOption( 'custom' );
	await robotsIndex( page, index ).check();
	for ( const directive of [
		'nofollow',
		'noarchive',
		'noimageindex',
		'nosnippet',
	] ) {
		await robotsDirective( page, directive ).setChecked(
			directives.includes( directive )
		);
	}
}

/**
 * Fetches the public product page of the edit form currently open and returns its HTML.
 * @param page
 */
async function fetchProductHtml( page: Page ) {
	const base = (
		await page.locator( '.storesuite-permalink-prefix' ).first().innerText()
	).trim();
	const slug = await page.locator( '#product_slug' ).inputValue();
	const response = await page.request.get( `${ base }${ slug }/` );
	expect( response.ok() ).toBe( true );
	return { html: await response.text(), url: `${ base }${ slug }/` };
}

/**
 * The directives of the page's robots meta tag.
 * @param html
 */
function robotsOf( html: string ) {
	const match = html.match( /<meta name="robots" content="([^"]*)"/ );
	return match ? match[ 1 ].split( /,\s*/ ) : [];
}

function canonicalOf( html: string ) {
	const match = html.match( /<link rel="canonical" href="([^"]*)"/ );
	return match ? match[ 1 ].replace( /&amp;/g, '&' ) : null;
}

/**
 * Rank Math's own editor data for a product, read from its wp-admin product screen.
 * @param browser
 * @param productId
 */
async function readNativeValues( browser: Browser, productId: string ) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( `/wp-admin/post.php?post=${ productId }&action=edit` );
	// Rank Math localizes the object's values for its editor as assessor.serpData.
	await page.waitForFunction(
		() => !! ( window as any ).rankMath?.assessor?.serpData
	);
	const values = await page.evaluate( () => {
		const serp = ( window as any ).rankMath.assessor.serpData;
		return {
			robots: Object.keys( serp.robots || {} ).sort(),
			advancedRobots: ( serp.advancedRobots || {} ) as Record<
				string,
				string
			>,
			canonicalUrl: ( serp.canonicalUrl || '' ) as string,
			breadcrumbTitle: ( serp.breadcrumbTitle || '' ) as string,
		};
	} );
	await admin.close();
	return values;
}

/**
 * Edits a product's Rank Math values through Rank Math's own `updateMeta` REST route.
 * @param browser
 * @param productId
 * @param meta
 */
async function editNatively(
	browser: Browser,
	productId: string,
	meta: Record< string, unknown >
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

/**
 * Creates a product with explicit Advanced values and opens its edit form.
 * @param page
 * @param name
 * @param canonical
 */
async function createProductWithExplicitAdvanced(
	page: Page,
	name: string,
	canonical: string
) {
	await openAddFormAdvanced( page );
	await page.locator( '#product_title' ).fill( name );
	await setCustomRobots( page, 'index', [ 'nofollow', 'noarchive' ] );
	await advancedMode( page ).selectOption( 'custom' );
	await advancedToggle( page, 'max-snippet' ).check();
	await advancedValue( page, 'max-snippet' ).fill( '50' );
	await advancedToggle( page, 'max-video-preview' ).uncheck();
	await advancedToggle( page, 'max-image-preview' ).check();
	await advancedValue( page, 'max-image-preview' ).selectOption( 'standard' );
	await canonicalField( page ).fill( canonical );
	await submitAndExpectSuccess( page );
	await openEditForm( page, name );
	await advancedTab( page ).click();
}

test.describe( 'product SEO (Rank Math) Advanced tab as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'explicit robots and canonical URL reach the product page and round-trip with Rank Math admin', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Advanced ${ runId }`;
		const canonical = `https://example.com/e2e-original-${ runId }/`;

		await createProductWithExplicitAdvanced( page, name, canonical );

		await expect( robotsMode( page ) ).toHaveValue( 'custom' );
		await expect( robotsIndex( page, 'index' ) ).toBeChecked();
		await expect( robotsDirective( page, 'nofollow' ) ).toBeChecked();
		await expect( robotsDirective( page, 'noarchive' ) ).toBeChecked();
		await expect( robotsDirective( page, 'nosnippet' ) ).not.toBeChecked();
		await expect( advancedMode( page ) ).toHaveValue( 'custom' );
		await expect( advancedValue( page, 'max-snippet' ) ).toHaveValue(
			'50'
		);
		await expect(
			advancedToggle( page, 'max-video-preview' )
		).not.toBeChecked();
		await expect( canonicalField( page ) ).toHaveValue( canonical );

		const { html } = await fetchProductHtml( page );
		const robots = robotsOf( html );
		expect( robots ).toEqual(
			expect.arrayContaining( [
				'index',
				'nofollow',
				'noarchive',
				'max-snippet:50',
				'max-image-preview:standard',
			] )
		);
		expect( robots.join( ',' ) ).not.toContain( 'max-video-preview' );
		expect( canonicalOf( html ) ).toBe( canonical );

		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		const native = await readNativeValues( browser, productId );
		expect( native.robots ).toEqual( [ 'index', 'noarchive', 'nofollow' ] );
		expect( native.advancedRobots ).toEqual( {
			'max-snippet': '50',
			'max-image-preview': 'standard',
		} );
		expect( native.canonicalUrl ).toBe( canonical );

		// An edit made in Rank Math's own editor shows up back in StoreSuite.
		await editNatively( browser, productId, {
			rank_math_robots: [ 'noindex', 'nosnippet' ],
			rank_math_canonical_url: `${ canonical }edited/`,
		} );
		await page.reload();
		await advancedTab( page ).click();
		await expect( robotsMode( page ) ).toHaveValue( 'custom' );
		await expect( robotsIndex( page, 'noindex' ) ).toBeChecked();
		await expect( robotsDirective( page, 'nosnippet' ) ).toBeChecked();
		await expect( robotsDirective( page, 'nofollow' ) ).not.toBeChecked();
		await expect( canonicalField( page ) ).toHaveValue(
			`${ canonical }edited/`
		);
	} );

	test( 'a canonical URL that is not a full web address is refused and the stored one kept', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Bad Canonical ${ runId }`;
		const canonical = `https://example.com/e2e-kept-${ runId }/`;

		await createProductWithExplicitAdvanced( page, name, canonical );
		await canonicalField( page ).fill( 'example.com/no-scheme' );
		await fillRequiredAcf( page );
		await page
			.locator(
				'form#storesuite-add-product button[name="save_product"]'
			)
			.first()
			.click();

		// Rank Math's own editor refuses such an address too.
		await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
		await expect( page.locator( '.swal2-popup' ) ).toContainText(
			'The canonical URL must be a full web address'
		);

		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		expect(
			( await readNativeValues( browser, productId ) ).canonicalUrl
		).toBe( canonical );
	} );

	test( 'choosing Default clears the overrides so Rank Math’s product robots apply again', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Advanced Default ${ runId }`;

		await createProductWithExplicitAdvanced(
			page,
			name,
			`https://example.com/e2e-temporary-${ runId }/`
		);

		await robotsMode( page ).selectOption( 'default' );
		await advancedMode( page ).selectOption( 'default' );
		await canonicalField( page ).fill( '' );
		await submitAndExpectSuccess( page );
		await page.reload();
		await advancedTab( page ).click();

		await expect( robotsMode( page ) ).toHaveValue( 'default' );
		await expect( advancedMode( page ) ).toHaveValue( 'default' );
		await expect( canonicalField( page ) ).toHaveValue( '' );
		// The default option names the robots the product now inherits.
		await expect(
			robotsMode( page ).locator( 'option[value="default"]' )
		).toHaveText( /^Default \(.*index/ );

		const { html, url } = await fetchProductHtml( page );
		const robots = robotsOf( html );
		expect( robots ).not.toContain( 'nofollow' );
		expect( robots ).not.toContain( 'noarchive' );
		expect( robots.join( ',' ) ).not.toContain( 'max-snippet:50' );
		expect( canonicalOf( html ) ).toBe( url );

		const native = await readNativeValues(
			browser,
			await page.locator( 'input[name="product_id"]' ).inputValue()
		);
		expect( native.canonicalUrl ).toBe( '' );
	} );

	test( 'the custom robots choices show only for Custom and a value only while ticked', async ( {
		page,
	} ) => {
		await openAddFormAdvanced( page );
		const customRobots = card( page ).locator(
			'[data-rank-math-robots-custom]'
		);

		await expect( robotsMode( page ) ).toHaveValue( 'default' );
		await expect( customRobots.first() ).toBeHidden();
		await robotsMode( page ).selectOption( 'custom' );
		await expect( customRobots.first() ).toBeVisible();
		// Custom starts from the robots the product inherits.
		await expect(
			card( page ).locator(
				'input[name="storesuite_rank_math_robots[index]"]:checked'
			)
		).toHaveCount( 1 );

		await advancedMode( page ).selectOption( 'custom' );
		await expect( customRobots.nth( 1 ) ).toBeVisible();
		await advancedToggle( page, 'max-snippet' ).uncheck();
		await expect( advancedValue( page, 'max-snippet' ) ).toBeDisabled();
		await advancedToggle( page, 'max-snippet' ).check();
		await expect( advancedValue( page, 'max-snippet' ) ).toBeEnabled();
	} );

	test( 'the breadcrumb title is offered while Rank Math breadcrumbs are on and round-trips', async ( {
		page,
		browser,
	} ) => {
		await openAddFormAdvanced( page );
		test.skip(
			( await crumbField( page ).count() ) === 0,
			'Rank Math breadcrumbs are off on this site.'
		);

		const runId = Date.now();
		const name = `E2E Rank Math Crumb Product ${ runId }`;
		await page.locator( '#product_title' ).fill( name );
		await expect( crumbField( page ) ).toHaveValue( '' );
		await crumbField( page ).fill( `Crumb ${ runId }` );
		await submitAndExpectSuccess( page );
		await openEditForm( page, name );
		await advancedTab( page ).click();

		await expect( crumbField( page ) ).toHaveValue( `Crumb ${ runId }` );
		await expect( crumbField( page ) ).toHaveAttribute(
			'placeholder',
			name
		);

		const { html } = await fetchProductHtml( page );
		if ( html.includes( 'BreadcrumbList' ) ) {
			expect( html ).toContain( `Crumb ${ runId }` );
		}

		const native = await readNativeValues(
			browser,
			await page.locator( 'input[name="product_id"]' ).inputValue()
		);
		expect( native.breadcrumbTitle ).toBe( `Crumb ${ runId }` );
	} );
} );

test.describe( 'product SEO (Rank Math) Advanced tab for restricted users', () => {
	// The product is created by the administrator, who holds Rank Math's capabilities.
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without Rank Math’s Advanced rights cannot change the protected values, even by submitting them', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Advanced Protected ${ runId }`;
		const canonical = `https://example.com/e2e-protected-${ runId }/`;

		await createProductWithExplicitAdvanced( page, name, canonical );
		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, name );
		test.skip(
			( await advancedTab( managerPage ).count() ) > 0 ||
				( await managerPage
					.locator( '#storesuite-rank-math-seo-panel-advanced' )
					.count() ) > 0,
			'The shop manager may edit Rank Math’s Advanced tab on this site.'
		);

		// Forge the fields the manager was not offered, card marker included.
		await managerPage.evaluate( () => {
			const form = document.querySelector(
				'form#storesuite-add-product'
			);
			const forged: Record< string, string > = {
				storesuite_rank_math_seo: '1',
				'storesuite_rank_math_robots[mode]': 'default',
				'storesuite_rank_math_advanced_robots[mode]': 'default',
				storesuite_rank_math_canonical_url: 'https://attacker.example/',
				storesuite_rank_math_breadcrumb_title: 'Injected',
			};
			for ( const [ field, value ] of Object.entries( forged ) ) {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = field;
				input.value = value;
				form?.appendChild( input );
			}
		} );
		await managerPage
			.locator( '#product_title' )
			.fill( `${ name } renamed` );
		await submitAndExpectSuccess( managerPage );
		await manager.close();

		const native = await readNativeValues( browser, productId );
		expect( native.robots ).toEqual( [ 'index', 'noarchive', 'nofollow' ] );
		expect( native.advancedRobots ).toEqual( {
			'max-snippet': '50',
			'max-image-preview': 'standard',
		} );
		expect( native.canonicalUrl ).toBe( canonical );
	} );
} );
