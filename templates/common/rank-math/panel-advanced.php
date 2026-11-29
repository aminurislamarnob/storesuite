<?php
/**
 * Advanced tab of the Rank Math SEO card: robots meta, advanced robots meta,
 * canonical URL and (while Rank Math breadcrumbs are on) breadcrumb title.
 *
 * Rendered by `common/seo-rank-math.php`, which hands on all of its arguments.
 * Each robots group posts a `mode`: `default` clears the override so Rank
 * Math's robots for this object type apply, `custom` saves the choices below.
 *
 * @var string $field_prefix             Prefix of the SEO field names.
 * @var array  $seo_fields               Editable field definitions keyed by Rank Math meta key.
 * @var array  $seo_values               Stored Rank Math values keyed by meta key (without prefix).
 * @var string $object_label             What is being edited, e.g. "product", for help texts.
 * @var array  $advanced_panel           Arguments of this panel, from `RankMathSeoBase::get_advanced_card_args()`:
 *                                       `robots_defaults` (inherited robots directives),
 *                                       `robots_default_label` / `advanced_default_label` (the inherited
 *                                       robots as Rank Math prints them), `advanced_robots_defaults`
 *                                       (inherited advanced robots, directive => value), `robots_directives`
 *                                       (optional directives: directive => label), `image_preview_sizes`
 *                                       (value => label), `canonical_placeholder`, `crumb_placeholder`
 *                                       and an optional `robots_note`.
 *
 * @package StoreSuite
 */

defined( 'ABSPATH' ) || exit;

$storesuite_rm = wp_parse_args(
	$advanced_panel,
	array(
		'robots_defaults'          => array( 'index' ),
		'robots_default_label'     => 'index, follow',
		'advanced_robots_defaults' => array(),
		'advanced_default_label'   => '',
		'robots_directives'        => array(),
		'image_preview_sizes'      => array(),
		'canonical_placeholder'    => 'https://',
		'crumb_placeholder'        => '',
		'robots_note'              => '',
	)
);

$storesuite_rm_robots      = isset( $seo_values['robots'] ) && is_array( $seo_values['robots'] ) && $seo_values['robots'] ? $seo_values['robots'] : array();
$storesuite_rm_robots_mode = $storesuite_rm_robots ? 'custom' : 'default';
// Like Rank Math's own panel, the custom choices start from the inherited robots.
$storesuite_rm_robots_shown = $storesuite_rm_robots ? $storesuite_rm_robots : $storesuite_rm['robots_defaults'];

$storesuite_rm_adv      = isset( $seo_values['advanced_robots'] ) && is_array( $seo_values['advanced_robots'] ) && $seo_values['advanced_robots'] ? $seo_values['advanced_robots'] : array();
$storesuite_rm_adv_mode = $storesuite_rm_adv ? 'custom' : 'default';
$storesuite_rm_adv_shown = $storesuite_rm_adv ? $storesuite_rm_adv : $storesuite_rm['advanced_robots_defaults'];

/* translators: %s: the inherited robots directives, e.g. "index, follow". */
$storesuite_rm_robots_default = sprintf( __( 'Default (%s)', 'storesuite' ), $storesuite_rm['robots_default_label'] );
/* translators: %s: the inherited advanced robots directives, e.g. "max-snippet:-1". */
$storesuite_rm_adv_default = sprintf( __( 'Default (%s)', 'storesuite' ), $storesuite_rm['advanced_default_label'] );

