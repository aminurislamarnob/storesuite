import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import {
	ADMIN_STATE,
	CUSTOMER_STATE,
	MANAGER_STATE,
} from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Rank Math SEO card on the category, tag and brand add/edit forms.
 *
 * The card only exists while Rank Math is the dashboard SEO editor and shows
 * its SEO controls for the taxonomy, so every test skips itself elsewhere.
 * Provision with E2E_WITH_RANK_MATH=true, which also switches on Rank Math's
 * "Add SEO Controls" for the three product taxonomies (off by default).
 *
 * Rank Math grants its on-page capabilities to administrators only, so the
 * editing tests run as the administrator; the plain shop manager is the
 * restricted editor.
 */
const card = ( page: Page ) => page.locator( '#storesuite-rank-math-term-seo' );
const snippetTitle = ( page: Page ) =>
	card( page ).locator( '.storesuite-seo-snippet-title' );
const snippetDesc = ( page: Page ) =>
	card( page ).locator( '.storesuite-seo-snippet-desc' );
const titleField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_title' );
const descField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_description' );
const keywordsField = ( page: Page ) =>
	page.locator( '#storesuite_rank_math_term_focus_keyword' );

type Kind = {
	label: string;
	addEndpoint: string;
	listEndpoint: string;
	addForm: string;
	editForm: string;
	name: string;
	slug: string;
	description: string;
	taxonomy: string;
	termId: string;
};

const category: Kind = {
	label: 'category',
	addEndpoint: 'add-new-category',
	listEndpoint: 'categories',
	addForm: 'form#storesuite-add-category',
	editForm: 'form#storesuite-edit-category',
	name: '#product_category_name',
	slug: '#product_category_slug',
	description: '#product_category_description',
	taxonomy: 'product_cat',
	termId: 'category_id',
};
const tag: Kind = {
	label: 'tag',
	addEndpoint: 'add-new-tag',
	listEndpoint: 'tags',
	addForm: 'form#storesuite-add-tag',
	editForm: 'form#storesuite-edit-tag',
	name: '#name',
	slug: '#slug',
	description: '#description',
	taxonomy: 'product_tag',
	termId: 'tag_id',
};
const brand: Kind = {
	label: 'brand',
	addEndpoint: 'add-new-brand',
	listEndpoint: 'brands',
	addForm: 'form#storesuite-add-brand',
	editForm: 'form#storesuite-edit-brand',
	name: '#product_brand_name',
	slug: '#product_brand_slug',
	description: '#product_brand_description',
	taxonomy: 'product_brand',
	termId: 'brand_id',
};

async function openAddForm( page: Page, kind: Kind ) {
	await page.goto( `${ dashboardPath }/${ kind.addEndpoint }/` );
	test.skip(
		( await card( page ).count() ) === 0,
		`Rank Math is not the dashboard SEO editor for ${ kind.label } forms on this site.`
	);
}

async function submitAndExpectSuccess( page: Page, form: string ) {
	await page.locator( `${ form } button[type="submit"]` ).first().click();

	// The form submits over AJAX and reports success via SweetAlert.
	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

/** Opens the edit form of the term with the given (unique) name. */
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

type Seo = { title?: string; description?: string; keywords?: string };

/** Fills the card's General fields that are given. */
async function fillSeo( page: Page, seo: Seo ) {
	if ( seo.keywords !== undefined ) {
		await keywordsField( page ).fill( seo.keywords );
	}
	if ( seo.title !== undefined ) {
		await titleField( page ).fill( seo.title );
	}
	if ( seo.description !== undefined ) {
		await descField( page ).fill( seo.description );
	}
}

/** Creates a term from its add form, with optional Rank Math values, and opens its edit form. */
async function createTerm(
	page: Page,
	kind: Kind,
	name: string,
	seo: Seo = {}
) {
	await openAddForm( page, kind );
	await page.locator( kind.name ).fill( name );
	await page
		.locator( kind.slug )
		.fill( name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) );
	await fillSeo( page, seo );
	await submitAndExpectSuccess( page, kind.addForm );
	await openEditForm( page, kind, name );
}

