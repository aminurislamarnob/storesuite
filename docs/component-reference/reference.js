/* global jQuery */
( function ( $ ) {
	'use strict';

	const categoryStorageKey = 'storesuite_reference_categories';

	function readStoredCategories() {
		try {
			return JSON.parse(
				sessionStorage.getItem( categoryStorageKey ) || '{}'
			);
		} catch {
			return {};
		}
	}

	function writeStoredCategory( id, item ) {
		try {
			const stored = readStoredCategories();
			stored[ id ] = item;
			sessionStorage.setItem(
				categoryStorageKey,
				JSON.stringify( stored )
			);
		} catch {}
	}

	function applyCategoryUpdate( $row, item ) {
		const previousName = $row.attr( 'data-reference-row' );
		$row.attr( 'data-reference-row', item.name ).attr(
			'data-reference-slug',
			item.slug
		);
		$row.find( '[data-reference-cell="name"]' ).text( item.name );
		$row.find( '[data-reference-cell="description"]' ).text(
			item.description
		);
		$row.find( '[data-reference-edit]' ).attr(
			'data-reference-edit',
			item.name
		);
		$row.find( '[data-reference-preview]' ).attr(
			'data-reference-preview',
			item.description
		);
		$row.find( '.storesuite-row-actions-trigger' ).attr(
			'aria-label',
			`Actions for ${ item.name }`
		);
		$( '#reference-category option' )
			.filter( function () {
				return $( this ).text() === previousName;
			} )
			.text( item.name )
			.val( item.name );
	}

	function buildQuickEditHtml( id ) {
		const $row = $( `[data-reference-id="${ id }"]` );
		const name = $row.attr( 'data-reference-row' ) || '';
		const slug = $row.attr( 'data-reference-slug' ) || '';
		const description =
			$row.find( '[data-reference-cell="description"]' ).text() || '';
		const $root = $( '<div>', {
			class: 'storesuite-list-quick-edit-form-root',
		} );
		const $fieldset = $( '<fieldset>', {
			class: 'storesuite-product-quick-edit-fieldset',
		} ).appendTo( $root );

		[
			{ field: 'name', label: 'Name', value: name, tag: 'input' },
			{ field: 'slug', label: 'Slug', value: slug, tag: 'input' },
			{
				field: 'description',
				label: 'Description',
				value: description,
				tag: 'textarea',
			},
		].forEach( ( entry ) => {
			const inputId = `storesuite-qe-${ entry.field }-${ id }`;
			const $group = $( '<div>', {
				class: 'storesuite-form-group',
			} ).appendTo( $fieldset );
			$( '<label>', {
				class: 'storesuite-form-label',
				for: inputId,
				text: entry.label,
			} ).appendTo( $group );
			const $control = $( `<${ entry.tag }>`, {
				id: inputId,
				class: 'storesuite-form-control',
				'data-field-name': entry.field,
			} ).appendTo( $group );
			if ( entry.tag === 'textarea' ) {
				$control.attr( 'rows', '3' ).text( entry.value );
			} else {
				$control.attr( 'type', 'text' ).attr( 'value', entry.value );
			}
		} );

		[
			[ 'id', id ],
			[ 'object_type', 'category' ],
			[ 'taxonomy', 'product_cat' ],
		].forEach( ( [ field, value ] ) => {
			$( '<input>', {
				type: 'hidden',
				'data-field-name': field,
				value,
			} ).appendTo( $fieldset );
		} );

		return $root.prop( 'outerHTML' );
	}

	// The taxonomy list handler receives its usual configuration and JSON shape.
	// Only this fixture transport is intercepted; no store request is sent.
	window.StoreSuiteTaxonomyList = {
		ajax_url: '/reference-taxonomy-ajax',
		delete_nonce: 'fixture',
		load_form_nonce: 'fixture',
		save_nonce: 'fixture',
		i18n: {
			are_you_sure: 'Delete the selected sample categories?',
			bulk_delete_warning:
				'The sample list will reload after this demonstration.',
			yes_delete: 'Delete samples',
			cancel_button: 'Cancel',
			ok_button: 'OK',
			success_title: 'Bulk action completed',
			error_title: 'Bulk action failed',
			unexpected_error: 'The sample request could not be completed.',
			select_items_title: 'Select items',
			select_items_message: 'Select a sample category first.',
		},
	};

	$.ajaxTransport( '+*', function ( options ) {
		if ( options.url !== window.StoreSuiteTaxonomyList.ajax_url ) {
			return;
		}
		let timer;
		return {
			send( headers, complete ) {
				if ( options.data instanceof FormData ) {
					const count = options.data.getAll( 'ids[]' ).length;
					timer = setTimeout( () => {
						complete(
							200,
							'OK',
							{
								json: {
									success: true,
									data: {
										message: `Demo delete applied to ${ count } sample categories.`,
									},
								},
							},
							'Content-Type: application/json'
						);
					}, 300 );
					return;
				}

				const params = new URLSearchParams( options.data || '' );
				const action = params.get( 'action' );
				if ( action === 'storesuite_get_list_quick_edit_form' ) {
					const id = params.get( 'id' ) || '1';
					timer = setTimeout( () => {
						complete(
							200,
							'OK',
							{
								json: {
									success: true,
									data: { html: buildQuickEditHtml( id ) },
								},
							},
							'Content-Type: application/json'
						);
					}, 120 );
					return;
				}

				if ( action === 'storesuite_save_list_quick_edit' ) {
					const id = params.get( 'data[id]' ) || '1';
					const name = ( params.get( 'data[name]' ) || '' ).trim();
					const slug = ( params.get( 'data[slug]' ) || '' ).trim();
					const description = (
						params.get( 'data[description]' ) || ''
					).trim();
					timer = setTimeout( () => {
						if ( ! name ) {
							complete(
								200,
								'OK',
								{
									json: {
										success: false,
										data: {
											message:
												'Enter a name for the sample category.',
										},
									},
								},
								'Content-Type: application/json'
							);
							return;
						}
						const item = { name, slug, description };
						writeStoredCategory( id, item );
						applyCategoryUpdate(
							$( `[data-reference-id="${ id }"]` ),
							item
						);
						complete(
							200,
							'OK',
							{
								json: {
									success: true,
									data: {
										message: `Updated sample category “${ name }”.`,
									},
								},
							},
							'Content-Type: application/json'
						);
					}, 150 );
				}
			},
			abort() {
				clearTimeout( timer );
			},
		};
	} );

	$( function () {
		const storedCategories = readStoredCategories();
		Object.keys( storedCategories ).forEach( ( id ) => {
			const $row = $( `[data-reference-id="${ id }"]` );
			if ( $row.length ) {
				applyCategoryUpdate( $row, storedCategories[ id ] );
			}
		} );

		$( document ).on( 'click', '.storesuite-item-quick-edit', function () {
			$( this )
				.closest( '.storesuite-row-actions' )
				.trigger( 'storesuite:close-row-actions' );
		} );

		const $categorySection = $(
			'section[aria-labelledby="reference-list-title"]'
		);
		const $bulkSelect = $categorySection.find(
			'.storesuite-bulk-action-select'
		);
		const $bulkApply = $categorySection.find( '.storesuite-bulk-apply' );
		if ( ! $bulkSelect.attr( 'aria-label' ) ) {
			$bulkSelect.attr( 'aria-label', 'Bulk actions' );
		}

		const $results = $( '#reference-results' );
		const $table = $results.find( 'table' );
		const $rows = $table.find( '[data-reference-row]' );
		const $response = $( '#reference-list-response' );
		const $loading = $( '#reference-list-loading' );
		const $error = $( '#reference-list-error' );
		const $empty = $( '#reference-empty' );
		const $noMatch = $( '#reference-no-match' );
		const $search = $( '#search_by' );
		let selectedCategory = '';
		let failedQuery;

		function syncCategoryBulkApply() {
			const hasAction = $bulkSelect.val() && $bulkSelect.val() !== '-1';
			const hasSelection =
				$table.find( '.storesuite-bulk-cb:checked:not(:disabled)' )
					.length > 0;
			$bulkApply.prop( 'disabled', ! ( hasAction && hasSelection ) );
		}

		$categorySection.on(
			'change',
			'.storesuite-bulk-action-select, .storesuite-bulk-cb, .storesuite-bulk-select-all',
			function () {
				setTimeout( syncCategoryBulkApply, 0 );
			}
		);
		syncCategoryBulkApply();

		function read( { search, category }, response ) {
			if ( $results.attr( 'aria-busy' ) === 'true' ) {
				return;
			}
			$results.attr( 'aria-busy', 'true' );
			$loading.prop( 'hidden', false );
			$error
				.add( $empty )
				.add( $noMatch )
				.add( $table )
				.prop( 'hidden', true );
			$( '#reference-preview' ).text( '' );
			$rows.find( '.storesuite-bulk-cb' ).prop( 'checked', false );
			$table
				.find( '.storesuite-bulk-select-all' )
				.prop( 'checked', false );
			syncCategoryBulkApply();
			setTimeout( () => {
				$results.attr( 'aria-busy', 'false' );
				$loading.prop( 'hidden', true );
				if ( response === 'fail' ) {
					failedQuery = { search, category };
					$error.prop( 'hidden', false );
					return;
				}
				if ( response === 'empty' ) {
					$empty.prop( 'hidden', false );
					return;
				}
				let matches = 0;
				$rows.each( function () {
					const name = this.dataset.referenceRow;
					const match =
						name.toLowerCase().includes( search ) &&
						( ! category || name === category );
					this.hidden = ! match;
					$( this )
						.find( '.storesuite-bulk-cb' )
						.prop( 'disabled', ! match );
					matches += Number( match );
				} );
				$table.prop( 'hidden', matches === 0 );
				$noMatch.prop( 'hidden', matches > 0 );
				syncCategoryBulkApply();
			}, 650 );
		}

		function readCurrentQuery() {
			const response = $response.val();
			if ( response === 'fail' ) {
				$response.val( 'ready' );
			}
			read(
				{
					search: $search.val().trim().toLowerCase(),
					category: selectedCategory,
				},
				response
			);
		}

		$( '#reference-search' ).on( 'submit', function ( event ) {
			event.preventDefault();
			readCurrentQuery();
		} );
		$( '#reference-retry' ).on( 'click', function () {
			read( failedQuery, 'ready' );
			$search.trigger( 'focus' );
		} );
		$( '#reference-filter' ).on( 'submit reset', function ( event ) {
			event.preventDefault();
			const $category = $( '#reference-category' );
			if ( event.type === 'reset' ) {
				$category.val( '' );
			}
			selectedCategory = $category.val();
			window.StoreSuite.storeSuiteModal.close(
				$( '#storesuite-filter-overlay' )
			);
			readCurrentQuery();
		} );
		$( '[data-reference-preview]' ).on( 'click', function () {
			$( '#reference-preview' ).text( this.dataset.referencePreview );
			$( this )
				.closest( '.storesuite-row-actions' )
				.trigger( 'storesuite:close-row-actions' );
		} );

		const $orderResults = $( '#reference-order-results' );
		const $orderTable = $orderResults.find( 'table' );
		const $orderRows = $orderTable.find( '[data-order-number]' );
		const $orderNoMatch = $( '#reference-order-no-match' );
		const $orderBulkSelect = $( '#reference-order-bulk-action' );
		const $orderBulkApply = $( '#reference-order-bulk-apply' );
		const $orderSelectAll = $( '#cb-select-all-orders' );
		const $orderStatus = $( '#reference-order-status' );

		function syncOrderBulkApply() {
			const checked = $orderTable.find(
				'input[name="bulk_order_ids[]"]:checked:not(:disabled)'
			).length;
			const total = $orderTable.find(
				'input[name="bulk_order_ids[]"]:not(:disabled)'
			).length;
			$orderSelectAll.prop( 'checked', total > 0 && checked === total );
			const hasAction =
				$orderBulkSelect.val() && $orderBulkSelect.val() !== '-1';
			$orderBulkApply.prop( 'disabled', ! ( hasAction && checked > 0 ) );
		}

		$(
			'#reference-order-bulk-action, #cb-select-all-orders, input[name="bulk_order_ids[]"]'
		).on( 'change click', function () {
			setTimeout( syncOrderBulkApply, 0 );
		} );
		syncOrderBulkApply();

		$( '#reference-order-search' ).on( 'submit', function ( event ) {
			event.preventDefault();
			const query = $( '#reference-order-search-input' )
				.val()
				.trim()
				.toLowerCase();
			const criterion = $( '#reference-order-search-filter' ).val();
			let matches = 0;
			$orderRows.each( function () {
				const number = this.dataset.orderNumber.toLowerCase();
				const customer = this.dataset.orderCustomer.toLowerCase();
				const email = this.dataset.orderEmail.toLowerCase();
				let match = ! query;
				if ( query ) {
					if ( criterion === 'order_id' ) {
						match =
							number.includes( query ) ||
							`#${ number }`.includes( query );
					} else if ( criterion === 'customer_email' ) {
						match = email.includes( query );
					} else if ( criterion === 'customers' ) {
						match = customer.includes( query );
					} else {
						match =
							number.includes( query ) ||
							customer.includes( query ) ||
							email.includes( query );
					}
				}
				this.hidden = ! match;
				$( this )
					.find( 'input[name="bulk_order_ids[]"]' )
					.prop( 'checked', false )
					.prop( 'disabled', ! match );
				matches += Number( match );
			} );
			$orderTable.prop( 'hidden', matches === 0 );
			$orderNoMatch.prop( 'hidden', matches > 0 );
			syncOrderBulkApply();
		} );

		$orderBulkApply.on( 'click', function () {
			const nextStatus = $orderBulkSelect.val();
			if ( ! nextStatus || nextStatus === '-1' ) {
				return;
			}
			const isCompleted = nextStatus === 'completed';
			const label = isCompleted ? 'Completed' : 'Processing';
			const badgeClass = isCompleted
				? 'storesuite-badge storesuite-badge-success'
				: 'storesuite-badge storesuite-badge-info';
			let count = 0;
			$orderRows.each( function () {
				const $cb = $( this ).find(
					'input[name="bulk_order_ids[]"]:checked:not(:disabled)'
				);
				if ( ! $cb.length ) {
					return;
				}
				count++;
				$( this )
					.find( '[data-order-status-badge]' )
					.attr( 'class', badgeClass )
					.text( label );
				$cb.prop( 'checked', false );
			} );
			$orderBulkSelect.val( '-1' );
			syncOrderBulkApply();
			$orderStatus.text(
				`Updated ${ count } sample order${
					count === 1 ? '' : 's'
				} to ${ label }.`
			);
		} );

		$( '[data-reference-order-view], [data-reference-order-print]' ).on(
			'click',
			function ( event ) {
				event.preventDefault();
				const orderNumber =
					this.dataset.referenceOrderView ||
					this.dataset.referenceOrderPrint;
				const verb = this.dataset.referenceOrderPrint
					? 'Prepared sample invoice for'
					: 'Viewing sample';
				$orderStatus.text( `${ verb } order #${ orderNumber }.` );
				$( this )
					.closest( '.storesuite-row-actions' )
					.trigger( 'storesuite:close-row-actions' );
			}
		);

		const $form = $( '#reference-category-form' );
		const $name = $( '#reference-category-name' );
		const $description = $( '#reference-category-description' );
		const $saveResponse = $( '#reference-save-response' );
		const $saveError = $( '#reference-save-error' );
		const $saveStatus = $( '#reference-save-status' );
		const $submit = $form.find( '[data-storesuite-form-submit]' );
		let nextFallbackErrorId = 0;

		function createFallbackValidator() {
			const errorKey = 'storesuiteReferenceValidation';

			function describedByIds( $field ) {
				return ( $field.attr( 'aria-describedby' ) || '' )
					.split( /\s+/ )
					.filter( Boolean );
			}

			function clearError( $field ) {
				const state = $field.data( errorKey );
				if ( ! state ) {
					return;
				}
				const ids = describedByIds( $field ).filter(
					( id ) => id !== state.id
				);
				$field
					.removeClass( 'storesuite-field-invalid' )
					.removeAttr( 'aria-invalid' )
					.off( '.storesuiteReferenceValidation' )
					.removeData( errorKey );
				if ( ids.length ) {
					$field.attr( 'aria-describedby', ids.join( ' ' ) );
				} else {
					$field.removeAttr( 'aria-describedby' );
				}
				state.$message.remove();
			}

			function validate( $targetForm, rules = [] ) {
				let valid = true;
				rules.forEach( ( rule ) => {
					const $field = $targetForm.find( rule.selector );
					if ( ! $field.length ) {
						return;
					}
					const value = String( $field.val() || '' ).trim();
					if ( value ) {
						clearError( $field );
						return;
					}
					valid = false;
					clearError( $field );
					const id = `storesuite-field-error-${ ++nextFallbackErrorId }`;
					const $message = $( '<span>', {
						id,
						class: 'storesuite-field-error',
						text: rule.message,
					} ).insertAfter( $field );
					const ids = describedByIds( $field );
					ids.push( id );
					$field
						.addClass( 'storesuite-field-invalid' )
						.attr( 'aria-invalid', 'true' )
						.attr( 'aria-describedby', ids.join( ' ' ) )
						.data( errorKey, { id, $message } )
						.on(
							'input.storesuiteReferenceValidation change.storesuiteReferenceValidation',
							function () {
								if ( String( $field.val() || '' ).trim() ) {
									clearError( $field );
								}
							}
						);
				} );
				return valid;
			}

			function focusFirstError( $targetForm ) {
				const $first = $targetForm
					.find( '.storesuite-field-invalid:visible' )
					.first();
				if ( $first.length ) {
					$first.trigger( 'focus' );
				}
			}

			return { validate, clearError, focusFirstError };
		}

		const validator =
			window.StoreSuiteFormValidation || createFallbackValidator();
		const categoryRules = [
			{
				selector: '#reference-category-name',
				message: 'Please enter a category name.',
			},
		];
		const shortFormRules = [
			{
				selector: '#reference-note',
				message: 'Please enter an internal note.',
			},
		];

		$( '[data-reference-edit], a[href="#reference-form"]' ).on(
			'click',
			function () {
				// Row edits load a new fixture; Add starts with empty fields.
				validator.clearError( $name );
				$name.val( this.dataset.referenceEdit || '' );
				const preview = $( this )
					.closest( 'tr' )
					.find( '[data-reference-preview]' );
				$description.val(
					preview.attr( 'data-reference-preview' ) || ''
				);
				$saveError.prop( 'hidden', true );
				$saveStatus.empty();
				$form.trigger( 'storesuite:form-saved' );
				$( this )
					.closest( '.storesuite-row-actions' )
					.trigger( 'storesuite:close-row-actions' );
				$name.trigger( 'focus' );
			}
		);
		$form.on( 'storesuite:form-discard', function ( event, baseline ) {
			event.preventDefault();
			baseline.forEach( ( field ) => {
				this.elements.namedItem( field.name ).value = field.value;
			} );
			validator.clearError( $name );
			$saveError.prop( 'hidden', true );
			$saveStatus.empty();
		} );
		$form.on( 'submit', function ( event ) {
			event.preventDefault();
			if ( ! validator.validate( $form, categoryRules ) ) {
				validator.focusFirstError( $form );
				return;
			}
			const fail = $saveResponse.val() === 'fail';
			const name = $name.val();
			$saveResponse.val( 'ready' );
			$saveError.prop( 'hidden', true );
			$saveStatus.text( 'Saving sample category…' );
			$submit.prop( 'disabled', true );
			$name.add( $description ).prop( 'readOnly', true );
			setTimeout( () => {
				$submit.prop( 'disabled', false );
				$name.add( $description ).prop( 'readOnly', false );
				$saveError.prop( 'hidden', ! fail );
				$saveStatus.text(
					fail ? '' : `Saved sample category “${ name }”.`
				);
				if ( ! fail ) {
					$form.trigger( 'storesuite:form-saved' );
				}
			}, 650 );
		} );

		const $shortForm = $( '#reference-short-form' );
		const $shortNote = $( '#reference-note' );
		$shortForm.on( 'submit reset', function ( event ) {
			if ( event.type === 'reset' ) {
				validator.clearError( $shortNote );
				$( '#reference-note-status' ).text( '' );
				return;
			}
			event.preventDefault();
			if ( ! validator.validate( $shortForm, shortFormRules ) ) {
				validator.focusFirstError( $shortForm );
				return;
			}
			$( '#reference-note-status' ).text( 'Sample note saved.' );
		} );
	} );
} )( jQuery );
