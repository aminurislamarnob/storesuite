/**
 * The reviews list state kept in the address, so a reload, the back button
 * or a shared link shows the same list.
 *
 * Each key is a query arg the dashboard page can carry: none is a WordPress
 * public query var (`paged`, `page`, `s` and `product` would redirect the
 * page or open another one). A value equal to its default is left out of
 * the address. Other args, such as `view`, are kept as they are.
 */

/**
 * The status tabs, in order; `all` is pending plus approved.
 */
export const STATUSES = [ 'all', 'pending', 'approved', 'spam', 'trash' ];

/**
 * A whole number the address names, or the fallback when it names none in
 * the range.
 *
 * @param {string} value    Query arg value.
 * @param {number} min      Lowest allowed.
 * @param {number} max      Highest allowed.
 * @param {number} fallback Value otherwise.
 * @return {number} The number.
 */
function wholeNumber( value, min, max, fallback ) {
	const number = /^\d+$/.test( value ) ? parseInt( value, 10 ) : NaN;
	return number >= min && number <= max ? number : fallback;
}

/**
 * State key => query arg, its default, and how to read it back.
 */
const FIELDS = {
	status: {
		arg: 'status',
		fallback: 'all',
		read: ( value ) => ( STATUSES.includes( value ) ? value : 'all' ),
	},
	rating: {
		arg: 'rating',
		fallback: 0,
		read: ( value ) => wholeNumber( value, 1, 5, 0 ),
	},
	product: {
		arg: 'product_id',
		fallback: 0,
		read: ( value ) => wholeNumber( value, 1, Number.MAX_SAFE_INTEGER, 0 ),
	},
	search: {
		arg: 'q',
		fallback: '',
		read: ( value ) => value,
	},
	page: {
		arg: 'pg',
		fallback: 1,
		read: ( value ) => Math.max( 1, parseInt( value, 10 ) || 1 ),
	},
	// The review open in the panel; 0 when none is.
	review: {
		arg: 'review',
		fallback: 0,
		read: ( value ) => Math.max( 0, parseInt( value, 10 ) || 0 ),
	},
};

/**
 * The filters a list state applies, as `GET /reviews` args, leaving out
 * those at their default.
 *
 * @param {Object} state List state.
 * @return {Object} Request args.
 */
export function filterArgs( state ) {
	const args = {};
	if ( state.status !== 'all' ) {
		args.status = state.status;
	}
	if ( state.rating ) {
		args.rating = state.rating;
	}
	if ( state.product ) {
		args.product_id = state.product;
	}
	if ( state.search.trim() ) {
		args.search = state.search.trim();
	}
	return args;
}

/**
 * The list state an address names.
 *
 * @param {string} search Query string, e.g. `window.location.search`.
 * @return {Object} State.
 */
export function readListState( search ) {
	const query = new URLSearchParams( search );
	const state = {};

	Object.entries( FIELDS ).forEach( ( [ key, field ] ) => {
		const value = query.get( field.arg );
		state[ key ] = value === null ? field.fallback : field.read( value );
	} );

	return state;
}

/**
 * The query string for a list state, keeping the address's other args.
 *
 * @param {Object} state  State.
 * @param {string} search Current query string.
 * @return {string} Query string with its `?`, or '' when it has no args.
 */
export function listSearch( state, search ) {
	const query = new URLSearchParams( search );

	// The list args follow the others in FIELDS order, so the same list
	// always gets the same address.
	Object.values( FIELDS ).forEach( ( field ) => query.delete( field.arg ) );
	Object.entries( FIELDS ).forEach( ( [ key, field ] ) => {
		const value = state[ key ];
		if (
			value !== undefined &&
			value !== null &&
			value !== field.fallback &&
			value !== ''
		) {
			query.set( field.arg, String( value ) );
		}
	} );

	const next = query.toString();
	return next ? `?${ next }` : '';
}
