/**
 * Labels for the dashboard's search boxes.
 *
 * WooCommerce's search requests return labels as HTML text, with entities such
 * as "&ndash;". Read them as plain text and escape that, so a label always
 * shows as the text it is and never as markup.
 */
( function () {
	var ESCAPES = {
		'&': '&amp;',
		'<': '&lt;',
		'>': '&gt;',
		'"': '&quot;',
		"'": '&#39;',
		'\\': '&#92;',
		'/': '&#47;',
	};

	var SelectText = {
		/**
		 * The plain text of an HTML label. An inert template never runs scripts
		 * or loads images.
		 *
		 * @param {string} html Label.
		 * @return {string} Text.
		 */
		toText: function ( html ) {
			var template = document.createElement( 'template' );
			template.innerHTML = String( html );
			return template.content.textContent;
		},

		/**
		 * SelectWoo `escapeMarkup` callback.
		 *
		 * @param {*} markup Label, or an element SelectWoo built itself.
		 * @return {*} Escaped label, or the element.
		 */
		escapeMarkup: function ( markup ) {
			if ( typeof markup !== 'string' ) {
				return markup;
			}

			return SelectText.toText( markup ).replace(
				/[&<>"'\/\\]/g,
				function ( character ) {
					return ESCAPES[ character ];
				}
			);
		},

		/**
		 * A table cell holding a chosen product.
		 *
		 * @param {string} id    Product ID.
		 * @param {string} label Product label.
		 * @return {HTMLTableCellElement} The cell.
		 */
		createCell: function ( id, label ) {
			var cell = document.createElement( 'td' );
			cell.setAttribute( 'data-id', id );
			cell.textContent = SelectText.toText( label );
			return cell;
		},
	};

	window.StoreSuiteSelectText = SelectText;
} )();
