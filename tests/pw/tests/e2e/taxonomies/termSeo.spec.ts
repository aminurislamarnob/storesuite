import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE, MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Yoast SEO card on the category, tag and brand add/edit forms.
 *
 * The card only exists while Yoast SEO is active, so every test skips itself
 * on a site without it. Provision with E2E_WITH_YOAST=true to exercise them.
 * Run with BASE_URL=https://… — http drops POST bodies on the https redirect.
 */
const card = ( page: Page ) => page.locator( '#storesuite-yoast-term-seo' );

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
	editNonce: string;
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
	editNonce: 'storesuite_edit_product_category_nonce',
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
	editNonce: 'storesuite_edit_product_tag_nonce',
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
	editNonce: 'storesuite_edit_product_brand_nonce',
};

async function openAddForm( page: Page, kind: Kind ) {
	await page.goto( `${ dashboardPath }/${ kind.addEndpoint }/` );
	test.skip( ( await card( page ).count() ) === 0, 'Yoast SEO is not active on this site. Provision with E2E_WITH_YOAST=true.' );
}

async function openTab( page: Page, tab: 'seo' | 'social' | 'advanced' ) {
	// Retried: the form's "Unsaved Changes?" bar shifts the page when it first
	// appears, and a click issued during that shift can miss the tab.
	await expect( async () => {
		await card( page ).locator( `.storesuite-seo-tab[data-seo-tab="${ tab }"]` ).click();
		await expect( card( page ).locator( `[data-seo-panel="${ tab }"]` ) ).toBeVisible( { timeout: 1_000 } );
	} ).toPass();
}

async function submitAndExpectSuccess( page: Page, form: string ) {
	await page.locator( `${ form } button[type="submit"]` ).first().click();

	// The form submits over AJAX and reports success via SweetAlert.
	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

/** Opens the edit form of the term with the given (unique) name. */
async function openEditForm( page: Page, kind: Kind, name: string ) {
	await page.goto( `${ dashboardPath }/${ kind.listEndpoint }/?search_by=${ encodeURIComponent( name ) }` );
	const editUrl = await page
		.locator( 'tr' )
		.filter( { hasText: name } )
		.locator( 'a[href*="/edit-"]' )
		.first()
		.getAttribute( 'href' );
	expect( editUrl ).toBeTruthy();
	await page.goto( editUrl as string );
}

/** Fetches the public archive page of the term whose edit form is open. */
async function fetchArchiveHtml( page: Page ) {
	const base: string = await page.evaluate( () => ( window as any ).StoreSuite_TermSeo.urlBase );
	const slug = await page.locator( '#product_category_slug, #product_brand_slug, #slug' ).first().inputValue();
	const response = await page.request.get( `${ base }${ slug }/` );
	expect( response.ok() ).toBe( true );
	return response.text();
}

/** Creates a term from its add form, optionally filling the SEO card first. */
async function createTerm( page: Page, kind: Kind, name: string, fillSeo?: () => Promise<void> ) {
	await openAddForm( page, kind );
	await page.locator( kind.name ).fill( name );
	await page.locator( kind.slug ).fill( name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) );
	if ( fillSeo ) {
		await fillSeo();
	}
	await submitAndExpectSuccess( page, kind.addForm );
}

test.describe( 'term SEO (Yoast) as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'a category’s SEO values reach its archive page', async ( { page } ) => {
		const name = `E2E SEO Category ${ Date.now() }`;
		await createTerm( page, category, name );

		await openEditForm( page, category, name );
		await page.locator( '#storesuite_yoast_term_title' ).fill( '%%term_title%% %%sep%% Handmade e2e shelf' );
		await page.locator( '#storesuite_yoast_term_metadesc' ).fill( 'An e2e shelf described for search engines.' );
		await openTab( page, 'advanced' );
		await page.locator( '#storesuite_yoast_term_noindex' ).selectOption( 'noindex' );
		await submitAndExpectSuccess( page, category.editForm );

		// Proves the meta lands before Yoast's indexable watcher rebuilds on edited_term.
		const html = await fetchArchiveHtml( page );
		expect( html ).toMatch( new RegExp( `<title>${ name } .{1,3} Handmade e2e shelf</title>` ) );
		expect( html ).toContain( 'content="An e2e shelf described for search engines."' );
		expect( html ).toMatch( /<meta name=['"]robots['"] content=['"][^'"]*noindex/ );
	} );
} );

