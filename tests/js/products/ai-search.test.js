/* global beforeEach, expect, it, jest */
/**
 * External dependencies
 */
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const CONFIG = {
	ajax_url: '/wp-admin/admin-ajax.php',
	action: 'storesuite_ai_product_search',
	nonce: 'a-nonce',
	i18n: {
		searching: 'Looking for matching filters…',
		unexpected_error: 'An unexpected error occurred. Please try again.',
	},
};

/**
 * Answer the next request with a JSON body.
 *
 * @param {Object} body Decoded response.
 */
const answer = ( body ) =>
	window.fetch.mockResolvedValueOnce( { json: async () => body } );

const sentence = () => screen.getByRole( 'textbox' );
const button = () => screen.getByRole( 'button', { name: 'Search with AI' } );
const message = () => screen.getByRole( 'status' );

beforeEach( () => {
	window.location.hash = '';
	window.fetch = jest.fn();
	window.StoreSuiteProductAiSearch = CONFIG;
	document.body.innerHTML = `
		<form id="storesuite-ai-search">
			<input type="text" />
			<button type="submit">Search with AI</button>
			<p class="storesuite-ai-search-message" role="status" hidden></p>
		</form>`;
	jest.isolateModules( () => {
		require( '../../../assets/frontend/product-ai-search.js' );
	} );
} );

it( 'opens the address in the answer', async () => {
	const user = userEvent.setup();
	answer( { success: true, data: { url: '#stock_status=outofstock' } } );

	await user.type( sentence(), 'out-of-stock hoodies{Enter}' );

	await waitFor( () =>
		expect( window.location.hash ).toBe( '#stock_status=outofstock' )
	);
	const [ url, request ] = window.fetch.mock.calls[ 0 ];
	expect( url ).toBe( CONFIG.ajax_url );
	expect( Object.fromEntries( request.body ) ).toEqual( {
		action: CONFIG.action,
		security: CONFIG.nonce,
		sentence: 'out-of-stock hoodies',
	} );
} );

it( 'says it is working and sends one request at a time', async () => {
	const user = userEvent.setup();
	window.fetch.mockReturnValue( new Promise( () => {} ) );

	await user.type( sentence(), 'hoodies{Enter}{Enter}' );

	expect( message() ).toHaveTextContent( CONFIG.i18n.searching );
	expect( button() ).toBeDisabled();
	expect( window.fetch ).toHaveBeenCalledTimes( 1 );
} );

it( 'shows why there is no list and lets the user try again', async () => {
	const user = userEvent.setup();
	answer( { success: false, data: { message: 'Try naming a category.' } } );

	await user.type( sentence(), 'something nice' );
	await user.click( button() );

	await waitFor( () =>
		expect( message() ).toHaveTextContent( 'Try naming a category.' )
	);
	expect( button() ).toBeEnabled();
	expect( sentence() ).toHaveFocus();
	expect( sentence() ).toHaveValue( 'something nice' );

	answer( { success: true, data: { url: '#post_status=draft' } } );
	await user.type( sentence(), ' drafts{Enter}' );
	await waitFor( () =>
		expect( window.location.hash ).toBe( '#post_status=draft' )
	);
} );

it.each( [
	[ 'the request fails', () => Promise.reject( new Error( 'offline' ) ) ],
	[ 'the session has expired', async () => ( { json: async () => -1 } ) ],
	[
		'the server answers with a page',
		async () => ( { json: () => Promise.reject( new SyntaxError() ) } ),
	],
] )( 'asks to try again when %s', async ( name, respond ) => {
	const user = userEvent.setup();
	window.fetch.mockImplementation( respond );

	await user.type( sentence(), 'hoodies{Enter}' );

	await waitFor( () =>
		expect( message() ).toHaveTextContent( CONFIG.i18n.unexpected_error )
	);
	expect( button() ).toBeEnabled();
} );

it( 'is ready again when the browser brings the page back', async () => {
	const user = userEvent.setup();
	answer( { success: true, data: { url: '#post_status=draft' } } );
	await user.type( sentence(), 'drafts{Enter}' );
	await waitFor( () =>
		expect( window.location.hash ).toBe( '#post_status=draft' )
	);

	window.dispatchEvent(
		Object.assign( new Event( 'pageshow' ), { persisted: true } )
	);

	expect( button() ).toBeEnabled();
	expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
} );
