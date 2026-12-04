/* global jQuery */
( function ( $ ) {
	'use strict';

	function setupForm( form ) {
		const actions = form.querySelector( '[data-storesuite-dirty-actions]' );
		const submit = form.querySelector( '[data-storesuite-form-submit]' );
		if ( ! actions || ! submit ) {
			return;
		}

		const $form = $( form );
		const save = actions.querySelector( '[data-storesuite-save]' );
		const discard = actions.querySelector( '[data-storesuite-discard]' );
		const $fieldGroups = $form.find( '[data-storesuite-dirty-fields]' );
		const separateFields = form.getAttribute(
			'data-storesuite-dirty-exclude'
		);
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
		// AJAX forms emit this after a successful save and any field updates.
		$form.on( 'storesuite:form-saved', function ( event, field ) {
			if ( field ) {
				// An independent AJAX operation may persist one field, such as order status.
				baseline.forEach( function ( entry ) {
					if ( entry.name === field.name ) {
						entry.value = field.value;
					}
				} );
			} else {
				baseline = fields().serializeArray();
			}
			refresh();
		} );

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
		document
			.querySelectorAll( 'form[data-storesuite-dirty-form]' )
			.forEach( setupForm );
	} );
} )( jQuery );
