import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE, MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Advanced tab of the Rank Math SEO card on the category, tag and brand
 * add/edit forms: robots meta, advanced robots meta, canonical URL and
 * breadcrumb title.
 *
 * Rank Math shows its Advanced tab only in Advanced Mode and to users with
 * its `onpage_advanced` capability (administrators by default), so every
 * test skips itself where the tab is absent. Provision with
 * E2E_WITH_RANK_MATH=true and keep Rank Math in Advanced Mode.
 *
 * A term without products is always `noindex` on its archive while Rank
 * Math's "Noindex Empty Category and Tag Archives" is on, and Rank Math
 * prints no canonical URL on a `noindex` page; the canonical test therefore
 * assigns a product to the term first.
 */

const card = ( page: Page ) => page.locator( '#storesuite-rank-math-term-seo' );
const advancedTab = ( page: Page ) =>
	page.locator( '#storesuite-rank-math-term-seo-tab-advanced' );
const robotsMode = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_robots-mode' );
const advancedMode = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_advanced_robots-mode' );
const robotsIndex = ( page: Page, value: 'index' | 'noindex' ) =>
	page.locator(
		`input[name="storesuite_rank_math_term_robots[index]"][value="${ value }"]`
	);
const robotsDirective = ( page: Page, directive: string ) =>
	page.locator(
		`input[name="storesuite_rank_math_term_robots[${ directive }]"]`
	);
const advancedToggle = ( page: Page, directive: string ) =>
	page.locator(
		`input[name="storesuite_rank_math_term_advanced_robots[${ directive }][enabled]"]`
	);
const advancedValue = ( page: Page, directive: string ) =>
	page.locator( `#storesuite_rank_math_term_advanced_robots-${ directive }` );
const canonicalField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_canonical_url' );
const crumbField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_breadcrumb_title' );

type Kind = {
	label: string;
	addEndpoint: string;
	listEndpoint: string;
	addForm: string;
	editForm: string;
	name: string;
	slug: string;
	taxonomy: string;
	termId: string;
	/** Field of the WooCommerce REST product that assigns this taxonomy's terms. */
	restField: string;
};

const category: Kind = {
	label: 'category',
	addEndpoint: 'add-new-category',
	listEndpoint: 'categories',
	addForm: 'form#storesuite-add-category',
	editForm: 'form#storesuite-edit-category',
	name: '#product_category_name',
	slug: '#product_category_slug',
	taxonomy: 'product_cat',
	termId: 'category_id',
	restField: 'categories',
};
const tag: Kind = {
	label: 'tag',
	addEndpoint: 'add-new-tag',
	listEndpoint: 'tags',
	addForm: 'form#storesuite-add-tag',
	editForm: 'form#storesuite-edit-tag',
	name: '#name',
	slug: '#slug',
	taxonomy: 'product_tag',
	termId: 'tag_id',
	restField: 'tags',
};
const brand: Kind = {
	label: 'brand',
	addEndpoint: 'add-new-brand',
	listEndpoint: 'brands',
	addForm: 'form#storesuite-add-brand',
	editForm: 'form#storesuite-edit-brand',
	name: '#product_brand_name',
	slug: '#product_brand_slug',
	taxonomy: 'product_brand',
	termId: 'brand_id',
	restField: 'brands',
};

/**
 * Opens a term add form and its Advanced tab, skipping where the tab is absent.
 * @param page
 * @param kind
 */
async function openAddFormAdvanced( page: Page, kind: Kind ) {
	await page.goto( `${ dashboardPath }/${ kind.addEndpoint }/` );
	test.skip(
		( await card( page ).count() ) === 0,
		`Rank Math is not the dashboard SEO editor for ${ kind.label } forms on this site.`
	);
	test.skip(
		( await advancedTab( page ).count() ) === 0,
		'Rank Math’s Advanced tab is not available (Advanced Mode off or no onpage_advanced capability).'
	);
	await advancedTab( page ).click();
}

