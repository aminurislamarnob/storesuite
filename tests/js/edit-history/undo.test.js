/* global beforeAll, beforeEach, afterEach, expect, it, jest */
/**
 * External dependencies
 */
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const CONFIG = {
	ajax_url: '/wp-admin/admin-ajax.php',
	action: 'storesuite_undo_edit',
	nonce: 'a-nonce',
	i18n: {
		undo: 'Undo',
		cancel: 'Cancel',
		confirm_title: 'Undo this edit?',
		confirm_text: 'Each field goes back to its old value.',
		confirm_order: 'WooCommerce sends its status emails again.',
		ok_button: 'OK',
		error_title: 'Error!',
		unexpected_error: 'An unexpected error occurred. Please try again.',
	},
};

/**
 * Answer the next request with a JSON body.
 *
 * @param {Object|number} body Decoded response.
 */
const answer = ( body ) =>
	window.fetch.mockResolvedValueOnce( { json: async () => body } );

/**
 * Announce a saved inline edit, as the list's script does.
 *
 * @param {Object} detail The response data.
 */
const edited = ( detail ) =>
	document.dispatchEvent(
		new window.CustomEvent( 'storesuite:dashboard-edit', { detail } )
	);

const sent = () => Object.fromEntries( window.fetch.mock.calls[ 0 ][ 1 ].body );

const row = () => document.getElementById( 'product-row-7' );

// SweetAlert2 writes titles with innerText, which jsdom does not have.
Object.defineProperty( window.HTMLElement.prototype, 'innerText', {
	configurable: true,
	set( text ) {
		this.textContent = text;
	},
} );

beforeAll( () => {
	window.matchMedia = () => ( { matches: false, addEventListener() {} } );
	window.scrollTo = () => {};
	window.StoreSuiteEditHistory = CONFIG;
	const library = require( '../../../assets/frontend/library/sweetalert2.min.js' );
	window.Swal = library.default || library;
	require( '../../../modules/edit-history/assets/edit-history.js' );
} );

beforeEach( () => {
	window.fetch = jest.fn();
	document.body.innerHTML = `
		<table><tbody>
			<tr id="product-row-7">
				<td><input type="checkbox" checked /></td><td>Draft</td>
				<td><button class="storesuite-history-undo" data-entry-id="12" data-object-type="product" aria-label="Undo the edit of Beanie">Undo</button></td>
			</tr>
		</tbody></table>`;
} );

afterEach( () => {
	window.Swal.close();
} );

it( 'offers to undo an edit and refreshes its row in place', async () => {
	const user = userEvent.setup();
	answer( {
		success: true,
		data: {
			reverted: 1,
			skipped: 0,
			message: '1 change reverted, 0 skipped.',
			rows: [
				'\n<tr id="product-row-7"><td><input type="checkbox" /></td><td>Online</td></tr>\n',
			],
		},
	} );

	edited( { message: 'Product updated.', undo: { entry_id: 12 } } );
	const toast = await screen.findByRole( 'alert' );
	expect( toast ).toHaveTextContent( 'Product updated.' );
	await user.click( within( toast ).getByRole( 'button', { name: 'Undo' } ) );

	await waitFor( () => expect( row() ).toHaveTextContent( 'Online' ) );
	expect( row().querySelector( 'input' ).checked ).toBe( true );
	expect( sent() ).toEqual( {
		action: 'storesuite_undo_edit',
		security: 'a-nonce',
		entry_id: '12',
		rows: '1',
	} );
	expect(
		await screen.findByText( '1 change reverted, 0 skipped.' )
	).toBeInTheDocument();
} );

it( 'stays quiet after an edit with nothing to undo', () => {
	edited( { message: 'Product updated.' } );

	expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
} );

it( 'says why an edit could not be undone', async () => {
	const user = userEvent.setup();
	answer( {
		success: false,
		data: { message: 'This edit was already undone.' },
	} );

	edited( { message: 'Product updated.', undo: { entry_id: 12 } } );
	const toast = await screen.findByRole( 'alert' );
	await user.click( within( toast ).getByRole( 'button', { name: 'Undo' } ) );

	expect(
		await screen.findByText( 'This edit was already undone.' )
	).toBeInTheDocument();
	expect( row() ).toHaveTextContent( 'Draft' );
} );

it( 'has a general message for an answer it cannot read', async () => {
	const user = userEvent.setup();
	answer( -1 );

	edited( { message: 'Product updated.', undo: { entry_id: 12 } } );
	const toast = await screen.findByRole( 'alert' );
	await user.click( within( toast ).getByRole( 'button', { name: 'Undo' } ) );

	expect(
		await screen.findByText( CONFIG.i18n.unexpected_error )
	).toBeInTheDocument();
} );

it( 'asks before undoing an entry of the History page, then reloads it', async () => {
	const user = userEvent.setup();
	answer( {
		success: true,
		data: {
			reverted: 0,
			skipped: 1,
			message: '0 changes reverted, 1 skipped.',
		},
	} );

	await user.click(
		screen.getByRole( 'button', { name: 'Undo the edit of Beanie' } )
	);
	const dialog = await screen.findByRole( 'dialog' );
	expect( dialog ).toHaveTextContent( 'Undo this edit?' );
	expect( dialog ).toHaveTextContent( CONFIG.i18n.confirm_text );
	expect( window.fetch ).not.toHaveBeenCalled();
	await user.click(
		within( dialog ).getByRole( 'button', { name: 'Undo' } )
	);

	expect(
		await screen.findByText( '0 changes reverted, 1 skipped.' )
	).toBeInTheDocument();
	expect( sent() ).toEqual( {
		action: 'storesuite_undo_edit',
		security: 'a-nonce',
		entry_id: '12',
	} );

	await user.click( screen.getByRole( 'button', { name: 'OK' } ) );
	// jsdom cannot reload a page and says so.
	await waitFor( () => expect( console ).toHaveErrored() );
} );

it( 'sends nothing when the user cancels', async () => {
	const user = userEvent.setup();

	await user.click(
		screen.getByRole( 'button', { name: 'Undo the edit of Beanie' } )
	);
	const dialog = await screen.findByRole( 'dialog' );
	await user.click(
		within( dialog ).getByRole( 'button', { name: 'Cancel' } )
	);

	expect( window.fetch ).not.toHaveBeenCalled();
} );

it( 'warns of emails and stock before undoing an entry about orders', async () => {
	const user = userEvent.setup();
	document.body.innerHTML = `
		<div role="status">
			<p>2 orders updated.</p>
			<button class="storesuite-history-undo" data-entry-id="34" data-object-type="order" aria-label="Undo the edit of Order #7 and 1 more">Undo</button>
		</div>`;
	answer( {
		success: true,
		data: {
			reverted: 2,
			skipped: 0,
			message: '2 changes reverted, 0 skipped.',
		},
	} );

	await user.click(
		screen.getByRole( 'button', {
			name: 'Undo the edit of Order #7 and 1 more',
		} )
	);
	const dialog = await screen.findByRole( 'dialog' );
	expect( dialog ).toHaveTextContent( CONFIG.i18n.confirm_order );
	expect( dialog ).not.toHaveTextContent( CONFIG.i18n.confirm_text );
	await user.click(
		within( dialog ).getByRole( 'button', { name: 'Undo' } )
	);

	expect(
		await screen.findByText( '2 changes reverted, 0 skipped.' )
	).toBeInTheDocument();
	expect( sent() ).toMatchObject( { entry_id: '34' } );
} );
