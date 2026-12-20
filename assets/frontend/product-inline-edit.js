/* global jQuery, Swal */
/*
 * Editing one cell of the Products list in place.
 *
 * A cell is editable when it holds a `.storesuite-inline-edit-button`, which
 * the server prints only where the user may change the value. Clicking the cell
 * (or pressing Enter on its button) opens the editor, Enter or Save sends the
 * value and swaps in the row the server answers with, Escape or going
 * elsewhere on the page cancels.
 */
( function ( $ ) {
	'use strict';

	const config = window.StoreSuite_ProductInlineEdit;
	if ( ! config ) {
		return;
	}

	const i18n = config.i18n;

	/**
	 * The editor of each field: `build( value )` returns its controls, and
	 * `read( $editor )` the value to send.
	 */
	const editors = {
		status: {
			build( value ) {
				return buildSelect( config.statuses, value, i18n.status );
			},
			read: readControl,
		},
		sku: {
			build( value ) {
				return buildInput( value, i18n.sku );
			},
			read: readControl,
		},
		price: {
			build( value ) {
				return [
					buildPrice( value.regular_price, i18n.regular_price ),
					buildPrice( value.sale_price, i18n.sale_price ),
				];
			},
			read( $editor ) {
				const $prices = $editor.find( '.storesuite-form-control' );

				return {
					regular_price: $prices.eq( 0 ).val().trim(),
					sale_price: $prices.eq( 1 ).val().trim(),
				};
			},
		},
		stock_quantity: {
			build( value ) {
				return buildInput( value, i18n.stock_quantity ).attr( {
					type: 'number',
					step: 'any',
				} );
			},
			read: readControl,
		},
		stock_status: {
			build( value ) {
				return buildSelect(
					config.stock_statuses,
					value,
					i18n.stock_status
				);
			},
			read: readControl,
		},
	};

	// The cell being edited, or null.
	let active = null;

	function buildInput( value, label ) {
		return $(
			'<input type="text" class="storesuite-form-control" autocomplete="off">'
		)
			.attr( 'aria-label', label )
			.val( value );
	}

	/**
	 * A price input under its name, as the Price cell holds two.
	 *
	 * @param {string} value Price, with the store's decimal separator.
	 * @param {string} label Name of the price.
	 */
	function buildPrice( value, label ) {
		return $( '<label class="storesuite-inline-editor-field">' ).append(
			$( '<span>' ).text( label ),
			buildInput( value, label ).attr( 'inputmode', 'decimal' )
		);
	}

	function buildSelect( options, value, label ) {
		const $select = $( '<select class="storesuite-form-control">' ).attr(
			'aria-label',
			label
		);

		$.each( options, function ( key, text ) {
			$( '<option>' ).val( key ).text( text ).appendTo( $select );
		} );

		return $select.val( value );
	}

	function readControl( $editor ) {
		return $editor.find( '.storesuite-form-control' ).val().trim();
	}

	function open( $cell, $button ) {
		const field = $button.attr( 'data-inline-field' );
		const value = JSON.parse( $button.attr( 'data-inline-value' ) );
		const $editor = $( '<div class="storesuite-inline-editor">' );

		$editor
			.append( editors[ field ].build( value ) )
			.append(
				$(
					'<button type="button" class="my-storesuite-button storesuite-inline-edit-save">'
				).text( i18n.save )
			)
			.on( 'click', '.storesuite-inline-edit-save', save )
			.on( 'keydown', onEditorKeydown );

		active = {
			$cell,
			$button,
			$editor,
			field,
			value,
			saving: false,
		};

		$cell.addClass( 'storesuite-inline-editing' ).append( $editor );
		keepInFrame( $editor[ 0 ] );
		$editor
			.find( '.storesuite-form-control' )
			.first()
			.trigger( 'focus' )
			.trigger( 'select' );
	}

	/**
	 * Move an editor that reaches past the list's frame, which would cut it
	 * off, back inside.
	 *
	 * @param {HTMLElement} editor The editor, laid over its cell.
	 */
	function keepInFrame( editor ) {
		const box = editor.getBoundingClientRect();
		const frame = editor
			.closest( '.storesuite-table-responsive' )
			.getBoundingClientRect();
		const shift = ( start, end, frameStart, frameEnd ) =>
			Math.max( Math.min( 0, frameEnd - end ), frameStart - start );
		const x = shift( box.left, box.right, frame.left, frame.right );
		const y = shift( box.top, box.bottom, frame.top, frame.bottom );

		editor.style.translate = `${ x }px ${ y }px`;
	}

	/**
	 * Close the editor and show the cell as it was.
	 *
	 * @param {boolean} returnFocus Whether focus goes back to the cell's button.
	 */
	function close( returnFocus ) {
		const closing = active;

		active = null;
		closing.$editor.remove();
		closing.$cell
			.removeAttr( 'aria-busy' )
			.removeClass( 'storesuite-inline-editing' );
		if ( returnFocus ) {
			closing.$button.trigger( 'focus' );
		}
	}

	function onEditorKeydown( event ) {
		const key = event.originalEvent;

		if ( event.key === 'Enter' ) {
			// The editor sits in the bulk actions form, which Enter would submit.
			event.preventDefault();
			// Not while Enter is still held from opening the cell, nor when it
			// ends text composition.
			if ( ! key.repeat && ! key.isComposing ) {
				save();
			}
		} else if ( event.key === 'Escape' && ! key.isComposing ) {
			event.preventDefault();
			if ( ! active.saving ) {
				close( true );
			}
		}
	}

	function save() {
		if ( active.saving ) {
			return;
		}

		const value = editors[ active.field ].read( active.$editor );
		if ( JSON.stringify( value ) === JSON.stringify( active.value ) ) {
			close( true );
			return;
		}

		active.saving = true;
		active.$cell.attr( 'aria-busy', 'true' );
		active.$editor.find( ':input' ).prop( 'disabled', true );

		$.ajax( {
			url: config.ajax_url,
			method: 'POST',
			dataType: 'json',
			data: {
				action: 'storesuite_product_inline_edit',
				security: config.nonce,
				product_id: active.$button.attr( 'data-product-id' ),
				field: active.field,
				value,
			},
		} )
			.done( function ( response ) {
				if ( response && response.success && response.data.row ) {
					replaceRow( response.data.row );
					// With what `storesuite_dashboard_edit_response` added.
					document.dispatchEvent(
						new window.CustomEvent( 'storesuite:dashboard-edit', {
							detail: response.data,
						} )
					);
				} else {
					fail( response );
				}
			} )
			.fail( function ( xhr ) {
				fail( xhr.responseJSON );
			} );
	}

	/**
	 * Swap in the row as the server now renders it, keeping its bulk selection.
	 *
	 * @param {string} html Row HTML.
	 */
	function replaceRow( html ) {
		const $row = active.$cell.closest( 'tr' );
		const $newRow = $( html.trim() );
		const field = active.field;
		const checkbox = 'input[name="bulk_product_ids[]"]';

		$newRow
			.find( checkbox )
			.prop( 'checked', $row.find( checkbox ).prop( 'checked' ) );

		active = null;
		$row.replaceWith( $newRow );
		$newRow
			.find(
				'.storesuite-inline-edit-button[data-inline-field="' +
					field +
					'"]'
			)
			.trigger( 'focus' );
	}

	function fail( response ) {
		const data = ( response && response.data ) || {};

		close( true );
		Swal.fire( {
			icon: 'error',
			title: i18n.error_title,
			text: data.message || data.error || i18n.unexpected_error,
			confirmButtonText: i18n.ok_button,
		} );
	}

	// Going elsewhere on the page, with the pointer or the Tab key, cancels.
	$( document ).on( 'mousedown focusin', function ( event ) {
		if (
			active &&
			! active.saving &&
			! active.$cell[ 0 ].contains( event.target )
		) {
			close( false );
		}
	} );

	$( document ).on(
		'click',
		'.my-storesuite-product-list-table td',
		function ( event ) {
			const $button = $( this ).find( '.storesuite-inline-edit-button' );
			// Dragging over the text to copy it also ends in a click.
			const selectedText =
				! $( event.target ).closest( 'button' ).length &&
				String( this.ownerDocument.defaultView.getSelection() );

			if ( $button.length && ! active && ! selectedText ) {
				open( $( this ), $button );
			}
		}
	);
} )( jQuery );
