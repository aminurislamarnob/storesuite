<?php
/**
 * Edit History — the button that undoes one entry, after a confirmation.
 *
 * @package StoreSuite
 *
 * @var array $storesuite_undo The entry's `id`, `object_type`, `summary` and `undo_note`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<button type="button" class="my-storesuite-button my-storesuite-button-light storesuite-history-undo" data-entry-id="<?php echo esc_attr( (string) $storesuite_undo['id'] ); ?>" data-object-type="<?php echo esc_attr( $storesuite_undo['object_type'] ); ?>" data-note="<?php echo esc_attr( $storesuite_undo['undo_note'] ); ?>" aria-label="<?php /* translators: %s: name of a product or other record */ echo esc_attr( sprintf( __( 'Undo the edit of %s', 'storesuite' ), $storesuite_undo['summary'] ) ); ?>"><?php esc_html_e( 'Undo', 'storesuite' ); ?></button>
