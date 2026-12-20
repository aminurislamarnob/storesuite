<?php
/**
 * Single product row for the StoreSuite products list (used on first paint and after quick edit save).
 *
 * @package StoreSuite
 *
 * @var int         $product_id Product post ID.
 * @var \WC_Product $product    Product object.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Product\ProductInlineEdit;

$storesuite_can_edit   = storesuite_current_user_can( 'products', 'edit', $product_id );
$storesuite_can_delete = storesuite_current_user_can( 'products', 'delete', $product_id );
$storesuite_can_create = storesuite_current_user_can( 'products', 'create' );
$storesuite_has_bulk   = $storesuite_can_edit || $storesuite_can_delete || storesuite_current_user_can( 'products', 'export' );

// Staff who can't edit the product open its storefront page instead.
$storesuite_name_url = $storesuite_can_edit ? storesuite_get_navigation_url( 'edit-product' ) . $product_id : get_permalink( $product_id );

$storesuite_wfm_thumb = get_the_post_thumbnail_url( $product_id, 'thumbnail' );
if ( empty( $storesuite_wfm_thumb ) ) {
	$storesuite_wfm_thumb = wc_placeholder_img_src( 'thumbnail' );
}

// The cells that open for editing in place, and the value each starts from.
$storesuite_inline_values = $storesuite_can_edit ? ProductInlineEdit::editable_values( $product ) : array();
$storesuite_inline_button = static function ( $field, $label ) use ( $product_id, $storesuite_inline_values ) {
	if ( ! array_key_exists( $field, $storesuite_inline_values ) ) {
		return;
	}

	storesuite_get_template_part(
		'products/inline-edit-button',
		'',
		array(
			'product_id' => $product_id,
			'field'      => $field,
			'value'      => $storesuite_inline_values[ $field ],
			'label'      => sprintf( $label, get_the_title( $product_id ) ),
		)
	);
};
?>
<tr class="single-product-item storesuite-list-row" id="product-row-<?php echo esc_attr( (string) $product_id ); ?>">
	<?php if ( $storesuite_has_bulk ) : ?>
	<td class="check-column">
		<label class="my-storesuite-checkbox">
			<input type="checkbox" name="bulk_product_ids[]" id="cb-select-<?php echo esc_attr( (string) $product_id ); ?>" value="<?php echo esc_attr( (string) $product_id ); ?>" class="my-storesuite-checkbox-input" aria-label="<?php esc_attr_e( 'Select item', 'storesuite' ); ?>">
			<span class="my-storesuite-checkbox-back"></span>
			<span class="my-storesuite-tick">
				<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check" viewBox="0 0 16 16">
					<path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
				</svg>
			</span>
		</label>
	</td>
	<?php endif; ?>
	<td data-title="<?php esc_attr_e( 'Image', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'image' ); ?>>
		<img src="<?php echo esc_url( $storesuite_wfm_thumb ); ?>" class="my-storesuite-thumb" alt="<?php echo esc_attr( get_the_title( $product_id ) ); ?>">
	</td>
	<td class="tbl-product-name" data-title="<?php esc_attr_e( 'Name', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'name' ); ?>>
		<a href="<?php echo esc_url( $storesuite_name_url ); ?>"<?php echo $storesuite_can_edit ? '' : ' target="_blank" rel="noopener noreferrer"'; ?>><?php echo esc_html( get_the_title( $product_id ) ); ?></a>
	</td>
	<td data-title="<?php esc_attr_e( 'Category', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'category' ); ?>>
		<?php echo wp_kses_post( wc_get_product_category_list( $product_id, ', ', '', '' ) ); ?>
	</td>
	<td data-title="<?php esc_attr_e( 'Status', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'status' ); ?>>
		<span class="storesuite-badge storesuite-badge-<?php echo esc_attr( storesuite_get_post_status_class( get_post_status( $product_id ) ) ); ?>">
			<?php echo esc_html( storesuite_get_post_status( get_post_status( $product_id ) ) ); ?>
		</span>
		<?php
		/* translators: %s: product name. */
		$storesuite_inline_button( 'status', __( 'Edit status of %s', 'storesuite' ) );
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'SKU', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'sku' ); ?>>
		<?php
		if ( $product->get_sku() ) {
			echo esc_html( $product->get_sku() );
		} else {
			echo '<span class="no-sku">&ndash;</span>';
		}

		/* translators: %s: product name. */
		$storesuite_inline_button( 'sku', __( 'Edit SKU of %s', 'storesuite' ) );
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'Stock', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'stock' ); ?>>
		<?php
		$stock_count = '';
		if ( $product->managing_stock() ) {
			$stock_count = '(' . $product->get_stock_quantity() . ')';
		}

		if ( $product->is_on_backorder() ) {
			echo '<span class="storesuite-badge storesuite-badge-warning">' . esc_html__( 'On backorder', 'storesuite' ) . '</span>';
		} elseif ( $product->is_in_stock() ) {
			echo '<span class="storesuite-badge storesuite-badge-success">' . esc_html__( 'In stock', 'storesuite' ) . esc_html( $stock_count ) . '</span>';
		} else {
			echo '<span class="storesuite-badge storesuite-badge-danger">' . esc_html__( 'Out of stock', 'storesuite' ) . '</span>';
		}

		// One or the other: the quantity where the product keeps one.
		/* translators: %s: product name. */
		$storesuite_inline_button( 'stock_quantity', __( 'Edit stock quantity of %s', 'storesuite' ) );
		/* translators: %s: product name. */
		$storesuite_inline_button( 'stock_status', __( 'Edit stock status of %s', 'storesuite' ) );
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'Price', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'price' ); ?>>
		<?php
		echo wp_kses_post( $product->get_price_html() );

		/* translators: %s: product name. */
		$storesuite_inline_button( 'price', __( 'Edit price of %s', 'storesuite' ) );
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'Type', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'products', 'type' ); ?>>
		<?php storesuite_get_product_type( $product ); ?>
	</td>
	<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
		<?php
		$storesuite_product_title = get_the_title( $product_id );
		$storesuite_render_actions = static function () use ( $product_id, $storesuite_can_edit, $storesuite_can_create, $storesuite_can_delete ) {
			?>
			<li>
				<a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>" target="_blank" class="dropdown-link"><?php esc_html_e( 'View', 'storesuite' ); ?></a>
			</li>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-product' ) . '%s', $product_id ) ); ?>" class="dropdown-link"><?php esc_html_e( 'Edit', 'storesuite' ); ?></a>
			</li>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-item-inline-edit" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"><?php esc_html_e( 'Quick edit', 'storesuite' ); ?></button>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_create ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-duplicate-item" data-object="product" data-id="<?php echo esc_attr( (string) $product_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( '_storesuite_duplicate_product_' ) ); ?>"><?php esc_html_e( 'Duplicate', 'storesuite' ); ?></button>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_delete ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-delete-product" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"><?php esc_html_e( 'Delete', 'storesuite' ); ?></button>
			</li>
			<?php endif; ?>
			<?php
		};

		storesuite_get_template_part(
			'shared/row-actions',
			'',
			array(
				'row_key'        => 'product-' . $product_id,
				'row_label'      => '' !== $storesuite_product_title ? $storesuite_product_title : '#' . $product_id,
				'render_actions' => $storesuite_render_actions,
			)
		);
		?>
	</td>
</tr>
