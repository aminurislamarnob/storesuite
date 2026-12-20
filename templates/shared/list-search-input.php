<?php
/**
 * Search input for a dashboard list.
 *
 * @package StoreSuite
 *
 * @var string $label    Accessible name and placeholder.
 * @var string $input_id Optional field ID, defaults to search_by.
 * @var array  $keep     Optional filter and sort values of the list's address (key => value) to search within.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$storesuite_search_value = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.
?>
<div class="storesuite-table-search-input">
	<div class="storesuite-table-search-icon">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">
			<path d="M23.707,22.293l-5.969-5.969a10.016,10.016,0,1,0-1.414,1.414l5.969,5.969a1,1,0,0,0,1.414-1.414ZM10,18a8,8,0,1,1,8-8A8.009,8.009,0,0,1,10,18Z"/>
		</svg>
	</div>
	<input type="text" name="search_by" id="<?php echo esc_attr( $input_id ?? 'search_by' ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( $label ); ?>" value="<?php echo esc_attr( $storesuite_search_value ); ?>" />
</div>
<?php foreach ( array_filter( array_map( 'strval', $keep ?? array() ), 'strlen' ) as $storesuite_keep_key => $storesuite_keep_value ) : ?>
<input type="hidden" name="<?php echo esc_attr( $storesuite_keep_key ); ?>" value="<?php echo esc_attr( $storesuite_keep_value ); ?>">
<?php endforeach; ?>
