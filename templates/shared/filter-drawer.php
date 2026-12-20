<?php
/**
 * Shared list filter drawer.
 *
 * @package StoreSuite
 *
 * @var string   $id_prefix     Prefix of the element IDs.
 * @var string   $title         Drawer title.
 * @var string   $apply_label   Label of the submit button.
 * @var callable $render_fields Prints the fields.
 * @var string   $form_id       Optional form ID.
 * @var string   $reset_url     Optional address of the unfiltered list: the filters apply from its first page, and Reset opens it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$drawer_id = $id_prefix . '-offcanvas';
$title_id  = $id_prefix . '-title';
$form_id   = $form_id ?? '';
?>
<div class="storesuite-filter-offcanvas-overlay" id="<?php echo esc_attr( $id_prefix . '-overlay' ); ?>" hidden aria-hidden="true">
	<div class="storesuite-filter-offcanvas" id="<?php echo esc_attr( $drawer_id ); ?>" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $title_id ); ?>" tabindex="-1">
		<div class="storesuite-filter-offcanvas-header">
			<h3 id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( $title ); ?></h3>
			<button type="button" class="storesuite-filter-close" id="<?php echo esc_attr( $id_prefix . '-close' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'storesuite' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false">
					<path d="M18,6h0a1,1,0,0,0-1.414,0L12,10.586,7.414,6A1,1,0,0,0,6,6H6a1,1,0,0,0,0,1.414L10.586,12,6,16.586A1,1,0,0,0,6,18h0a1,1,0,0,0,1.414,0L12,13.414,16.586,18A1,1,0,0,0,18,18h0a1,1,0,0,0,0-1.414L13.414,12,18,7.414A1,1,0,0,0,18,6Z"/>
				</svg>
			</button>
		</div>
		<div class="storesuite-filter-offcanvas-body">
			<form method="get" class="storesuite-filters-form-offcanvas"
				<?php if ( '' !== $form_id ) : ?>
					id="<?php echo esc_attr( $form_id ); ?>"
				<?php endif; ?>
				<?php if ( isset( $reset_url ) ) : ?>
					action="<?php echo esc_url( $reset_url ); ?>"
				<?php endif; ?>
			>
				<?php $render_fields(); ?>
				<div class="storesuite-filter-offcanvas-footer">
					<button type="submit" class="my-storesuite-button"><?php echo esc_html( $apply_label ); ?></button>
					<?php if ( isset( $reset_url ) ) : ?>
						<a href="<?php echo esc_url( $reset_url ); ?>" class="my-storesuite-button storesuite-button-neutral-panel"><?php esc_html_e( 'Reset', 'storesuite' ); ?></a>
					<?php else : ?>
						<button type="reset" class="my-storesuite-button storesuite-button-neutral-panel"><?php esc_html_e( 'Reset', 'storesuite' ); ?></button>
					<?php endif; ?>
				</div>
			</form>
		</div>
	</div>
</div>
