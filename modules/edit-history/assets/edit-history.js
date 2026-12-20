/* global StoreSuiteEditHistory, Swal */
/**
 * Undo of recorded edits: from a toast right after an edit on a dashboard
 * list, and from the buttons on the History page and in the Orders list's
 * result notice.
 */
( function () {
	'use strict';

	const { ajax_url: url, action, nonce, i18n } = StoreSuiteEditHistory;

	// How long a toast stays, in milliseconds.
	const OFFER_TIME = 8000;
	const RESULT_TIME = 5000;

	/**
	 * Undo an entry.
	 *
	 * @param {number|string} entryId Entry ID.
	 * @param {Object}        params  Further request values.
	 * @return {Promise<Object>} What the undo did; rejects with the reason it was refused.
	 */
	function undo( entryId, params ) {
		return window
			.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams( {
					action,
					security: nonce,
					entry_id: entryId,
					...params,
				} ),
			} )
			.then( ( response ) => response.json() )
			.catch( () => null )
			.then( function ( response ) {
				if ( ! response?.success ) {
					throw new Error(
						response?.data?.message || i18n.unexpected_error
					);
				}

				return response.data;
			} );
	}

	/**
	 * Show a message in the corner, which stays while it is pointed at or
	 * holds the focus.
	 *
	 * @param {Object} options SweetAlert2 options.
	 * @return {Promise<Object>} SweetAlert2 result.
	 */
	function toast( options ) {
		return Swal.fire( {
			toast: true,
			position: 'bottom-end',
			customClass: { popup: 'storesuite-undo-toast' },
			didOpen( popup ) {
				popup.addEventListener( 'mouseenter', Swal.stopTimer );
				popup.addEventListener( 'mouseleave', Swal.resumeTimer );
				popup.addEventListener( 'focusin', Swal.stopTimer );
				popup.addEventListener( 'focusout', Swal.resumeTimer );
			},
			...options,
		} );
	}

	function fail( error ) {
		return Swal.fire( {
			icon: 'error',
			titleText: i18n.error_title,
			text: error.message,
			confirmButtonText: i18n.ok_button,
		} );
	}

	function resultIcon( result ) {
		return result.reverted ? 'success' : 'info';
	}

	/**
	 * Swap in a list row as the server now renders it, keeping its bulk
	 * selection.
	 *
	 * @param {string} html Row HTML.
	 */
	function refreshRow( html ) {
		const template = document.createElement( 'template' );
		template.innerHTML = html.trim();

		const newRow = template.content.firstElementChild;
		const row = newRow && document.getElementById( newRow.id );
		if ( ! row ) {
			return;
		}

		const selected = row.querySelector( 'input[type="checkbox"]' );
		const checkbox = newRow.querySelector( 'input[type="checkbox"]' );
		if ( selected && checkbox ) {
			checkbox.checked = selected.checked;
		}
		row.replaceWith( newRow );
	}

	// An edit was saved on a list: offer to undo it.
	document.addEventListener( 'storesuite:dashboard-edit', function ( event ) {
		const { message, undo: offer } = event.detail;
		if ( ! offer ) {
			return;
		}

		toast( {
			icon: 'success',
			titleText: message,
			confirmButtonText: i18n.undo,
			timer: OFFER_TIME,
		} ).then( function ( { isConfirmed } ) {
			if ( ! isConfirmed ) {
				return;
			}

			undo( offer.entry_id, { rows: 1 } ).then( function ( result ) {
				result.rows.forEach( refreshRow );
				toast( {
					icon: resultIcon( result ),
					titleText: result.message,
					showConfirmButton: false,
					timer: RESULT_TIME,
				} );
			}, fail );
		} );
	} );

	// The Undo button of an entry, on the History page or in a list's notice.
	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest( '.storesuite-history-undo' );
		if ( ! button ) {
			return;
		}

		Swal.fire( {
			icon: 'warning',
			titleText: i18n.confirm_title,
			text:
				button.dataset.objectType === 'order'
					? i18n.confirm_order
					: i18n.confirm_text,
			showCancelButton: true,
			confirmButtonText: i18n.undo,
			cancelButtonText: i18n.cancel,
			showLoaderOnConfirm: true,
			allowOutsideClick: () => ! Swal.isLoading(),
			preConfirm: () =>
				undo( button.dataset.entryId ).then(
					( result ) => ( { result } ),
					( error ) => ( { error } )
				),
		} )
			.then( function ( { isConfirmed, value } ) {
				if ( ! isConfirmed ) {
					return false;
				}
				if ( value.error ) {
					return fail( value.error );
				}

				return Swal.fire( {
					icon: resultIcon( value.result ),
					titleText: value.result.message,
					confirmButtonText: i18n.ok_button,
				} );
			} )
			.then( function ( told ) {
				if ( told ) {
					window.location.reload();
				}
			} );
	} );
} )();
