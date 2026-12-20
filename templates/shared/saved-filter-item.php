<?php
/**
 * One saved filter in a list's "Saved filters" menu.
 *
 * @package StoreSuite
 *
 * @var array $item Its `id`, `name`, `url` and `is_active` (see ListTable\SavedFilters::menu_items()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<li class="storesuite-saved-filter" data-saved-filter="<?php echo esc_attr( $item['id'] ); ?>">
	<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['is_active'] ? ' aria-current="true"' : ''; ?>>
		<?php if ( $item['is_active'] ) : ?>
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
			<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
		</svg>
		<?php endif; ?>
		<?php echo esc_html( $item['name'] ); ?>
	</a>
	<?php /* translators: %s: name of a saved filter. */ ?>
	<button type="button" class="storesuite-saved-filter-delete" aria-label="<?php echo esc_attr( sprintf( __( 'Delete saved filter %s', 'storesuite' ), $item['name'] ) ); ?>">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
			<path d="M18,6h0a1,1,0,0,0-1.414,0L12,10.586,7.414,6A1,1,0,0,0,6,6H6a1,1,0,0,0,0,1.414L10.586,12,6,16.586A1,1,0,0,0,6,18h0a1,1,0,0,0,1.414,0L12,13.414,16.586,18A1,1,0,0,0,18,18h0a1,1,0,0,0,0-1.414L13.414,12,18,7.414A1,1,0,0,0,18,6Z"/>
		</svg>
	</button>
</li>
