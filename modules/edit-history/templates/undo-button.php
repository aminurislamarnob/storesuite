<?php
/**
 * Edit History — the button that undoes one entry, after a confirmation.
 *
 * @package StoreSuite
 *
 * @var array $storesuite_undo The entry's `id`, `summary` and `undo_question`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<button type="button" class="my-storesuite-button my-storesuite-button-light storesuite-history-undo" data-entry-id="<?php echo esc_attr( (string) $storesuite_undo['id'] ); ?>" data-question="<?php echo esc_attr( $storesuite_undo['undo_question'] ); ?>" aria-label="<?php /* translators: %s: name of a product or other record */ echo esc_attr( sprintf( __( 'Undo the edit of %s', 'storesuite' ), $storesuite_undo['summary'] ) ); ?>"><?php esc_html_e( 'Undo', 'storesuite' ); ?></button>
