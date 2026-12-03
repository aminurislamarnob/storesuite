import type { Locator } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';

test.use( { storageState: ADMIN_STATE } );

async function expectReachable( control: Locator ) {
	await control.click( { trial: true } );
	const fitsHorizontally = await control.evaluate( ( element ) => {
		const { left, right } = element.getBoundingClientRect();
		return left >= 0 && right <= document.documentElement.clientWidth;
	} );
	expect( fitsHorizontally ).toBe( true );
}

/**
 * The wp-admin settings React app (hash-routed, mounted on
 * #storesuite-settings under WooCommerce → StoreSuite).
 */
test.describe( 'admin settings app', () => {
	test( 'renders the settings app with its navigation tabs', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=storesuite' );

		const app = page.locator( '#storesuite-settings' );
		await expect( app ).toBeVisible();

		for ( const tab of [ 'General', 'Appearance', 'Pagination', 'AI' ] ) {
			await expect(
				app.getByRole( 'link', { name: tab, exact: false } ).first(),
				`Settings navigation must include ${ tab }`
			).toBeVisible();
		}
	} );

	for ( const [ width, height ] of [ [ 320, 720 ], [ 390, 844 ], [ 834, 900 ], [ 1440, 900 ] ] ) {
		test( `settings navigation and fields fit at ${ width }px`, async ( { page } ) => {
			await page.setViewportSize( { width, height } );
			await page.goto( '/wp-admin/admin.php?page=storesuite' );

			const expectNoSideScroll = async () => {
				const widths = await page.evaluate( () => ( {
					document: document.documentElement.scrollWidth,
					viewport: document.documentElement.clientWidth,
				} ) );
				expect( widths.document ).toBe( widths.viewport );
			};

			const main = page.getByRole( 'main' );
			const save = main.getByRole( 'button', { name: 'Save Changes' } );
			await expect( main.getByRole( 'heading', { name: 'General Settings' } ) ).toBeVisible();
			await expectNoSideScroll();

			const tabs = main.getByRole( 'navigation', { name: 'StoreSuite settings' } );
			await expect( tabs.getByRole( 'link', { name: 'General', exact: true } ) )
				.toHaveAttribute( 'aria-current', 'page' );

			if ( width === 1440 ) {
				expect( ( await tabs.boundingBox() )?.width ).toBe( 800 );
				const formWidth = await save.evaluate(
					( button: HTMLButtonElement ) => button.form?.getBoundingClientRect().width
				);
				expect( formWidth ).toBe( 800 );
			}

			await expectReachable( main.getByRole( 'combobox', { name: 'Select Dashboard Page' } ) );
			await expectReachable( save );

			for ( const [ tab, title ] of [
				[ 'Appearance', 'Appearance Settings' ],
				[ 'Pagination', 'Pagination Settings' ],
				[ 'Notifications', 'Notification Settings' ],
				[ 'Changelog', 'Changelog' ],
			] ) {
				const link = tabs.getByRole( 'link', { name: tab, exact: true } );
				await link.click();
				await expect( link ).toHaveAttribute( 'aria-current', 'page' );
				await expect( main.getByRole( 'heading', { name: title, exact: true } ) ).toBeVisible();
				if ( tab === 'Appearance' ) {
					await expectNoSideScroll();
					const darkMode = main.getByRole( 'tab', { name: 'Dark Mode' } );
					await darkMode.click();
					await expect( darkMode ).toHaveAttribute( 'aria-selected', 'true' );
				} else if ( tab === 'Pagination' ) {
					await expectReachable( main.getByRole( 'textbox', { name: 'Products per page' } ) );
				}
				if ( tab !== 'Changelog' ) {
					await expectReachable( save );
				}
				await expectNoSideScroll();
			}

			await tabs.getByRole( 'link', { name: 'AI', exact: true } ).click();
			await expect(
				main.getByRole( 'heading', { name: 'AI Settings' } ).or(
					main.getByRole( 'link', { name: 'Connect a provider on the Connectors page' } )
				)
			).toBeVisible();
			await expectNoSideScroll();

			for ( const [ slug, name, field ] of [
				[ 'customers', 'Customer CRM', 'Customers per page' ],
				[ 'inventory-manager', 'Inventory Manager', 'Default low-stock threshold' ],
			] ) {
				await tabs.getByRole( 'link', { name: 'Modules', exact: true } ).click();
				await expect( main.getByRole( 'heading', { name, exact: true } ) ).toBeVisible();
				await expectNoSideScroll();
				await main.getByRole( 'link', { name: 'Configure' } )
					.and( page.locator( `a[href="#/modules/${ slug }"]` ) )
					.click();
				await expect( main.getByRole( 'heading', { name: `${ name } Settings` } ) ).toBeVisible();
				await expectReachable( main.getByRole( 'spinbutton', { name: field } ) );
				await expectReachable( save );
				await expect( save ).toBeEnabled();
				await expectNoSideScroll();
			}
		} );
	}

	test( 'pagination settings save and persist', async ( { page } ) => {
		await page.goto( '/wp-admin/admin.php?page=storesuite#/pagination-settings' );

		const productsPerPage = page.getByLabel( 'Products per page' );
		await expect( productsPerPage ).toBeVisible();
		const previous = await productsPerPage.inputValue();

		// The save is an async apiFetch POST with no navigation; wait for the
		// request to finish (and succeed) before reloading, or the reload can
		// abort it and the persistence assertion races the write.
		const saveSettings = async ( value: string ) => {
			await productsPerPage.fill( value );
			const [ response ] = await Promise.all( [
				page.waitForResponse(
					( r ) => r.url().includes( '/storesuite/v1/settings' ) && 'POST' === r.request().method()
				),
				page.getByRole( 'button', { name: 'Save Changes' } ).click(),
			] );
			expect( response.ok(), 'The settings save request must succeed.' ).toBeTruthy();
		};

		await saveSettings( '12' );

		// Reload and confirm the value came back from the REST API.
		await page.reload();
		await expect( page.getByLabel( 'Products per page' ) ).toHaveValue( '12' );

		// Leave the shared site as we found it.
		await saveSettings( previous );
	} );
} );
