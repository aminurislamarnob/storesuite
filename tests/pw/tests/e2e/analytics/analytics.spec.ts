import { test, expect } from '../../../utils/test';
import { MANAGER_STATE } from '../../../utils/authStates';
import { AnalyticsPage } from './analyticsPage';

test.use( { storageState: MANAGER_STATE } );

/**
 * Analytics runs on React Router fed by WooCommerce's history object; these
 * tests pin the routing a router or WooCommerce upgrade could break.
 */
test.describe( 'analytics routing', () => {
	test( 'opens the overview when no report is named', async ( { page } ) => {
		const analytics = new AnalyticsPage( page );
		await analytics.goto();

		await expect( analytics.title ).toHaveText( 'Overview' );
		await expect( analytics.description ).toHaveText(
			'A quick look at how your store is performing.'
		);
		await expect( analytics.sidebarLink( 'overview' ) ).toHaveClass(
			/\bactive\b/
		);
	} );

	test( 'opens the report named in the address, also after a reload', async ( {
		page,
	} ) => {
		const analytics = new AnalyticsPage( page );
		await analytics.goto( 'revenue' );

		await expect( analytics.title ).toHaveText( 'Revenue' );
		await expect( analytics.description ).toContainText(
			'gross and net sales'
		);
		await expect( analytics.sidebarLink( 'revenue' ) ).toHaveClass(
			/\bactive\b/
		);
		await expect( analytics.sidebarLink( 'overview' ) ).not.toHaveClass(
			/\bactive\b/
		);

		await page.reload();

		await expect( analytics.title ).toHaveText( 'Revenue' );
		await expect( analytics.description ).toContainText(
			'gross and net sales'
		);
	} );

	test( 'a sidebar link opens its report', async ( { page } ) => {
		const analytics = new AnalyticsPage( page );
		await analytics.goto( 'revenue' );
		await expect( analytics.title ).toHaveText( 'Revenue' );

		await analytics.sidebarLink( 'orders' ).click();

		await expect( page ).toHaveURL( /[?&]report=orders\b/ );
		await expect( analytics.title ).toHaveText( 'Orders' );
		await expect( analytics.sidebarLink( 'orders' ) ).toHaveClass(
			/\bactive\b/
		);
	} );

	test( 'an unknown report explains itself and leads back in place', async ( {
		page,
	} ) => {
		const analytics = new AnalyticsPage( page );
		await analytics.goto( 'no-such-report' );

		await expect( analytics.notFound ).toBeVisible();
		await analytics.markDocument();

		await analytics.app
			.getByRole( 'link', { name: 'Go to Overview' } )
			.click();

		await expect( page ).toHaveURL( /[?&]report=overview\b/ );
		await expect( analytics.title ).toHaveText( 'Overview' );
		await expect( analytics.sidebarLink( 'overview' ) ).toHaveClass(
			/\bactive\b/
		);
		expect(
			await analytics.isSameDocument(),
			'Leaving the not-found screen must be an in-app route change, not a page load'
		).toBe( true );

		await page.goBack();

		await expect( page ).toHaveURL( /[?&]report=no-such-report\b/ );
		await expect( analytics.notFound ).toBeVisible();
		expect( await analytics.isSameDocument() ).toBe( true );
	} );
} );