async function submitAndExpectSuccess( page: Page, form: string ) {
	await page.locator( `${ form } button[type="submit"]` ).first().click();

	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

/**
 * Opens the edit form of the term with the given (unique) name.
 * @param page
 * @param kind
 * @param name
 */
async function openEditForm( page: Page, kind: Kind, name: string ) {
	await page.goto(
		`${ dashboardPath }/${
			kind.listEndpoint
		}/?search_by=${ encodeURIComponent( name ) }`
	);
	const editUrl = await page
		.locator( 'tr' )
		.filter( { hasText: name } )
		.locator( 'a[href*="/edit-"]' )
		.first()
		.getAttribute( 'href' );
	expect( editUrl ).toBeTruthy();
	await page.goto( editUrl as string );
}

async function termIdOf( page: Page, kind: Kind ) {
	return page.locator( `input[name="${ kind.termId }"]` ).inputValue();
}

/**
 * Creates a term on its add form with explicit Advanced values and opens its edit form.
 * @param page
 * @param kind
 * @param name
 * @param canonical
 */
async function createTermWithExplicitAdvanced(
	page: Page,
	kind: Kind,
	name: string,
	canonical: string
) {
	await openAddFormAdvanced( page, kind );
	await page.locator( kind.name ).fill( name );
	await page
		.locator( kind.slug )
		.fill( name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) );
	await robotsMode( page ).selectOption( 'custom' );
	await robotsIndex( page, 'index' ).check();
	await robotsDirective( page, 'nofollow' ).check();
	await robotsDirective( page, 'noimageindex' ).check();
	await robotsDirective( page, 'noarchive' ).uncheck();
	await robotsDirective( page, 'nosnippet' ).uncheck();
	await advancedMode( page ).selectOption( 'custom' );
	await advancedToggle( page, 'max-snippet' ).uncheck();
	await advancedToggle( page, 'max-video-preview' ).check();
	await advancedValue( page, 'max-video-preview' ).fill( '12' );
	await advancedToggle( page, 'max-image-preview' ).uncheck();
	await canonicalField( page ).fill( canonical );
	await submitAndExpectSuccess( page, kind.addForm );
	await openEditForm( page, kind, name );
	await advancedTab( page ).click();
}

/**
 * Fetches the public archive page of the term whose edit form is open.
 * @param page
 * @param kind
 */
async function fetchArchiveHtml( page: Page, kind: Kind ) {
	const base: string = await page.evaluate(
		() => ( window as any ).StoreSuite_TermRankMathSeo.urlBase
	);
	const slug = await page.locator( kind.slug ).inputValue();
	const response = await page.request.get( `${ base }${ slug }/` );
	expect( response.ok() ).toBe( true );
	return { html: await response.text(), url: `${ base }${ slug }/` };
}

function robotsOf( html: string ) {
	const match = html.match( /<meta name="robots" content="([^"]*)"/ );
	return match ? match[ 1 ].split( /,\s*/ ) : [];
}

function canonicalOf( html: string ) {
	const match = html.match( /<link rel="canonical" href="([^"]*)"/ );
	return match ? match[ 1 ].replace( /&amp;/g, '&' ) : null;
}

/**
 * Rank Math's own editor data for a term, read from its wp-admin term screen.
 * @param browser
 * @param kind
 * @param termId
 */
async function readNativeValues(
	browser: Browser,
	kind: Kind,
	termId: string
) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto(
		`/wp-admin/term.php?taxonomy=${ kind.taxonomy }&tag_ID=${ termId }`
	);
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
 * Edits a term's Rank Math values through Rank Math's own `updateMeta` REST route.
 * @param browser
 * @param kind
 * @param termId
 * @param meta
 */
async function editNatively(
	browser: Browser,
	kind: Kind,
	termId: string,
	meta: Record< string, unknown >
) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto(
		`/wp-admin/term.php?taxonomy=${ kind.taxonomy }&tag_ID=${ termId }`
	);
	await page.waitForFunction( () => !! ( window as any ).wp?.apiFetch );
	await page.evaluate(
		( { id, values } ) =>
			( window as any ).wp.apiFetch( {
				path: '/rankmath/v1/updateMeta',
				method: 'POST',
				data: {
					objectID: Number( id ),
					objectType: 'term',
					meta: values,
				},
			} ),
		{ id: termId, values: meta }
	);
	await admin.close();
}

/**
 * Publishes a product in the term through the WooCommerce REST API, so its archive is not empty.
 * @param browser
 * @param kind
 * @param termId
 * @param name
 */
async function assignProduct(
	browser: Browser,
	kind: Kind,
	termId: string,
	name: string
) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( '/wp-admin/edit.php?post_type=product' );
	await page.waitForFunction( () => !! ( window as any ).wp?.apiFetch );
	await page.evaluate(
		( { field, id, product } ) =>
			( window as any ).wp.apiFetch( {
				path: '/wc/v3/products',
				method: 'POST',
				data: {
					name: product,
					status: 'publish',
					[ field ]: [ { id: Number( id ) } ],
				},
			} ),
		{ field: kind.restField, id: termId, product: name }
	);
	await admin.close();
}

