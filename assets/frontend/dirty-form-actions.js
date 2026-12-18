/* global jQuery */
( function ( $ ) {
	'use strict';

	function setupForm( form ) {
		const legacyActions = form.querySelector(
			'#storesuite-product-sticky-actions'
		);
		const actions =
			form.querySelector( '[data-storesuite-dirty-actions]' ) ||
			legacyActions;
		const submit = form.querySelector(
			'[data-storesuite-form-submit], #storesuite-product-actions button[type="submit"]'
		);
		if ( ! actions || ! submit ) {
			return;
		}

		const save = actions.querySelector(
			'[data-storesuite-save], .storesuite-sticky-save'
		);
		const discard = actions.querySelector(
			'[data-storesuite-discard], .storesuite-sticky-discard'
		);
		if ( ! save || ! discard ) {
			return;
		}

		// Older Product theme overrides use a submit button and aria-hidden.
		if ( actions === legacyActions ) {
			actions.hidden = true;
			actions.removeAttribute( 'aria-hidden' );
			save.type = 'button';
		}
		const $form = $( form );
		const $fieldGroups = $form.find( '[data-storesuite-dirty-fields]' );
		const separateFields =
			form.getAttribute( 'data-storesuite-dirty-exclude' ) ||
			( legacyActions ? '#storesuite-variations-container' : '' );
		let hasSeparateChanges = false;

		function fields() {
			if ( $fieldGroups.length ) {
				return $fieldGroups.find( ':input' );
			}
			if ( separateFields ) {
				return $( form.elements )
					.filter( ':input' )
					.not( $form.find( separateFields ).find( ':input' ) );
			}
			return $form;
		}

		let baseline = fields().serializeArray();

		function refresh() {
			actions.hidden =
				! hasSeparateChanges &&
				fields().serialize() === $.param( baseline );
		}

		$form.on( 'input change', refresh );
		$form.on( 'storesuite:form-dirty', function ( event, isDirty ) {
			hasSeparateChanges = isDirty;
			refresh();
		} );
		$form.on( 'storesuite:form-snapshot', function () {
			return fields().serializeArray();
		} );
		// AJAX forms emit this after a successful save and any field updates.
		$form.on(
			'storesuite:form-saved',
			function ( event, { field, savedFields } = {} ) {
				if ( field ) {
					// An independent AJAX operation may persist one field, such as order status.
					baseline.forEach( function ( entry ) {
						if ( entry.name === field.name ) {
							entry.value = field.value;
						}
					} );
				} else {
					baseline = savedFields || fields().serializeArray();
				}
				refresh();
			}
		);

		save.addEventListener( 'click', function () {
			// Use the regular submitter, including any click handlers and form validation.
			submit.click();
		} );

		function syncDisabled() {
			save.disabled = submit.disabled;
			discard.disabled = submit.disabled;
		}
		new window.MutationObserver( syncDisabled ).observe( submit, {
			attributes: true,
			attributeFilter: [ 'disabled' ],
		} );
		syncDisabled();

		discard.addEventListener( 'click', function () {
			// Reloading also restores complex controls such as media and dynamic rows.
			const event = $.Event( 'storesuite:form-discard' );
			$form.trigger( event, [ baseline ] );
			if ( ! event.isDefaultPrevented() ) {
				window.location.reload();
				return;
			}
			refresh();
			submit.focus();
		} );

		function monitorEditor( editor ) {
			const field = editor.getElement();
			if ( field.form !== form ) {
				return;
			}
			editor.on( 'input change undo redo', function () {
				field.value = editor.getContent();
				refresh();
			} );
		}

		$( document ).on( 'tinymce-editor-init', function ( event, editor ) {
			monitorEditor( editor );
		} );
		if ( window.tinymce ) {
			window.tinymce.editors.forEach( monitorEditor );
		}
	}

	$( function () {
		// Take each form's starting state once every script's ready handler
		// has run, since some change fields on load (ACF conditional logic
		// disables the hidden fields).
		window.setTimeout( function () {
			document
				.querySelectorAll(
					'form[data-storesuite-dirty-form], form#storesuite-add-product'
				)
				.forEach( setupForm );
		} );
	} );
} )( jQuery );
