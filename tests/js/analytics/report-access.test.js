/**
 * Internal dependencies
 */
import { storeSuiteConfig } from '../../../src/analytics/config';
import { isReportAvailable } from '../../../src/analytics/analytics/report/report-access';

describe( 'analytics/report-access', () => {
	afterEach( () => {
		delete storeSuiteConfig.availableReports;
	} );

	it( 'opens every report to store owners', () => {
		storeSuiteConfig.availableReports = 'all';

		expect( isReportAvailable( 'orders' ) ).toBe( true );
		expect( isReportAvailable( 'coupons' ) ).toBe( true );
	} );

	it( 'opens every report when the server names no list', () => {
		expect( isReportAvailable( 'downloads' ) ).toBe( true );
	} );

	it( 'opens nothing without a report slug', () => {
		storeSuiteConfig.availableReports = 'all';

		expect( isReportAvailable( '' ) ).toBe( false );
		expect( isReportAvailable( undefined ) ).toBe( false );
	} );

	it( 'opens only the reports the server allows staff', () => {
		storeSuiteConfig.availableReports = [
			'overview',
			'revenue',
			'products',
		];

		expect( isReportAvailable( 'revenue' ) ).toBe( true );
		expect( isReportAvailable( 'orders' ) ).toBe( false );
		expect( isReportAvailable( 'coupons' ) ).toBe( false );
		expect( isReportAvailable( 'downloads' ) ).toBe( false );
	} );
} );
