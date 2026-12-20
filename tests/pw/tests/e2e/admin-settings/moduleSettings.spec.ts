import type { Page } from '@playwright/test';
import { test, expect } from '../../../utils/test';
import { ADMIN_STATE } from '../../../utils/authStates';

test.use( { storageState: ADMIN_STATE } );

const SETTINGS_PAGE = '/wp-admin/admin.php?page=storesuite';

/**
 * Call the StoreSuite REST API as the logged-in administrator, through the
 * page's own wp.apiFetch (nonce included).
 *
 * @param page   A wp-admin page.
 * @param path   REST path.
 * @param method HTTP method.
 * @param data   Request body.
 */
async function api( page: Page, path: string, method = 'GET', data?: object ) {
	return page.evaluate(
		( request ) => ( window as any ).wp.apiFetch( request ),
		{ path, method, data }
	);
}

type Registry = {
	module_sections: Array< { slug: string } >;
	injected_fields: Record< string, Array< { module_slug: string; key: string } > >;
	module_values: Record< string, Record< string, unknown > >;
};

const registry = ( page: Page ): Promise< Registry > =>
	api( page, '/storesuite/v1/settings/sections' );

/**
 * Leave Customer CRM active, whatever a test did.
 *
 * @param page A wp-admin page.
 */
async function ensureCustomersActive( page: Page ) {
	const modules = await api( page, '/storesuite/v1/modules' );
	const customers = modules.find( ( module: { slug: string } ) => 'customers' === module.slug );
	if ( customers && ! customers.active ) {
		await api( page, '/storesuite/v1/modules/customers/activate', 'POST' );
	}
}

/**
 * Wait for the settings save request a click triggers and return its body.
 *
 * @param page   Settings page.
 * @param action Click that submits the form.
 */
async function saveAndCapture( page: Page, action: () => Promise< void > ) {
	const [ request ] = await Promise.all( [
		page.waitForRequest(
			( r ) => r.url().includes( '/storesuite/v1/settings' ) && 'POST' === r.method()
		),
		action(),
	] );
	const response = await request.response();
	expect( response?.ok(), 'The settings save request must succeed.' ).toBeTruthy();
	return request.postDataJSON();
}

/**
 * Module settings inside the unified Settings screen: Customer CRM and
 * Inventory Manager sections, Customer and Product Reviews fields in
 * Pagination, the Modules screen shortcut and live toggling. The
 * provisioner activates these modules and Employee Manager (the Team section).
 */