$storesuite_rm_robots_name = $field_prefix . 'robots';
$storesuite_rm_adv_name    = $field_prefix . 'advanced_robots';
$storesuite_rm_adv_labels  = array(
	'max-snippet'       => __( 'Max Snippet', 'storesuite' ),
	'max-video-preview' => __( 'Max Video Preview', 'storesuite' ),
	'max-image-preview' => __( 'Max Image Preview', 'storesuite' ),
);
$storesuite_rm_adv_help = array(
	'max-snippet'       => __( 'Longest text snippet in characters; -1 for no limit.', 'storesuite' ),
	'max-video-preview' => __( 'Longest video preview in seconds; -1 for no limit.', 'storesuite' ),
	'max-image-preview' => __( 'Largest image preview size.', 'storesuite' ),
);
?>
<div class="row">
	<div class="col-md-12">
		<div class="storesuite-form-group storesuite-rank-math-robots" data-rank-math-robots>
			<label for="<?php echo esc_attr( $storesuite_rm_robots_name . '-mode' ); ?>"><?php esc_html_e( 'Robots meta', 'storesuite' ); ?></label>
			<select class="storesuite-form-control storesuite-seo-narrow" id="<?php echo esc_attr( $storesuite_rm_robots_name . '-mode' ); ?>" name="<?php echo esc_attr( $storesuite_rm_robots_name . '[mode]' ); ?>" data-rank-math-robots-mode>
				<option value="default"<?php selected( $storesuite_rm_robots_mode, 'default' ); ?>><?php echo esc_html( $storesuite_rm_robots_default ); ?></option>
				<option value="custom"<?php selected( $storesuite_rm_robots_mode, 'custom' ); ?>><?php esc_html_e( 'Custom', 'storesuite' ); ?></option>
			</select>
			<small class="storesuite-form-text">
				<?php
				printf(
					/* translators: %s: what is being edited, e.g. "product". */
					esc_html__( 'Default follows Rank Math’s robots settings for every %s and changes with them. Custom keeps the directives below for this one.', 'storesuite' ),
					esc_html( $object_label )
				);
				if ( '' !== $storesuite_rm['robots_note'] ) {
					echo ' ' . esc_html( $storesuite_rm['robots_note'] );
				}
				?>
			</small>
			<fieldset class="storesuite-rank-math-robots-custom" data-rank-math-robots-custom<?php echo 'custom' === $storesuite_rm_robots_mode ? '' : ' hidden'; ?>>
				<legend class="screen-reader-text"><?php esc_html_e( 'Custom robots meta', 'storesuite' ); ?></legend>
				<div class="storesuite-seo-radios">
					<label><input type="radio" name="<?php echo esc_attr( $storesuite_rm_robots_name . '[index]' ); ?>" value="index" <?php checked( ! in_array( 'noindex', $storesuite_rm_robots_shown, true ) ); ?>> <?php esc_html_e( 'Index', 'storesuite' ); ?></label>
					<label><input type="radio" name="<?php echo esc_attr( $storesuite_rm_robots_name . '[index]' ); ?>" value="noindex" <?php checked( in_array( 'noindex', $storesuite_rm_robots_shown, true ) ); ?>> <?php esc_html_e( 'No Index', 'storesuite' ); ?></label>
				</div>
				<div class="storesuite-rank-math-checks">
					<?php foreach ( $storesuite_rm['robots_directives'] as $storesuite_rm_directive => $storesuite_rm_directive_label ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $storesuite_rm_robots_name . '[' . $storesuite_rm_directive . ']' ); ?>" value="1" <?php checked( in_array( $storesuite_rm_directive, $storesuite_rm_robots_shown, true ) ); ?>> <?php echo esc_html( $storesuite_rm_directive_label ); ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</div>
	</div>
	<div class="col-md-12">
		<div class="storesuite-form-group storesuite-rank-math-robots" data-rank-math-robots>
			<label for="<?php echo esc_attr( $storesuite_rm_adv_name . '-mode' ); ?>"><?php esc_html_e( 'Advanced robots meta', 'storesuite' ); ?></label>
			<select class="storesuite-form-control storesuite-seo-narrow" id="<?php echo esc_attr( $storesuite_rm_adv_name . '-mode' ); ?>" name="<?php echo esc_attr( $storesuite_rm_adv_name . '[mode]' ); ?>" data-rank-math-robots-mode>
				<option value="default"<?php selected( $storesuite_rm_adv_mode, 'default' ); ?>><?php echo esc_html( $storesuite_rm_adv_default ); ?></option>
				<option value="custom"<?php selected( $storesuite_rm_adv_mode, 'custom' ); ?>><?php esc_html_e( 'Custom', 'storesuite' ); ?></option>
			</select>
			<small class="storesuite-form-text"><?php esc_html_e( 'Limits on the snippet and previews search engines show. They are not printed while the page is No Index or No Snippet; ticking none of them goes back to the default.', 'storesuite' ); ?></small>
			<fieldset class="storesuite-rank-math-robots-custom" data-rank-math-robots-custom<?php echo 'custom' === $storesuite_rm_adv_mode ? '' : ' hidden'; ?>>
				<legend class="screen-reader-text"><?php esc_html_e( 'Custom advanced robots meta', 'storesuite' ); ?></legend>
				<?php foreach ( $storesuite_rm_adv_labels as $storesuite_rm_directive => $storesuite_rm_directive_label ) : ?>
					<?php
					$storesuite_rm_on    = isset( $storesuite_rm_adv_shown[ $storesuite_rm_directive ] );
					$storesuite_rm_value = $storesuite_rm_on ? (string) $storesuite_rm_adv_shown[ $storesuite_rm_directive ] : '';
					$storesuite_rm_field = $storesuite_rm_adv_name . '[' . $storesuite_rm_directive . ']';
					$storesuite_rm_id    = $storesuite_rm_adv_name . '-' . $storesuite_rm_directive;
					?>
					<div class="storesuite-rank-math-adv-robot">
						<label><input type="checkbox" name="<?php echo esc_attr( $storesuite_rm_field . '[enabled]' ); ?>" value="1" <?php checked( $storesuite_rm_on ); ?> data-rank-math-robot-toggle> <?php echo esc_html( $storesuite_rm_directive_label ); ?></label>
						<?php if ( 'max-image-preview' === $storesuite_rm_directive ) : ?>
							<select class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_rm_id ); ?>" name="<?php echo esc_attr( $storesuite_rm_field . '[value]' ); ?>" aria-label="<?php echo esc_attr( $storesuite_rm_directive_label ); ?>">
								<?php foreach ( $storesuite_rm['image_preview_sizes'] as $storesuite_rm_size => $storesuite_rm_size_label ) : ?>
									<option value="<?php echo esc_attr( $storesuite_rm_size ); ?>" <?php selected( '' !== $storesuite_rm_value ? $storesuite_rm_value : 'large', $storesuite_rm_size ); ?>><?php echo esc_html( $storesuite_rm_size_label ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<input type="number" min="-1" step="1" class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_rm_id ); ?>" name="<?php echo esc_attr( $storesuite_rm_field . '[value]' ); ?>" value="<?php echo esc_attr( '' !== $storesuite_rm_value ? $storesuite_rm_value : '-1' ); ?>" aria-label="<?php echo esc_attr( $storesuite_rm_directive_label ); ?>">
						<?php endif; ?>
						<small class="storesuite-form-text"><?php echo esc_html( $storesuite_rm_adv_help[ $storesuite_rm_directive ] ); ?></small>
					</div>
				<?php endforeach; ?>
			</fieldset>
		</div>
	</div>
	<div class="col-md-12">
		<div class="storesuite-form-group">
			<label for="<?php echo esc_attr( $field_prefix . 'canonical_url' ); ?>"><?php esc_html_e( 'Canonical URL', 'storesuite' ); ?></label>
			<input type="text" inputmode="url" class="storesuite-form-control" id="<?php echo esc_attr( $field_prefix . 'canonical_url' ); ?>" name="<?php echo esc_attr( $field_prefix . 'canonical_url' ); ?>" value="<?php echo esc_attr( (string) ( $seo_values['canonical_url'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $storesuite_rm['canonical_placeholder'] ); ?>" autocomplete="off">
			<small class="storesuite-form-text">
				<?php
				printf(
					/* translators: %s: what is being edited, e.g. "product". */
					esc_html__( 'Only set this when the same content lives at another address that search engines should treat as the original. Leave blank to use this %s’s own URL.', 'storesuite' ),
					esc_html( $object_label )
				);
				?>
			</small>
		</div>
	</div>
	<?php if ( isset( $seo_fields['breadcrumb_title'] ) ) : ?>
		<div class="col-md-12">
			<div class="storesuite-form-group">
				<label for="<?php echo esc_attr( $field_prefix . 'breadcrumb_title' ); ?>"><?php esc_html_e( 'Breadcrumb title', 'storesuite' ); ?></label>
				<input type="text" class="storesuite-form-control" id="<?php echo esc_attr( $field_prefix . 'breadcrumb_title' ); ?>" name="<?php echo esc_attr( $field_prefix . 'breadcrumb_title' ); ?>" value="<?php echo esc_attr( (string) ( $seo_values['breadcrumb_title'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $storesuite_rm['crumb_placeholder'] ); ?>" autocomplete="off">
				<small class="storesuite-form-text">
					<?php
					printf(
						/* translators: %s: what is being edited, e.g. "product". */
						esc_html__( 'Shorter label for this %s in Rank Math breadcrumbs. Leave blank to use its name.', 'storesuite' ),
						esc_html( $object_label )
					);
					?>
				</small>
			</div>
		</div>
	<?php endif; ?>
</div>
