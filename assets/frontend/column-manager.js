/* global StoreSuiteColumnManager */
/**
 * The "Columns" menu in a list's toolbar (templates/shared/column-manager.php).
 *
 * A checkbox hides or shows its column at once, in every cell tagged with
 * the column by storesuite_list_column_attrs(), and the choice is saved for
 * the current user.
 */
( function () {
	'use strict';

	const managers = '.storesuite-column-manager';
	const toggles = '.storesuite-column-manager-toggle';
	const releases = new WeakMap();
	const saves = new Map();

	function setOpen( manager, open ) {
		const toggle = manager.querySelector( toggles );
		const menu = manager.querySelector( '.storesuite-column-manager-menu' );

		toggle.setAttribute( 'aria-expanded', String( open ) );
		menu.hidden = ! open;

		if ( releases.has( menu ) ) {
			releases.get( menu )();
			releases.delete( menu );
		}
		if ( open && window.StoreSuiteRowActions ) {
			releases.set(
				menu,
				window.StoreSuiteRowActions.float( toggle, menu )
			);
		}
	}

	function openManagers() {
		return Array.from( document.querySelectorAll( managers ) ).filter(
			function ( manager ) {
				return (
					manager
						.querySelector( toggles )
						.getAttribute( 'aria-expanded' ) === 'true'
				);
			}
		);
	}

	function applyColumn( manager, checkbox ) {
		const column = manager.dataset.list + '.' + checkbox.value;

		document
			.querySelectorAll( '[data-list-column="' + column + '"]' )
			.forEach( function ( cell ) {
				cell.hidden = ! checkbox.checked;
			} );
	}

	function send( manager ) {
		const body = new URLSearchParams( {
			action: StoreSuiteColumnManager.action,
			security: StoreSuiteColumnManager.nonce,
			list: manager.dataset.list,
		} );
		manager
			.querySelectorAll( 'input:not(:checked)' )
			.forEach( function ( checkbox ) {
				body.append( 'hidden[]', checkbox.value );
			} );

		// keepalive: the request finishes even when the user leaves the page.
		return window
			.fetch( StoreSuiteColumnManager.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				body,
			} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( response ) {
				return response.success === true;
			} );
	}

	// One request at a time, so an older choice never lands after a newer one.
	function save( manager ) {
		if ( saves.has( manager ) ) {
			saves.set( manager, 'again' );
			return;
		}

		saves.set( manager, 'sending' );
		send( manager )
			.catch( function () {
				return false;
			} )
			.then( function ( saved ) {
				const again = saves.get( manager ) === 'again';
				saves.delete( manager );
				manager.querySelector(
					'.storesuite-column-manager-error'
				).hidden = saved;

				if ( again ) {
					save( manager );
				}
			} );
	}

	window.addEventListener( 'pagehide', function () {
		saves.forEach( function ( state, manager ) {
			if ( state === 'again' ) {
				send( manager ).catch( function () {} );
			}
		} );
	} );

	document.addEventListener( 'change', function ( event ) {
		const manager = event.target.closest( managers );
		if ( manager ) {
			applyColumn( manager, event.target );
			save( manager );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		const manager = event.target.closest( managers );

		openManagers().forEach( function ( other ) {
			if ( other !== manager ) {
				setOpen( other, false );
			}
		} );

		if ( ! manager ) {
			return;
		}

		const toggle = event.target.closest( toggles );
		if ( toggle ) {
			setOpen(
				manager,
				toggle.getAttribute( 'aria-expanded' ) !== 'true'
			);
		}

		if ( event.target.closest( '.storesuite-column-manager-reset' ) ) {
			manager.querySelectorAll( 'input' ).forEach( function ( checkbox ) {
				checkbox.checked = true;
				applyColumn( manager, checkbox );
			} );
			save( manager );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key !== 'Escape' ) {
			return;
		}
		openManagers().forEach( function ( manager ) {
			setOpen( manager, false );
			manager.querySelector( toggles ).focus();
		} );
	} );
} )();
