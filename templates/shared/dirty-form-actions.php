<?php
/**
 * Save and discard controls for an opted-in long form.
 *
 * Render inside a form with data-storesuite-dirty-form and mark the form's
 * existing primary button with data-storesuite-form-submit. Forms with separate
 * actions can mark groups of fields for tracking with data-storesuite-dirty-fields.
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="storesuite-sticky-actions" data-storesuite-dirty-actions hidden>
	<div class="storesuite-sticky-actions-inner" role="group" aria-label="<?php esc_attr_e( 'Unsaved changes', 'storesuite' ); ?>">
		<span class="storesuite-sticky-actions-label"><?php esc_html_e( 'Unsaved changes', 'storesuite' ); ?></span>
		<div class="storesuite-sticky-actions-buttons">
			<button type="button" class="my-storesuite-button my-storesuite-button-light" data-storesuite-discard><?php esc_html_e( 'Discard', 'storesuite' ); ?></button>
			<button type="button" class="my-storesuite-button" data-storesuite-save><?php esc_html_e( 'Save', 'storesuite' ); ?></button>
		</div>
	</div>
</div>
