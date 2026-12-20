/* global StoreSuiteProductAiSearch */
/**
 * The AI search box above the Products list (templates/products/ai-search.php).
 *
 * Sends the sentence to Product\ProductAiSearch and opens the Products list
 * address it answers with, or shows why there is none.
 */
( function () {
	'use strict';

	const form = document.getElementById( 'storesuite-ai-search' );
	if ( ! form ) {
		return;
	}

	const { ajax_url: url, action, nonce, i18n } = StoreSuiteProductAiSearch;
	const input = form.querySelector( 'input' );
	const button = form.querySelector( 'button' );
	const message = form.querySelector( '.storesuite-ai-search-message' );

	// A disabled button also stops Enter from sending the form again.
	function setBusy( busy ) {
		button.disabled = busy;
		input.readOnly = busy;
	}

	function say( text, isError ) {
		message.classList.toggle( 'is-error', isError );
		message.textContent = text;
		message.hidden = ! text;
	}

	function search( sentence ) {
		return window
			.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams( {
					action,
					security: nonce,
					sentence,
				} ),
			} )
			.then( function ( response ) {
				return response.json();
			} );
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		setBusy( true );
		say( i18n.searching, false );

		search( input.value )
			.catch( function () {
				return {};
			} )
			.then( function ( { success, data } ) {
				if ( success ) {
					window.location.assign( data.url );
					return;
				}

				setBusy( false );
				say( data?.message || i18n.unexpected_error, true );
				input.focus();
			} );
	} );

	// Going back can show the page as it was left: still searching.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			setBusy( false );
			say( '', false );
		}
	} );
} )();
