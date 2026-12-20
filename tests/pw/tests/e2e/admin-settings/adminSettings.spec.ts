import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';

test.use( { storageState: ADMIN_STATE } );

const SETTINGS_PAGE = '/wp-admin/admin.php?page=storesuite';

async function expectReachable( control: Locator ) {
	await control.click( { trial: true } );
	const fitsHorizontally = await control.evaluate( ( element ) => {
		const { left, right } = element.getBoundingClientRect();
		return left >= 0 && right <= document.documentElement.clientWidth;
	} );
	expect( fitsHorizontally ).toBe( true );
}

async function expectNoSideScroll( page: Page ) {
	const widths = await page.evaluate( () => ( {
		document: document.documentElement.scrollWidth,
		viewport: document.documentElement.clientWidth,
	} ) );
	expect( widths.document ).toBe( widths.viewport );
}

/**
 * Settings sections in sidebar order, with the heading each one renders.
 * The provisioner activates Customer CRM, Edit History, Inventory Manager,
 * Employee Manager and Product Reviews (whose one setting sits under Pagination).
 */
const SECTIONS = [
	[ 'General', 'general', 'General Settings' ],
	[ 'Appearance', 'appearance', 'Appearance Settings' ],
	[ 'Pagination', 'pagination', 'Pagination Settings' ],
	[ 'AI', 'ai', 'AI Settings' ],
	[ 'Notifications', 'notifications', 'Notification Settings' ],
	[ 'Customers', 'customers', 'Customer Settings' ],
	[ 'Edit History', 'edit-history', 'Edit History Settings' ],
	[ 'Inventory', 'inventory-manager', 'Inventory Settings' ],
	[ 'Team', 'employee-manager', 'Team Settings' ],
];

/**
 * The wp-admin settings React app (hash-routed, mounted on
 * #storesuite-settings under WooCommerce → StoreSuite).
 */
