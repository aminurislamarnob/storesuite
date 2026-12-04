<?php
/**
 * Product List Filters - Off-Canvas
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get current filter values.
// phpcs:disable WordPress.Security.NonceVerification.Recommended --  Nonce not required: read-only filter parameters; no state change.
$current_category = isset( $_GET['product_cat'] ) ? absint( $_GET['product_cat'] ) : '';
$current_type     = isset( $_GET['product_type'] ) ? sanitize_text_field( wp_unslash( $_GET['product_type'] ) ) : '';
$current_stock    = isset( $_GET['stock_status'] ) ? sanitize_text_field( wp_unslash( $_GET['stock_status'] ) ) : '';
$current_brand    = isset( $_GET['product_brand'] ) ? absint( $_GET['product_brand'] ) : '';
$current_search   = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : '';
// phpcs:enable

storesuite_get_template_part(
	'shared/filter-drawer',
	'',
	array(
		'id_prefix'     => 'storesuite-filter',
		'title'         => __( 'Filters', 'storesuite' ),
		'apply_label'   => __( 'Filter Products', 'storesuite' ),
		'reset_url'     => '?',
		'render_fields' => static function () use ( $current_category, $current_type, $current_stock, $current_brand, $current_search ) {
			?>
			<?php if ( '' !== $current_search ) : ?>
				<input type="hidden" name="search_by" value="<?php echo esc_attr( $current_search ); ?>">
			<?php endif; ?>

			<!-- Filter by Category -->
			<div class="storesuite-form-group">
				<label for="storesuite-filter-category"><?php esc_html_e( 'Filter by category', 'storesuite' ); ?></label>
				<select name="product_cat" id="storesuite-filter-category" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Categories', 'storesuite' ); ?></option>
					<?php
					$categories = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => true,
							'orderby'    => 'name',
							'order'      => 'ASC',
						)
					);
					if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) {
						foreach ( $categories as $category ) {
							printf(
								'<option value="%s" %s>%s (%d)</option>',
								esc_attr( $category->term_id ),
								selected( $current_category, $category->term_id, false ),
								esc_html( $category->name ),
								absint( $category->count )
							);
						}
					}
					?>
				</select>
			</div>

			<!-- Filter by Product Type -->
			<div class="storesuite-form-group">
				<label for="storesuite-filter-type"><?php esc_html_e( 'Filter by product type', 'storesuite' ); ?></label>
				<select name="product_type" id="storesuite-filter-type" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Types', 'storesuite' ); ?></option>
					<?php
					$product_types = wc_get_product_types();
					foreach ( $product_types as $type_key => $type_label ) {
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $type_key ),
							selected( $current_type, $type_key, false ),
							esc_html( $type_label )
						);
					}
					?>
				</select>
			</div>

			<!-- Filter by Stock Status -->
			<div class="storesuite-form-group">
				<label for="storesuite-filter-stock"><?php esc_html_e( 'Filter by stock status', 'storesuite' ); ?></label>
				<select name="stock_status" id="storesuite-filter-stock" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Stock Status', 'storesuite' ); ?></option>
					<?php
					$stock_statuses = wc_get_product_stock_status_options();
					foreach ( $stock_statuses as $status_key => $status_label ) {
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $status_key ),
							selected( $current_stock, $status_key, false ),
							esc_html( $status_label )
						);
					}
					?>
				</select>
			</div>

			<!-- Filter by Brand -->
			<div class="storesuite-form-group">
				<label for="storesuite-filter-brand"><?php esc_html_e( 'Filter by brand', 'storesuite' ); ?></label>
				<select name="product_brand" id="storesuite-filter-brand" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Brands', 'storesuite' ); ?></option>
					<?php
					$brands = get_terms(
						array(
							'taxonomy'   => 'product_brand',
							'hide_empty' => true,
							'orderby'    => 'name',
							'order'      => 'ASC',
						)
					);
					if ( ! empty( $brands ) && ! is_wp_error( $brands ) ) {
						foreach ( $brands as $brand ) {
							printf(
								'<option value="%s" %s>%s (%d)</option>',
								esc_attr( $brand->term_id ),
								selected( $current_brand, $brand->term_id, false ),
								esc_html( $brand->name ),
								absint( $brand->count )
							);
						}
					}
					?>
				</select>
			</div>
			<?php
		},
	)
);