test.describe( 'term SEO (Rank Math) Advanced tab as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	for ( const kind of [ category, tag, brand ] ) {
		test( `explicit robots set on the ${ kind.label } add form reach its archive and round-trip with Rank Math admin`, async ( {
			page,
			browser,
		} ) => {
			const runId = Date.now();
			const name = `E2E Rank Math Advanced ${ kind.label } ${ runId }`;
			const canonical = `https://example.com/e2e-${ kind.label }-${ runId }/`;

			// Filled before the term exists: saved on its first save.
			await createTermWithExplicitAdvanced( page, kind, name, canonical );

			await expect( robotsMode( page ) ).toHaveValue( 'custom' );
			await expect( robotsDirective( page, 'nofollow' ) ).toBeChecked();
			await expect(
				robotsDirective( page, 'noimageindex' )
			).toBeChecked();
			await expect(
				robotsDirective( page, 'noarchive' )
			).not.toBeChecked();
			await expect( advancedMode( page ) ).toHaveValue( 'custom' );
			await expect(
				advancedValue( page, 'max-video-preview' )
			).toHaveValue( '12' );
			await expect( canonicalField( page ) ).toHaveValue( canonical );

			// The empty archive stays noindex, but the other directives are the term's own.
			const robots = robotsOf(
				( await fetchArchiveHtml( page, kind ) ).html
			);
			expect( robots ).toEqual(
				expect.arrayContaining( [ 'nofollow', 'noimageindex' ] )
			);
			expect( robots ).not.toContain( 'noarchive' );

			const termId = await termIdOf( page, kind );
			const native = await readNativeValues( browser, kind, termId );
			expect( native.robots ).toEqual( [
				'index',
				'nofollow',
				'noimageindex',
			] );
			expect( native.advancedRobots ).toEqual( {
				'max-video-preview': '12',
			} );
			expect( native.canonicalUrl ).toBe( canonical );

			// An edit made in Rank Math's own editor shows up back in StoreSuite.
			await editNatively( browser, kind, termId, {
				rank_math_robots: [ 'noindex', 'noarchive' ],
				rank_math_advanced_robots: { 'max-image-preview': 'none' },
			} );
			await page.reload();
			await advancedTab( page ).click();
			await expect( robotsIndex( page, 'noindex' ) ).toBeChecked();
			await expect( robotsDirective( page, 'noarchive' ) ).toBeChecked();
			await expect(
				robotsDirective( page, 'nofollow' )
			).not.toBeChecked();
			await expect(
				advancedToggle( page, 'max-image-preview' )
			).toBeChecked();
			await expect(
				advancedValue( page, 'max-image-preview' )
			).toHaveValue( 'none' );
			await expect(
				advancedToggle( page, 'max-video-preview' )
			).not.toBeChecked();
		} );
	}

	test( 'a category with products prints its canonical URL, and Default restores Rank Math’s robots and permalink', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Canonical ${ runId }`;
		const canonical = `https://example.com/e2e-canonical-${ runId }/`;

		await createTermWithExplicitAdvanced( page, category, name, canonical );
		await assignProduct(
			browser,
			category,
			await termIdOf( page, category ),
			`E2E Rank Math Canonical Product ${ runId }`
		);

		let archive = await fetchArchiveHtml( page, category );
		expect( robotsOf( archive.html ) ).toEqual(
			expect.arrayContaining( [ 'index', 'nofollow', 'noimageindex' ] )
		);
		expect( robotsOf( archive.html ) ).toContain( 'max-video-preview:12' );
		expect( canonicalOf( archive.html ) ).toBe( canonical );

		await robotsMode( page ).selectOption( 'default' );
		await advancedMode( page ).selectOption( 'default' );
		await canonicalField( page ).fill( '' );
		await submitAndExpectSuccess( page, category.editForm );
		await openEditForm( page, category, name );
		await advancedTab( page ).click();

		await expect( robotsMode( page ) ).toHaveValue( 'default' );
		await expect( advancedMode( page ) ).toHaveValue( 'default' );
		await expect( canonicalField( page ) ).toHaveValue( '' );

		archive = await fetchArchiveHtml( page, category );
		expect( robotsOf( archive.html ) ).not.toContain( 'nofollow' );
		expect( robotsOf( archive.html ) ).not.toContain( 'noimageindex' );
		expect( robotsOf( archive.html ) ).not.toContain(
			'max-video-preview:12'
		);
		expect( canonicalOf( archive.html ) ).toBe( archive.url );

		const native = await readNativeValues(
			browser,
			category,
			await termIdOf( page, category )
		);
		expect( native.canonicalUrl ).toBe( '' );
	} );

	test( 'a canonical URL that is not a full web address is refused on the term form', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Bad Canonical ${ runId }`;
		const canonical = `https://example.com/e2e-kept-${ runId }/`;

		await createTermWithExplicitAdvanced( page, brand, name, canonical );
		await canonicalField( page ).fill( '/relative/archive/' );
		await page
			.locator( `${ brand.editForm } button[type="submit"]` )
			.first()
			.click();

		await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
		await expect( page.locator( '.swal2-popup' ) ).toContainText(
			'The canonical URL must be a full web address'
		);

		const native = await readNativeValues(
			browser,
			brand,
			await termIdOf( page, brand )
		);
		expect( native.canonicalUrl ).toBe( canonical );
	} );

	test( 'the breadcrumb title is offered while Rank Math breadcrumbs are on and round-trips', async ( {
		page,
		browser,
	} ) => {
		await openAddFormAdvanced( page, brand );
		test.skip(
			( await crumbField( page ).count() ) === 0,
			'Rank Math breadcrumbs are off on this site.'
		);

		const runId = Date.now();
		const name = `E2E Rank Math Crumb Brand ${ runId }`;
		await page.locator( brand.name ).fill( name );
		await page
			.locator( brand.slug )
			.fill( name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) );
		await crumbField( page ).fill( `Crumb ${ runId }` );
		await submitAndExpectSuccess( page, brand.addForm );
		await openEditForm( page, brand, name );
		await advancedTab( page ).click();

		await expect( crumbField( page ) ).toHaveValue( `Crumb ${ runId }` );
		await expect( crumbField( page ) ).toHaveAttribute(
			'placeholder',
			name
		);

		const { html } = await fetchArchiveHtml( page, brand );
		if ( html.includes( 'BreadcrumbList' ) ) {
			expect( html ).toContain( `Crumb ${ runId }` );
		}

		const native = await readNativeValues(
			browser,
			brand,
			await termIdOf( page, brand )
		);
		expect( native.breadcrumbTitle ).toBe( `Crumb ${ runId }` );
	} );
} );

