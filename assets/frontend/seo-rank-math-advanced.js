/**
 * Advanced tab of the Rank Math SEO card on the StoreSuite product and term forms.
 *
 * Each robots group has a mode select: "Default" inherits Rank Math's robots
 * for the object type, "Custom" reveals the directives saved for this object.
 * An advanced robots value can only be edited while its directive is ticked.
 * The server decides from the posted mode alone, so the form still saves
 * correctly without this script.
 */
( function () {
	/**
	 * Show a robots group's custom choices only while its mode is "Custom".
	 *
	 * @param {HTMLSelectElement} select The group's mode select.
	 */
	function syncMode( select ) {
		const group = select.closest( '[data-rank-math-robots]' );
		const custom =
			group && group.querySelector( '[data-rank-math-robots-custom]' );

		if ( custom ) {
			custom.hidden = 'custom' !== select.value;
		}
	}

	/**
	 * Enable an advanced robots value only while its directive is ticked.
	 *
	 * @param {HTMLInputElement} toggle The directive's checkbox.
	 */
	function syncToggle( toggle ) {
		const row = toggle.closest( '.storesuite-rank-math-adv-robot' );

		if ( ! row ) {
			return;
		}

		row.querySelectorAll( 'input[type="number"], select' ).forEach(
			( input ) => {
				input.disabled = ! toggle.checked;
			}
		);
	}

	document.addEventListener( 'change', ( event ) => {
		const target = event.target;

		if ( target.matches( '[data-rank-math-robots-mode]' ) ) {
			syncMode( target );
		} else if ( target.matches( '[data-rank-math-robot-toggle]' ) ) {
			syncToggle( target );
		}
	} );

	function init() {
		document
			.querySelectorAll( '[data-rank-math-robots-mode]' )
			.forEach( syncMode );
		document
			.querySelectorAll( '[data-rank-math-robot-toggle]' )
			.forEach( syncToggle );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
