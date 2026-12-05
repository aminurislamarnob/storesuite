import { storeSuiteConfig } from '../config';

/**
 * Inputs that load their options from WooCommerce records other than
 * reports, besides `Search`.
 */
const RECORD_INPUTS = [ 'ProductAttribute' ];

/**
 * The search types whose suggestions the signed-in user can load: `all` for
 * store owners. Staff with Analytics view read WooCommerce's reports only,
 * so searches backed by other records (products, coupons, categories, ...)
 * would fail.
 *
 * @return {string|string[]} `all`, or the readable search types.
 */
const searchTypes = () => storeSuiteConfig.searchTypes ?? 'all';

/**
 * Whether the user can load the suggestions of a search type.
 *
 * @param {string} type Autocompleter type, e.g. `products`.
 * @return {boolean} Whether its source is readable.
 */
export function canSearch( type ) {
	const types = searchTypes();
	return (
		'all' === types || ( Array.isArray( types ) && types.includes( type ) )
	);
}

const isReadableInput = ( input = {} ) => {
	if ( 'Search' === input.component ) {
		return canSearch( input.type );
	}
	return (
		! RECORD_INPUTS.includes( input.component ) || 'all' === searchTypes()
	);
};

/**
 * Advanced filters without the inputs the user can't load.
 *
 * @param {Object|undefined} advancedFilters Report advanced filters config.
 * @return {Object|undefined} The readable ones.
 */
export function readableAdvancedFilters( advancedFilters ) {
	if ( 'all' === searchTypes() || ! advancedFilters?.filters ) {
		return advancedFilters;
	}

	return {
		...advancedFilters,
		filters: Object.fromEntries(
			Object.entries( advancedFilters.filters ).filter(
				( [ , filter ] ) => isReadableInput( filter.input )
			)
		),
	};
}

const readableOptions = ( options, hasAdvanced ) =>
	options.reduce( ( kept, option ) => {
		if ( 'advanced' === option.value && ! hasAdvanced ) {
			return kept;
		}
		// Compare options search their items.
		if ( option.settings?.type && ! canSearch( option.settings.type ) ) {
			return kept;
		}
		if ( option.subFilters ) {
			const subFilters = readableOptions(
				option.subFilters,
				hasAdvanced
			);
			// An option that only led to an unreadable search goes with it.
			return subFilters.length
				? [ ...kept, { ...option, subFilters } ]
				: kept;
		}
		return [ ...kept, option ];
	}, [] );

/**
 * The report's Show filters without the options the user can't load: single
 * item and compare searches over unreadable records, and "Advanced filters"
 * once none of those is left.
 *
 * @param {Array}            filters         Report filters config.
 * @param {Object|undefined} advancedFilters Readable advanced filters.
 * @return {Array} The readable filters.
 */
export function readableFilters( filters, advancedFilters ) {
	if ( 'all' === searchTypes() || ! Array.isArray( filters ) ) {
		return filters;
	}

	const hasAdvanced =
		Object.keys( advancedFilters?.filters || {} ).length > 0;

	return filters.map( ( config ) => ( {
		...config,
		filters: readableOptions( config.filters || [], hasAdvanced ),
	} ) );
}
