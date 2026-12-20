/**
 * Order CSV export for the StoreSuite dashboard.
 *
 * Sends the dialog's fields to the `storesuite_order_export` AJAX action, one
 * batch of orders per request, until it answers with the download address.
 */
/* global jQuery, Swal */
( function ( $ ) {
	'use strict';

	$( function () {
		const $modal = $( '#storesuite-order-export-modal' );
		const modal = window.StoreSuite && window.StoreSuite.storeSuiteModal;

		if ( ! $modal.length || ! modal ) {
			return;
		}

		const config = window.StoreSuite_OrderExport;
		const $form = $modal.find( '#storesuite-order-export-form' );
		const $progress = $form.find( '.storesuite-export-progress' );
		const $submit = $form.find( '[type="submit"]' );
		const $notice = $form.find( '.storesuite-export-bulk-notice' );
		const $filters = $form.find(
			'[name="export_statuses[]"], [name="date_from"], [name="date_to"]'
		);
		const rowCheckbox =
			'#storesuite-order-bulk-actions input[name="bulk_order_ids[]"]';

		// IDs of the ticked orders to export. Empty: export by status and date.
		let selectedOrders = [];

		// The export on screen. Answers to an earlier one are ignored.
		let currentExport = 0;

		function reset() {
			currentExport++;
			$progress.val( 0 ).prop( 'hidden', true );
			$submit.removeAttr( 'aria-disabled' );
		}

		function selectOrders( orderIds ) {
			const hasSelection = orderIds.length > 0;

			reset();
			selectedOrders = orderIds;
			if ( hasSelection ) {
				$filters.val( '' ).trigger( 'change' );
			}
			$filters.prop( 'disabled', hasSelection );
			$notice
				.prop( 'hidden', ! hasSelection )
				.find( '.storesuite-export-selected-count' )
				.text( orderIds.length );
		}

		function fail( response ) {
			const message =
				response && response.data && response.data.error
					? response.data.error
					: config.i18n.unexpected_error;

			reset();
			Swal.fire( {
				icon: 'error',
				title: config.i18n.error_title,
				text: message,
				confirmButtonText: config.i18n.ok_button,
			} );
		}

		function runStep( fields, step, exportId ) {
			const thisExport = currentExport;
			// Closing the dialog gives the export up.
			const isGivenUp = () =>
				thisExport !== currentExport || ! modal.isOpen( $modal );

			$.ajax( {
				type: 'POST',
				url: config.ajax_url,
				dataType: 'json',
				data: fields.concat( [
					{ name: 'action', value: 'storesuite_order_export' },
					{ name: 'security', value: config.export_nonce },
					{ name: 'step', value: step },
					{ name: 'export_id', value: exportId },
				] ),
			} )
				.done( function ( response ) {
					if ( isGivenUp() ) {
						return;
					}
					if ( ! response || ! response.success ) {
						fail( response );
						return;
					}

					$progress.val( response.data.percentage );

					if ( response.data.step !== 'done' ) {
						runStep(
							fields,
							response.data.step,
							response.data.export_id
						);
						return;
					}

					window.location = response.data.url;
					setTimeout( function () {
						if ( ! isGivenUp() ) {
							modal.close( $modal );
						}
					}, 2000 );
				} )
				.fail( function ( xhr ) {
					if ( ! isGivenUp() ) {
						fail( xhr.responseJSON );
					}
				} );
		}

		modal.initOverlay( $modal, {
			fade: true,
			closeSelector:
				'.storesuite-product-bulk-modal-cancel, .storesuite-product-bulk-modal-close',
		} );

		$form.find( '.storesuite-select2' ).each( function () {
			const $field = $( this );

			$field
				.selectWoo( {
					placeholder: $field.data( 'placeholder' ) || '',
					width: '100%',
					// Inside the dialog, or its focus trap would keep it out of reach.
					dropdownParent: $modal,
				} )
				.addClass( 'enhanced' );
		} );

		$( document ).on(
			'click',
			'[aria-controls="storesuite-order-export-modal"]',
			function () {
				selectOrders( [] );
				modal.open( $modal, { expandedTrigger: this } );
			}
		);

		// The bulk action "Export".
		$( document ).on(
			'submit',
			'#storesuite-order-bulk-actions',
			function ( event ) {
				if ( $( '#bulk-action-selector-top' ).val() !== 'export' ) {
					return;
				}
				event.preventDefault();

				const orderIds = $( rowCheckbox + ':checked' )
					.map( function () {
						return this.value;
					} )
					.get();

				if ( ! orderIds.length ) {
					Swal.fire( {
						icon: 'warning',
						title: config.i18n.select_orders_title,
						text: config.i18n.select_orders_message,
						confirmButtonText: config.i18n.ok_button,
					} );
					return;
				}

				selectOrders( orderIds );
				modal.open( $modal );
			}
		);

		$notice.on( 'click', '.storesuite-export-clear-selection', function () {
			selectOrders( [] );
			$( rowCheckbox )
				.prop( 'checked', false )
				.first()
				.trigger( 'change' );
			// The focused button went away with the notice.
			modal.getFocusables( $modal ).first().trigger( 'focus' );
		} );

		$form.on( 'submit', function ( event ) {
			event.preventDefault();
			if ( $submit.is( '[aria-disabled]' ) ) {
				return;
			}
			reset();
			$progress.prop( 'hidden', false );
			// Not `disabled`, which would drop the focus and leave Escape unheard.
			$submit.attr( 'aria-disabled', 'true' );
			// Read once, so a change made meanwhile cannot mix two exports in one file.
			const fields = $form.serializeArray();
			if ( selectedOrders.length ) {
				fields.push( {
					name: 'order_ids',
					value: selectedOrders.join( ',' ),
				} );
			}
			runStep( fields, 1, '' );
		} );
	} );
} )( jQuery );
