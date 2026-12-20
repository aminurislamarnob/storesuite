<?php
/**
 * StoreSuite tag List Page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\ProductTag\Tags;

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
						<?php storesuite_get_template_part( 'shared/list-bulk-actions', '', array( 'object_type' => 'tag' ) ); ?>
					</div>
					<div class="col storesuite-toolbar-search">
						<form action="" method="get" role="search">
							<?php storesuite_get_template_part( 'shared/list-search-input', '', array( 'label' => __( 'Search Tag', 'storesuite' ) ) ); ?>
						</form>
					</div>
					<div class="col-md-auto text-right storesuite-toolbar-add">
						<?php do_action( 'storesuite_tags_toolbar_add_button' ); ?>
					</div>
					<div class="col-auto storesuite-toolbar-columns">
						<?php storesuite_get_template_part( 'shared/column-manager', '', array( 'list' => 'tags' ) ); ?>
					</div>
				</div>
			</div>
			<?php
			$current_page  = ( get_query_var( 'paged' ) ) ? absint( get_query_var( 'paged' ) ) : 1;
			$tags_per_page = apply_filters( 'storesuite_tags_per_page', 10 );
			$search_term   = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.
			$product_tags  = new Tags();
			$tags_data     = $product_tags->get_paginated_tags( $tags_per_page, $current_page, $search_term );
			?>
			<div class="storesuite-table-responsive">
				<table class="my-storesuite-tbl my-storesuite-product-list-table my-storesuite-tags-table storesuite-list-table">
					<thead>
						<tr>
							<th class="check-column">
								<?php
								storesuite_get_template_part(
									'shared/list-bulk-checkbox',
									'',
									array(
										'is_all'      => true,
										'object_type' => 'tag',
									)
								);
								?>
							</th>
							<th width="210"<?php storesuite_list_column_attrs( 'tags', 'name' ); ?>><?php echo esc_html__( 'Name', 'storesuite' ); ?></th>
							<th<?php storesuite_list_column_attrs( 'tags', 'description' ); ?>><?php echo esc_html__( 'Description', 'storesuite' ); ?></th>
							<th width="210"<?php storesuite_list_column_attrs( 'tags', 'slug' ); ?>><?php echo esc_html__( 'Slug', 'storesuite' ); ?></th>
							<th width="70"<?php storesuite_list_column_attrs( 'tags', 'count' ); ?>><?php echo esc_html__( 'Count', 'storesuite' ); ?></th>
							<th class="text-right"><?php echo esc_html__( 'Actions', 'storesuite' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						if ( empty( $tags_data->tags ) ) {
							echo '<tr id="tag-row-not-found"><td colspan="6">';
							storesuite_get_template_part(
								'not-found',
								'',
								array(
									'title' => esc_html__( 'No tag found!', 'storesuite' ),
									'desc'  => esc_html__( 'There is nothing to display at the moment. Please try adding a tag.', 'storesuite' ),
									'icon'  => 'tags',
								)
							);
							echo '</td></tr>';
						} else {
							foreach ( $tags_data->tags as $product_tag ) {
								// Each control follows its own Tags action.
								$storesuite_can_edit   = storesuite_current_user_can( 'tags', 'edit', $product_tag->term_id );
								$storesuite_can_delete = storesuite_current_user_can( 'tags', 'delete', $product_tag->term_id );
								?>
						<tr class="storesuite-list-row" id="tag-row-<?php echo esc_attr( $product_tag->term_id ); ?>">
							<td class="check-column">
								<?php
								storesuite_get_template_part(
									'shared/list-bulk-checkbox',
									'',
									array(
										'value'       => $product_tag->term_id,
										'object_type' => 'tag',
									)
								);
								?>
							</td>
							<td data-title="<?php esc_attr_e( 'Name', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'tags', 'name' ); ?>>
								<?php if ( $storesuite_can_edit ) : ?>
								<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-tag' ) . '%s', $product_tag->term_id ) ); ?>"><?php echo esc_html( $product_tag->name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $product_tag->name ); ?>
								<?php endif; ?>
							</td>
							<td data-title="<?php esc_attr_e( 'Description', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'tags', 'description' ); ?>><?php echo esc_html( wp_trim_words( $product_tag->description, '9', '...' ) ); ?></td>
							<td data-title="<?php esc_attr_e( 'Slug', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'tags', 'slug' ); ?>><?php echo esc_html( $product_tag->slug ); ?></td>
							<td data-title="<?php esc_attr_e( 'Count', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'tags', 'count' ); ?>><?php echo esc_html( $product_tag->count ); ?></td>
							<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
								<?php
								$storesuite_render_actions = static function () use ( $product_tag, $storesuite_can_edit, $storesuite_can_delete ) {
									?>
									<li>
										<a href="<?php echo esc_url( get_category_link( $product_tag->term_id ) ); ?>" class="dropdown-link">
											<?php echo esc_html__( 'View', 'storesuite' ); ?>
										</a>
									</li>
									<?php if ( $storesuite_can_edit ) : ?>
									<li>
										<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-tag' ) . '%s', $product_tag->term_id ) ); ?>" class="dropdown-link"><?php echo esc_html__( 'Edit', 'storesuite' ); ?></a>
									</li>
									<?php endif; ?>
									<?php if ( $storesuite_can_edit ) : ?>
									<li>
										<button type="button" class="inline-button dropdown-link storesuite-item-quick-edit" data-object-type="tag" data-id="<?php echo esc_attr( $product_tag->term_id ); ?>"><?php echo esc_html__( 'Quick edit', 'storesuite' ); ?></button>
									</li>
									<?php endif; ?>
									<?php if ( $storesuite_can_delete ) : ?>
									<li>
										<button type="button" class="inline-button dropdown-link storesuite-delete-tag" data-tag-id="<?php echo esc_attr( $product_tag->term_id ); ?>">
											<?php echo esc_html__( 'Delete', 'storesuite' ); ?>
										</button>
									</li>
									<?php endif; ?>
									<?php
								};

								storesuite_get_template_part(
									'shared/row-actions',
									'',
									array(
										'row_key'        => 'tag-' . $product_tag->term_id,
										'row_label'      => $product_tag->name,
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
				if ( $tags_data->max_num_pages > 1 ) {
					storesuite_get_template_part(
						'pagination',
						'',
						array(
							'total_items'  => $tags_data->total,
							'total_pages'  => $tags_data->max_num_pages,
							'current_page' => $current_page,
							'per_page'     => $tags_per_page,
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