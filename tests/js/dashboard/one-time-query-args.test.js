/* global afterEach, expect, it, jest */

// jQuery is not an npm dependency: an empty set that takes any method call is enough here.
const emptySet = new Proxy(
	{},
	{ get: ( target, key ) => ( key === 'length' ? 0 : () => emptySet ) }
);

/**
 * Load the dashboard's global script on a page at the given address.
 *
 * @param {string} address Path and query of the page.
 * @return {string} The address the browser holds afterwards.
 */
function openPage( address ) {
	window.history.replaceState( { from: 'test' }, '', address );
	globalThis.jQuery = () => emptySet;
	window.storeSuiteGlobal = { oneTimeQueryArgs: [ 'updated', 'skipped' ] };
	jest.isolateModules( () => {
		require( '../../../assets/frontend/global.js' );
	} );
	return window.location.pathname + window.location.search;
}

afterEach( () => {
	delete globalThis.jQuery;
	delete window.storeSuiteGlobal;
	delete window.StoreSuiteRowActions;
	window.history.replaceState( null, '', '/' );
} );

it( 'forgets the result of a bulk action once the page is shown, and keeps the filters', () => {
	expect(
		openPage(
			'/orders/?search_by=mug&order_status=completed&updated=2&skipped=1'
		)
	).toBe( '/orders/?search_by=mug&order_status=completed' );
	expect( window.history.state ).toEqual( { from: 'test' } );
} );

it( 'leaves every other address as it is', () => {
	expect( openPage( '/orders/?search_by=salt%20%26%20pepper' ) ).toBe(
		'/orders/?search_by=salt%20%26%20pepper'
	);
} );
