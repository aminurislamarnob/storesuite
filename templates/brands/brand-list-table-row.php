<?php
/**
 * StoreSuite brand list table row
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Each control follows its own Brands action.
$storesuite_can_edit   = storesuite_current_user_can( 'brands', 'edit', $brand->term_id );
$storesuite_can_delete = storesuite_current_user_can( 'brands', 'delete', $brand->term_id );
?>

<tr class="storesuite-list-row" id="brand-row-<?php echo esc_attr( $brand->term_id ); ?>">
	<td class="check-column">
		<?php
		storesuite_get_template_part(
			'shared/list-bulk-checkbox',
			'',
			array(
				'value'       => $brand->term_id,
				'object_type' => 'brand',
			)
		);
		?>
	</td>
	<td class="brand-image" data-title="<?php esc_attr_e( 'Image', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'image' ); ?>>
		<?php
		$thumbnail_id = absint( get_term_meta( $brand->term_id, 'thumbnail_id', true ) );
		if ( $thumbnail_id ) {
			$image_url = wp_get_attachment_image_url( $thumbnail_id, 'thumbnail' );
			if ( $image_url ) {
				?>
				<img src="<?php echo esc_url( $image_url ); ?>" class="my-storesuite-thumb" alt="<?php echo esc_attr( $brand->name ); ?>">
				<?php
			} else {
				?>
				<img src="<?php echo esc_url( wc_placeholder_img_src( 'thumbnail' ) ); ?>" class="my-storesuite-thumb" alt="<?php esc_attr_e( 'Placeholder', 'storesuite' ); ?>">
				<?php
			}
		} else {
			?>
			<img src="<?php echo esc_url( wc_placeholder_img_src( 'thumbnail' ) ); ?>" class="my-storesuite-thumb" alt="<?php esc_attr_e( 'Placeholder', 'storesuite' ); ?>">
			<?php
		}
		?>
	</td>
	<td class="brand-name" data-title="<?php esc_attr_e( 'Name', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'name' ); ?>>
		<?php echo wp_kses_post( $dash_prefix ); ?>
		<?php if ( $storesuite_can_edit ) : ?>
		<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-brand' ) . '%s', $brand->term_id ) ); ?>"><?php echo esc_html( $brand->name ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $brand->name ); ?>
		<?php endif; ?>
	</td>
	<td class="brand-description" data-title="<?php esc_attr_e( 'Description', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'description' ); ?>>
		<?php echo esc_html( wp_trim_words( $brand->description, 10, '...' ) ); ?>
	</td>
	<td class="brand-parent" data-title="<?php esc_attr_e( 'Parent', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'parent' ); ?>>
		<?php echo esc_html( $parent ? $parent->name : '-' ); ?>
	</td>
	<td class="brand-slug" data-title="<?php esc_attr_e( 'Slug', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'slug' ); ?>>
		<?php echo esc_html( $brand->slug ); ?>
	</td>
	<td class="brand-count" data-title="<?php esc_attr_e( 'Count', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'brands', 'count' ); ?>>
		<?php echo esc_html( $brand->count ); ?>
	</td>
	<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
		<?php
		$storesuite_render_actions = static function () use ( $brand, $storesuite_can_edit, $storesuite_can_delete ) {
			?>
			<li>
				<a href="<?php echo esc_url( get_category_link( $brand->term_id ) ); ?>" class="dropdown-link">
					<?php echo esc_html__( 'View', 'storesuite' ); ?>
				</a>
			</li>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-brand' ) . '%s', $brand->term_id ) ); ?>" class="dropdown-link"><?php echo esc_html__( 'Edit', 'storesuite' ); ?></a>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-item-quick-edit" data-object-type="brand" data-id="<?php echo esc_attr( $brand->term_id ); ?>"><?php echo esc_html__( 'Quick edit', 'storesuite' ); ?></button>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_delete ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-delete-brand" data-brand-id="<?php echo esc_attr( $brand->term_id ); ?>">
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
				'row_key'        => 'brand-' . $brand->term_id,
				'row_label'      => $brand->name,
				'render_actions' => $storesuite_render_actions,
			)
		);
		?>
	</td>
</tr> 