test.describe( 'admin settings app', () => {
	test( 'opens Settings, Modules, and Changelog from the top navigation', async ( { page } ) => {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.goto( SETTINGS_PAGE );

		const main = page.getByRole( 'main' );
		const workspaces = main.getByRole( 'navigation', { name: 'StoreSuite', exact: true } );
		const sections = main.getByRole( 'navigation', { name: 'StoreSuite settings' } );
		const settings = workspaces.getByRole( 'link', { name: 'Settings', exact: true } );

		await expect( page ).toHaveURL( /#\/settings\/general$/ );
		await expect( settings ).toHaveAttribute( 'aria-current', 'page' );
		await expect( sections ).toBeVisible();

		for ( const [ label, slug ] of [ [ 'Modules', 'modules' ], [ 'Changelog', 'changelog' ] ] ) {
			const link = workspaces.getByRole( 'link', { name: label, exact: true } );
			await link.click();
			await expect( page ).toHaveURL( new RegExp( `#/${ slug }$` ) );
			await expect( link ).toHaveAttribute( 'aria-current', 'page' );
			await expect( sections, `${ label } renders without the Settings sidebar` ).toHaveCount( 0 );
			const heading = main.getByRole( 'heading', { name: label, exact: true } );
			await expect( heading ).toBeVisible();
			const width = await heading.evaluate( ( element ) => element.getBoundingClientRect().width );
			expect( width, `${ label } uses the full content width` ).toBeGreaterThan( 800 );
		}

		await settings.click();
		await expect( sections ).toBeVisible();
		await expect( main.getByRole( 'heading', { name: 'General Settings' } ) ).toBeVisible();

		// The Settings workspace stays active on every section.
		await sections.getByRole( 'link', { name: 'Customers', exact: true } ).click();
		await expect( settings ).toHaveAttribute( 'aria-current', 'page' );
	} );

	for ( const [ width, height ] of [ [ 320, 720 ], [ 390, 844 ], [ 834, 900 ], [ 1440, 900 ] ] ) {
		test( `settings sections fit and switch at ${ width }px`, async ( { page } ) => {
			await page.setViewportSize( { width, height } );
			await page.goto( `${ SETTINGS_PAGE }#/settings/general` );

			const main = page.getByRole( 'main' );
			const save = main.getByRole( 'button', { name: 'Save Changes' } );
			const sidebar = main.getByRole( 'navigation', { name: 'StoreSuite settings' } );
			const switcher = main.getByRole( 'combobox', { name: 'Settings section' } );
			const isMobile = width < 782;

			await expect( main.getByRole( 'heading', { name: 'General Settings' } ) ).toBeVisible();
			await expectNoSideScroll( page );

			if ( isMobile ) {
				await expect( switcher ).toBeVisible();
				await expect( sidebar ).toBeHidden();
				await expect( switcher ).toHaveValue( '/settings/general' );
			} else {
				await expect( sidebar ).toBeVisible();
				await expect( switcher ).toBeHidden();
				await expect( sidebar.getByRole( 'link', { name: 'General', exact: true } ) )
					.toHaveAttribute( 'aria-current', 'page' );
				await expect( sidebar.getByRole( 'link' ) ).toHaveText(
					SECTIONS.map( ( [ label ] ) => label )
				);
			}

			if ( width === 1440 ) {
				expect( ( await sidebar.boundingBox() )?.width ).toBe( 220 );
				const formWidth = await save.evaluate(
					( button: HTMLButtonElement ) => button.form?.getBoundingClientRect().width
				);
				expect( formWidth ).toBe( 800 );
			}

			await expectReachable( main.getByRole( 'combobox', { name: 'Select Dashboard Page' } ) );
			await expectReachable( save );

			for ( const [ label, slug, title ] of SECTIONS.slice( 1 ) ) {
				if ( isMobile ) {
					await switcher.selectOption( { label } );
				} else {
					await sidebar.getByRole( 'link', { name: label, exact: true } ).click();
				}

				await expect( page ).toHaveURL( new RegExp( `#/settings/${ slug }$` ) );

				if ( 'ai' === slug ) {
					await expect(
						main.getByRole( 'heading', { name: title } ).or(
							main.getByRole( 'link', { name: 'Connect a provider on the Connectors page' } )
						)
					).toBeVisible();
				} else {
					await expect( main.getByRole( 'heading', { name: title, exact: true } ) ).toBeVisible();
					await expectReachable( save );
				}

				if ( isMobile ) {
					await expect( switcher ).toHaveValue( `/settings/${ slug }` );
				} else {
					await expect( sidebar.getByRole( 'link', { name: label, exact: true } ) )
						.toHaveAttribute( 'aria-current', 'page' );
				}

				if ( 'appearance' === slug ) {
					const darkMode = main.getByRole( 'tab', { name: 'Dark Mode' } );
					await darkMode.click();
					await expect( darkMode ).toHaveAttribute( 'aria-selected', 'true' );
				} else if ( 'pagination' === slug ) {
					await expectReachable( main.getByRole( 'textbox', { name: 'Products per page' } ) );
					await expectReachable( main.getByRole( 'spinbutton', { name: 'Customers per page' } ) );
					await expectReachable( main.getByRole( 'spinbutton', { name: 'Reviews per page' } ) );
				} else if ( 'customers' === slug ) {
					await expectReachable( main.getByRole( 'combobox', { name: 'Default sort' } ) );
				} else if ( 'edit-history' === slug ) {
					await expectReachable( main.getByRole( 'spinbutton', { name: 'Keep entries for (days)' } ) );
				} else if ( 'inventory-manager' === slug ) {
					await expectReachable( main.getByRole( 'spinbutton', { name: 'Stock log retention (days)' } ) );
				}

				await expectNoSideScroll( page );
			}

			// Module screens on #/modules render full width at every size.
			await main.getByRole( 'navigation', { name: 'StoreSuite', exact: true } )
				.getByRole( 'link', { name: 'Modules', exact: true } )
				.click();
			await expect( main.getByRole( 'heading', { name: 'Customer CRM', exact: true } ) ).toBeVisible();
			await expectNoSideScroll( page );
		} );
	}

	test( 'old addresses redirect to their #/settings/* routes', async ( { page } ) => {
		for ( const [ from, to ] of [
			[ '#/', '#/settings/general' ],
			[ '#/settings', '#/settings/general' ],
			[ '#/appearance-settings', '#/settings/appearance' ],
			[ '#/pagination-settings', '#/settings/pagination' ],
			[ '#/ai-settings', '#/settings/ai' ],
			[ '#/notifications-settings', '#/settings/notifications' ],
			[ '#/modules/customers', '#/settings/customers' ],
			[ '#/modules/inventory-manager', '#/settings/inventory-manager' ],
		] ) {
			await page.goto( `${ SETTINGS_PAGE }${ from }` );
			await expect( page, `${ from } redirects` ).toHaveURL( new RegExp( `${ to }$` ) );
			await expect( page.getByRole( 'button', { name: 'Save Changes' } ).or(
				page.getByRole( 'link', { name: 'Connect a provider on the Connectors page' } )
			) ).toBeVisible();

		}
	} );

	test( 'admin bar shortcuts open the canonical settings routes', async ( { page } ) => {
		await page.goto( '/wp-admin/' );

		await expect( page.locator( '#wp-admin-bar-storesuite-general > a' ) )
			.toHaveAttribute( 'href', /admin\.php\?page=storesuite#\/settings\/general$/ );
		await expect( page.locator( '#wp-admin-bar-storesuite-appearance > a' ) )
			.toHaveAttribute( 'href', /admin\.php\?page=storesuite#\/settings\/appearance$/ );
	} );

	test( 'an unknown settings section explains itself', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/no-such-module` );

		const main = page.getByRole( 'main' );
		await expect( main.getByRole( 'heading', { name: 'Settings section not found' } ) ).toBeVisible();
		await expect( main.getByRole( 'link', { name: 'General settings' } ) ).toHaveAttribute( 'href', '#/settings/general' );
		await expect( main.getByRole( 'link', { name: 'Go to Modules' } ) ).toHaveAttribute( 'href', '#/modules' );
	} );

	test( 'pagination settings save and persist', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/pagination` );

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
