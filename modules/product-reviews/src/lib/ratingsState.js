/**
 * The ratings by product state kept in the address: the sort column
 * (`sort`), its direction (`dir`) and the page (`pg`). None is a WordPress
 * public query var. A value at its default (most reviews first, page 1) is
 * left out of the address; other args, such as `view`, are kept.
 */

/**
 * Sort key in the address => `orderby` of `GET /reviews/products`.
 */
export const SORTS = {
	reviews: 'review_count',
	rating: 'average_rating',
};

const DEFAULTS = { sort: 'reviews', dir: 'desc', page: 1 };

/**
 * The state an address names.
 *
 * @param {string} search Query string, e.g. `window.location.search`.
 * @return {{sort: string, dir: string, page: number}} State.
 */
export function readRatingsState( search ) {
	const query = new URLSearchParams( search );
	const sort = query.get( 'sort' );

	return {
		sort: Object.keys( SORTS ).includes( sort ) ? sort : DEFAULTS.sort,
		dir: query.get( 'dir' ) === 'asc' ? 'asc' : DEFAULTS.dir,
		page: Math.max( 1, parseInt( query.get( 'pg' ), 10 ) || 1 ),
	};
}

/**
 * The query string for a state, keeping the address's other args.
 *
 * @param {Object} state  State.
 * @param {string} search Current query string.
 * @return {string} Query string with its `?`, or '' when it has no args.
 */
export function ratingsSearch( state, search ) {
	const query = new URLSearchParams( search );
	[ 'sort', 'dir', 'pg' ].forEach( ( arg ) => query.delete( arg ) );

	if ( state.sort !== DEFAULTS.sort ) {
		query.set( 'sort', state.sort );
	}
	if ( state.dir !== DEFAULTS.dir ) {
		query.set( 'dir', state.dir );
	}
	if ( state.page > 1 ) {
		query.set( 'pg', String( state.page ) );
	}

	const next = query.toString();
	return next ? `?${ next }` : '';
}
