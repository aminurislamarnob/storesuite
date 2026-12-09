<?php
/**
 * Shared bulk-select checkbox markup for the StoreSuite list pages.
 *
 * @package StoreSuite
 *
 * @var bool   $is_all      Whether this is the header "select all" checkbox.
 * @var string $value       Row value (term/item ID) for per-row checkboxes.
 * @var string $input_id    Optional checkbox ID.
 * @var string $object_type Optional list type (category|tag|brand|attribute_term): the
 *                          checkbox is left out when the user holds no bulk action on it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Delete is the term lists' only bulk action: without it there is nothing to select rows for.
if ( ! empty( $object_type ) && ! storesuite_current_user_can( \PluginizeLab\StoreSuite\ListTable\ListActions::area_for( $object_type ), 'delete' ) ) {
	return;
}

$storesuite_cb_is_all = ! empty( $is_all );
$storesuite_cb_class  = $storesuite_cb_is_all ? 'storesuite-bulk-select-all' : 'storesuite-bulk-cb';
$storesuite_cb_value  = isset( $value ) ? (string) $value : '';
$storesuite_cb_label  = $storesuite_cb_is_all ? __( 'Select all', 'storesuite' ) : __( 'Select item', 'storesuite' );
?>
<label class="my-storesuite-checkbox">
	<input type="checkbox" class="my-storesuite-checkbox-input <?php echo esc_attr( $storesuite_cb_class ); ?>" aria-label="<?php echo esc_attr( $storesuite_cb_label ); ?>"<?php echo empty( $input_id ) ? '' : ' id="' . esc_attr( $input_id ) . '"'; ?><?php echo $storesuite_cb_is_all ? '' : ' value="' . esc_attr( $storesuite_cb_value ) . '"'; ?>>
	<span class="my-storesuite-checkbox-back"></span>
	<span class="my-storesuite-tick">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
			<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
		</svg>
	</span>
</label>