test.describe.serial( 'module settings in the Settings screen', () => {
	test.afterEach( async ( { page } ) => {
		await ensureCustomersActive( page );
	} );

	test( 'module sections follow Notifications and use the core section frame', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/customers` );

		const main = page.getByRole( 'main' );
		const sidebar = main.getByRole( 'navigation', { name: 'StoreSuite settings' } );
		await expect( sidebar.getByRole( 'link' ) ).toHaveText( [
			'General',
			'Appearance',
			'Pagination',
			'AI',
			'Notifications',
			'Customers',
			'Edit History',
			'Inventory',
			'Team',
		] );

		await expect( main.getByRole( 'heading', { name: 'Customer Settings' } ) ).toBeVisible();
		await expect( main.getByRole( 'combobox', { name: 'Default sort' } ) ).toBeVisible();
		await expect( main.getByRole( 'checkbox', { name: 'Show guest customers' } ) ).toBeVisible();
		await expect(
			main.getByRole( 'spinbutton', { name: 'Customers per page' } ),
			'Customers per page lives under Pagination'
		).toHaveCount( 0 );
		await expect( main.getByRole( 'link', { name: 'Back to modules' } ) ).toHaveCount( 0 );

		await sidebar.getByRole( 'link', { name: 'Inventory', exact: true } ).click();
		await expect( main.getByRole( 'heading', { name: 'Inventory Settings' } ) ).toBeVisible();
		for ( const label of [
			'Immediate low-stock alert email',
			'Daily stock digest email',
			'Record stock movement log',
		] ) {
			await expect( main.getByRole( 'checkbox', { name: label } ) ).toBeVisible();
		}
		await expect( main.getByRole( 'spinbutton', { name: 'Stock log retention (days)' } ) ).toBeVisible();
		await expect(
			main.getByRole( 'spinbutton', { name: 'Default low-stock threshold' } ),
			'The low-stock threshold is WooCommerce\'s own'
		).toHaveCount( 0 );
		await expect( main.getByRole( 'link', { name: 'Configure this email in WooCommerce →' } ) ).toHaveCount( 2 );
	} );

	test( 'Customers and Inventory settings persist across reloads', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/customers` );
		const main = page.getByRole( 'main' );
		const before = ( await registry( page ) ).module_values;

		try {
			await main.getByRole( 'combobox', { name: 'Default sort' } ).selectOption( { label: 'Order count' } );
			const customersBody = await saveAndCapture( page, () =>
				main.getByRole( 'button', { name: 'Save Changes' } ).click()
			);
			expect( customersBody.module_values.customers.default_sort ).toBe( 'orders' );

			await page.goto( `${ SETTINGS_PAGE }#/settings/inventory-manager` );
			const retention = main.getByRole( 'spinbutton', { name: 'Stock log retention (days)' } );
			await retention.fill( '45' );
			await saveAndCapture( page, () => main.getByRole( 'button', { name: 'Save Changes' } ).click() );

			await page.reload();
			await expect( retention ).toHaveValue( '45' );

			await page.goto( `${ SETTINGS_PAGE }#/settings/customers` );
			await expect( main.getByRole( 'combobox', { name: 'Default sort' } ) ).toHaveValue( 'orders' );
		} finally {
			await api( page, '/storesuite/v1/settings', 'POST', {
				module_values: {
					customers: { default_sort: before.customers.default_sort },
					'inventory-manager': {
						log_retention_days: before[ 'inventory-manager' ].log_retention_days,
					},
				},
			} );
		}
	} );

	test( 'Edit History refuses to keep entries for less than 1 or more than 3650 days', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/edit-history` );
		const main = page.getByRole( 'main' );
		const days = main.getByRole( 'spinbutton', { name: 'Keep entries for (days)' } );
		const before = await days.inputValue();
		let saves = 0;
		page.on( 'request', ( request ) => {
			saves += request.url().includes( '/storesuite/v1/settings' ) && 'POST' === request.method() ? 1 : 0;
		} );

		for ( const [ refused, message ] of [
			[ '0', /greater than or equal to 1\b/ ],
			[ '4000', /less than or equal to 3650\b/ ],
		] as const ) {
			await days.fill( refused );
			await main.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( days, 'The browser points at the field with its message.' ).toBeFocused();
			expect( await days.evaluate( ( field: HTMLInputElement ) => field.validationMessage ) ).toMatch( message );
		}
		expect( saves ).toBe( 0 );

		await page.reload();
		await expect( days ).toHaveValue( before );
	} );

	test( 'Customers and Reviews per page save with the core page sizes in one click', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/settings/pagination` );
		const main = page.getByRole( 'main' );
		const products = main.getByRole( 'textbox', { name: 'Products per page' } );
		const customers = main.getByRole( 'spinbutton', { name: 'Customers per page' } );
		const reviews = main.getByRole( 'spinbutton', { name: 'Reviews per page' } );

		await expect( customers ).toBeVisible();
		expect(
			await customers.evaluate( ( field ) => !! field.closest( '.storesuite-pagination-grid' ) ),
			'The injected field sits in the Pagination grid'
		).toBe( true );

		const previousProducts = await products.inputValue();
		const previousValues = ( await registry( page ) ).module_values;

		try {
			await products.fill( '14' );
			await customers.fill( '35' );
			await reviews.fill( '25' );

			const body = await saveAndCapture( page, () =>
				main.getByRole( 'button', { name: 'Save Changes' } ).click()
			);
			expect( body.storesuite_product_per_page ).toBe( '14' );
			expect( body.module_values ).toEqual( {
				customers: { per_page: '35' },
				'product-reviews': { per_page: '25' },
			} );

			await page.reload();
			await expect( products ).toHaveValue( '14' );
			await expect( customers ).toHaveValue( '35' );
			await expect( reviews ).toHaveValue( '25' );

			const savedValues = ( await registry( page ) ).module_values;
			expect( savedValues.customers.per_page ).toBe( 35 );
			expect( savedValues[ 'product-reviews' ].per_page ).toBe( 25 );
			const core = await api( page, '/storesuite/v1/settings' );
			expect( core ).not.toHaveProperty( 'per_page' );
			expect( core ).not.toHaveProperty( 'module_values' );
		} finally {
			await api( page, '/storesuite/v1/settings', 'POST', {
				storesuite_product_per_page: previousProducts,
				module_values: {
					customers: { per_page: previousValues.customers.per_page },
					'product-reviews': { per_page: previousValues[ 'product-reviews' ].per_page },
				},
			} );
		}
	} );

	test( 'Modules shortcut opens module settings and toggling updates Settings without a reload', async ( { page } ) => {
		await page.goto( `${ SETTINGS_PAGE }#/modules` );
		const main = page.getByRole( 'main' );
		const card = main.locator( '.storesuite-module-card' ).filter( { hasText: 'Customer CRM' } );
		const shortcut = card.getByRole( 'link', { name: 'Customer CRM settings' } );
		const toggle = card.getByRole( 'checkbox' );
		const workspaces = main.getByRole( 'navigation', { name: 'StoreSuite', exact: true } );
		const sidebar = main.getByRole( 'navigation', { name: 'StoreSuite settings' } );

		await expect( shortcut ).toHaveAttribute( 'href', '#/settings/customers' );
		await shortcut.click();
		await expect( page ).toHaveURL( /#\/settings\/customers$/ );
		await expect( main.getByRole( 'heading', { name: 'Customer Settings' } ) ).toBeVisible();

		// A reload would wipe this marker.
		await page.evaluate( () => {
			( window as any ).storesuiteNoReload = true;
		} );

		await workspaces.getByRole( 'link', { name: 'Modules', exact: true } ).click();
		await toggle.click();
		await expect( card.getByText( 'Inactive', { exact: true } ) ).toBeVisible();
		await expect( shortcut, 'Inactive modules offer no Settings shortcut' ).toHaveCount( 0 );

		await workspaces.getByRole( 'link', { name: 'Settings', exact: true } ).click();
		await expect( sidebar.getByRole( 'link', { name: 'Customers', exact: true } ) ).toHaveCount( 0 );
		await sidebar.getByRole( 'link', { name: 'Pagination', exact: true } ).click();
		await expect( main.getByRole( 'textbox', { name: 'Products per page' } ) ).toBeVisible();
		await expect( main.getByRole( 'spinbutton', { name: 'Customers per page' } ) ).toHaveCount( 0 );

		await page.evaluate( () => {
			window.location.hash = '#/settings/customers';
		} );
		await expect( main.getByRole( 'heading', { name: 'Customer CRM is not active' } ) ).toBeVisible();
		await expect( main.getByRole( 'link', { name: 'Go to Modules' } ) ).toHaveAttribute( 'href', '#/modules' );

		// Deactivation keeps the saved values.
		expect( ( await api( page, '/storesuite/v1/modules/customers/settings' ) ).values ).toHaveProperty( 'per_page' );

		await main.getByRole( 'link', { name: 'Go to Modules' } ).click();
		await toggle.click();
		await expect( card.getByText( 'Active', { exact: true } ) ).toBeVisible();
		await expect( shortcut ).toBeVisible();

		await workspaces.getByRole( 'link', { name: 'Settings', exact: true } ).click();
		await expect( sidebar.getByRole( 'link', { name: 'Customers', exact: true } ) ).toBeVisible();
		await sidebar.getByRole( 'link', { name: 'Pagination', exact: true } ).click();
		await expect( main.getByRole( 'spinbutton', { name: 'Customers per page' } ) ).toBeVisible();

		expect(
			await page.evaluate( () => ( window as any ).storesuiteNoReload ),
			'Toggling a settings-only module must not reload the page'
		).toBe( true );
	} );
} );