test.describe( 'term SEO (Rank Math) Advanced tab for restricted users', () => {
	// The term is created by the administrator, who holds Rank Math's capabilities.
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without Rank Math’s Advanced rights cannot change the protected values, even by submitting them', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Advanced Protected ${ runId }`;
		const canonical = `https://example.com/e2e-protected-${ runId }/`;

		await createTermWithExplicitAdvanced( page, tag, name, canonical );
		const termId = await termIdOf( page, tag );

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, tag, name );
		test.skip(
			( await managerPage
				.locator( '#storesuite-rank-math-term-seo-panel-advanced' )
				.count() ) > 0,
			'The shop manager may edit Rank Math’s Advanced tab on this site.'
		);

		// Forge the fields the manager was not offered, card marker included.
		await managerPage.evaluate( ( formSelector ) => {
			const form = document.querySelector( formSelector );
			const forged: Record< string, string > = {
				storesuite_rank_math_term_seo: '1',
				'storesuite_rank_math_term_robots[mode]': 'default',
				'storesuite_rank_math_term_advanced_robots[mode]': 'default',
				storesuite_rank_math_term_canonical_url:
					'https://attacker.example/',
				storesuite_rank_math_term_breadcrumb_title: 'Injected',
			};
			for ( const [ field, value ] of Object.entries( forged ) ) {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = field;
				input.value = value;
				form?.appendChild( input );
			}
		}, tag.editForm );
		await managerPage
			.locator( '#description' )
			.fill( 'Edited by the shop manager.' );
		await submitAndExpectSuccess( managerPage, tag.editForm );
		await manager.close();

		const native = await readNativeValues( browser, tag, termId );
		expect( native.robots ).toEqual( [
			'index',
			'nofollow',
			'noimageindex',
		] );
		expect( native.advancedRobots ).toEqual( {
			'max-video-preview': '12',
		} );
		expect( native.canonicalUrl ).toBe( canonical );
	} );
} );
