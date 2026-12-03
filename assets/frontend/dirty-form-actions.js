( function ( $ ) {
	'use strict';

	function setupForm( form ) {
		var $form = $( form );
		var actions = form.querySelector( '[data-storesuite-dirty-actions]' );
		var submit = form.querySelector( '[data-storesuite-form-submit]' );
		if ( ! actions || ! submit ) {
			return;
		}

		var save = actions.querySelector( '[data-storesuite-save]' );
		var discard = actions.querySelector( '[data-storesuite-discard]' );
		var baseline = $form.serialize();

		function refresh() {
			actions.hidden = $form.serialize() === baseline;
		}

		$form.on( 'input change', refresh );
		// AJAX forms emit this after a successful save and any field updates.
		$form.on( 'storesuite:form-saved', function () {
			baseline = $form.serialize();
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
		new MutationObserver( syncDisabled ).observe( submit, {
			attributes: true,
			attributeFilter: [ 'disabled' ],
		} );
		syncDisabled();

		discard.addEventListener( 'click', function () {
			// Reloading also restores complex controls such as media and dynamic rows.
			var event = $.Event( 'storesuite:form-discard' );
			$form.trigger( event );
			if ( ! event.isDefaultPrevented() ) {
				window.location.reload();
			}
		} );

		function monitorEditor( editor ) {
			var field = editor.getElement();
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
