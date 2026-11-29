<?php
/**
 * Rank Math SEO card for the dashboard product and taxonomy forms.
 *
 * Rendered by the Rank Math integrations only when Rank Math is the selected
 * dashboard SEO editor and the current user may edit at least one tab. Each
 * tab's panel is the template `common/rank-math/panel-{tab}.php`, which
 * receives every argument passed to this template.
 *
 * @var string $card_id      HTML id of the card; panel and tab ids derive from it.
 * @var string $card_class   Optional classes of the card's frame; the product form's
 *                           card frame by default. The term forms pass '' because
 *                           the card sits inside the form's own card.
 * @var string $form_marker  Name of the hidden field marking the card as submitted.
 * @var string $field_prefix Prefix of the SEO field names.
 * @var array  $seo_tabs     Tab labels keyed by tab slug; the tab strip shows only with more than one.
 * @var array  $seo_fields   Editable field definitions keyed by Rank Math meta key (without prefix).
 * @var array  $seo_values   Stored Rank Math values keyed by meta key (without prefix).
 * @var array  $args         Every argument, handed on to the panel templates.
 *
 * @package StoreSuite
 */

defined( 'ABSPATH' ) || exit;

$storesuite_seo_first_tab = (string) key( $seo_tabs );
$storesuite_seo_has_strip = count( $seo_tabs ) > 1;
$storesuite_seo_frame     = isset( $card_class ) ? (string) $card_class : 'storesuite-card storesuite-card-with-header storesuite-mb-24';
?>
<div class="<?php echo esc_attr( trim( $storesuite_seo_frame . ' storesuite-seo-card storesuite-rank-math-seo-card' ) ); ?>" id="<?php echo esc_attr( $card_id ); ?>">
	<h3 class="storesuite-card-title"><?php esc_html_e( 'SEO (Rank Math)', 'storesuite' ); ?></h3>
	<div class="storesuite-card-content">
		<input type="hidden" name="<?php echo esc_attr( $form_marker ); ?>" value="1">

		<?php if ( $storesuite_seo_has_strip ) : ?>
			<div class="storesuite-seo-tabs" role="tablist">
				<?php foreach ( $seo_tabs as $storesuite_seo_tab_key => $storesuite_seo_tab_label ) : ?>
					<?php $storesuite_seo_is_first = $storesuite_seo_first_tab === $storesuite_seo_tab_key; ?>
					<button type="button" class="storesuite-seo-tab<?php echo $storesuite_seo_is_first ? ' is-active' : ''; ?>" role="tab" id="<?php echo esc_attr( $card_id . '-tab-' . $storesuite_seo_tab_key ); ?>" aria-controls="<?php echo esc_attr( $card_id . '-panel-' . $storesuite_seo_tab_key ); ?>" data-seo-tab="<?php echo esc_attr( $storesuite_seo_tab_key ); ?>" aria-selected="<?php echo $storesuite_seo_is_first ? 'true' : 'false'; ?>" tabindex="<?php echo $storesuite_seo_is_first ? '0' : '-1'; ?>"><?php echo esc_html( $storesuite_seo_tab_label ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php foreach ( array_keys( $seo_tabs ) as $storesuite_seo_tab_key ) : ?>
			<?php $storesuite_seo_is_first = $storesuite_seo_first_tab === $storesuite_seo_tab_key; ?>
			<div class="storesuite-seo-panel<?php echo $storesuite_seo_is_first ? ' is-active' : ''; ?>" role="tabpanel" id="<?php echo esc_attr( $card_id . '-panel-' . $storesuite_seo_tab_key ); ?>"<?php echo $storesuite_seo_has_strip ? ' aria-labelledby="' . esc_attr( $card_id . '-tab-' . $storesuite_seo_tab_key ) . '"' : ''; ?> data-seo-panel="<?php echo esc_attr( $storesuite_seo_tab_key ); ?>"<?php echo $storesuite_seo_is_first ? '' : ' hidden'; ?>>
				<?php storesuite_get_template_part( 'common/rank-math/panel', $storesuite_seo_tab_key, $args ); ?>
			</div>
		<?php endforeach; ?>
	</div>
</div>
