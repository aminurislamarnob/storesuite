<?php
/**
 * StoreSuite order List Page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\ListTable\ColumnManager;
use PluginizeLab\StoreSuite\Order\OrderManager;
$orders_obj = new OrderManager();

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
			<?php storesuite_get_template_part( 'orders/order-bulk-notice' ); ?>
			<div class="storesuite-table-header-part storesuite-list-toolbar">
				<div class="row align-items-center g-2">
					<?php
					/**
					 * Filter the order list bulk actions.
					 *
					 * Keys are the submitted action value (e.g. `mark_processing`),
					 * values the human label. An order-status module appends its
					 * own `mark_{slug}` entries here.
					 *
					 * @param array $bulk_actions Action value => label.
					 */
					$storesuite_order_bulk_actions = apply_filters(
						'storesuite_order_bulk_actions',
						array(
							'mark_processing' => __( 'Change status to processing', 'storesuite' ),
							'mark_on-hold'    => __( 'Change status to on-hold', 'storesuite' ),
							'mark_completed'  => __( 'Change status to completed', 'storesuite' ),
							'mark_cancelled'  => __( 'Change status to cancelled', 'storesuite' ),
							'trash'           => __( 'Move to Trash', 'storesuite' ),
							'export'          => __( 'Export', 'storesuite' ),
						)
					);
					// Offer only what the user may do: status changes need edit (plus refund for mark_refunded), the trash needs delete, the export needs export.
					$storesuite_order_bulk_actions = array_filter(
						$storesuite_order_bulk_actions,
						static function ( $storesuite_action_value ) {
							foreach ( \PluginizeLab\StoreSuite\Order\OrderController::bulk_action_needs( $storesuite_action_value ) as $storesuite_need ) {
								if ( ! storesuite_current_user_can( 'orders', $storesuite_need ) ) {
									return false;
								}
							}
							return true;
						},
						ARRAY_FILTER_USE_KEY
					);
					// Without a bulk action there is nothing to select rows for.
					$storesuite_has_bulk_actions = ! empty( $storesuite_order_bulk_actions );
					?>
					<?php if ( $storesuite_has_bulk_actions ) : ?>
					<div class="col-md-auto storesuite-toolbar-bulk">
						<div class="storesuite-form-group d-flex align-items-center storesuite-bulk-order-actions mb-0">
							<select name="action" id="bulk-action-selector-top" class="storesuite-form-control" form="storesuite-order-bulk-actions" aria-label="<?php esc_attr_e( 'Bulk actions', 'storesuite' ); ?>">
								<option value="-1"><?php esc_html_e( 'Bulk actions', 'storesuite' ); ?></option>
								<?php foreach ( $storesuite_order_bulk_actions as $storesuite_action_value => $storesuite_action_label ) : ?>
									<option value="<?php echo esc_attr( $storesuite_action_value ); ?>"<?php echo 'export' === $storesuite_action_value ? ' data-allows-empty-selection' : ''; ?>><?php echo esc_html( $storesuite_action_label ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" id="doaction" class="my-storesuite-button" form="storesuite-order-bulk-actions" disabled><?php esc_html_e( 'Apply', 'storesuite' ); ?></button>
						</div>
					</div>
					<?php endif; ?>
					<div class="col storesuite-toolbar-search">
						<form action="<?php echo esc_url( storesuite_get_navigation_url( 'orders' ) ); ?>" method="get" role="search" class="storesuite-search-form storesuite-order-search-form">
							<?php
							storesuite_get_template_part(
								'shared/list-search-input',
								'',
								array(
									'label' => __( 'Search Order', 'storesuite' ),
									// The form has its own field for where to search.
									'keep'  => array_diff_key( $orders_obj->get_address_values( wp_unslash( $_GET ) ), array_flip( array( 'search_by', 'search-filter' ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list values, sanitized by the method; no state change.
								)
							);
							?>
							<div class="storesuite-order-search-filters">
								<?php
								$options = array(
									'order_id'       => __( 'Order ID', 'storesuite' ),
									'customer_email' => __( 'Customer Email', 'storesuite' ),
									'customers'      => __( 'Customers', 'storesuite' ),
									'products'       => __( 'Products', 'storesuite' ),
									'all'            => __( 'All', 'storesuite' ),
								);

								/**
								 * Filters the search filters available in the order search. Can be used to add new or remove existing filters.
								 * When adding new filters, `woocommerce_hpos_generate_where_for_search_filter` should also be used to generate the WHERE clause for the new filter
								 *
								 * @param $options array List of available filters.
								 */
								$options       = apply_filters( 'woocommerce_hpos_admin_search_filters', $options );
								$saved_setting = get_user_setting( 'wc-search-filter-hpos-admin', 'all' );
								$selected      = isset( $_REQUEST['search-filter'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['search-filter'] ) ) : $saved_setting; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter; no state change.
								if ( $saved_setting !== $selected ) {
									set_user_setting( 'wc-search-filter-hpos-admin', $selected );
								}
								?>
								<select name="search-filter" id="order-search-filter" class="storesuite-form-control" aria-label="<?php esc_attr_e( 'Search By', 'storesuite' ); ?>">
									<?php foreach ( $options as $value => $label ) { ?>
										<option value="<?php echo esc_attr( wp_unslash( sanitize_text_field( $value ) ) ); ?>" <?php selected( $value, sanitize_text_field( wp_unslash( $selected ) ) ); ?>><?php echo esc_html( $label ); ?></option>
									<?php } ?>
								</select>
								<button type="submit" class="my-storesuite-button">
									<?php esc_html_e( 'Search', 'storesuite' ); ?>
								</button>
							</div>
						</form>
					</div>
					<?php // On small screens Add, Export and Filter are beside the page title instead (OrderController::render_title_order_actions()). ?>
					<div class="col-auto align-self-start align-self-md-center text-md-end storesuite-toolbar-actions">
						<div class="row justify-content-end">
							<?php if ( storesuite_current_user_can( 'orders', 'create' ) ) : ?>
							<div class="col-auto storesuite-toolbar-add">
								<?php
								storesuite_get_template_part(
									'shared/list-add-button',
									'',
									array(
										'url'   => storesuite_get_navigation_url( 'add-new-order' ),
										'label' => __( 'Add Order', 'storesuite' ),
									)
								);
								?>
							</div>
							<?php endif; ?>
							<?php if ( storesuite_current_user_can( 'orders', 'export' ) ) : ?>
							<div class="col-auto storesuite-toolbar-add">
								<?php storesuite_get_template_part( 'orders/order-export-button' ); ?>
							</div>
							<?php endif; ?>
							<div class="col-auto">
								<?php storesuite_get_template_part( 'shared/saved-filters', '', array( 'list' => 'orders' ) ); ?>
							</div>
							<div class="col-auto">
								<?php storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'orders' ) ); ?>
							</div>
							<div class="col-auto storesuite-toolbar-add">
								<button type="button" class="my-storesuite-button storesuite-filter-toggle" id="storesuite-order-filter-toggle" aria-label="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" aria-controls="storesuite-order-filter-offcanvas" aria-expanded="false">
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
			<!-- Off-canvas Order Filter -->
			<?php storesuite_get_template_part( 'orders/order-filters-offcanvas' ); ?>
			<?php storesuite_get_template_part( 'orders/order-export-modal' ); ?>
			<form id="storesuite-order-bulk-actions" method="post">
				<?php wp_nonce_field( 'storesuite_order_bulk_action', 'storesuite_bulk_action_nonce' ); ?>
				<?php
				/**
				 * Filters the extra columns of the orders list, shown before the Actions column.
				 *
				 * Each column's cell is rendered by the `storesuite_order_list_column_{$key}` action.
				 *
				 * @param array<string, string> $columns Column key => column label.
				 */
				$extra_columns = (array) apply_filters( 'storesuite_order_list_columns', array() );
				?>
				<div class="storesuite-table-responsive">
				<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table">
					<thead>
						<tr>
							<th class="check-column">
								<?php
								if ( $storesuite_has_bulk_actions ) {
									storesuite_get_template_part(
										'shared/list-bulk-checkbox',
										'',
										array(
											'is_all'   => true,
											'input_id' => 'cb-select-all-orders',
										)
									);
								}
								?>
							</th>
							<th<?php storesuite_list_column_attrs( 'orders', 'order' ); ?>><?php echo esc_html__( 'Order', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'status' ); ?>><?php echo esc_html__( 'Status', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'total' ); ?>><?php echo esc_html__( 'Order Total', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'items' ); ?>><?php echo esc_html__( 'Total Items', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'customer' ); ?>><?php echo esc_html__( 'Customer', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'phone' ); ?>><?php echo esc_html__( 'Billing Phone', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'orders', 'date' ); ?>><?php echo esc_html__( 'Date', 'storesuite' ); ?></th>
							<?php foreach ( $extra_columns as $column_key => $column_label ) : ?>
								<th<?php storesuite_list_column_attrs( 'orders', ColumnManager::added_order_column_key( $column_key ) ); ?>><?php echo esc_html( $column_label ); ?></th>
							<?php endforeach; ?>
							<th class="text-right"><?php echo esc_html__( 'Actions', 'storesuite' ); ?></th>
						</tr>
					</thead>
					<tbody>
							<?php
							$current_page    = ( get_query_var( 'paged' ) ) ? absint( get_query_var( 'paged' ) ) : 1;
							$orders_per_page = apply_filters( 'storesuite_orders_per_page', 10 );

							// Build filters array. Nonce not required: read-only filter parameters; no state change.
							// phpcs:disable WordPress.Security.NonceVerification.Recommended
							$filters = array(
								'search_term'    => isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : '',
								'search_filter'  => isset( $_GET['search-filter'] ) ? sanitize_text_field( wp_unslash( $_GET['search-filter'] ) ) : 'all',
								'order_status'   => isset( $_GET['order_status'] ) ? sanitize_text_field( wp_unslash( $_GET['order_status'] ) ) : '',
								'_customer_user' => isset( $_GET['_customer_user'] ) ? sanitize_text_field( wp_unslash( $_GET['_customer_user'] ) ) : '',
								'order_channel'  => isset( $_GET['order_channel'] ) ? sanitize_text_field( wp_unslash( $_GET['order_channel'] ) ) : '',
								'date_from'      => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
								'date_to'        => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
								'payment_method' => isset( $_GET['payment_method'] ) ? sanitize_text_field( wp_unslash( $_GET['payment_method'] ) ) : '',
								'm'              => isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '',
							);
							// phpcs:enable
							$filters = array_merge( $filters, \PluginizeLab\StoreSuite\Order\OrderItemFilters::get_request_filters() );
							$orders = $orders_obj->get_all_orders( $orders_per_page, $current_page, $filters );

							if ( empty( $orders->orders ) ) {
								echo '<tr id="order-row-not-found"><td colspan="' . esc_attr( 9 + count( $extra_columns ) ) . '">';
								storesuite_get_template_part(
									'not-found',
									'',
									array(
										'title' => esc_html__( 'No order found!', 'storesuite' ),
										'desc'  => esc_html__( 'There is nothing to display at the moment.', 'storesuite' ),
										'icon'  => 'orders',
									)
								);
								echo '</td></tr>';
							} else {
								foreach ( $orders->orders as $order ) { // phpcs:ignore
									?>
								<tr class="storesuite-list-row">
									<td class="check-column">
										<?php if ( $storesuite_has_bulk_actions ) : ?>
										<label class="my-storesuite-checkbox">
											<input type="checkbox" name="bulk_order_ids[]" value="<?php echo esc_attr( $order->get_id() ); ?>" class="my-storesuite-checkbox-input">
											<span class="my-storesuite-checkbox-back"></span>
											<span class="my-storesuite-tick">
												<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16">
													<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"></path>
												</svg>
											</span>
										</label>
										<?php endif; ?>
									</td>
									<td data-title="<?php echo esc_attr__( 'Order', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'order' ); ?>>
										<?php $orders_obj->get_order_number_column_value( $order ); ?>
									</td>
									<td data-title="<?php echo esc_attr__( 'Status', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'status' ); ?>>
										<span class="storesuite-badge storesuite-badge-<?php echo esc_attr( storesuite_get_order_status_class( $order->get_status() ) ); ?>">
											<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
										</span>
									</td>
									<td data-title="<?php echo esc_attr__( 'Total', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'total' ); ?>>
										<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
									</td>
									<td data-title="<?php echo esc_html__( 'Total Items', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'items' ); ?>>
										<?php echo esc_html( $order->get_item_count() ); ?>
									</td>
									<td data-title="<?php echo esc_attr__( 'Customer', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'customer' ); ?>>
										<?php $orders_obj->get_order_customer_column_value( $order ); ?>
									</td>
									<td data-title="<?php echo esc_attr__( 'Billing Phone', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'phone' ); ?>>
										<?php
										if ( $order->get_billing_phone() ) {
											echo esc_html( $order->get_billing_phone() );
										} else {
											echo esc_html__( 'N/A', 'storesuite' );
										}
										?>
									</td>
									<td data-title="<?php echo esc_attr__( 'Date', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'orders', 'date' ); ?>>
										<?php echo wp_kses_post( $orders_obj->get_order_date_column_value( $order ) ); ?>
									</td>
									<?php foreach ( $extra_columns as $column_key => $column_label ) : ?>
										<td data-title="<?php echo esc_attr( $column_label ); ?>"<?php storesuite_list_column_attrs( 'orders', ColumnManager::added_order_column_key( $column_key ) ); ?>>
											<?php
											/**
											 * Fires inside an extra orders list column cell.
											 *
											 * The dynamic part is the column key registered through
											 * the `storesuite_order_list_columns` filter.
											 *
											 * @param WC_Order $order Current order.
											 */
											do_action( 'storesuite_order_list_column_' . $column_key, $order );
											?>
										</td>
									<?php endforeach; ?>
									<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
										<?php
										$storesuite_render_actions = static function () use ( $order ) {
											?>
											<li>
												<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'order-details' ) . '%s', $order->get_id() ) ); ?>" class="dropdown-link"><svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-view"></use></svg><?php esc_html_e( 'View', 'storesuite' ); ?></a>
											</li>
											<?php if ( storesuite_current_user_can( 'orders', 'edit' ) ) : ?>
											<li>
												<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-order' ) . '%s', $order->get_id() ) ); ?>" class="dropdown-link"><svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#storesuite-icon-edit"></use></svg><?php echo esc_html__( 'Edit', 'storesuite' ); ?></a>
											</li>
											<?php endif; ?>
											<?php
											/**
											 * Fires inside an order row's action dropdown.
											 *
											 * Allows plugins to add extra <li> action items (e.g. PDF-invoice
											 * / packing-slip document links).
											 *
											 * @param WC_Order $order Current order.
											 */
											do_action( 'storesuite_order_list_row_actions', $order );
										};

										$storesuite_order_label = sprintf(
											/* translators: %s: Order number. */
											__( 'order #%s', 'storesuite' ),
											$order->get_order_number()
										);
										storesuite_get_template_part(
											'shared/row-actions',
											'',
											array(
												'row_key'        => 'order-' . $order->get_id(),
												'row_label' => $storesuite_order_label,
												'render_actions' => $storesuite_render_actions,
											)
										);
									?>
									</td>
								</tr>
										<?php
								}
							}
							?>
					</tbody>
				</table>
				<?php
				if ( $orders->max_num_pages > 1 ) {
					storesuite_get_template_part(
						'pagination',
						'',
						array(
							'total_items'  => $orders->total,
							'total_pages'  => $orders->max_num_pages,
							'current_page' => $current_page,
							'per_page'     => $orders_per_page,
						)
					);
				}
				?>
				</div>
			</form>
		</main>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
