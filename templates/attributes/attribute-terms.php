<?php
/**
 * StoreSuite attribute terms page
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'storesuite_dashboard_wrapper_start' );

$storesuite_taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.

// Other taxonomies, such as categories, have their own screens and permissions.
if ( ! taxonomy_exists( $storesuite_taxonomy ) || ! in_array( $storesuite_taxonomy, wc_get_attribute_taxonomy_names(), true ) ) {
	echo '<div class="my-storesuite-container"><div class="my-storesuite-wrapper"><main class="my-storesuite-page-content">';
	wp_kses_post( esc_html_e( 'Invalid attribute.', 'storesuite' ) );
	echo '</main></div></div>';
	do_action( 'storesuite_dashboard_wrapper_end' );
	return;
}

$attribute_label = '';

// Find matching attribute taxonomy to get human-readable label.
$taxonomies = wc_get_attribute_taxonomies();
if ( ! empty( $taxonomies ) ) {
	foreach ( $taxonomies as $attr ) {
		$attr_taxonomy = wc_attribute_taxonomy_name( $attr->attribute_name );
		if ( $attr_taxonomy === $storesuite_taxonomy ) {
			$attribute_label = $attr->attribute_label;
			break;
		}
	}
}

// Detect edit context.
$term_id   = isset( $_GET['term_id'] ) ? absint( wp_unslash( $_GET['term_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.
$is_edit   = $term_id > 0;
$edit_term = null;

if ( $is_edit ) {
	$edit_term = get_term( $term_id, $storesuite_taxonomy );
	if ( ! $edit_term || is_wp_error( $edit_term ) ) {
		$is_edit   = false;
		$edit_term = null;
	}
}

// The form adds a term with Attributes add and edits one with Attributes edit.
if ( $is_edit && ! storesuite_current_user_can( 'attributes', 'edit', $term_id ) ) {
	$is_edit   = false;
	$edit_term = null;
}
$storesuite_show_term_form = $is_edit || storesuite_current_user_can( 'attributes', 'create' );

$storesuite_search_term = isset( $_GET['search_by'] ) ? sanitize_text_field( wp_unslash( $_GET['search_by'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search; no state change.

$storesuite_current_page   = ( get_query_var( 'paged' ) ) ? absint( get_query_var( 'paged' ) ) : 1;
$storesuite_terms_per_page = apply_filters( 'storesuite_attribute_terms_per_page', 10 );

$storesuite_term_args = array(
	'taxonomy'   => $storesuite_taxonomy,
	'hide_empty' => false,
	'orderby'    => 'name',
	'order'      => 'ASC',
);

if ( '' !== $storesuite_search_term ) {
	$storesuite_term_args['search'] = $storesuite_search_term;
}

// Total count (for pagination) before applying limits.
$storesuite_total_terms = wp_count_terms( $storesuite_term_args );
$storesuite_total_terms = is_wp_error( $storesuite_total_terms ) ? 0 : (int) $storesuite_total_terms;
$storesuite_max_pages   = (int) ceil( $storesuite_total_terms / $storesuite_terms_per_page );

$storesuite_term_args['number'] = $storesuite_terms_per_page;
$storesuite_term_args['offset'] = ( $storesuite_current_page - 1 ) * $storesuite_terms_per_page;

$terms = get_terms( $storesuite_term_args );
$terms = is_wp_error( $terms ) ? array() : $terms;

?>
<div class="my-storesuite-container">
	<aside class="my-storesuite-sidebar">
		<?php do_action( 'storesuite_dashboard_navigation' ); ?>
	</aside>
	<div class="my-storesuite-wrapper">
		<?php do_action( 'storesuite_dashboard_content_before' ); ?>
		<main class="my-storesuite-page-content">
			<?php do_action( 'storesuite_dashboard_before_main_content' ); ?>

			<div class="row">
				<?php if ( $storesuite_show_term_form ) : ?>
				<div class="col-md-4">
					<div class="storesuite-card">
						<div class="storesuite-card-content">
							<form id="<?php echo $is_edit ? 'storesuite-edit-attribute-term' : 'storesuite-add-attribute-term'; ?>">
								<div class="storesuite-form-group">
									<label for="term_name">
										<?php esc_html_e( 'Name', 'storesuite' ); ?>
										<span class="req">*</span>
									</label>
									<input type="text" class="storesuite-form-control" id="term_name" name="term_name" value="<?php echo $is_edit && $edit_term ? esc_attr( $edit_term->name ) : ''; ?>" placeholder="<?php esc_attr_e( 'Term name (e.g. Blue)', 'storesuite' ); ?>">
								</div>
								<div class="storesuite-form-group">
									<label for="term_slug"><?php esc_html_e( 'Slug', 'storesuite' ); ?></label>
									<input type="text" class="storesuite-form-control" id="term_slug" name="term_slug" value="<?php echo $is_edit && $edit_term ? esc_attr( $edit_term->slug ) : ''; ?>" placeholder="<?php esc_attr_e( 'Term slug (optional)', 'storesuite' ); ?>">
								</div>
								<div class="storesuite-form-group">
									<label for="term_description"><?php esc_html_e( 'Description', 'storesuite' ); ?></label>
									<textarea class="storesuite-form-control" id="term_description" name="term_description" rows="3" placeholder="<?php esc_attr_e( 'Optional term description.', 'storesuite' ); ?>"><?php echo $is_edit && $edit_term ? esc_textarea( $edit_term->description ) : ''; ?></textarea>
								</div>
								<div class="storesuite-form-submission-group">
									<?php if ( $is_edit ) : ?>
										<?php wp_nonce_field( '_storesuite_edit_attribute_term_', 'storesuite_edit_attribute_term_nonce' ); ?>
										<input type="hidden" name="action" value="storesuite_edit_attribute_term">
										<input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>">
									<?php else : ?>
										<?php wp_nonce_field( '_storesuite_add_attribute_term_', 'storesuite_add_attribute_term_nonce' ); ?>
										<input type="hidden" name="action" value="storesuite_add_attribute_term">
									<?php endif; ?>
									<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $storesuite_taxonomy ); ?>">
									<div class="storesuite-button-group">
										<button class="my-storesuite-button" type="submit">
											<?php echo $is_edit ? esc_html__( 'Update term', 'storesuite' ) : esc_html__( 'Add term', 'storesuite' ); ?>
										</button>
										<?php if ( $is_edit ) : ?>
										<a href="<?php echo esc_url( add_query_arg( array( 'taxonomy' => $storesuite_taxonomy ), storesuite_get_navigation_url( 'attribute-terms' ) ) ); ?>" class="my-storesuite-button my-storesuite-button-light">
											<?php esc_html_e( 'Back to terms', 'storesuite' ); ?>
										</a>
									<?php else : ?>
										<a href="<?php echo esc_url( storesuite_get_navigation_url( 'attributes' ) ); ?>" class="my-storesuite-button my-storesuite-button-light">
											<?php esc_html_e( 'Back to attributes', 'storesuite' ); ?>
										</a>
									<?php endif; ?>
									</div>
								</div>
							</form>
						</div>
					</div>
				</div>
				<?php endif; ?>
				<div class="<?php echo esc_attr( $storesuite_show_term_form ? 'col-md-8' : 'col-md-12' ); ?>">
					<div class="storesuite-table-header-part">
						<div class="row align-items-center g-2">
							<div class="col-md-auto storesuite-toolbar-bulk">
								<?php
								storesuite_get_template_part(
									'shared/list-bulk-actions',
									'',
									array(
										'object_type' => 'attribute_term',
										'taxonomy'    => $storesuite_taxonomy,
									)
								);
								?>
							</div>
							<div class="col-md storesuite-toolbar-search">
								<form action="" method="get" role="search">
									<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $storesuite_taxonomy ); ?>" />
									<?php storesuite_get_template_part( 'shared/list-search-input', '', array( 'label' => __( 'Search Term', 'storesuite' ) ) ); ?>
								</form>
							</div>
						</div>
					</div>
					<div class="storesuite-card-content">
						<div class="storesuite-table-responsive">
							<table class="my-storesuite-tbl my-storesuite-product-list-table storesuite-attribute-terms-table storesuite-list-table">
								<thead>
									<tr>
										<th class="check-column">
											<?php
											storesuite_get_template_part(
												'shared/list-bulk-checkbox',
												'',
												array(
													'is_all'      => true,
													'object_type' => 'attribute_term',
												)
											);
											?>
										</th>
										<th><?php esc_html_e( 'Name', 'storesuite' ); ?></th>
										<th><?php esc_html_e( 'Slug', 'storesuite' ); ?></th>
										<th><?php esc_html_e( 'Count', 'storesuite' ); ?></th>
										<th class="text-right"><?php esc_html_e( 'Action', 'storesuite' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php if ( empty( $terms ) || is_wp_error( $terms ) ) : ?>
										<tr>
											<td colspan="5">
												<?php
												storesuite_get_template_part(
													'not-found',
													'',
													array(
														'title' => esc_html__( 'No terms found!', 'storesuite' ),
														'desc'  => esc_html__( 'There is nothing to display at the moment. Please try adding a term.', 'storesuite' ),
														'icon'  => 'attribute-terms',
													)
												);
												?>
											</td>
										</tr>
									<?php else : ?>
										<?php foreach ( $terms as $storesuite_term ) : ?>
														<?php
														storesuite_get_template_part(
															'attributes/attribute-term-row',
															'',
															array(
																'term'     => $storesuite_term,
																'taxonomy' => $storesuite_taxonomy,
															)
														);
														?>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
							<?php
							if ( $storesuite_max_pages > 1 ) {
								storesuite_get_template_part(
									'pagination',
									'',
									array(
										'total_items'  => $storesuite_total_terms,
										'total_pages'  => $storesuite_max_pages,
										'current_page' => $storesuite_current_page,
										'per_page'     => $storesuite_terms_per_page,
									)
								);
							}
							?>
						</div>
					</div>
				</div>
			</div>
			<?php storesuite_get_template_part( 'shared/list-quick-edit-modal' ); ?>
		</main>
	</div>
</div>
<?php
do_action( 'storesuite_dashboard_wrapper_end' );

