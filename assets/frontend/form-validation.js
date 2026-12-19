/* global jQuery */

( function ( $ ) {
	'use strict';

	let nextErrorId = 0;
	const errorKey = 'storesuiteValidationError';
	const changeEvents =
		'input.storesuiteValidation change.storesuiteValidation';

	function descriptionIds( $control ) {
		return ( $control.attr( 'aria-describedby' ) || '' )
			.split( /\s+/ )
			.filter( Boolean );
	}

	function getFocusTarget( $field ) {
		if ( $field.hasClass( 'select2-hidden-accessible' ) ) {
			return $field
				.next( '.select2-container' )
				.find(
					'.select2-search__field, .select2-selection[tabindex="0"]'
				)
				.first();
		}

		return $field;
	}

	function getErrorAnchor( $field ) {
		const $wrapper = $field.closest(
			'.storesuite-coupon-code-wrapper, .storesuite-password-field, .date-time-group'
		);

		if ( $wrapper.length ) {
			return $wrapper;
		}

		const $selectWoo = $field.next( '.select2-container' );
		return $selectWoo.length ? $selectWoo : $field;
	}

	function canFocus( $control ) {
		return (
			$control.is( ':visible' ) &&
			! $control.is( ':disabled' ) &&
			! $control.closest( '[hidden], [inert], [aria-hidden="true"]' )
				.length &&
			$control.css( 'visibility' ) === 'visible'
		);
	}

	function clearError( $field ) {
		const error = $field.data( errorKey );
		if ( ! error ) {
			return;
		}

		error.controls.forEach( function ( control ) {
			const $control = $( control.element );
			const ids = descriptionIds( $control ).filter( function ( id ) {
				return id !== error.message.id;
			} );
			$control
				.removeClass( 'storesuite-field-invalid' )
				.attr( 'aria-invalid', control.invalid ?? null )
				.attr( 'aria-describedby', ids.join( ' ' ) || null );
		} );
		error.message.remove();
		$field.removeData( errorKey ).off( changeEvents );
	}

	function showError( $field, message, $anchor = getErrorAnchor( $field ) ) {
		clearError( $field );

		const id = 'storesuite-field-error-' + ++nextErrorId;
		const $previousErrors = $anchor.nextUntil(
			':not(.storesuite-field-error)'
		);
		const $message = $( '<span>', {
			id,
			class: 'storesuite-field-error',
			text: message,
		} ).insertAfter(
			$previousErrors.length ? $previousErrors.last() : $anchor
		);
		const controls = $field
			.add( getFocusTarget( $field ) )
			.get()
			.map( function ( element ) {
				const $control = $( element );
				const invalid = $control.attr( 'aria-invalid' );
				const ids = descriptionIds( $control );
				ids.push( id );
				$control
					.addClass( 'storesuite-field-invalid' )
					.attr( 'aria-invalid', 'true' )
					.attr( 'aria-describedby', ids.join( ' ' ) );

				return { element, invalid };
			} );
		const error = { controls, message: $message[ 0 ] };
		$field.data( errorKey, error );

		return function () {
			if ( $field.data( errorKey ) === error ) {
				clearError( $field );
			}
		};
	}

	function focusFirstError( $form ) {
		$form.find( '.storesuite-field-invalid' ).each( function () {
			const $target = getFocusTarget( $( this ) );
			if ( ! canFocus( $target ) ) {
				return;
			}

			const target = $target[ 0 ];
			target.focus( { preventScroll: true } );
			if ( target.ownerDocument.activeElement === target ) {
				target.scrollIntoView( { block: 'center', inline: 'nearest' } );
				return false;
			}
		} );
	}

	function getMessage( field, rule ) {
		if ( rule && ! field.validity?.badInput ) {
			const value = $( field ).val();
			if (
				! value?.length ||
				( typeof value === 'string' && ! value.trim() )
			) {
				return rule.message;
			}
		}

		if ( field.willValidate && ! field.validity.valid ) {
			return (
				field.dataset.storesuiteValidationMessage ||
				field.validationMessage
			);
		}

		return '';
	}

	/**
	 * Render all field errors before the caller focuses the first. Product
	 * integrations may add their own errors before focus is moved.
	 *
	 * @param {Object} $form          The jQuery form object.
	 * @param {Array}  requiredFields Required field selectors and messages.
	 * @return {boolean} Whether the form is valid.
	 */
	function validate( $form, requiredFields = [] ) {
		let isValid = true;

		Array.from( $form[ 0 ].elements ).forEach( function ( field ) {
			const $field = $( field );
			const rule = requiredFields.find( function ( required ) {
				return $field.is( required.selector );
			} );
			const message = getMessage( field, rule );
			if (
				! message ||
				$field.is( ':disabled' ) ||
				! canFocus( getFocusTarget( $field ) )
			) {
				clearError( $field );
				return;
			}

			isValid = false;
			showError( $field, message );
			$field.on( changeEvents, function () {
				const currentMessage = getMessage( field, rule );
				if ( currentMessage ) {
					$field.data( errorKey ).message.textContent =
						currentMessage;
				} else {
					clearError( $field );
				}
			} );
		} );

		return isValid;
	}

	window.StoreSuiteFormValidation = {
		validate,
		clearError,
		showError,
		focusFirstError,
	};
} )( jQuery );
