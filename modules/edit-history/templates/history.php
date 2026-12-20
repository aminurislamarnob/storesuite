<?php
/**
 * Edit History — the History page.
 *
 * @package StoreSuite
 *
 * @var \PluginizeLab\StoreSuite\Modules\EditHistory\HistoryPage $storesuite_history The page of entries to list.
 */

use PluginizeLab\StoreSuite\Modules\EditHistory\HistoryPage;
use PluginizeLab\StoreSuite\Modules\EditHistory\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$storesuite_rows     = $storesuite_history->rows();
$storesuite_has_undo = in_array( true, wp_list_pluck( $storesuite_rows, 'can_undo' ), true );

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
			<p class="storesuite-history-note"><?php esc_html_e( 'This page lists inline edits and bulk edits only. Changes made on a product or order page, in WP Admin or by an import are not listed.', 'storesuite' ); ?></p>
			<?php if ( $storesuite_history->entry_id ) : ?>
			<p class="storesuite-history-back"><a class="storesuite-history-link" href="<?php echo esc_url( storesuite_get_navigation_url( Module::ENDPOINT ) ); ?>"><?php esc_html_e( 'View full history', 'storesuite' ); ?></a></p>
			<?php endif; ?>
			<?php if ( $storesuite_rows ) : ?>
			<div class="storesuite-table-responsive">
				<table class="my-storesuite-tbl storesuite-list-table storesuite-history-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'What changed', 'storesuite' ); ?></th>
							<th><?php esc_html_e( 'Who', 'storesuite' ); ?></th>
							<th><?php esc_html_e( 'When', 'storesuite' ); ?></th>
							<?php if ( $storesuite_has_undo ) : ?>
							<th class="text-right"><?php esc_html_e( 'Actions', 'storesuite' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $storesuite_rows as $storesuite_row ) : ?>
						<tr class="storesuite-list-row">
							<td>
								<div class="storesuite-history-edit">
									<div class="storesuite-history-heading">
										<span class="storesuite-history-summary"><?php echo esc_html( $storesuite_row['summary'] ); ?></span>
										<span class="storesuite-badge storesuite-badge-info"><?php echo esc_html( $storesuite_row['action'] ); ?></span>
										<?php if ( $storesuite_row['undone'] ) : ?>
										<span class="storesuite-badge"><?php esc_html_e( 'Undone', 'storesuite' ); ?></span>
										<?php endif; ?>
									</div>
									<details class="storesuite-history-details"<?php echo $storesuite_history->entry_id ? ' open' : ''; ?>>
										<summary>
											<?php
											printf(
												/* translators: 1: number of changes, 2: comma-separated names of the changed fields */
												esc_html( _n( '%1$s change: %2$s', '%1$s changes: %2$s', $storesuite_row['change_count'], 'storesuite' ) ),
												esc_html( number_format_i18n( $storesuite_row['change_count'] ) ),
												esc_html( implode( ', ', $storesuite_row['fields'] ) )
											);
											?>
										</summary>
										<?php foreach ( $storesuite_row['objects'] as $storesuite_object ) : ?>
										<div class="storesuite-history-record">
											<?php if ( $storesuite_object['url'] ) : ?>
											<a class="storesuite-history-object" href="<?php echo esc_url( $storesuite_object['url'] ); ?>"><?php echo esc_html( $storesuite_object['name'] ); ?></a>
											<?php else : ?>
											<span class="storesuite-history-object"><?php echo esc_html( $storesuite_object['name'] ); ?></span>
											<?php endif; ?>
											<ul class="storesuite-history-changes">
												<?php foreach ( $storesuite_object['changes'] as $storesuite_change ) : ?>
												<li class="storesuite-history-change">
													<span class="storesuite-history-field"><?php echo esc_html( $storesuite_change['field'] ); ?></span>
													<span class="storesuite-history-values">
														<del><?php echo esc_html( '' !== $storesuite_change['old'] ? $storesuite_change['old'] : '—' ); ?></del>
														<span aria-hidden="true">&rarr;</span>
														<ins><?php echo esc_html( '' !== $storesuite_change['new'] ? $storesuite_change['new'] : '—' ); ?></ins>
													</span>
												</li>
												<?php endforeach; ?>
											</ul>
										</div>
										<?php endforeach; ?>
										<?php if ( $storesuite_row['all_url'] ) : ?>
										<p class="storesuite-history-more">
											<?php
											printf(
												/* translators: 1: number of changes listed, 2: number of all changes */
												esc_html__( 'Showing the first %1$s of %2$s changes.', 'storesuite' ),
												esc_html( number_format_i18n( HistoryPage::CHANGES_SHOWN ) ),
												esc_html( number_format_i18n( $storesuite_row['change_count'] ) )
											);
											?>
											<a class="storesuite-history-link" href="<?php echo esc_url( $storesuite_row['all_url'] ); ?>"><?php esc_html_e( 'Show all changes', 'storesuite' ); ?></a>
										</p>
										<?php endif; ?>
									</details>
								</div>
							</td>
							<td data-title="<?php esc_attr_e( 'Who', 'storesuite' ); ?>"><?php echo esc_html( $storesuite_row['who'] ); ?></td>
							<td data-title="<?php esc_attr_e( 'When', 'storesuite' ); ?>"><time datetime="<?php echo esc_attr( $storesuite_row['time'] ); ?>"><?php echo esc_html( $storesuite_row['when'] ); ?></time></td>
							<?php if ( $storesuite_has_undo ) : ?>
							<td class="text-right storesuite-history-actions" data-title="<?php esc_attr_e( 'Actions', 'storesuite' ); ?>">
								<?php if ( $storesuite_row['can_undo'] ) : ?>
								<button type="button" class="my-storesuite-button my-storesuite-button-light storesuite-history-undo" data-entry-id="<?php echo esc_attr( (string) $storesuite_row['id'] ); ?>" aria-label="<?php /* translators: %s: name of a product or other record */ echo esc_attr( sprintf( __( 'Undo the edit of %s', 'storesuite' ), $storesuite_row['summary'] ) ); ?>"><?php esc_html_e( 'Undo', 'storesuite' ); ?></button>
								<?php endif; ?>
							</td>
							<?php endif; ?>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
				<?php
				if ( ! $storesuite_history->entry_id ) {
					storesuite_get_template_part(
						'pagination',
						'',
						array(
							'total_items'  => $storesuite_history->total_items,
							'total_pages'  => $storesuite_history->total_pages,
							'current_page' => $storesuite_history->current_page,
							'per_page'     => HistoryPage::PER_PAGE,
						)
					);
				}
				?>
			<?php elseif ( $storesuite_history->entry_id ) : ?>
				<?php
				storesuite_get_template_part(
					'not-found',
					'',
					array(
						'title' => __( 'Edit not found', 'storesuite' ),
						'desc'  => __( 'This edit is no longer in the history.', 'storesuite' ),
					)
				);
				?>
			<?php else : ?>
				<?php
				storesuite_get_template_part(
					'not-found',
					'',
					$storesuite_history->has_viewable_types()
						? array(
							'title' => __( 'No edits yet', 'storesuite' ),
							'desc'  => __( 'Inline edits and bulk edits made from now on will be listed here.', 'storesuite' ),
						)
						: array(
							'title' => __( 'Nothing to show', 'storesuite' ),
							'desc'  => __( 'Your role does not include viewing the products these edits are about.', 'storesuite' ),
						)
				);
				?>
			<?php endif; ?>
		</main>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
