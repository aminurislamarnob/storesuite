import path from 'path';
import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE, MANAGER_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Social tab of the Rank Math SEO card on the product add/edit form:
 * Facebook and X previews and their title, description and image overrides.
 *
 * Companion to productSeoRankMath.spec.ts (General tab). Every test skips
 * itself unless Rank Math is the dashboard SEO editor; provision with
 * E2E_WITH_RANK_MATH=true. The Social tab follows Rank Math's
 * `rank_math_onpage_social` capability, which only administrators hold by
 * default, so the editing tests run as the administrator.
 * @param page
 */
const card = ( page: Page ) => page.locator( '#storesuite-rank-math-seo' );
const socialTab = ( page: Page ) =>
	card( page ).locator( '[data-seo-tab="social"]' );
const field = ( page: Page, name: string ) =>
	page.locator( `#storesuite_rank_math_${ name }` );
const preview = ( page: Page, network: 'facebook' | 'twitter' ) =>
	card( page ).locator( `[data-social-preview="${ network }"]` );
const previewTitle = ( page: Page, network: 'facebook' | 'twitter' ) =>
	preview( page, network ).locator( '.storesuite-seo-social-title' );
const previewDesc = ( page: Page, network: 'facebook' | 'twitter' ) =>
	preview( page, network ).locator( '.storesuite-seo-social-desc' );
const xUsesFacebook = ( page: Page ) => field( page, 'twitter_use_facebook' );

async function openAddForm( page: Page ) {
	await page.goto( `${ dashboardPath }/add-new-product/` );
	test.skip(
		( await card( page ).count() ) === 0,
		'Rank Math is not the dashboard SEO editor on this site.'
	);
}

async function openSocialTab( page: Page ) {
	test.skip(
		( await socialTab( page ).count() ) === 0,
		'This user may not edit Rank Math’s social settings here.'
	);
	// Centred, so nothing fixed to the top of the viewport can be in the way.
	await socialTab( page ).evaluate( ( tab ) =>
		tab.scrollIntoView( { block: 'center' } )
	);
	await socialTab( page ).click();
}

/**
 * Turns the X "use the Facebook data" switch on or off through its label, as
 * a merchant does: the switch's own checkbox is visually hidden.
 *
 * @param page Page with the Social tab open.
 * @param on   Whether X should reuse the Facebook values.
 */
async function setUseFacebook( page: Page, on: boolean ) {
	if ( ( await xUsesFacebook( page ).isChecked() ) !== on ) {
		await page
			.locator( 'label[for="storesuite_rank_math_twitter_use_facebook"]' )
			.click();
	}
	await expect( xUsesFacebook( page ) ).toBeChecked( { checked: on } );
}

/**
 * The seeded ACF fixture is required. Fill it when the product form shows it.
 * @param page
 */