test.describe( 'term SEO (Yoast) as a shop manager', () => {
	test.use( { storageState: MANAGER_STATE } );

	test( 'saved category values prefill the edit form', async ( { page } ) => {
		const name = `E2E SEO Roundtrip ${ Date.now() }`;
		await createTerm( page, category, name );

		await openEditForm( page, category, name );
		await page.locator( '#storesuite_yoast_term_focuskw' ).fill( '%%category%% e2e shelf' );
		await page.locator( '#storesuite_yoast_term_title' ).fill( '%%term_title%% round trip' );
		await page.locator( '#storesuite_yoast_term_metadesc' ).fill( 'Round trip description.' );
		await submitAndExpectSuccess( page, category.editForm );

		await page.reload();
		await expect( page.locator( '#storesuite_yoast_term_focuskw' ) ).toHaveValue( '%%category%% e2e shelf' );
		await expect( page.locator( '#storesuite_yoast_term_title' ) ).toHaveValue( '%%term_title%% round trip' );
		await expect( page.locator( '#storesuite_yoast_term_metadesc' ) ).toHaveValue( 'Round trip description.' );

		const html = await fetchArchiveHtml( page );
		expect( html ).toMatch( new RegExp( `<title>[^<]*${ name }[^<]*round trip[^<]*</title>` ) );
		expect( html ).toContain( 'content="Round trip description."' );
	} );

	test( 'the Google preview follows the name field and the title bar reacts to length', async ( { page } ) => {
		await openAddForm( page, category );

		await page.locator( category.name ).fill( 'Previewed Shelf' );
		await expect( card( page ).locator( '.storesuite-seo-snippet-title' ) ).toContainText( 'Previewed Shelf' );

		await page.locator( category.slug ).fill( 'previewed-shelf' );
		await card( page ).locator( '.storesuite-seo-mode-switch' ).click();
		await expect( card( page ).locator( '.storesuite-seo-snippet-url' ) ).toContainText( 'previewed-shelf' );

		// A short custom title sits under the 400px floor: the orange "ok" state.
		await page.locator( '#storesuite_yoast_term_title' ).fill( 'Shelf' );
		await card( page ).locator( '[data-seo-field="title"] .storesuite-seo-insert-variable' ).click();
		await expect( card( page ).locator( '.storesuite-seo-variable-menu [data-variable="cf__sku"]' ) ).toHaveCount( 0 );
		await page.keyboard.press( 'Escape' );
		await expect( card( page ).locator( '.storesuite-seo-snippet-title' ) ).toHaveText( 'Shelf' );
		await expect( card( page ).locator( '[data-seo-field="title"] .storesuite-seo-progress' ) ).toHaveAttribute( 'data-state', 'ok' );
	} );

	for ( const kind of [ tag, brand ] ) {
		test( `a ${ kind.label }’s SEO title and meta description reach its archive page`, async ( { page } ) => {
			const name = `E2E SEO ${ kind.label } ${ Date.now() }`;
			const description = `An e2e ${ kind.label } described for search engines.`;
			await createTerm( page, kind, name );

			await openEditForm( page, kind, name );
			await page.locator( '#storesuite_yoast_term_title' ).fill( `%%term_title%% %%sep%% E2E ${ kind.label } title` );
			await page.locator( '#storesuite_yoast_term_metadesc' ).fill( description );
			await submitAndExpectSuccess( page, kind.editForm );

			const html = await fetchArchiveHtml( page );
			expect( html ).toMatch( new RegExp( `<title>${ name } .{1,3} E2E ${ kind.label } title</title>` ) );
			expect( html ).toContain( `content="${ description }"` );
		} );
	}

	for ( const kind of [ category, tag, brand ] ) {
		test( `a URL-only share image stays in the ${ kind.label } archive head until Remove`, async ( { page } ) => {
			const name = `E2E SEO ${ kind.label } Image ${ Date.now() }`;
			const imageUrl = 'https://cdn.example/e2e-og.jpg';
			await createTerm( page, kind, name );

			await openEditForm( page, kind, name );
			const seeded = await page.request.post( '/wp-admin/admin-ajax.php', {
				form: {
					action: 'storesuite_e2e_seed_url_image',
					taxonomy: kind.taxonomy,
					term_id: await page.locator( `input[name="${ kind.termId }"]` ).inputValue(),
					nonce: await page.locator( `#${ kind.editNonce }` ).inputValue(),
				},
			} );
			expect( seeded.ok(), await seeded.text() ).toBeTruthy();

			await page.reload();
			await openTab( page, 'social' );
			await expect( page.locator( 'input[name="storesuite_yoast_term_opengraph-image-marker"]' ) ).toHaveValue( 'keep' );

			await openTab( page, 'seo' );
			await page.locator( '#storesuite_yoast_term_title' ).fill( `Kept ${ kind.label } image` );
			await submitAndExpectSuccess( page, kind.editForm );

			await openEditForm( page, kind, name );
			let html = await fetchArchiveHtml( page );
			expect( html ).toContain( imageUrl );

			await openTab( page, 'social' );
			await card( page ).locator( '.storesuite-seo-image' ).first().locator( '.storesuite-seo-image-remove' ).click();
			await submitAndExpectSuccess( page, kind.editForm );

			await openEditForm( page, kind, name );
			html = await fetchArchiveHtml( page );
			expect( html ).not.toContain( imageUrl );
		} );
	}

	test( 'SEO values filled on the add form persist', async ( { page } ) => {
		const name = `E2E SEO Added ${ Date.now() }`;
		await createTerm( page, category, name, async () => {
			await page.locator( '#storesuite_yoast_term_focuskw' ).fill( 'added shelf' );
			await page.locator( '#storesuite_yoast_term_metadesc' ).fill( 'Filled before the first save.' );
		} );

		await openEditForm( page, category, name );
		await expect( page.locator( '#storesuite_yoast_term_focuskw' ) ).toHaveValue( 'added shelf' );
		await expect( page.locator( '#storesuite_yoast_term_metadesc' ) ).toHaveValue( 'Filled before the first save.' );
	} );

	test( 'the Advanced tab is not offered under Yoast’s default security setting', async ( { page } ) => {
		await openAddForm( page, category );

		await expect( card( page ).locator( '.storesuite-seo-tab[data-seo-tab="advanced"]' ) ).toHaveCount( 0 );
		await expect( page.locator( '#storesuite_yoast_term_noindex' ) ).toHaveCount( 0 );
	} );

	test( 'arrow keys move the SEO tabs', async ( { page } ) => {
		await openAddForm( page, category );

		const seo = card( page ).locator( '.storesuite-seo-tab[data-seo-tab="seo"]' );
		await seo.focus();
		await page.keyboard.press( 'ArrowRight' );
		await expect( card( page ).locator( '.storesuite-seo-tab[data-seo-tab="social"]' ) ).toBeFocused();
		await expect( card( page ).locator( '[data-seo-panel="social"]' ) ).toBeVisible();
		await page.keyboard.press( 'End' );
		await expect( card( page ).locator( '.storesuite-seo-tab' ).last() ).toBeFocused();
	} );
} );

