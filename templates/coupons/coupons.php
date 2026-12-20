<?php
/**
 * StoreSuite coupon List Page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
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
			<div class="storesuite-table-header-part">
				<div class="row align-items-center g-2">
					<?php
					// Without a bulk action there is nothing to select rows for.
					$storesuite_has_bulk_actions = storesuite_current_user_can( 'coupons', 'edit' ) || storesuite_current_user_can( 'coupons', 'delete' );
					$storesuite_can_create      = storesuite_current_user_can( 'coupons', 'create' );
					// Edit, Duplicate and Delete are a row's only actions, so the Actions column goes with them.
					$storesuite_has_row_actions = $storesuite_has_bulk_actions || $storesuite_can_create;
					?>
					<?php if ( $storesuite_has_bulk_actions ) : ?>
					<div class="col-md-auto storesuite-toolbar-bulk">
						<div class="storesuite-form-group d-flex align-items-center storesuite-bulk-product-actions">
							<select name="action" id="bulk-action-selector-coupons" class="storesuite-form-control" form="storesuite-coupon-bulk-actions" aria-label="<?php esc_attr_e( 'Bulk actions', 'storesuite' ); ?>">
								<option value="-1"><?php esc_html_e( 'Bulk actions', 'storesuite' ); ?></option>
								<?php if ( storesuite_current_user_can( 'coupons', 'edit' ) ) : ?>
								<option value="edit"><?php esc_html_e( 'Edit', 'storesuite' ); ?></option>
								<?php endif; ?>
								<?php if ( storesuite_current_user_can( 'coupons', 'delete' ) ) : ?>
								<option value="trash"><?php esc_html_e( 'Move to Trash', 'storesuite' ); ?></option>
								<?php endif; ?>
							</select>
							<button type="submit" id="storesuite-coupon-doaction" class="my-storesuite-button" form="storesuite-coupon-bulk-actions" disabled><?php esc_html_e( 'Apply', 'storesuite' ); ?></button>
						</div>
					</div>
					<?php endif; ?>
					<div class="col storesuite-toolbar-search">
						<form action="" method="get" role="search">
							<?php storesuite_get_template_part( 'shared/list-search-input', '', array( 'label' => __( 'Search Coupon', 'storesuite' ) ) ); ?>
						</form>
					</div>
					<?php if ( storesuite_current_user_can( 'coupons', 'create' ) ) : ?>
					<div class="col-md-auto text-right storesuite-toolbar-add">
						<?php
						storesuite_get_template_part(
							'shared/list-add-button',
							'',
							array(
								'url'   => storesuite_get_navigation_url( 'add-new-coupon' ),
								'label' => __( 'Add Coupon', 'storesuite' ),
							)
						);
						?>
					</div>
					<?php endif; ?>
					<div class="col-auto storesuite-toolbar-columns">
						<?php storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'coupons' ) ); ?>
					</div>
				</div>
			</div>
			<form id="storesuite-coupon-bulk-actions" method="post">
			<div class="storesuite-table-responsive">
				<?php
				$coupon_statuses = apply_filters( 'storesuite_coupon_listing_post_statuses', array( 'publish', 'draft', 'pending', 'private' ) );
				$posts_per_page = apply_filters( 'storesuite_coupons_per_page', 10 );
				$current_page   = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
				$search_by      = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.

				$query = array(
					'posts_per_page' => $posts_per_page,
					'post_type'      => 'shop_coupon',
					'post_status'    => $coupon_statuses,
					'paged'          => $current_page,
					'orderby'        => 'date',
					'order'          => 'DESC',
					's'              => $search_by,
				);

				$coupon_query = new WP_Query( $query );
				if ( $coupon_query->found_posts > 0 ) {
					?>
				<table class="my-storesuite-tbl my-storesuite-coupon-list-table storesuite-list-table">
					<thead>
						<tr>
							<th class="check-column">
								<?php if ( $storesuite_has_bulk_actions ) : ?>
								<label class="my-storesuite-checkbox">
									<input type="checkbox" id="cb-select-all-coupons" class="my-storesuite-checkbox-input" aria-label="<?php esc_attr_e( 'Select all', 'storesuite' ); ?>">
									<span class="my-storesuite-checkbox-back"></span>
									<span class="my-storesuite-tick">
										<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16">
											<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
										</svg>
									</span>
								</label>
								<?php endif; ?>
							</th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'code' ); ?>><?php esc_html_e( 'Code', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'type' ); ?>><?php esc_html_e( 'Type', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'amount' ); ?>><?php esc_html_e( 'Amount', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'description' ); ?>><?php esc_html_e( 'Description', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'usage' ); ?>><?php esc_html_e( 'Usage / Limit', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'expiry' ); ?>><?php esc_html_e( 'Expiry Date', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'coupons', 'status' ); ?>><?php esc_html_e( 'Status', 'storesuite' ); ?></th>
							<?php if ( $storesuite_has_row_actions ) : ?>
							<th class="text-right"><?php esc_html_e( 'Actions', 'storesuite' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php
						while ( $coupon_query->have_posts() ) :
							$coupon_query->the_post();
							$coupon_id = get_the_ID();
							$coupon    = new WC_Coupon( $coupon_id );
							// Each control follows its own Coupons action.
							$storesuite_can_edit   = storesuite_current_user_can( 'coupons', 'edit', $coupon_id );
							$storesuite_can_delete = storesuite_current_user_can( 'coupons', 'delete', $coupon_id );
							?>
							<tr class="single-coupon-item storesuite-list-row">
								<td class="check-column">
									<?php if ( $storesuite_has_bulk_actions ) : ?>
									<label class="my-storesuite-checkbox">
										<input type="checkbox" name="bulk_coupon_ids[]" id="cb-select-<?php echo esc_attr( (string) $coupon_id ); ?>" value="<?php echo esc_attr( (string) $coupon_id ); ?>" class="my-storesuite-checkbox-input" aria-label="<?php esc_attr_e( 'Select item', 'storesuite' ); ?>">
										<span class="my-storesuite-checkbox-back"></span>
										<span class="my-storesuite-tick">
											<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16">
												<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
											</svg>
										</span>
									</label>
									<?php endif; ?>
								</td>
								<td class="tbl-coupon-code" data-title="<?php esc_attr_e( 'Code', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'code' ); ?>>
									<?php if ( $storesuite_can_edit ) : ?>
									<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-coupon' ) . '%s', $coupon_id ) ); ?>"><?php echo esc_html( $coupon->get_code() ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $coupon->get_code() ); ?>
									<?php endif; ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Type', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'type' ); ?>>
									<?php echo esc_html( wc_get_coupon_type( $coupon->get_discount_type() ) ); ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Amount', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'amount' ); ?>>
									<?php
									if ( 'percent' === $coupon->get_discount_type() ) {
										echo esc_html( $coupon->get_amount() ) . '%';
									} else {
										echo wp_kses_post( wc_price( $coupon->get_amount() ) );
									}
									?>
								</td>
								<td data-title="<?php esc_attr_e( 'Description', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'description' ); ?>>
									<?php
									$description = $coupon->get_description();
									if ( $description ) {
										echo esc_html( wp_trim_words( $description, 10, '...' ) );
									} else {
										echo '<span class="no-description">&ndash;</span>';
									}
									?>
								</td>
								<td data-title="<?php esc_attr_e( 'Usage / Limit', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'usage' ); ?>>
									<?php
									$usage_count = $coupon->get_usage_count();
									$usage_limit = $coupon->get_usage_limit();

									printf(
										/* translators: 1: usage count 2: usage limit */
										esc_html__( '%1$s / %2$s', 'storesuite' ),
										esc_html( absint( $usage_count ) ),
										$usage_limit ? esc_html( absint( $usage_limit ) ) : '&infin;'
									);
									?>
								</td>
								<td data-title="<?php esc_attr_e( 'Expiry Date', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'expiry' ); ?>>
									<?php
									$expiry_date = $coupon->get_date_expires();
									if ( $expiry_date ) {
										echo esc_html( $expiry_date->date_i18n( get_option( 'date_format' ) ) );
									} else {
										echo '<span class="no-expiry">&ndash;</span>';
									}
									?>
								</td>
								<td data-title="<?php esc_attr_e( 'Status', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'coupons', 'status' ); ?>>
									<span class="storesuite-badge storesuite-badge-<?php echo esc_attr( storesuite_get_post_status_class( get_post_status( $coupon_id ) ) ); ?>">
										<?php echo esc_html( storesuite_get_post_status( get_post_status( $coupon_id ) ) ); ?>
									</span>
								</td>
								<?php
								$storesuite_render_actions = static function () use ( $coupon_id, $storesuite_can_edit, $storesuite_can_create, $storesuite_can_delete ) {
									?>
									<?php if ( $storesuite_can_edit ) : ?>
									<li>
										<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-coupon' ) . '%s', $coupon_id ) ); ?>" class="dropdown-link"><?php esc_html_e( 'Edit', 'storesuite' ); ?></a>
									</li>
									<?php endif; ?>
									<?php if ( $storesuite_can_create ) : ?>
									<li>
										<button type="button" class="inline-button dropdown-link storesuite-duplicate-item" data-object="coupon" data-id="<?php echo esc_attr( (string) $coupon_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( '_storesuite_duplicate_coupon_' ) ); ?>"><?php esc_html_e( 'Duplicate', 'storesuite' ); ?></button>
									</li>
									<?php endif; ?>
									<?php if ( $storesuite_can_delete ) : ?>
									<li>
										<button type="button" class="inline-button dropdown-link storesuite-delete-coupon" data-coupon-id="<?php echo esc_attr( $coupon_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( '_storesuite_delete_coupon_' ) ); ?>"><?php esc_html_e( 'Delete', 'storesuite' ); ?></button>
									</li>
									<?php endif; ?>
									<?php
								};
							?>
								<?php if ( $storesuite_has_row_actions ) : ?>
								<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
									<?php
									// With only View there is nothing to offer.
									if ( $storesuite_can_edit || $storesuite_can_create || $storesuite_can_delete ) {
										storesuite_get_template_part(
											'shared/row-actions',
											'',
											array(
												'row_key'  => 'coupon-' . $coupon_id,
												'row_label' => $coupon->get_code(),
												'render_actions' => $storesuite_render_actions,
											)
										);
									}
									?>
								</td>
								<?php endif; ?>
							</tr>
							<?php
						endwhile;
						wp_reset_postdata();
						?>
					</tbody>
				</table>
					<?php
					$total_pages = $coupon_query->max_num_pages;

					if ( $total_pages > 1 ) {
						$current_page_num = max( 1, $current_page );
						$total_coupons    = $coupon_query->found_posts;
						storesuite_get_template_part(
							'pagination',
							'',
							array(
								'total_items'  => $total_coupons,
								'total_pages'  => $total_pages,
								'current_page' => $current_page_num,
								'per_page'     => $posts_per_page,
							)
						);
					}
				} else {
					storesuite_get_template_part(
						'not-found',
						'',
						array(
							'title' => esc_html__( 'No coupon found!', 'storesuite' ),
							'desc'  => esc_html__( 'There is nothing to display at the moment. Please try adding a coupon.', 'storesuite' ),
							'icon'  => 'coupons',
						)
					);
				}
				?>
			</div>
			</form>
			<?php storesuite_get_template_part( 'coupons/coupon-bulk-edit-modal' ); ?>
		</main>
		<?php do_action( 'storesuite_dashboard_content_after' ); ?>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
