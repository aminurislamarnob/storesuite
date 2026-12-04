//COVERAGE_TAG: GET /storesuite/v1/settings
//COVERAGE_TAG: POST /storesuite/v1/settings
//COVERAGE_TAG: GET /storesuite/v1/settings/sections

import { test, expect } from '../../utils/test';
import { apiContext, adminAuth, managerAuth } from '../../utils/apiUtils';

const ROUTE = '/wp-json/storesuite/v1/settings';

/**
 * HTTP-level contract tests for the settings REST API — same authorization
 * matrix the PHPUnit suite covers, but through a real web server with
 * application-password authentication.
 */
test.describe( 'settings REST API', () => {
	test( 'rejects unauthenticated requests', async () => {
		const api = await apiContext();

		const response = await api.get( ROUTE );
		expect( response.status() ).toBe( 401 );

		await api.dispose();
	} );

	test( 'rejects shop managers', async () => {
		const api = await apiContext( managerAuth() );

		const read = await api.get( ROUTE );
		expect( read.status() ).toBe( 403 );

		const write = await api.post( ROUTE, { data: { storesuite_product_per_page: '7' } } );
		expect( write.status() ).toBe( 403 );

		await api.dispose();
	} );

	test( 'admin can read the settings object', async () => {
		const api = await apiContext( adminAuth() );

		const response = await api.get( ROUTE );
		expect( response.status() ).toBe( 200 );

		const settings = await response.json();
		expect( typeof settings ).toBe( 'object' );
		expect( settings.storesuite_dashboard_page_id ).toBeTruthy();

		await api.dispose();
	} );

	test( 'admin update round-trips and enums are enforced', async () => {
		const api = await apiContext( adminAuth() );

		// The settings option is shared site state: remember the current
		// value and put it back after the round trip.
		const before = await ( await api.get( ROUTE ) ).json();
		const previous = before.storesuite_order_per_page ?? '';

		const write = await api.post( ROUTE, { data: { storesuite_order_per_page: '18' } } );
		expect( write.status() ).toBe( 200 );
		expect( ( await write.json() ).storesuite_order_per_page ).toBe( '18' );

		const read = await api.get( ROUTE );
		expect( ( await read.json() ).storesuite_order_per_page ).toBe( '18' );

		// Values outside a schema enum are rejected by the REST layer.
		const invalid = await api.post( ROUTE, { data: { storesuite_color_palette_mode: 'neon' } } );
		expect( invalid.status() ).toBe( 400 );

		const restore = await api.post( ROUTE, { data: { storesuite_order_per_page: previous } } );
		expect( restore.status() ).toBe( 200 );

		await api.dispose();
	} );

	test( 'only an administrator can choose the dashboard SEO editor', async () => {
		const admin = await apiContext( adminAuth() );
		const manager = await apiContext( managerAuth() );

		const before = await ( await admin.get( ROUTE ) ).json();
		// Restored exactly: an empty value removes the choice when there was none.
		const previous: string = before.storesuite_seo_provider ?? '';

		const denied = await manager.post( ROUTE, { data: { storesuite_seo_provider: 'rank_math' } } );
		expect( denied.status() ).toBe( 403 );

		const write = await admin.post( ROUTE, { data: { storesuite_seo_provider: 'rank_math' } } );
		expect( write.status() ).toBe( 200 );
		expect( ( await ( await admin.get( ROUTE ) ).json() ).storesuite_seo_provider ).toBe( 'rank_math' );

		const invalid = await admin.post( ROUTE, { data: { storesuite_seo_provider: 'all_in_one' } } );
		expect( invalid.status() ).toBe( 400 );

		const restore = await admin.post( ROUTE, { data: { storesuite_seo_provider: previous } } );
		expect( restore.status() ).toBe( 200 );
		const after = await ( await admin.get( ROUTE ) ).json();
		expect( after.storesuite_seo_provider ).toBe( before.storesuite_seo_provider );

		await admin.dispose();
		await manager.dispose();
	} );
	test( 'module settings sections are admin-only and keep module values in module storage', async () => {
		const SECTIONS = `${ ROUTE }/sections`;

		const anonymous = await apiContext();
		expect( ( await anonymous.get( SECTIONS ) ).status() ).toBe( 401 );
		await anonymous.dispose();

		const manager = await apiContext( managerAuth() );
		expect( ( await manager.get( SECTIONS ) ).status() ).toBe( 403 );
		const managerWrite = await manager.post( ROUTE, {
			data: { module_values: { customers: { per_page: 6 } } },
		} );
		expect( managerWrite.status() ).toBe( 403 );
		await manager.dispose();

		const api = await apiContext( adminAuth() );
		const registry = await ( await api.get( SECTIONS ) ).json();

		// The provisioner activates Customer CRM and Inventory Manager.
		expect( registry.module_sections.map( ( section: { slug: string } ) => section.slug ) )
			.toEqual( expect.arrayContaining( [ 'customers', 'inventory-manager' ] ) );
		expect( registry.injected_fields.pagination.map( ( entry: { key: string } ) => entry.key ) )
			.toContain( 'per_page' );

		const previous = registry.module_values.customers.per_page;
		const write = await api.post( ROUTE, {
			data: { module_values: { customers: { per_page: 500 }, unknown: { anything: 1 } } },
		} );
		expect( write.status() ).toBe( 200 );
		const saved = await write.json();
		expect( saved.module_values.customers.per_page, 'Customer CRM clamps to its maximum' ).toBe( 100 );
		expect( saved.module_values ).not.toHaveProperty( 'unknown' );

		const core = await ( await api.get( ROUTE ) ).json();
		expect( core ).not.toHaveProperty( 'module_values' );

		await api.post( ROUTE, { data: { module_values: { customers: { per_page: previous } } } } );
		await api.dispose();
	} );
} );
