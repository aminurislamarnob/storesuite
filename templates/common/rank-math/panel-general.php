<?php
/**
 * General tab of the Rank Math SEO card: focus keywords, search preview,
 * SEO title and meta description.
 *
 * Rendered by `common/seo-rank-math.php`, which hands on all of its arguments.
 *
 * @var string $card_id        HTML id of the card.
 * @var string $field_prefix   Prefix of the SEO field names.
 * @var array  $seo_values     Stored Rank Math values keyed by meta key (without prefix).
 * @var string $object_label   What is being edited, e.g. "product", for help texts.
 * @var string $title_template Rank Math's SEO title template used when the override is empty.
 * @var string $desc_template  Rank Math's meta description template used when the override is empty.
 * @var string $desc_help      Help text explaining what an empty meta description falls back to.
 * @var string $general_after_template Optional template slug rendered at the end of the tab, for
 *                                     controls only one object type offers (e.g. products).
 *
 * @package StoreSuite
 */

defined( 'ABSPATH' ) || exit;

?>
<div class="row">
	<div class="col-md-12">
		<div class="storesuite-form-group">
			<label for="<?php echo esc_attr( $field_prefix . 'focus_keyword' ); ?>"><?php esc_html_e( 'Focus keywords', 'storesuite' ); ?></label>
			<input type="text" class="storesuite-form-control" id="<?php echo esc_attr( $field_prefix . 'focus_keyword' ); ?>" name="<?php echo esc_attr( $field_prefix . 'focus_keyword' ); ?>" value="<?php echo esc_attr( (string) ( $seo_values['focus_keyword'] ?? '' ) ); ?>" autocomplete="off">
			<small class="storesuite-form-text">
				<?php
				printf(
					/* translators: %s: what is being edited, e.g. "product". */
					esc_html__( 'Search terms you want this %s to rank for, separated by commas. The first is the primary keyword; up to five are kept.', 'storesuite' ),
					esc_html( $object_label )
				);
				?>
			</small>
		</div>
	</div>
	<div class="col-md-12">
		<div class="storesuite-seo-preview" data-mode="mobile">
			<div class="storesuite-seo-preview-header">
				<span class="storesuite-seo-preview-label"><?php esc_html_e( 'Google preview', 'storesuite' ); ?></span>
				<div class="storesuite-seo-preview-modes">
					<span class="storesuite-seo-preview-mode-label" data-seo-mode="mobile"><?php esc_html_e( 'Mobile', 'storesuite' ); ?></span>
					<button type="button" class="storesuite-seo-mode-switch" role="switch" aria-checked="false" aria-label="<?php esc_attr_e( 'Switch to desktop preview', 'storesuite' ); ?>"><span></span></button>
					<span class="storesuite-seo-preview-mode-label" data-seo-mode="desktop"><?php esc_html_e( 'Desktop', 'storesuite' ); ?></span>
				</div>
			</div>
			<div class="storesuite-seo-snippet" aria-live="polite">
				<div class="storesuite-seo-snippet-site">
					<span class="storesuite-seo-snippet-icon" aria-hidden="true"></span>
					<span class="storesuite-seo-snippet-site-text">
						<span class="storesuite-seo-snippet-sitename"></span>
						<span class="storesuite-seo-snippet-url"></span>
					</span>
				</div>
				<div class="storesuite-seo-snippet-title"></div>
				<div class="storesuite-seo-snippet-desc"></div>
			</div>
		</div>
	</div>
	<div class="col-md-12">
		<div class="storesuite-form-group storesuite-seo-field" data-seo-field="title">
			<div class="storesuite-seo-field-header">
				<label for="<?php echo esc_attr( $field_prefix . 'title' ); ?>"><?php esc_html_e( 'SEO title', 'storesuite' ); ?></label>
				<span class="storesuite-seo-field-actions">
					<button type="button" class="my-storesuite-button storesuite-seo-insert-variable" aria-haspopup="listbox" aria-expanded="false"><?php esc_html_e( 'Insert variable', 'storesuite' ); ?></button>
				</span>
			</div>
			<input type="text" class="storesuite-form-control" id="<?php echo esc_attr( $field_prefix . 'title' ); ?>" name="<?php echo esc_attr( $field_prefix . 'title' ); ?>" value="<?php echo esc_attr( (string) ( $seo_values['title'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $title_template ); ?>" autocomplete="off">
			<div class="storesuite-seo-progress" role="progressbar" aria-label="<?php esc_attr_e( 'SEO title length', 'storesuite' ); ?>" aria-valuemin="0"><span></span></div>
			<small class="storesuite-form-text">
				<?php
				printf(
					/* translators: %s: what is being edited, e.g. "product". */
					esc_html__( 'Leave blank to use Rank Math’s SEO title template for this %s. Type %% after a space to insert a variable.', 'storesuite' ),
					esc_html( $object_label )
				);
				?>
			</small>
		</div>
	</div>
	<div class="col-md-12">
		<div class="storesuite-form-group storesuite-seo-field" data-seo-field="metadesc">
			<div class="storesuite-seo-field-header">
				<label for="<?php echo esc_attr( $field_prefix . 'description' ); ?>"><?php esc_html_e( 'Meta description', 'storesuite' ); ?></label>
				<span class="storesuite-seo-field-actions">
					<button type="button" class="my-storesuite-button storesuite-seo-insert-variable" aria-haspopup="listbox" aria-expanded="false"><?php esc_html_e( 'Insert variable', 'storesuite' ); ?></button>
				</span>
			</div>
			<textarea class="storesuite-form-control" id="<?php echo esc_attr( $field_prefix . 'description' ); ?>" name="<?php echo esc_attr( $field_prefix . 'description' ); ?>" rows="3" placeholder="<?php echo esc_attr( $desc_template ); ?>"><?php echo esc_textarea( (string) ( $seo_values['description'] ?? '' ) ); ?></textarea>
			<div class="storesuite-seo-progress" role="progressbar" aria-label="<?php esc_attr_e( 'Meta description length', 'storesuite' ); ?>" aria-valuemin="0"><span></span></div>
			<small class="storesuite-form-text"><?php echo esc_html( $desc_help ); ?></small>
		</div>
	</div>
</div>
<?php
if ( ! empty( $general_after_template ) ) {
	storesuite_get_template_part( $general_after_template, '', $args );
}
