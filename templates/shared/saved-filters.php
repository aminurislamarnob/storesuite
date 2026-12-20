<?php
/**
 * The "Saved filters" menu in a list's toolbar: the current user's saved
 * filters for the list, and a form that saves the values active now.
 *
 * @package StoreSuite
 *
 * @var string $list List key (see ListTable\SavedFilters::lists()).
 */

use PluginizeLab\StoreSuite\ListTable\SavedFilters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( SavedFilters::lists()[ $list ] ) ) {
	return;
}

$storesuite_active  = SavedFilters::active_values( $list, wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list values, sanitized by the list; no state change.
$storesuite_items   = SavedFilters::menu_items( $list, $storesuite_active );
$storesuite_menu_id = 'storesuite-saved-filters-' . $list;
?>
<div class="storesuite-saved-filters" data-list="<?php echo esc_attr( $list ); ?>">
	<button type="button" class="my-storesuite-button storesuite-toolbar-menu-toggle" aria-label="<?php esc_attr_e( 'Saved filters', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Saved filters', 'storesuite' ); ?>" aria-controls="<?php echo esc_attr( $storesuite_menu_id ); ?>" aria-expanded="false">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
			<path d="M2 2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v13.5a.5.5 0 0 1-.777.416L8 13.101l-5.223 2.815A.5.5 0 0 1 2 15.5zm2-1a1 1 0 0 0-1 1v12.566l4.723-2.482a.5.5 0 0 1 .554 0L13 14.566V2a1 1 0 0 0-1-1z"/>
		</svg>
		<span class="storesuite-button-label"><?php esc_html_e( 'Saved filters', 'storesuite' ); ?></span>
	</button>
	<div class="storesuite-toolbar-menu storesuite-saved-filters-menu" id="<?php echo esc_attr( $storesuite_menu_id ); ?>" role="group" aria-label="<?php esc_attr_e( 'Saved filters', 'storesuite' ); ?>" hidden>
		<ul class="storesuite-saved-filters-list">
			<?php
			foreach ( $storesuite_items as $storesuite_item ) {
				storesuite_get_template_part( 'shared/saved-filter-item', '', array( 'item' => $storesuite_item ) );
			}
			?>
		</ul>
		<p class="storesuite-saved-filters-empty" <?php echo $storesuite_items ? 'hidden' : ''; ?>><?php esc_html_e( 'No saved filters yet. Filter, search or sort the list, then save it here under a name.', 'storesuite' ); ?></p>
		<?php if ( $storesuite_active ) : ?>
		<form class="storesuite-saved-filters-form">
			<label for="<?php echo esc_attr( $storesuite_menu_id . '-name' ); ?>"><?php esc_html_e( 'Name', 'storesuite' ); ?></label>
			<input type="text" class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_menu_id . '-name' ); ?>" name="name" maxlength="60" autocomplete="off" required>
			<?php foreach ( $storesuite_active as $storesuite_key => $storesuite_value ) : ?>
			<input type="hidden" name="filters[<?php echo esc_attr( $storesuite_key ); ?>]" value="<?php echo esc_attr( $storesuite_value ); ?>">
			<?php endforeach; ?>
			<button type="submit" class="my-storesuite-button"><?php esc_html_e( 'Save current filters', 'storesuite' ); ?></button>
		</form>
		<?php endif; ?>
		<p class="storesuite-saved-filters-error" role="alert" hidden></p>
	</div>
</div>
