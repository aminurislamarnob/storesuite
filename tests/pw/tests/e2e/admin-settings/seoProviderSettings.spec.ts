import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';
import { dashboardPath } from '../../../utils/testData';

test.use( { storageState: ADMIN_STATE } );

/**
 * The "Dashboard SEO editor" select on the General settings tab. It is only
 * offered while Yoast SEO and Rank Math SEO are both active (provision with
 * E2E_WITH_YOAST=true and E2E_WITH_RANK_MATH=true); with one of them the
 * dashboard uses it without asking.
 * @param page
 */
const editorSelect = ( page: Page ) =>
	page.getByLabel( 'Dashboard SEO editor' );

async function openGeneralSettings( page: Page ) {
	await page.goto( '/wp-admin/admin.php?page=storesuite#/' );
	await expect( page.locator( '#storesuite-settings' ) ).toBeVisible();
	await expect(
		page.getByRole( 'button', { name: 'Save Changes' } )
	).toBeVisible();

	return page.evaluate(
		() =>
			( ( window as any ).storeSuiteAdmin?.seoProviders ||
				[] ) as Array< {
				value: string;
			} >
	);
}

/**
 * The stored choice through the settings REST route ('' when none was made),
 * or stores one ('' clears it).
 *
 * @param page  Settings page.
 * @param value Choice to store; omitted to read it.
 */
async function storedChoice( page: Page, value?: string ): Promise< string > {
	return page.evaluate( async ( choice ) => {
		const apiFetch = ( window as any ).wp.apiFetch;
		const settings =
			undefined === choice
				? await apiFetch( { path: '/storesuite/v1/settings' } )
				: await apiFetch( {
						path: '/storesuite/v1/settings',
						method: 'POST',
						data: { storesuite_seo_provider: choice },
				  } );
		return ( settings?.storesuite_seo_provider ?? '' ) as string;
	}, value );
}

/**
 * Saves the General tab and waits for the settings request to succeed.
 *
 * @param page Settings page.
 */
async function save( page: Page ) {
	const [ response ] = await Promise.all( [
		page.waitForResponse(
			( r ) =>
				r.url().includes( '/storesuite/v1/settings' ) &&
				'POST' === r.request().method()
		),
		page.getByRole( 'button', { name: 'Save Changes' } ).click(),
	] );
	expect(
		response.ok(),
		'The settings save request must succeed.'
	).toBeTruthy();
}

test.describe( 'dashboard SEO editor setting', () => {
	test( 'is not offered unless Yoast SEO and Rank Math SEO are both active', async ( {
		page,
	} ) => {
		const providers = await openGeneralSettings( page );
		test.skip(
			providers.length > 1,
			'Both SEO plugins are active on this site.'
		);

		await expect( editorSelect( page ) ).toHaveCount( 0 );
	} );

	test( 'with both plugins active, the chosen editor’s card is the one on the product form', async ( {
		page,
	} ) => {
		const providers = await openGeneralSettings( page );
		test.skip(
			providers.length < 2,
			'The editor choice needs Yoast SEO and Rank Math SEO both active.'
		);

		await expect( editorSelect( page ) ).toBeVisible();
		const previous = await storedChoice( page );

		try {
			for ( const [ choice, shown, hidden ] of [
				[
					'rank_math',
					'#storesuite-rank-math-seo',
					'#storesuite-yoast-seo',
				],
				[
					'yoast',
					'#storesuite-yoast-seo',
					'#storesuite-rank-math-seo',
				],
			] ) {
				await openGeneralSettings( page );
				await editorSelect( page ).selectOption( choice );
				await save( page );
				await page.reload();
				await expect( editorSelect( page ) ).toHaveValue( choice );

				await page.goto( `${ dashboardPath }/add-new-product/` );
				await expect( page.locator( shown ) ).toHaveCount( 1 );
				await expect( page.locator( hidden ) ).toHaveCount( 0 );
			}
		} finally {
			// Leave the shared site as we found it, an unset choice included.
			await openGeneralSettings( page );
			await storedChoice( page, previous );
		}
	} );
} );
