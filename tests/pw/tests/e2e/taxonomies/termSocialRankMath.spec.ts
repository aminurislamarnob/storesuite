import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE, MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Social tab of the Rank Math SEO card on the category, tag and brand
 * add/edit forms: Facebook and X previews and their overrides.
 *
 * Companion to termSeoRankMath.spec.ts (General tab). Every test skips itself
 * unless Rank Math is the dashboard SEO editor with SEO controls on for the
 * taxonomy; provision with E2E_WITH_RANK_MATH=true. The Social tab follows
 * Rank Math's `rank_math_onpage_social` capability (administrators only by
 * default), so the editing tests run as the administrator.
 */
const card = ( page: Page ) => page.locator( '#storesuite-rank-math-term-seo' );
const socialTab = ( page: Page ) =>
	card( page ).locator( '[data-seo-tab="social"]' );
const field = ( page: Page, name: string ) =>
	page.locator( `#storesuite_rank_math_term_${ name }` );
const preview = ( page: Page, network: 'facebook' | 'twitter' ) =>
	card( page ).locator( `[data-social-preview="${ network }"]` );
const useFacebook = ( page: Page ) => field( page, 'twitter_use_facebook' );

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

async function openSocialTab( page: Page ) {
	test.skip(
		( await socialTab( page ).count() ) === 0,
		'This user may not edit Rank Math’s social settings here.'
	);
	await socialTab( page ).click();
}

async function submitAndExpectSuccess( page: Page, form: string ) {
	await page.locator( `${ form } button[type="submit"]` ).first().click();

	await expect( page.locator( '.swal2-popup' ) ).toBeVisible();
	await expect( page.locator( '.swal2-popup' ) ).toContainText( /success/i );
}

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

/** Starts a term on its add form: name, slug and the Social tab opened. */
async function startTerm( page: Page, kind: Kind, name: string ) {
	await openAddForm( page, kind );
	await page.locator( kind.name ).fill( name );
	await page
		.locator( kind.slug )
		.fill( name.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) );
	await openSocialTab( page );
}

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

function metaTag( html: string, key: string ) {
	const match = html.match(
		new RegExp( `<meta (?:property|name)="${ key }" content="([^"]*)"` )
	);
	return match ? decodeEntities( match[ 1 ] ) : null;
}

async function termIdOf( page: Page, kind: Kind ) {
	return page.locator( `input[name="${ kind.termId }"]` ).inputValue();
}

/** Rank Math's own editor data for a term's social settings, from its wp-admin screen. */
async function readNativeSocial(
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
			facebookTitle: ( serp.facebookTitle || '' ) as string,
			facebookDescription: ( serp.facebookDescription || '' ) as string,
			twitterUseFacebook: !! serp.twitterUseFacebook,
			twitterTitle: ( serp.twitterTitle || '' ) as string,
			twitterDescription: ( serp.twitterDescription || '' ) as string,
		};
	} );
	await admin.close();
	return values;
}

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