/**
 * AI Generate on the term SEO card. Needs Yoast SEO plus a text generator; the
 * provisioning script's fake generator (E2E_WITH_FAKE_AI=true) is enough.
 */
test.describe( 'term SEO (Yoast) AI Generate as a shop manager', () => {
	test.use( { storageState: MANAGER_STATE } );

	async function openAddFormWithAi( page: Page, kind: Kind ) {
		await openAddForm( page, kind );
		// The AI script binds on load; a click before that opens nothing.
		await page.waitForLoadState( 'networkidle' );
		test.skip(
			( await card( page ).locator( '.storesuite-ai-generate' ).count() ) === 0,
			'AI text generation is not available on this site.'
		);
		// The fake plugin marks the page. A generation request would spend
		// credits when a real provider is connected instead.
		test.skip(
			! ( await page.evaluate( () => Boolean( ( window as any ).StoreSuiteE2EFakeAI ) ) ),
			'The fake AI generator is not installed (E2E_WITH_FAKE_AI=true).'
		);
	}

	for ( const kind of [ category, tag, brand ] ) {
		test( `generate and insert a ${ kind.label } SEO title`, async ( { page } ) => {
			await openAddFormWithAi( page, kind );
			await page.locator( kind.name ).fill( 'AI Shelf' );

			await card( page )
				.locator( '.storesuite-ai-generate[data-field="yoast_term_title"]' )
				.click();

			const modal = page.locator( '#storesuite-ai-modal' );
			await expect( modal ).toBeVisible();
			await expect( modal.locator( '#storesuite-ai-modal-title' ) ).toHaveText( 'SEO title suggestion' );
			await expect( modal.locator( '#storesuite-ai-modal-text' ) ).toHaveValue( 'E2E generated term title #1' );

			await modal.locator( '.storesuite-ai-insert' ).click();
			await expect( modal ).toBeHidden();
			await expect( page.locator( '#storesuite_yoast_term_title' ) ).toHaveValue( 'E2E generated term title #1' );
			await expect( card( page ).locator( '.storesuite-seo-snippet-title' ) ).toHaveText( 'E2E generated term title #1' );
		} );
	}

	test( 'insert a generated social description', async ( { page } ) => {
		await openAddFormWithAi( page, category );
		await page.locator( category.name ).fill( 'AI Shelf' );
		await openTab( page, 'social' );

		await card( page )
			.locator( '.storesuite-ai-generate[data-field="yoast_term_opengraph-description"]' )
			.click();

		const modal = page.locator( '#storesuite-ai-modal' );
		await expect( modal.locator( '#storesuite-ai-modal-title' ) ).toHaveText( 'Social description suggestion' );
		await modal.locator( '.storesuite-ai-insert' ).click();

		await expect( page.locator( '#storesuite_yoast_term_opengraph-description' ) ).toHaveValue( 'E2E generated term opengraph description #1' );
	} );
} );
