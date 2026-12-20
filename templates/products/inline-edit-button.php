<?php
/**
 * The button that opens one cell of the Products list for editing in place.
 * Clicking anywhere in the cell that holds it does the same.
 *
 * @package StoreSuite
 *
 * @var int    $product_id Product ID.
 * @var string $field      Field key (see Product\ProductInlineEdit).
 * @var mixed  $value      The value the editor starts from.
 * @var string $label      What the button does, naming the product.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<button type="button" class="storesuite-inline-edit-button" aria-label="<?php echo esc_attr( $label ); ?>" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>" data-inline-field="<?php echo esc_attr( $field ); ?>" data-inline-value="<?php echo esc_attr( wp_json_encode( $value ) ); ?>">
	<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
		<path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/>
	</svg>
</button>
