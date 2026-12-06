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
 * State key => query arg, its default, and how to read it back.
 */
const FIELDS = {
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

	Object.entries( FIELDS ).forEach( ( [ key, field ] ) => {
		const value = state[ key ];
		if (
			value === undefined ||
			value === null ||
			value === field.fallback ||
			value === ''
		) {
			query.delete( field.arg );
		} else {
			query.set( field.arg, String( value ) );
		}
	} );

	const next = query.toString();
	return next ? `?${ next }` : '';
}
