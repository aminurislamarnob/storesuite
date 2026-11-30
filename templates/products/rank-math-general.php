<?php
/**
 * Product-only controls at the end of the Rank Math card's General tab:
 * the primary term and Pillar Content, where Rank Math's own product
 * editor offers them.
 *
 * Rendered by `common/rank-math/panel-general.php` for the product card, with
 * every argument of the card.
 *
 * @var string     $field_prefix Prefix of the SEO field names.
 * @var array      $seo_fields   Editable field definitions keyed by Rank Math meta key (without prefix).
 * @var array      $seo_values   Stored Rank Math values keyed by meta key (without prefix).
 * @var array|null $primary_term Primary term choice, null when Rank Math has no primary taxonomy
 *                               for products or the user may not set it: `name` (field name),
 *                               `label`, `help`, `source` (selector of the form's term field),
 *                               `terms` (term ID => name, the terms the product has) and `selected`.
 *
 * @package StoreSuite
 */

defined( 'ABSPATH' ) || exit;

$storesuite_pillar_field = $field_prefix . 'pillar_content';
?>
<div class="row">
	<?php if ( ! empty( $primary_term ) ) : ?>
		<div class="col-md-12">
			<div class="storesuite-form-group">
				<label for="<?php echo esc_attr( $primary_term['name'] ); ?>"><?php echo esc_html( $primary_term['label'] ); ?></label>
				<select class="storesuite-form-control" id="<?php echo esc_attr( $primary_term['name'] ); ?>" name="<?php echo esc_attr( $primary_term['name'] ); ?>" data-primary-term-source="<?php echo esc_attr( $primary_term['source'] ); ?>">
					<option value="0"><?php esc_html_e( 'None', 'storesuite' ); ?></option>
					<?php foreach ( $primary_term['terms'] as $storesuite_term_id => $storesuite_term_name ) : ?>
						<option value="<?php echo esc_attr( $storesuite_term_id ); ?>" <?php selected( (int) $primary_term['selected'], (int) $storesuite_term_id ); ?>><?php echo esc_html( $storesuite_term_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<small class="storesuite-form-text"><?php echo esc_html( $primary_term['help'] ); ?></small>
			</div>
		</div>
	<?php endif; ?>
	<?php if ( isset( $seo_fields['pillar_content'] ) ) : ?>
		<div class="col-md-12">
			<div class="storesuite-form-group storesuite-form-switch">
				<input type="hidden" name="<?php echo esc_attr( $storesuite_pillar_field ); ?>" value="off">
				<input type="checkbox" class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_pillar_field ); ?>" name="<?php echo esc_attr( $storesuite_pillar_field ); ?>" value="on" <?php checked( (string) ( $seo_values['pillar_content'] ?? '' ), 'on' ); ?>>
				<label for="<?php echo esc_attr( $storesuite_pillar_field ); ?>"><?php esc_html_e( 'This product is Pillar Content', 'storesuite' ); ?></label>
			</div>
			<small class="storesuite-form-text"><?php esc_html_e( 'Mark your most important, in-depth products so Rank Math can suggest linking to them.', 'storesuite' ); ?></small>
		</div>
	<?php endif; ?>
</div>
