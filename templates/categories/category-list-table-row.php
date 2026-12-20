<?php
/**
 * StoreSuite category list table row
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Each control follows its own Categories action.
$storesuite_can_edit   = storesuite_current_user_can( 'categories', 'edit', $category->term_id );
$storesuite_can_delete = storesuite_current_user_can( 'categories', 'delete', $category->term_id );
?>
<tr class="storesuite-list-row" id="category-row-<?php echo esc_attr( $category->term_id ); ?>">
	<td class="check-column">
		<?php
		storesuite_get_template_part(
			'shared/list-bulk-checkbox',
			'',
			array(
				'value'       => $category->term_id,
				'object_type' => 'category',
			)
		);
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'Image', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'image' ); ?>>
		<?php
		$thumbnail_id = absint( get_term_meta( $category->term_id, 'thumbnail_id', true ) );
		if ( $thumbnail_id ) {
			$image_url = wp_get_attachment_image_url( $thumbnail_id, 'thumbnail' );
			if ( $image_url ) {
				?>
				<img src="<?php echo esc_url( $image_url ); ?>" class="my-storesuite-thumb" alt="<?php echo esc_attr( $category->name ); ?>">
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
	<td data-title="<?php esc_attr_e( 'Name', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'name' ); ?>>
		<?php if ( $storesuite_can_edit ) : ?>
		<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-category' ) . '%s', $category->term_id ) ); ?>">
			<?php echo esc_html( $dash_prefix . $category->name ); ?>
		</a>
		<?php else : ?>
			<?php echo esc_html( $dash_prefix . $category->name ); ?>
		<?php endif; ?>
	</td>
	<td data-title="<?php esc_attr_e( 'Description', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'description' ); ?>><?php echo esc_html( wp_trim_words( $category->description, '9', '...' ) ); ?></td>
	<td data-title="<?php esc_attr_e( 'Parent', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'parent' ); ?>><?php echo esc_html( $parent ? $parent->name : '-' ); ?></td>
	<td data-title="<?php esc_attr_e( 'Slug', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'slug' ); ?>><?php echo esc_html( $category->slug ); ?></td>
	<td data-title="<?php esc_attr_e( 'Count', 'storesuite' ); ?>"<?php storesuite_list_column_attrs( 'categories', 'count' ); ?>><?php echo esc_html( $category->count ); ?></td>
	<td class="text-right" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
		<?php
		$storesuite_render_actions = static function () use ( $category, $storesuite_can_edit, $storesuite_can_delete ) {
			?>
			<li>
				<a href="<?php echo esc_url( get_category_link( $category->term_id ) ); ?>" class="dropdown-link">
					<?php echo esc_html__( 'View', 'storesuite' ); ?>
				</a>
			</li>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<a href="<?php echo esc_url( sprintf( storesuite_get_navigation_url( 'edit-category' ) . '%s', $category->term_id ) ); ?>" class="dropdown-link"><?php echo esc_html__( 'Edit', 'storesuite' ); ?></a>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-item-quick-edit" data-object-type="category" data-id="<?php echo esc_attr( $category->term_id ); ?>"><?php echo esc_html__( 'Quick edit', 'storesuite' ); ?></button>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_delete ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-delete-category" data-category-id="<?php echo esc_attr( $category->term_id ); ?>">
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
				'row_key'        => 'category-' . $category->term_id,
				'row_label'      => $category->name,
				'render_actions' => $storesuite_render_actions,
			)
		);
		?>
	</td>
</tr>