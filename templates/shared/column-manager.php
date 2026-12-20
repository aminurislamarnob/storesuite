<?php
/**
 * The "Columns" menu in a list's toolbar: shows and hides the list's columns
 * for the current user.
 *
 * @package StoreSuite
 *
 * @var string $list List key (see ListTable\ColumnManager::lists()).
 */

use PluginizeLab\StoreSuite\ListTable\ColumnManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$storesuite_columns = ColumnManager::lists()[ $list ]['columns'] ?? array();
if ( ! $storesuite_columns ) {
	return;
}

$storesuite_hidden  = ColumnManager::hidden( $list );
$storesuite_menu_id = 'storesuite-column-manager-' . $list;
?>
<div class="storesuite-column-manager" data-list="<?php echo esc_attr( $list ); ?>">
	<button type="button" class="my-storesuite-button storesuite-toolbar-menu-toggle storesuite-column-manager-toggle" aria-label="<?php esc_attr_e( 'Columns', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Columns', 'storesuite' ); ?>" aria-controls="<?php echo esc_attr( $storesuite_menu_id ); ?>" aria-expanded="false">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
			<path d="M19,0H5C2.243,0,0,2.243,0,5v14c0,2.757,2.243,5,5,5h14c2.757,0,5-2.243,5-5V5c0-2.757-2.243-5-5-5Zm3,19c0,1.654-1.346,3-3,3h-3V2h3c1.654,0,3,1.346,3,3v14ZM2,19V5c0-1.654,1.346-3,3-3h3V22h-3c-1.654,0-3-1.346-3-3Zm8,3V2h4V22h-4Z"/>
		</svg>
		<span class="storesuite-button-label"><?php esc_html_e( 'Columns', 'storesuite' ); ?></span>
	</button>
	<div class="storesuite-toolbar-menu" id="<?php echo esc_attr( $storesuite_menu_id ); ?>" role="group" aria-label="<?php esc_attr_e( 'Columns to show', 'storesuite' ); ?>" hidden>
		<?php foreach ( $storesuite_columns as $storesuite_key => $storesuite_column ) : ?>
		<label class="storesuite-column-manager-option">
			<span class="my-storesuite-checkbox">
				<input type="checkbox" class="my-storesuite-checkbox-input" autocomplete="off" value="<?php echo esc_attr( $storesuite_key ); ?>" <?php checked( ! in_array( $storesuite_key, $storesuite_hidden, true ) ); ?> <?php disabled( ! empty( $storesuite_column['locked'] ) ); ?>>
				<span class="my-storesuite-checkbox-back"></span>
				<span class="my-storesuite-tick">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
						<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
					</svg>
				</span>
			</span>
			<?php echo esc_html( $storesuite_column['label'] ); ?>
		</label>
		<?php endforeach; ?>
		<button type="button" class="storesuite-column-manager-reset"><?php esc_html_e( 'Show all columns', 'storesuite' ); ?></button>
		<p class="storesuite-column-manager-error" role="alert" hidden><?php esc_html_e( 'Your choice could not be saved. Reload the page and try again.', 'storesuite' ); ?></p>
	</div>
</div>
