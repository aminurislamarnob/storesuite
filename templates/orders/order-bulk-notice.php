<?php
/**
 * Orders list: what the last bulk action did.
 *
 * The bulk action handler redirects back to the list with the counts in the
 * address (OrderController::handle_order_bulk_actions()).
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only counts from the bulk action's redirect.
$storesuite_bulk_result = array(
	'updated' => isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0,
	'trashed' => isset( $_GET['trashed'] ) ? absint( $_GET['trashed'] ) : 0,
	'skipped' => isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0,
);
// phpcs:enable WordPress.Security.NonceVerification.Recommended

if ( ! array_filter( $storesuite_bulk_result ) ) {
	return;
}

// The counts belong to this page load only: keep them out of the page links
// built from the current address.
$_SERVER['REQUEST_URI'] = remove_query_arg( array_keys( $storesuite_bulk_result ) );
?>
<div class="storesuite-bulk-edit-feedback storesuite-form-group" role="status">
	<?php if ( $storesuite_bulk_result['updated'] ) : ?>
		<p class="storesuite-bulk-edit-feedback-line storesuite-text-success">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of orders updated */
					_n( '%d order updated.', '%d orders updated.', $storesuite_bulk_result['updated'], 'storesuite' ),
					$storesuite_bulk_result['updated']
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php if ( $storesuite_bulk_result['trashed'] ) : ?>
		<p class="storesuite-bulk-edit-feedback-line storesuite-text-success">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of orders moved to trash */
					_n( '%d order moved to trash.', '%d orders moved to trash.', $storesuite_bulk_result['trashed'], 'storesuite' ),
					$storesuite_bulk_result['trashed']
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php if ( $storesuite_bulk_result['skipped'] ) : ?>
		<p class="storesuite-bulk-edit-feedback-line">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of orders skipped */
					_n( '%d order skipped.', '%d orders skipped.', $storesuite_bulk_result['skipped'], 'storesuite' ),
					$storesuite_bulk_result['skipped']
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php
	/**
	 * Fires at the end of the Orders list's bulk action result notice, where
	 * an extension can print an action button for the result.
	 *
	 * @param array<string, int> $result Number of orders `updated` (status changed), `trashed` and `skipped`.
	 */
	do_action( 'storesuite_order_bulk_notice_actions', $storesuite_bulk_result );
	?>
</div>