/** Fetches the public archive page of the term whose edit form is open. */
async function fetchArchiveHtml( page: Page, kind: Kind ) {
	const base: string = await page.evaluate(
		() => ( window as any ).StoreSuite_TermRankMathSeo.urlBase
	);
	const slug = await page.locator( kind.slug ).inputValue();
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

async function termIdOf( page: Page, kind: Kind ) {
	return page.locator( `input[name="${ kind.termId }"]` ).inputValue();
}

/**
 * Rank Math's own editor data for a term, read from its wp-admin term
 * screen (the `rankMath` global its panel is built from).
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
 * Edits a term's Rank Math values the way Rank Math's own wp-admin editor
 * saves them (its `updateMeta` REST route), from its term screen.
 */
async function editNatively(
	browser: Browser,
	kind: Kind,
	termId: string,
	meta: Record< string, string >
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

test.describe( 'term SEO (Rank Math) as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	for ( const kind of [ category, tag, brand ] ) {
		test( `values filled on the ${ kind.label } add form reach its archive and round-trip with Rank Math admin`, async ( {
			page,
			browser,
		} ) => {
			const runId = Date.now();
			const name = `E2E Rank Math ${ kind.label } ${ runId }`;
			const description = `An e2e ${ kind.label } described for search engines.`;

			// Filled before the term exists: saved on its first save.
			await createTerm( page, kind, name, {
				keywords: `e2e ${ kind.label }, shelf`,
				title: `Handmade %term% ${ runId } %sep% %sitename%`,
				description,
			} );

			await expect( keywordsField( page ) ).toHaveValue(
				`e2e ${ kind.label },shelf`
			);
			await expect( titleField( page ) ).toHaveValue(
				`Handmade %term% ${ runId } %sep% %sitename%`
			);
			await expect( descField( page ) ).toHaveValue( description );

			// The preview resolves the saved override exactly as the archive does.
			const html = await fetchArchiveHtml( page, kind );
			expect( documentTitle( html ) ).toContain(
				`Handmade ${ name } ${ runId }`
			);
			expect( documentTitle( html ) ).toBe(
				( await snippetTitle( page ).innerText() ).trim()
			);
			expect( metaDescription( html ) ).toBe( description );

			// Rank Math's own editor sees the same values...
			const termId = await termIdOf( page, kind );
			const native = await readNativeValues( browser, kind, termId );
			expect( native.title ).toBe(
				`Handmade %term% ${ runId } %sep% %sitename%`
			);
			expect( native.description ).toBe( description );
			expect( native.focusKeywords ).toBe( `e2e ${ kind.label },shelf` );

			// ...and an edit made there shows up back in StoreSuite.
			await editNatively( browser, kind, termId, {
				rank_math_title: `Edited in Rank Math ${ runId }`,
				rank_math_focus_keyword: 'edited keyword',
			} );
			await page.reload();
			await expect( titleField( page ) ).toHaveValue(
				`Edited in Rank Math ${ runId }`
			);
			await expect( keywordsField( page ) ).toHaveValue(
				'edited keyword'
			);
			await expect( descField( page ) ).toHaveValue( description );
		} );
	}

	test( 'an edit on the term form updates the archive and clearing restores Rank Math’s templates', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Cleared ${ Date.now() }`;
		await createTerm( page, brand, name );

		await fillSeo( page, {
			title: 'Temporary override',
			description: 'Temporary description.',
			keywords: 'temporary',
		} );
		await submitAndExpectSuccess( page, brand.editForm );
		await openEditForm( page, brand, name );
		let html = await fetchArchiveHtml( page, brand );
		expect( documentTitle( html ) ).toBe( 'Temporary override' );
		expect( metaDescription( html ) ).toBe( 'Temporary description.' );

		await fillSeo( page, { title: '', description: '', keywords: '' } );
		await submitAndExpectSuccess( page, brand.editForm );
		await openEditForm( page, brand, name );

		await expect( titleField( page ) ).toHaveValue( '' );
		// The empty field shows the template it now inherits.
		await expect( titleField( page ) ).toHaveAttribute(
			'placeholder',
			/%term%/
		);

		html = await fetchArchiveHtml( page, brand );
		expect( documentTitle( html ) ).toContain( name );
		expect( documentTitle( html ) ).not.toContain( 'Temporary override' );
		expect( html ).not.toContain( 'Temporary description.' );

		const native = await readNativeValues(
			browser,
			brand,
			await termIdOf( page, brand )
		);
		expect( native.title ).toBe( '' );
		expect( native.description ).toBe( '' );
		expect( native.focusKeywords ).toBe( '' );
	} );

	test( 'the Google preview follows the form and inherits Rank Math’s templates', async ( {
		page,
	} ) => {
		await openAddForm( page, category );

		// Empty override: Rank Math's category title template, resolved live.
		await page.locator( category.name ).fill( 'Previewed Shelf' );
		await expect( snippetTitle( page ) ).toContainText( 'Previewed Shelf' );
		await expect( snippetTitle( page ) ).not.toContainText( '%' );

		// Empty description: the template's %term_description%, from the form.
		await page
			.locator( category.description )
			.fill( 'Sturdy shelves for every room.' );
		await expect( snippetDesc( page ) ).toContainText(
			'Sturdy shelves for every room.'
		);

		await descField( page ).fill( 'Typed meta description.' );
		await expect( snippetDesc( page ) ).toHaveText(
			'Typed meta description.'
		);

		await page.locator( category.slug ).fill( 'previewed-shelf' );
		await card( page ).locator( '.storesuite-seo-mode-switch' ).click();
		await expect(
			card( page ).locator( '.storesuite-seo-snippet-url' )
		).toContainText( 'previewed-shelf' );

		// Insert variable writes Rank Math's single-percent syntax.
		await titleField( page ).fill( 'Shop' );
		await card( page )
			.locator(
				'[data-seo-field="title"] .storesuite-seo-insert-variable'
			)
			.click();
		await card( page )
			.locator( '.storesuite-seo-variable-menu [data-variable="term"]' )
			.click();
		await expect( titleField( page ) ).toHaveValue( /^Shop %term%/ );
		await expect( snippetTitle( page ) ).toHaveText(
			'Shop Previewed Shelf'
		);
	} );

	for ( const kind of [ tag, brand ] ) {
		test( `the ${ kind.label } form shows the card and only one SEO editor`, async ( {
			page,
		} ) => {
			await openAddForm( page, kind );

			await expect( keywordsField( page ) ).toBeVisible();
			await expect(
				page.locator( '#storesuite-yoast-term-seo' )
			).toHaveCount( 0 );
		} );
	}
} );

test.describe( 'term SEO (Rank Math) for restricted users', () => {
	// The term is created by the administrator, who holds Rank Math's capabilities.
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without Rank Math capabilities sees no card and keeps the stored values', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Protected ${ Date.now() }`;

		await createTerm( page, category, name, {
			title: 'Protected SEO title',
			description: 'Protected meta description.',
			keywords: 'protected',
		} );
		const termId = await termIdOf( page, category );

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, category, name );
		test.skip(
			( await card( managerPage ).count() ) > 0,
			'The shop manager holds Rank Math capabilities on this site.'
		);
		await managerPage
			.locator( category.description )
			.fill( 'Edited by the shop manager.' );
		await submitAndExpectSuccess( managerPage, category.editForm );
		await manager.close();

		const native = await readNativeValues( browser, category, termId );
		expect( native.title ).toBe( 'Protected SEO title' );
		expect( native.description ).toBe( 'Protected meta description.' );
		expect( native.focusKeywords ).toBe( 'protected' );
	} );

	test.describe( 'customers', () => {
		test.use( { storageState: CUSTOMER_STATE } );

		test( 'cannot reach the term SEO card', async ( { page } ) => {
			await page.goto( `${ dashboardPath }/${ category.addEndpoint }/` );

			await expect( page ).not.toHaveURL( new RegExp( dashboardPath ) );
			await expect( card( page ) ).toHaveCount( 0 );
		} );
	} );
} );
