/**
 * Analytics filters for staff who read WooCommerce's reports only: searches
 * over other records are left out, store owners keep every filter.
 */
import { storeSuiteConfig } from '../../../src/analytics/config';
import {
	canSearch,
	readableAdvancedFilters,
	readableFilters,
} from '../../../src/analytics/lib/readable-filters';

jest.mock( '../../../src/analytics/config', () => ( {
	storeSuiteConfig: { searchTypes: 'all' },
} ) );

const search = ( type ) => ( {
	component: 'Search',
	value: 'single_' + type,
	settings: { type, param: type },
} );

const showFilters = [
	{
		param: 'filter',
		filters: [
			{ label: 'All', value: 'all' },
			{
				label: 'Single product',
				value: 'select_product',
				subFilters: [ search( 'products' ) ],
			},
			{
				label: 'Single customer',
				value: 'select_customer',
				subFilters: [ search( 'customers' ) ],
			},
			{
				label: 'Comparison',
				value: 'compare-products',
				settings: { type: 'products', param: 'products' },
			},
			{ label: 'Advanced filters', value: 'advanced' },
		],
	},
];

const advanced = {
	title: 'Orders match {{select /}} filters',
	filters: {
		status: { input: { component: 'SelectControl', options: [] } },
		product: { input: { component: 'Search', type: 'products' } },
		email: { input: { component: 'Search', type: 'emails' } },
		attribute: { input: { component: 'ProductAttribute' } },
	},
};

const values = ( filters ) =>
	filters[ 0 ].filters.map( ( item ) => item.value );

describe( 'readable analytics filters', () => {
	afterEach( () => {
		storeSuiteConfig.searchTypes = 'all';
	} );

	it( 'keeps every filter for store owners', () => {
		expect( canSearch( 'products' ) ).toBe( true );
		expect( readableAdvancedFilters( advanced ) ).toBe( advanced );
		expect( readableFilters( showFilters, advanced ) ).toBe( showFilters );
	} );

	it( 'leaves out searches staff can not load', () => {
		storeSuiteConfig.searchTypes = [ 'customers', 'usernames', 'emails' ];

		expect( canSearch( 'customers' ) ).toBe( true );
		expect( canSearch( 'products' ) ).toBe( false );

		const readable = readableAdvancedFilters( advanced );
		expect( Object.keys( readable.filters ) ).toEqual( [
			'status',
			'email',
		] );
		expect( values( readableFilters( showFilters, readable ) ) ).toEqual( [
			'all',
			'select_customer',
			'advanced',
		] );
	} );

	it( 'drops "Advanced filters" once none is left', () => {
		storeSuiteConfig.searchTypes = [];
		const readable = readableAdvancedFilters( {
			title: 'Products match',
			filters: {
				product: { input: { component: 'Search', type: 'products' } },
			},
		} );

		expect( readable.filters ).toEqual( {} );
		expect( values( readableFilters( showFilters, readable ) ) ).toEqual( [
			'all',
		] );
	} );
} );
