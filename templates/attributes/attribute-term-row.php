<?php
/**
 * Single attribute term list-table row.
 *
 * Shared by the server-rendered list (attribute-terms.php) and the AJAX
 * response when a new term is created, so both produce identical markup.
 *
 * @package StoreSuite
 *
 * @var \WP_Term $term     Attribute term.
 * @var string   $taxonomy Attribute taxonomy (pa_*).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$storesuite_term_url = esc_url(
	add_query_arg(
		array(
			'taxonomy' => $taxonomy,
			'term_id'  => $term->term_id,
		),
		storesuite_get_navigation_url( 'attribute-terms' )
	)
);

// Each control follows its own Attributes action.
$storesuite_can_edit   = storesuite_current_user_can( 'attributes', 'edit', $term->term_id );
$storesuite_can_delete = storesuite_current_user_can( 'attributes', 'delete', $term->term_id );
?>
<tr class="storesuite-list-row" id="term-row-<?php echo esc_attr( $term->term_id ); ?>">
	<td class="check-column">
		<?php
		storesuite_get_template_part(
			'shared/list-bulk-checkbox',
			'',
			array(
				'value'       => $term->term_id,
				'object_type' => 'attribute_term',
			)
		);
		?>
	</td>
	<td data-title="<?php esc_attr_e( 'Name', 'storesuite' ); ?>">
		<?php if ( $storesuite_can_edit ) : ?>
		<a href="<?php echo $storesuite_term_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>"><?php echo esc_html( $term->name ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $term->name ); ?>
		<?php endif; ?>
	</td>
	<td data-title="<?php esc_attr_e( 'Slug', 'storesuite' ); ?>"><?php echo esc_html( $term->slug ); ?></td>
	<td data-title="<?php esc_attr_e( 'Count', 'storesuite' ); ?>"><?php echo esc_html( $term->count ); ?></td>
	<td class="text-right" data-title="<?php esc_attr_e( 'Action', 'storesuite' ); ?>">
		<?php
		$storesuite_render_actions = static function () use ( $storesuite_term_url, $term, $taxonomy, $storesuite_can_edit, $storesuite_can_delete ) {
			?>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<a href="<?php echo $storesuite_term_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>" class="dropdown-link">
					<?php esc_html_e( 'Edit', 'storesuite' ); ?>
				</a>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_edit ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-item-quick-edit" data-object-type="attribute_term" data-id="<?php echo esc_attr( $term->term_id ); ?>" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
					<?php esc_html_e( 'Quick edit', 'storesuite' ); ?>
				</button>
			</li>
			<?php endif; ?>
			<?php if ( $storesuite_can_delete ) : ?>
			<li>
				<button type="button" class="inline-button dropdown-link storesuite-delete-attribute-term" data-term-id="<?php echo esc_attr( $term->term_id ); ?>" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
					<?php esc_html_e( 'Delete', 'storesuite' ); ?>
				</button>
			</li>
			<?php endif; ?>
			<?php
		};

		// With only View there is nothing to offer.
		if ( $storesuite_can_edit || $storesuite_can_delete ) {
			storesuite_get_template_part(
				'shared/row-actions',
				'',
				array(
					'row_key'        => 'attribute-term-' . $term->term_id,
					'row_label'      => $term->name,
					'render_actions' => $storesuite_render_actions,
				)
			);
		}
		?>
	</td>
</tr>