test.describe( 'term social sharing (Rank Math) as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	for ( const kind of [ category, tag, brand ] ) {
		test( `social overrides filled on the ${ kind.label } add form reach its archive and round-trip with Rank Math admin`, async ( {
			page,
			browser,
		} ) => {
			const runId = Date.now();
			const name = `E2E Rank Math Social ${ kind.label } ${ runId }`;

			// Filled before the term exists: saved on its first save.
			await startTerm( page, kind, name );
			await field( page, 'facebook_title' ).fill(
				`Share %term% ${ runId }`
			);
			await field( page, 'facebook_description' ).fill(
				`An e2e ${ kind.label } described for Facebook.`
			);
			await useFacebook( page ).uncheck();
			await field( page, 'twitter_title' ).fill( `On X ${ runId }` );
			await submitAndExpectSuccess( page, kind.addForm );
			await openEditForm( page, kind, name );

			await expect( field( page, 'facebook_title' ) ).toHaveValue(
				`Share %term% ${ runId }`
			);
			await expect( useFacebook( page ) ).not.toBeChecked();

			const html = await fetchArchiveHtml( page, kind );
			expect( metaTag( html, 'og:title' ) ).toBe(
				`Share ${ name } ${ runId }`
			);
			expect( metaTag( html, 'og:description' ) ).toBe(
				`An e2e ${ kind.label } described for Facebook.`
			);
			expect( metaTag( html, 'twitter:title' ) ).toBe(
				`On X ${ runId }`
			);

			const termId = await termIdOf( page, kind );
			const native = await readNativeSocial( browser, kind, termId );
			expect( native.facebookTitle ).toBe( `Share %term% ${ runId }` );
			expect( native.twitterUseFacebook ).toBe( false );
			expect( native.twitterTitle ).toBe( `On X ${ runId }` );

			await editNatively( browser, kind, termId, {
				rank_math_facebook_description: `Edited in Rank Math ${ runId }`,
			} );
			await page.reload();
			await expect( field( page, 'facebook_description' ) ).toHaveValue(
				`Edited in Rank Math ${ runId }`
			);
			await expect( field( page, 'facebook_title' ) ).toHaveValue(
				`Share %term% ${ runId }`
			);
		} );
	}

	test( 'clearing a term’s social overrides restores Rank Math’s fallbacks', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Social Cleared ${ Date.now() }`;

		await startTerm( page, brand, name );
		await field( page, 'facebook_title' ).fill( 'Temporary FB title' );
		await useFacebook( page ).uncheck();
		await field( page, 'twitter_title' ).fill( 'Temporary X title' );
		await submitAndExpectSuccess( page, brand.addForm );
		await openEditForm( page, brand, name );

		await socialTab( page ).click();
		await field( page, 'facebook_title' ).fill( '' );
		await field( page, 'twitter_title' ).fill( '' );
		await useFacebook( page ).check();
		await submitAndExpectSuccess( page, brand.editForm );
		await page.reload();

		const html = await fetchArchiveHtml( page, brand );
		expect( html ).not.toContain( 'Temporary FB title' );
		expect( html ).not.toContain( 'Temporary X title' );
		expect( metaTag( html, 'twitter:title' ) ).toBe(
			metaTag( html, 'og:title' )
		);

		const native = await readNativeSocial(
			browser,
			brand,
			await termIdOf( page, brand )
		);
		expect( native.facebookTitle ).toBe( '' );
		expect( native.twitterTitle ).toBe( '' );
		expect( native.twitterUseFacebook ).toBe( true );
	} );

	test( 'the previews follow the term form and the X inheritance switch', async ( {
		page,
	} ) => {
		await startTerm( page, tag, 'Previewed Tag' );

		await expect(
			preview( page, 'facebook' ).locator(
				'.storesuite-seo-social-title'
			)
		).toContainText( 'Previewed Tag' );

		await field( page, 'facebook_title' ).fill( 'All %term%' );
		await expect(
			preview( page, 'twitter' ).locator( '.storesuite-seo-social-title' )
		).toHaveText( 'All Previewed Tag' );

		await useFacebook( page ).uncheck();
		await expect( field( page, 'twitter_title' ) ).toBeVisible();
		await expect(
			preview( page, 'twitter' ).locator( '.storesuite-seo-social-title' )
		).not.toHaveText( 'All Previewed Tag' );
		await field( page, 'twitter_title' ).fill( 'X %term%' );
		await expect(
			preview( page, 'twitter' ).locator( '.storesuite-seo-social-title' )
		).toHaveText( 'X Previewed Tag' );
	} );
} );

test.describe( 'term social sharing (Rank Math) for restricted users', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without the social capability keeps a term’s stored social values', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Social Protected ${ Date.now() }`;

		await startTerm( page, category, name );
		await field( page, 'facebook_title' ).fill( 'Protected FB title' );
		await useFacebook( page ).uncheck();
		await submitAndExpectSuccess( page, category.addForm );
		await openEditForm( page, category, name );
		const termId = await termIdOf( page, category );

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, category, name );
		test.skip(
			( await card( managerPage )
				.locator( '[data-seo-panel="social"]' )
				.count() ) > 0,
			'The shop manager may edit Rank Math’s social settings on this site.'
		);
		await managerPage
			.locator( category.description )
			.fill( 'Edited by the shop manager.' );
		await submitAndExpectSuccess( managerPage, category.editForm );
		await manager.close();

		const native = await readNativeSocial( browser, category, termId );
		expect( native.facebookTitle ).toBe( 'Protected FB title' );
		expect( native.twitterUseFacebook ).toBe( false );
	} );
} );
