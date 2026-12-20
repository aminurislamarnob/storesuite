<?php
/**
 * StoreSuite category List Page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\ProductCategory\Categories;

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
					<div class="col-md-auto storesuite-toolbar-bulk">
						<?php storesuite_get_template_part( 'shared/list-bulk-actions', '', array( 'object_type' => 'category' ) ); ?>
					</div>
					<div class="col storesuite-toolbar-search">
						<form action="" method="get" role="search">
							<?php
								storesuite_get_template_part(
									'shared/list-search-input',
									'',
									array(
										'label'    => __( 'Search Category', 'storesuite' ),
										'input_id' => 'search',
									)
								);
								?>
						</form>
					</div>
					<div class="col-md-auto text-right storesuite-toolbar-add">
						<?php do_action( 'storesuite_categories_toolbar_add_button' ); ?>
					</div>
					<div class="col-auto storesuite-toolbar-columns">
						<?php storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'categories' ) ); ?>
					</div>
				</div>
			</div>
			<?php
			$current_page        = ( get_query_var( 'paged' ) ) ? absint( get_query_var( 'paged' ) ) : 1;
			$categories_per_page = apply_filters( 'storesuite_categories_per_page', 15 );
			$search_term         = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.
			$product_categories  = new Categories();
			$categories_data     = $product_categories->get_paginated_categories_with_children( $categories_per_page, $current_page, $search_term );
			?>
			<div class="storesuite-table-responsive">
				<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-list-table">
					<thead>
						<tr>
							<th class="check-column">
								<?php
								storesuite_get_template_part(
									'shared/list-bulk-checkbox',
									'',
									array(
										'is_all'      => true,
										'object_type' => 'category',
									)
								);
								?>
							</th>
							<th width="60"<?php storesuite_list_column_attrs( 'categories', 'image' ); ?>><?php echo esc_html__( 'Image', 'storesuite' ); ?></th>
							<th width="210"<?php storesuite_list_column_attrs( 'categories', 'name' ); ?>><?php echo esc_html__( 'Name', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'categories', 'description' ); ?>><?php echo esc_html__( 'Description', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'categories', 'parent' ); ?>><?php echo esc_html__( 'Parent', 'storesuite' ); ?></th>
							<th width="210"<?php storesuite_list_column_attrs( 'categories', 'slug' ); ?>><?php echo esc_html__( 'Slug', 'storesuite' ); ?></th>
							<th width="70"<?php storesuite_list_column_attrs( 'categories', 'count' ); ?>><?php echo esc_html__( 'Count', 'storesuite' ); ?></th>
							<th class="text-right"><?php echo esc_html__( 'Actions', 'storesuite' ); ?></th>
						</tr>
					</thead>
					<tbody>
							<?php
							if ( empty( $categories_data->categories ) ) {
								echo '<tr id="tag-category-not-found"><td colspan="8">';
								storesuite_get_template_part(
									'not-found',
									'',
									array(
										'title' => esc_html__( 'No category found!', 'storesuite' ),
										'desc'  => esc_html__( 'There is nothing to display at the moment. Please try adding a category.', 'storesuite' ),
										'icon'  => 'categories',
									)
								);
								echo '</td></tr>';
							} else {
								foreach ( $categories_data->categories as $category_item ) {
									$product_category = $category_item['category'];
									$depth            = $category_item['depth'];
									$parent           = $category_item['parent'];
									$dash_prefix      = str_repeat( '&mdash; ', $depth );

									$template_args = array(
										'category'    => $product_category,
										'dash_prefix' => $dash_prefix,
										'parent'      => $parent,
									);
									storesuite_get_template_part( 'categories/category-list-table-row', '', $template_args );
								}
							}
							?>
					</tbody>
				</table>
				<?php
				if ( $categories_data->max_num_pages > 1 ) {
					storesuite_get_template_part(
						'pagination',
						'',
						array(
							'total_items'  => $categories_data->total,
							'total_pages'  => $categories_data->max_num_pages,
							'current_page' => $current_page,
							'per_page'     => $categories_per_page,
						)
					);
				}
				?>
			</div>
			<?php storesuite_get_template_part( 'shared/list-quick-edit-modal' ); ?>
		</main>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>