/* global StoreSuiteSavedFilters */
/**
 * The "Saved filters" menu in a list's toolbar (templates/shared/saved-filters.php).
 *
 * Saves the values active on the list under a name, and deletes saved filters.
 * Applying one is a plain link.
 */
( function () {
	'use strict';

	const containers = '.storesuite-saved-filters';
	const saving = new WeakSet();

	/**
	 * Send one of the menu's requests. When it fails, the menu says why.
	 *
	 * @param {HTMLElement} container The list's saved filters.
	 * @param {string}      request   `save` or `delete`.
	 * @param {FormData}    body      The request's own fields.
	 * @return {Promise<Object|null>} The answer, or null when it failed.
	 */
	function send( container, request, body ) {
		const error = container.querySelector(
			'.storesuite-saved-filters-error'
		);

		body.append( 'action', StoreSuiteSavedFilters[ request + '_action' ] );
		body.append( 'security', StoreSuiteSavedFilters[ request + '_nonce' ] );
		body.append( 'list', container.dataset.list );

		return window
			.fetch( StoreSuiteSavedFilters.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				body,
			} )
			.then( function ( response ) {
				return response.json();
			} )
			.catch( function () {
				return {};
			} )
			.then( function ( response ) {
				error.hidden = response.success === true;
				if ( error.hidden ) {
					return response.data || {};
				}
				error.textContent =
					( response.data && response.data.error ) ||
					StoreSuiteSavedFilters.error;
				return null;
			} );
	}

	function updateEmptyText( container ) {
		container.querySelector( '.storesuite-saved-filters-empty' ).hidden =
			container.querySelector( '.storesuite-saved-filter' ) !== null;
	}

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target.closest( '.storesuite-saved-filters-form' );
		if ( ! form ) {
			return;
		}

		event.preventDefault();
		if ( saving.has( form ) ) {
			return;
		}

		const container = form.closest( containers );
		saving.add( form );
		send( container, 'save', new FormData( form ) ).then(
			function ( answer ) {
				saving.delete( form );
				if ( ! answer ) {
					return;
				}

				const list = container.querySelector(
					'.storesuite-saved-filters-list'
				);
				list.insertAdjacentHTML( 'beforeend', answer.item );
				updateEmptyText( container );
				form.reset();
				list.lastElementChild.scrollIntoView( { block: 'nearest' } );
				if ( form.contains( form.ownerDocument.activeElement ) ) {
					list.lastElementChild.querySelector( 'a' ).focus();
				}
			}
		);
	} );

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest(
			'.storesuite-saved-filter-delete'
		);
		if ( ! button ) {
			return;
		}

		const container = button.closest( containers );
		const item = button.closest( '.storesuite-saved-filter' );
		const body = new FormData();
		body.append( 'id', item.dataset.savedFilter );

		send( container, 'delete', body ).then( function ( answer ) {
			if ( ! answer ) {
				return;
			}

			const neighbour =
				item.nextElementSibling || item.previousElementSibling;
			const hadFocus = item.contains( item.ownerDocument.activeElement );
			item.remove();
			updateEmptyText( container );
			if ( hadFocus ) {
				( neighbour || container ).querySelector( 'button' ).focus();
			}
		} );
	} );
} )();
