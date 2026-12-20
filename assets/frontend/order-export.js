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

		// The export on screen. Answers to an earlier one are ignored.
		let currentExport = 0;

		function reset() {
			currentExport++;
			$progress.val( 0 );
			$submit.prop( 'disabled', false );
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
				reset();
				modal.open( $modal, { expandedTrigger: this } );
			}
		);

		$form.on( 'submit', function ( event ) {
			event.preventDefault();
			reset();
			$submit.prop( 'disabled', true );
			// Read once, so a change made meanwhile cannot mix two exports in one file.
			runStep( $form.serializeArray(), 1, '' );
		} );
	} );
} )( jQuery );
