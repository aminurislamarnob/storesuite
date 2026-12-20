<?php
/**
 * Product List Filters - Off-Canvas
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Product\ProductManager;
use PluginizeLab\StoreSuite\Product\Products;

// Get current filter values.
// phpcs:disable WordPress.Security.NonceVerification.Recommended --  Nonce not required: read-only filter parameters; no state change.
$current_filters = Products::get_filters_from_address( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by the method.
$current_search  = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : '';
// phpcs:enable

storesuite_get_template_part(
	'shared/filter-drawer',
	'',
	array(
		'id_prefix'     => 'storesuite-filter',
		'title'         => __( 'Filters', 'storesuite' ),
		'apply_label'   => __( 'Filter Products', 'storesuite' ),
		'reset_url'     => storesuite_get_navigation_url( 'products' ),
		'render_fields' => static function () use ( $current_filters, $current_search ) {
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
								selected( $current_filters['category'], $category->term_id, false ),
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
							selected( $current_filters['product_type'], $type_key, false ),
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
							selected( $current_filters['stock_status'], $status_key, false ),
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
								selected( $current_filters['brand'], $brand->term_id, false ),
								esc_html( $brand->name ),
								absint( $brand->count )
							);
						}
					}
					?>
				</select>
			</div>

			<!-- Filter by Product Status -->
			<div class="storesuite-form-group">
				<label for="storesuite-filter-status"><?php esc_html_e( 'Filter by status', 'storesuite' ); ?></label>
				<select name="post_status" id="storesuite-filter-status" class="storesuite-form-control">
					<option value=""><?php esc_html_e( 'All Statuses', 'storesuite' ); ?></option>
					<?php
					foreach ( ProductManager::ALLOWED_STATUSES as $product_status ) {
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $product_status ),
							selected( $current_filters['status'], $product_status, false ),
							esc_html( storesuite_get_post_status( $product_status ) )
						);
					}
					?>
				</select>
			</div>

			<!-- Filter by Creation Date -->
			<div class="row g-2 align-items-end">
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-date-from"><?php esc_html_e( 'Created from', 'storesuite' ); ?></label>
					<input type="date" name="date_from" id="storesuite-filter-date-from" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['date_from'] ); ?>">
				</div>
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-date-to"><?php esc_html_e( 'Created to', 'storesuite' ); ?></label>
					<input type="date" name="date_to" id="storesuite-filter-date-to" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['date_to'] ); ?>">
				</div>
			</div>

			<!-- Filter by Price -->
			<div class="row g-2 align-items-end">
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-price-min"><?php /* translators: %s: currency symbol */ printf( esc_html__( 'Minimum price (%s)', 'storesuite' ), esc_html( get_woocommerce_currency_symbol() ) ); ?></label>
					<input type="number" min="0" step="any" name="price_min" id="storesuite-filter-price-min" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['price_min'] ); ?>">
				</div>
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-price-max"><?php /* translators: %s: currency symbol */ printf( esc_html__( 'Maximum price (%s)', 'storesuite' ), esc_html( get_woocommerce_currency_symbol() ) ); ?></label>
					<input type="number" min="0" step="any" name="price_max" id="storesuite-filter-price-max" class="storesuite-form-control" value="<?php echo esc_attr( $current_filters['price_max'] ); ?>">
				</div>
			</div>

			<!-- Sort -->
			<div class="row g-2 align-items-end">
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-orderby"><?php esc_html_e( 'Sort by', 'storesuite' ); ?></label>
					<select name="orderby" id="storesuite-filter-orderby" class="storesuite-form-control">
						<option value=""><?php esc_html_e( 'Default order', 'storesuite' ); ?></option>
						<?php
						$sort_columns = array(
							'title' => __( 'Name', 'storesuite' ),
							'date'  => __( 'Date created', 'storesuite' ),
							'price' => __( 'Price', 'storesuite' ),
							'sku'   => __( 'SKU', 'storesuite' ),
							'stock' => __( 'Stock', 'storesuite' ),
						);
						foreach ( $sort_columns as $column_key => $column_label ) {
							printf(
								'<option value="%s" %s>%s</option>',
								esc_attr( $column_key ),
								selected( $current_filters['orderby'], $column_key, false ),
								esc_html( $column_label )
							);
						}
						?>
					</select>
				</div>
				<div class="col-6 storesuite-form-group">
					<label for="storesuite-filter-order"><?php esc_html_e( 'Sort direction', 'storesuite' ); ?></label>
					<select name="order" id="storesuite-filter-order" class="storesuite-form-control">
						<option value="asc" <?php selected( $current_filters['order'], 'asc' ); ?>><?php esc_html_e( 'Ascending', 'storesuite' ); ?></option>
						<option value="desc" <?php selected( $current_filters['order'], 'desc' ); ?>><?php esc_html_e( 'Descending', 'storesuite' ); ?></option>
					</select>
				</div>
			</div>
			<?php
		},
	)
);