async function fillRequiredAcf( page: Page ) {
	const acf = page.locator(
		'input[name="storesuite_acf[field_e2e_text]"]:not([type="hidden"])'
	);
	if ( ( await acf.count() ) > 0 ) {
		await acf.fill( 'Cotton' );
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
 * The plugin icon, uploaded when the media library has no seeded image. It is
 * at least 200x200 because Rank Math drops smaller Open Graph images.
 */
const UPLOAD_IMAGE = path.resolve(
	__dirname,
	'../../../../../.wordpress-org/icon-256x256.png'
);

/**
 * Picks an image for a network through the WordPress media frame: the
 * "E2E Image" provisioning seeds (bin/e2e-provision.sh), or a freshly
 * uploaded one when the library does not have it.
 *
 * @param page    Page with the Social tab open.
 * @param network Network whose image to pick.
 */
async function pickImage( page: Page, network: 'facebook' | 'twitter' ) {
	await card( page )
		.locator(
			`[data-social-network="${ network }"] .storesuite-seo-image-select`
		)
		.click();
	const modal = page.locator( '.media-modal:visible' );
	await expect( modal ).toBeVisible();
	// The frame can open on "Upload files"; the library lists the images.
	await modal.getByRole( 'tab', { name: 'Media Library' } ).click();
	await modal.locator( '.attachments-browser' ).waitFor();
	await modal.locator( '#media-search-input' ).fill( 'E2E Image' );

	const seeded = modal.locator( '.attachment[aria-label="E2E Image"]' );
	try {
		await seeded.first().waitFor( { timeout: 10000 } );
		await seeded.first().click();
	} catch {
		await modal
			.locator( 'input[type="file"]' )
			.setInputFiles( UPLOAD_IMAGE );
		await expect( modal.locator( '.attachment.uploading' ) ).toHaveCount(
			0,
			{
				timeout: 30000,
			}
		);
		await expect( modal.locator( '.attachment.selected' ) ).toHaveCount(
			1
		);
	}

	await modal.locator( '.media-button-select' ).click();
	await expect( modal ).toBeHidden();
	await expect(
		card( page ).locator(
			`[data-social-network="${ network }"] .storesuite-seo-image-preview img`
		)
	).toHaveCount( 1 );
}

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

/**
 * Content of the first `<meta property|name="…">` tag, null when absent.
 * @param html
 * @param key
 */
function metaTag( html: string, key: string ) {
	const match = html.match(
		new RegExp( `<meta (?:property|name)="${ key }" content="([^"]*)"` )
	);
	return match ? decodeEntities( match[ 1 ] ) : null;
}

type NativeSocial = {
	facebookTitle: string;
	facebookDescription: string;
	facebookImageID: string;
	twitterUseFacebook: boolean;
	twitterTitle: string;
	twitterDescription: string;
};

/**
 * Rank Math's own editor data for a product's social settings, from its wp-admin screen.
 * @param browser
 * @param productId
 */
async function readNativeSocial(
	browser: Browser,
	productId: string
): Promise< NativeSocial > {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( `/wp-admin/post.php?post=${ productId }&action=edit` );
	await page.waitForFunction(
		() => !! ( window as any ).rankMath?.assessor?.serpData
	);
	const values = await page.evaluate( () => {
		const serp = ( window as any ).rankMath.assessor.serpData;
		return {
			facebookTitle: serp.facebookTitle || '',
			facebookDescription: serp.facebookDescription || '',
			facebookImageID: String( serp.facebookImageID || '' ),
			twitterUseFacebook: !! serp.twitterUseFacebook,
			twitterTitle: serp.twitterTitle || '',
			twitterDescription: serp.twitterDescription || '',
		};
	} );
	await admin.close();
	return values;
}

/**
 * Edits a product's Rank Math values the way Rank Math's own editor saves them.
 * @param browser
 * @param productId
 * @param meta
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

test.describe( 'product social sharing (Rank Math) as an administrator', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'social overrides from the add form reach the product page and round-trip with Rank Math admin', async ( {
		page,
		browser,
	} ) => {
		const runId = Date.now();
		const name = `E2E Rank Math Social ${ runId }`;

		await openAddForm( page );
		await page.locator( '#product_title' ).fill( name );
		await openSocialTab( page );
		await field( page, 'facebook_title' ).fill(
			`Share %title% ${ runId }`
		);
		await field( page, 'facebook_description' ).fill(
			'An e2e hoodie described for Facebook.'
		);
		await pickImage( page, 'facebook' );
		await setUseFacebook( page, false );
		await field( page, 'twitter_title' ).fill( `On X ${ runId }` );
		await field( page, 'twitter_description' ).fill(
			'An e2e hoodie described for X.'
		);
		await submitAndExpectSuccess( page );
		await openEditForm( page, name );

		await expect( field( page, 'facebook_title' ) ).toHaveValue(
			`Share %title% ${ runId }`
		);
		await expect( xUsesFacebook( page ) ).not.toBeChecked();
		await expect( field( page, 'twitter_title' ) ).toHaveValue(
			`On X ${ runId }`
		);
		const imageId = await page
			.locator( 'input[name="storesuite_rank_math_facebook_image_id"]' )
			.inputValue();
		expect( imageId ).toMatch( /^\d+$/ );

		const html = await fetchProductHtml( page );
		expect( metaTag( html, 'og:title' ) ).toBe(
			`Share ${ name } ${ runId }`
		);
		expect( metaTag( html, 'og:description' ) ).toBe(
			'An e2e hoodie described for Facebook.'
		);
		expect( metaTag( html, 'twitter:title' ) ).toBe( `On X ${ runId }` );
		expect( metaTag( html, 'twitter:description' ) ).toBe(
			'An e2e hoodie described for X.'
		);
		// Rank Math outputs the image by attachment ID, so the ID must be stored.
		const src = await preview( page, 'facebook' )
			.locator( 'img' )
			.getAttribute( 'src' );
		const file = ( src || '' )
			.split( '/' )
			.pop()
			?.replace( /-\d+x\d+(?=\.)/, '' )
			.replace( /\.[a-z]+$/i, '' );
		expect( file ).toBeTruthy();
		expect( metaTag( html, 'og:image' ) ).toContain( file );

		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		const native = await readNativeSocial( browser, productId );
		expect( native.facebookTitle ).toBe( `Share %title% ${ runId }` );
		expect( native.facebookDescription ).toBe(
			'An e2e hoodie described for Facebook.'
		);
		expect( native.facebookImageID ).toBe( imageId );
		expect( native.twitterUseFacebook ).toBe( false );
		expect( native.twitterTitle ).toBe( `On X ${ runId }` );

		await editNatively( browser, productId, {
			rank_math_facebook_title: `Edited in Rank Math ${ runId }`,
			rank_math_twitter_use_facebook: 'on',
		} );
		await page.reload();
		await expect( field( page, 'facebook_title' ) ).toHaveValue(
			`Edited in Rank Math ${ runId }`
		);
		await expect( xUsesFacebook( page ) ).toBeChecked();
	} );

	test( 'clearing the social overrides restores Rank Math’s fallbacks', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Social Cleared ${ Date.now() }`;

		await openAddForm( page );
		await page.locator( '#product_title' ).fill( name );
		await openSocialTab( page );
		await field( page, 'facebook_title' ).fill( 'Temporary FB title' );
		await setUseFacebook( page, false );
		await field( page, 'twitter_title' ).fill( 'Temporary X title' );
		await submitAndExpectSuccess( page );
		await openEditForm( page, name );

		await openSocialTab( page );
		await field( page, 'facebook_title' ).fill( '' );
		await field( page, 'twitter_title' ).fill( '' );
		await setUseFacebook( page, true );
		await submitAndExpectSuccess( page );
		await page.reload();

		// The empty field shows what is shared instead.
		await expect( field( page, 'facebook_title' ) ).toHaveValue( '' );
		await expect( field( page, 'facebook_title' ) ).toHaveAttribute(
			'placeholder',
			new RegExp( name )
		);

		const html = await fetchProductHtml( page );
		const title = ( html.match( /<title>([^<]*)<\/title>/ ) || [] )[ 1 ];
		expect( metaTag( html, 'og:title' ) ).toBe(
			decodeEntities( title || '' ).trim()
		);
		expect( metaTag( html, 'twitter:title' ) ).toBe(
			metaTag( html, 'og:title' )
		);
		expect( html ).not.toContain( 'Temporary FB title' );
		expect( html ).not.toContain( 'Temporary X title' );

		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();
		const native = await readNativeSocial( browser, productId );
		expect( native.facebookTitle ).toBe( '' );
		expect( native.twitterTitle ).toBe( '' );
		expect( native.twitterUseFacebook ).toBe( true );
	} );

	test( 'the previews follow the form and Rank Math’s per-network inheritance', async ( {
		page,
	} ) => {
		await openAddForm( page );
		await page.locator( '#product_title' ).fill( 'Previewed Hoodie' );
		await page
			.locator( '#product_short_description' )
			.fill( 'Soft short description.' );
		await openSocialTab( page );

		// Nothing overridden: both networks share the SEO title and description.
		await expect( previewTitle( page, 'facebook' ) ).toContainText(
			'Previewed Hoodie'
		);
		await expect( previewDesc( page, 'facebook' ) ).toHaveText(
			'Soft short description.'
		);
		await expect( previewTitle( page, 'twitter' ) ).toHaveText(
			await previewTitle( page, 'facebook' ).innerText()
		);

		// X uses the Facebook values while the switch is on.
		await expect( xUsesFacebook( page ) ).toBeChecked();
		await expect(
			card( page ).locator(
				'[data-social-network="twitter"] .storesuite-seo-social-fields'
			)
		).toBeHidden();
		await field( page, 'facebook_title' ).fill( 'Shared %title%' );
		await expect( previewTitle( page, 'facebook' ) ).toHaveText(
			'Shared Previewed Hoodie'
		);
		await expect( previewTitle( page, 'twitter' ) ).toHaveText(
			'Shared Previewed Hoodie'
		);

		// Switched off, X falls back to the SEO title until it gets its own.
		await setUseFacebook( page, false );
		await expect( field( page, 'twitter_title' ) ).toBeVisible();
		await expect( previewTitle( page, 'twitter' ) ).toContainText(
			'Previewed Hoodie'
		);
		await expect( previewTitle( page, 'twitter' ) ).not.toContainText(
			'Shared'
		);
		await field( page, 'twitter_description' ).fill( 'Only on X.' );
		await expect( previewDesc( page, 'twitter' ) ).toHaveText(
			'Only on X.'
		);
		await expect( previewDesc( page, 'facebook' ) ).toHaveText(
			'Soft short description.'
		);
	} );
} );

test.describe( 'product social sharing (Rank Math) for restricted users', () => {
	test.use( { storageState: ADMIN_STATE } );

	test( 'a shop manager without the social capability keeps the stored social values, even by submitting them', async ( {
		page,
		browser,
	} ) => {
		const name = `E2E Rank Math Social Protected ${ Date.now() }`;

		await openAddForm( page );
		await page.locator( '#product_title' ).fill( name );
		await openSocialTab( page );
		await field( page, 'facebook_title' ).fill( 'Protected FB title' );
		await setUseFacebook( page, false );
		await field( page, 'twitter_title' ).fill( 'Protected X title' );
		await submitAndExpectSuccess( page );
		await openEditForm( page, name );
		const productId = await page
			.locator( 'input[name="product_id"]' )
			.inputValue();

		const manager = await browser.newContext( {
			storageState: MANAGER_STATE,
		} );
		const managerPage = await manager.newPage();
		await openEditForm( managerPage, name );
		test.skip(
			( await card( managerPage )
				.locator( '[data-seo-panel="social"]' )
				.count() ) > 0,
			'The shop manager may edit Rank Math’s social settings on this site.'
		);
		// Forge the fields the manager was not offered, card marker included.
		await managerPage.evaluate( () => {
			const form = document.querySelector(
				'form#storesuite-add-product'
			);
			const forged: Record< string, string > = {
				storesuite_rank_math_seo: '1',
				storesuite_rank_math_facebook_title: 'Injected FB title',
				storesuite_rank_math_facebook_image_id: '',
				storesuite_rank_math_facebook_image_marker: 'remove',
				storesuite_rank_math_twitter_use_facebook: 'on',
				storesuite_rank_math_twitter_title: 'Injected X title',
			};
			for ( const [ fieldName, value ] of Object.entries( forged ) ) {
				const input = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = fieldName;
				input.value = value;
				form?.appendChild( input );
			}
		} );
		await managerPage
			.locator( '#product_title' )
			.fill( `${ name } renamed` );
		await submitAndExpectSuccess( managerPage );
		await manager.close();

		const native = await readNativeSocial( browser, productId );
		expect( native.facebookTitle ).toBe( 'Protected FB title' );
		expect( native.twitterUseFacebook ).toBe( false );
		expect( native.twitterTitle ).toBe( 'Protected X title' );
	} );
} );
