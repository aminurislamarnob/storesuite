<?php
/**
 * StoreSuite product List Page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Product\ProductAiSearch;
use PluginizeLab\StoreSuite\Product\Products;

do_action( 'storesuite_dashboard_wrapper_start' );
?>
<div class="my-storesuite-container">
	<aside id="storesuite-dashboard-sidebar" class="my-storesuite-sidebar" role="navigation" aria-label="<?php esc_attr_e( 'Store dashboard navigation', 'storesuite' ); ?>">
		<?php do_action( 'storesuite_dashboard_navigation' ); ?>
	</aside>
	<div class="my-storesuite-wrapper">
		<?php do_action( 'storesuite_dashboard_content_before' ); ?>
		<main class="my-storesuite-page-content">
			<?php do_action( 'storesuite_dashboard_before_main_content' ); ?>
			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin notices from redirect query args.
			$storesuite_bulk_updated = isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0;
			$storesuite_bulk_skipped = isset( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
			$storesuite_bulk_locked       = isset( $_GET['locked'] ) ? absint( $_GET['locked'] ) : 0;
			$storesuite_bulk_trashed      = isset( $_GET['trashed'] ) ? absint( $_GET['trashed'] ) : 0;
			$storesuite_bulk_trash_locked = isset( $_GET['trash_locked'] ) ? absint( $_GET['trash_locked'] ) : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( $storesuite_bulk_updated || $storesuite_bulk_skipped || $storesuite_bulk_locked || $storesuite_bulk_trashed || $storesuite_bulk_trash_locked ) :
				?>
			<div class="storesuite-bulk-edit-feedback storesuite-form-group" role="status">
				<?php if ( $storesuite_bulk_updated > 0 ) : ?>
					<p class="storesuite-bulk-edit-feedback-line storesuite-text-success">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products updated */
								_n( '%d product updated.', '%d products updated.', $storesuite_bulk_updated, 'storesuite' ),
								$storesuite_bulk_updated
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $storesuite_bulk_skipped > 0 ) : ?>
					<p class="storesuite-bulk-edit-feedback-line">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products skipped */
								_n( '%d product was not updated (permission or invalid data).', '%d products were not updated (permission or invalid data).', $storesuite_bulk_skipped, 'storesuite' ),
								$storesuite_bulk_skipped
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $storesuite_bulk_locked > 0 ) : ?>
					<p class="storesuite-bulk-edit-feedback-line">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products locked by another user */
								_n( '%d product not updated, currently being edited by another user.', '%d products not updated, currently being edited by another user.', $storesuite_bulk_locked, 'storesuite' ),
								$storesuite_bulk_locked
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $storesuite_bulk_trashed > 0 ) : ?>
					<p class="storesuite-bulk-edit-feedback-line storesuite-text-success">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products moved to trash */
								_n( '%d product moved to trash.', '%d products moved to trash.', $storesuite_bulk_trashed, 'storesuite' ),
								$storesuite_bulk_trashed
							)
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( $storesuite_bulk_trash_locked > 0 ) : ?>
					<p class="storesuite-bulk-edit-feedback-line">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of products not trashed because another user holds the edit lock */
								_n( '%d product was not moved to trash (another user is editing it).', '%d products were not moved to trash (another user is editing them).', $storesuite_bulk_trash_locked, 'storesuite' ),
								$storesuite_bulk_trash_locked
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
				<?php
			endif;
			?>
			<?php
			$storesuite_can_edit_products   = storesuite_current_user_can( 'products', 'edit' );
			$storesuite_can_delete_products = storesuite_current_user_can( 'products', 'delete' );
			$storesuite_can_export_products = storesuite_current_user_can( 'products', 'export' );
			$storesuite_has_product_bulk    = $storesuite_can_edit_products || $storesuite_can_delete_products || $storesuite_can_export_products;
			?>
			<?php
			if ( ProductAiSearch::is_available() ) {
				storesuite_get_template_part( 'products/ai-search' );
			}
			?>
			<div class="storesuite-table-header-part storesuite-list-toolbar">
				<div class="row align-items-center g-2">
					<?php if ( $storesuite_has_product_bulk ) : ?>
					<div class="col-md-auto storesuite-toolbar-bulk">
						<div class="storesuite-form-group d-flex align-items-center storesuite-bulk-product-actions">
							<select name="action" id="bulk-action-selector-products" class="storesuite-form-control" form="storesuite-product-bulk-actions" aria-label="<?php esc_attr_e( 'Bulk actions', 'storesuite' ); ?>">
								<option value="-1"><?php esc_html_e( 'Bulk actions', 'storesuite' ); ?></option>
								<?php if ( $storesuite_can_edit_products ) : ?>
									<option value="edit"><?php esc_html_e( 'Edit', 'storesuite' ); ?></option>
								<?php endif; ?>
								<?php if ( $storesuite_can_delete_products ) : ?>
									<option value="trash"><?php esc_html_e( 'Move to Trash', 'storesuite' ); ?></option>
								<?php endif; ?>
								<?php if ( $storesuite_can_export_products ) : ?>
									<option value="export" data-allows-empty-selection><?php esc_html_e( 'Export', 'storesuite' ); ?></option>
								<?php endif; ?>
							</select>
							<button type="submit" id="storesuite-product-doaction" class="my-storesuite-button" form="storesuite-product-bulk-actions" disabled><?php esc_html_e( 'Apply', 'storesuite' ); ?></button>
						</div>
					</div>
					<?php endif; ?>
					<div class="col-md storesuite-toolbar-search">
						<form action="<?php echo esc_url( storesuite_get_navigation_url( 'products' ) ); ?>" method="get" role="search" class="storesuite-search-form">
							<?php
							storesuite_get_template_part(
								'shared/list-search-input',
								'',
								array(
									'label' => __( 'Search Product', 'storesuite' ),
									'keep'  => array_diff_key( Products::get_address_values( wp_unslash( $_GET ) ), array( 'search_by' => '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list values, sanitized by the method; no state change.
								)
							);
							?>
						</form>
					</div>
					<div class="col-md-auto text-md-end storesuite-toolbar-actions">
						<div class="row justify-content-end">
							<?php if ( storesuite_current_user_can( 'products', 'create' ) ) : ?>
							<div class="col-auto storesuite-toolbar-add">
								<?php
								storesuite_get_template_part(
									'shared/list-add-button',
									'',
									array(
										'url'   => storesuite_get_navigation_url( 'add-new-product' ),
										'label' => __( 'Add Product', 'storesuite' ),
									)
								);
								?>
							</div>
							<?php endif; ?>
							<?php if ( storesuite_current_user_can( 'products', 'create' ) ) : ?>
							<div class="col-auto">
								<a href="<?php echo esc_url( storesuite_get_navigation_url( 'import-products' ) ); ?>" class="my-storesuite-button storesuite-import-link" aria-label="<?php esc_attr_e( 'Import', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Import', 'storesuite' ); ?>">
									<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
										<path d="m19.95,5.536l-3.485-3.485c-1.322-1.322-3.08-2.05-4.95-2.05h-4.515C4.243,0,2,2.243,2,5v14c0,2.757,2.243,5,5,5h10c2.757,0,5-2.243,5-5v-8.515c0-1.87-.728-3.627-2.05-4.95Zm-1.414,1.414c.318.318.587.671.805,1.05h-4.341c-.551,0-1-.449-1-1V2.659c.379.218.733.487,1.05.805l3.485,3.485Zm1.464,12.05c0,1.654-1.346,3-3,3H7c-1.654,0-3-1.346-3-3V5c0-1.654,1.346-3,3-3h4.515c.163,0,.325.008.485.023v4.977c0,1.654,1.346,3,3,3h4.977c.015.16.023.322.023.485v8.515Zm-4.293-4.519c.391.391.391,1.023,0,1.414-.195.195-.451.293-.707.293s-.512-.098-.707-.293l-1.293-1.293v4.398c0,.552-.448,1-1,1s-1-.448-1-1v-4.398l-1.293,1.293c-.391.391-1.023.391-1.414,0s-.391-1.023,0-1.414l1.614-1.614c1.154-1.154,3.032-1.154,4.187,0l1.614,1.614Z"/>
									</svg>
									<span class="storesuite-button-label"><?php esc_html_e( 'Import', 'storesuite' ); ?></span>
								</a>
							</div>
							<?php endif; ?>
							<?php if ( $storesuite_can_export_products ) : ?>
							<div class="col-auto">
									<button type="button" class="my-storesuite-button storesuite-export-toggle" id="storesuite-export-toggle" aria-label="<?php esc_attr_e( 'Export', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Export', 'storesuite' ); ?>" aria-controls="storesuite-product-export-modal" aria-expanded="false">
									<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false">
										<path d="m19.949,5.536l-3.484-3.486c-1.323-1.322-3.081-2.05-4.95-2.05h-4.515C4.243,0,2,2.243,2,5v14c0,2.757,2.243,5,5,5h10c2.757,0,5-2.243,5-5v-8.515c0-1.871-.729-3.628-2.051-4.95Zm-1.414,1.415c.318.317.587.67.805,1.05h-4.341c-.552,0-1-.449-1-1V2.659c.38.218.733.487,1.051.805l3.484,3.486Zm1.465,12.05c0,1.654-1.346,3-3,3H7c-1.654,0-3-1.346-3-3V5c0-1.654,1.346-3,3-3h4.515c.163,0,.325.008.485.023v4.977c0,1.654,1.346,3,3,3h4.977c.015.16.023.322.023.485v8.515Zm-4.293-2.895c.391.39.391,1.023,0,1.414l-1.613,1.614c-.577.577-1.336.866-2.094.866s-1.517-.289-2.094-.866l-1.613-1.614c-.391-.391-.391-1.024,0-1.414.391-.391,1.023-.391,1.414,0l1.293,1.293v-4.398c0-.552.447-1,1-1s1,.448,1,1v4.398l1.293-1.293c.391-.391,1.023-.391,1.414,0Z"/>
									</svg>
									<span class="storesuite-button-label"><?php esc_html_e( 'Export', 'storesuite' ); ?></span>
								</button>
							</div>
							<?php endif; ?>
							<div class="col-auto">
								<?php storesuite_get_template_part( 'shared/saved-filters', '', array( 'list' => 'products' ) ); ?>
							</div>
							<div class="col-auto">
								<?php storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'products' ) ); ?>
							</div>
							<div class="col-auto">
								<button type="button" class="my-storesuite-button storesuite-filter-toggle" id="storesuite-filter-toggle" aria-label="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" aria-controls="storesuite-filter-offcanvas" aria-expanded="false">
									<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
										<path d="M1.5 1.5A.5.5 0 0 1 2 1h12a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.128.334L10 8.692V13.5a.5.5 0 0 1-.342.474l-3 1A.5.5 0 0 1 6 14.5V8.692L1.628 3.834A.5.5 0 0 1 1.5 3.5zm1 .5v1.308l4.372 4.858A.5.5 0 0 1 7 8.5v5.306l2-.666V8.5a.5.5 0 0 1 .128-.334L13.5 3.308V2z"/>
									</svg>
									<span class="storesuite-button-label"><?php esc_html_e( 'Filter', 'storesuite' ); ?></span>
								</button>
							</div>
						</div>
					</div>
				</div>
			</div>
			<!-- Off-canvas Filter -->
			<?php storesuite_get_template_part( 'products/product-filters-offcanvas' ); ?>
			<form id="storesuite-product-bulk-actions" method="post">
				<?php wp_nonce_field( 'storesuite_product_bulk', 'storesuite_product_bulk_nonce' ); ?>
				<div class="storesuite-table-responsive">
				<?php
				$current_page = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
				$search_term  = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.

				$filters       = Products::get_filters_from_address( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only filter values, sanitized by the method; no state change.
				$products_obj  = new Products();
				$products_data = $products_obj->get_paginated_products( $current_page, $search_term, $filters );
				$product_query = $products_data->products;

				// For a column heading: `aria-sort` on the cell while the list is sorted by it, and the link that sorts by it.
				$storesuite_aria_sort = static function ( $column ) use ( $filters ) {
					if ( $filters['orderby'] === $column ) {
						echo ' aria-sort="' . esc_attr( 'desc' === $filters['order'] ? 'descending' : 'ascending' ) . '"';
					}
				};
				$storesuite_sort_link = static function ( $column, $label ) use ( $filters ) {
					storesuite_get_template_part(
						'shared/list-sort-link',
						'',
						array(
							'label'     => $label,
							'column'    => $column,
							'direction' => $filters['orderby'] === $column ? $filters['order'] : '',
						)
					);
				};

				if ( $product_query->found_posts > 0 ) {
					?>
				<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table">
					<thead>
						<tr>
							<?php if ( $storesuite_has_product_bulk ) : ?>
							<th class="check-column">
								<label class="my-storesuite-checkbox">
									<input type="checkbox" id="cb-select-all-products" class="my-storesuite-checkbox-input" aria-label="<?php esc_attr_e( 'Select all', 'storesuite' ); ?>">
									<span class="my-storesuite-checkbox-back"></span>
									<span class="my-storesuite-tick">
										<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16">
											<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
										</svg>
									</span>
								</label>
							</th>
							<?php endif; ?>
							<th<?php storesuite_list_column_attrs( 'products', 'image' ); ?>><?php esc_html_e( 'Image', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'name' ); ?><?php $storesuite_aria_sort( 'title' ); ?>><?php $storesuite_sort_link( 'title', __( 'Name', 'storesuite' ) ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'category' ); ?>><?php esc_html_e( 'Category', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'status' ); ?>><?php esc_html_e( 'Status', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'sku' ); ?><?php $storesuite_aria_sort( 'sku' ); ?>><?php $storesuite_sort_link( 'sku', __( 'SKU', 'storesuite' ) ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'stock' ); ?><?php $storesuite_aria_sort( 'stock' ); ?>><?php $storesuite_sort_link( 'stock', __( 'Stock', 'storesuite' ) ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'price' ); ?><?php $storesuite_aria_sort( 'price' ); ?>><?php $storesuite_sort_link( 'price', __( 'Price', 'storesuite' ) ); ?></th>
							<th<?php storesuite_list_column_attrs( 'products', 'type' ); ?>><?php esc_html_e( 'Type', 'storesuite' ); ?></th>
							<th class="text-right"><?php esc_html_e( 'Actions', 'storesuite' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						while ( $product_query->have_posts() ) :
							$product_query->the_post();
							$product_id = get_the_ID();
							$product    = wc_get_product( $product_id );
							if ( ! $product ) {
								continue;
							}
							storesuite_get_template_part(
								'products/product-list-table-row',
								'',
								array(
									'product_id' => $product_id,
									'product'    => $product,
								)
							);
						endwhile;
						wp_reset_postdata();
						?>
					</tbody>
				</table>
					<?php
					$total_pages = $product_query->max_num_pages;

					if ( $total_pages > 1 ) {
						$current_page_num = max( 1, $current_page );
						$total_products   = $product_query->found_posts;
						storesuite_get_template_part(
							'pagination',
							'',
							array(
								'total_items'  => $total_products,
								'total_pages'  => $total_pages,
								'current_page' => $current_page_num,
								'per_page'     => $products_data->per_page,
							)
						);
					}
				} else {
					$has_filters = '' !== $search_term || array_filter( array_diff_key( $filters, array_flip( array( 'orderby', 'order' ) ) ), 'strlen' ); // A maximum price of 0 is a filter, a sort is not.
					storesuite_get_template_part(
						'not-found',
						'',
						array(
							'title' => $has_filters ? __( 'No matching products.', 'storesuite' ) : __( 'No products yet.', 'storesuite' ),
							'desc'  => $has_filters ? __( 'Try a different search or change the filters.', 'storesuite' ) : __( 'Add a product to see it here.', 'storesuite' ),
							'icon'  => 'products',
						)
					);
				}
				?>
				</div>
			</form>
			<?php if ( $storesuite_can_edit_products ) : ?>
				<?php storesuite_get_template_part( 'products/product-bulk-edit-modal' ); ?>
				<?php storesuite_get_template_part( 'products/product-quick-edit-modal' ); ?>
			<?php endif; ?>
			<?php if ( $storesuite_can_export_products ) : ?>
				<?php storesuite_get_template_part( 'products/product-export-modal' ); ?>
			<?php endif; ?>
		</main>
		<?php do_action( 'storesuite_dashboard_content_after' ); ?>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
