<?php
/**
 * Accessible disclosure for a list row's actions.
 *
 * @package StoreSuite
 *
 * @var string   $row_key        Stable key including the row type and identifier.
 * @var string   $row_label      Name or number displayed in the row.
 * @var callable $render_actions Outputs the list items with escaped action markup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$storesuite_panel_id = 'storesuite-row-actions-' . $row_key;
/* translators: %s: Name or number of the list row. */
$storesuite_trigger_label = sprintf( __( 'Actions for %s', 'storesuite' ), $row_label );
?>
<div class="storesuite-dropdown storesuite-row-actions">
	<button type="button" class="storesuite-dropdown-icon storesuite-row-actions-trigger" aria-label="<?php echo esc_attr( $storesuite_trigger_label ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $storesuite_panel_id ); ?>">
		<svg width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-three-dots"></use></svg>
	</button>
	<ul class="storesuite-dropdown-menu" id="<?php echo esc_attr( $storesuite_panel_id ); ?>" hidden>
		<?php $render_actions(); ?>
	</ul>
</div>
