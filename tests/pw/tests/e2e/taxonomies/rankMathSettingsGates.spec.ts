import type { Browser, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

/**
 * Rank Math settings that decide what the dashboard's Rank Math card offers:
 * the per-taxonomy "Add SEO Controls" toggle (Titles & Meta → each product
 * taxonomy) and Advanced Mode, which the Advanced tab needs.
 *
 * Each test changes the setting through Rank Math's own settings REST routes
 * (the ones its settings screens save with) and restores it afterwards. They
 * skip unless Rank Math is the dashboard SEO editor; provision with
 * E2E_WITH_RANK_MATH=true.
 */
test.use( { storageState: ADMIN_STATE } );

const productCard = ( page: Page ) =>
	page.locator( '#storesuite-rank-math-seo' );
const termCard = ( page: Page ) =>
	page.locator( '#storesuite-rank-math-term-seo' );
const advancedTab = ( card: ReturnType< Page[ 'locator' ] > ) =>
	card.locator( '[data-seo-tab="advanced"]' );

/**
 * Calls one of Rank Math's REST routes as the administrator, from its own
 * settings screen so the request carries the REST nonce.
 *
 * @param browser Browser.
 * @param path    Route path under `rankmath/v1`.
 * @param data    Request body.
 */
async function rankMathRest(
	browser: Browser,
	path: string,
	data: Record< string, unknown >
) {
	const admin = await browser.newContext( { storageState: ADMIN_STATE } );
	const page = await admin.newPage();
	await page.goto( '/wp-admin/admin.php?page=rank-math' );
	await page.waitForFunction( () => !! ( window as any ).wp?.apiFetch );
	await page.evaluate(
		( request ) =>
			( window as any ).wp.apiFetch( {
				path: `/rankmath/v1/${ request.path }`,
				method: 'POST',
				data: request.data,
			} ),
		{ path, data }
	);
	await admin.close();
}

/**
 * Switches Rank Math's "Add SEO Controls" for a taxonomy.
 *
 * @param browser  Browser.
 * @param taxonomy Taxonomy.
 * @param on       Whether Rank Math shows its SEO controls for it.
 */
function setTaxonomyControls(
	browser: Browser,
	taxonomy: string,
	on: boolean
) {
	return rankMathRest( browser, 'updateSettings', {
		type: 'titles',
		settings: { [ `tax_${ taxonomy }_add_meta_box` ]: on ? 'on' : 'off' },
		// Rank Math's route errors (in_array on null) without this list.
		updated: [],
	} );
}

test.describe( 'Rank Math settings gates on the dashboard forms', () => {
	test( 'turning off Rank Math’s SEO controls for tags hides the card on the tag forms only', async ( {
		page,
		browser,
	} ) => {
		await page.goto( `${ dashboardPath }/add-new-tag/` );
		test.skip(
			( await termCard( page ).count() ) === 0,
			'Rank Math is not the dashboard SEO editor for tags on this site.'
		);

		try {
			await setTaxonomyControls( browser, 'product_tag', false );

			await page.goto( `${ dashboardPath }/add-new-tag/` );
			await expect(
				page.locator( 'form#storesuite-add-tag' )
			).toBeVisible();
			await expect( termCard( page ) ).toHaveCount( 0 );

			await page.goto( `${ dashboardPath }/add-new-category/` );
			await expect( termCard( page ) ).toHaveCount( 1 );
		} finally {
			await setTaxonomyControls( browser, 'product_tag', true );
		}

		await page.goto( `${ dashboardPath }/add-new-tag/` );
		await expect( termCard( page ) ).toHaveCount( 1 );
	} );

	test( 'outside Advanced Mode the card has no Advanced tab', async ( {
		page,
		browser,
	} ) => {
		await page.goto( `${ dashboardPath }/add-new-product/` );
		test.skip(
			( await advancedTab( productCard( page ) ).count() ) === 0,
			'Rank Math’s Advanced tab is not available here to begin with.'
		);

		try {
			await rankMathRest( browser, 'updateMode', { mode: 'easy' } );

			await page.goto( `${ dashboardPath }/add-new-product/` );
			await expect( productCard( page ) ).toHaveCount( 1 );
			await expect( advancedTab( productCard( page ) ) ).toHaveCount( 0 );
			await expect(
				page.locator( 'input[name^="storesuite_rank_math_robots"]' )
			).toHaveCount( 0 );

			await page.goto( `${ dashboardPath }/add-new-category/` );
			await expect( termCard( page ) ).toHaveCount( 1 );
			await expect( advancedTab( termCard( page ) ) ).toHaveCount( 0 );
		} finally {
			await rankMathRest( browser, 'updateMode', { mode: 'advanced' } );
		}

		await page.goto( `${ dashboardPath }/add-new-product/` );
		await expect( advancedTab( productCard( page ) ) ).toHaveCount( 1 );
	} );
} );
