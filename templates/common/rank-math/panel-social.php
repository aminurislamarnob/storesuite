<?php
/**
 * Social tab of the Rank Math SEO card: Facebook and X previews and the
 * title, description and image each network shares.
 *
 * Rendered by `common/seo-rank-math.php`, which hands on all of its arguments.
 * Every field left blank falls back the way Rank Math does on the page: the
 * Facebook values to the SEO title and meta description, X to the Facebook
 * values while "Use data from the Facebook tab" is on, otherwise to the SEO
 * title and meta description. The previews show those fallbacks live.
 *
 * @var string       $card_id      HTML id of the card.
 * @var string       $field_prefix Prefix of the SEO field names.
 * @var array        $seo_values   Stored Rank Math values keyed by meta key (without prefix).
 * @var string       $object_label What is being edited, e.g. "product", for help texts.
 * @var string       $taxonomy     Taxonomy of the term form; unset on the product form.
 *
 * @package StoreSuite
 */

defined( 'ABSPATH' ) || exit;

$storesuite_social_is_term     = isset( $taxonomy ) && '' !== (string) $taxonomy;
$storesuite_social_use_fb      = 'off' !== ( $seo_values['twitter_use_facebook'] ?? '' );
$storesuite_social_image_help  = $storesuite_social_is_term
	? ( 'product_cat' === $taxonomy
		? __( 'Leave empty to share the category image, or Rank Math’s default share image when there is none.', 'storesuite' )
		: __( 'Leave empty to share Rank Math’s default share image.', 'storesuite' ) )
	: __( 'Leave empty to share the product image, or Rank Math’s default share image when there is none.', 'storesuite' );
$storesuite_social_networks    = array(
	'facebook' => array(
		'label'   => __( 'Facebook', 'storesuite' ),
		'preview' => __( 'Facebook preview', 'storesuite' ),
		'title'   => __( 'Facebook title', 'storesuite' ),
		'desc'    => __( 'Facebook description', 'storesuite' ),
		'image'   => __( 'Facebook image', 'storesuite' ),
	),
	'twitter'  => array(
		'label'   => __( 'X (Twitter)', 'storesuite' ),
		'preview' => __( 'X preview', 'storesuite' ),
		'title'   => __( 'X title', 'storesuite' ),
		'desc'    => __( 'X description', 'storesuite' ),
		'image'   => __( 'X image', 'storesuite' ),
	),
);
?>
<?php foreach ( $storesuite_social_networks as $storesuite_social_network => $storesuite_social_labels ) : ?>
	<?php
	$storesuite_social_group_id  = $card_id . '-network-' . $storesuite_social_network;
	$storesuite_social_title     = $field_prefix . $storesuite_social_network . '_title';
	$storesuite_social_desc      = $field_prefix . $storesuite_social_network . '_description';
	$storesuite_social_image_url = (string) ( $seo_values[ $storesuite_social_network . '_image' ] ?? '' );
	$storesuite_social_image_id  = (string) ( $seo_values[ $storesuite_social_network . '_image_id' ] ?? '' );
	// A URL-only image has no attachment ID, so an empty ID must not mean Remove.
	$storesuite_social_marker = ( $storesuite_social_image_url && ( '' === $storesuite_social_image_id || '0' === $storesuite_social_image_id ) ) ? 'keep' : '';
	$storesuite_social_is_x   = 'twitter' === $storesuite_social_network;
	?>
	<div class="storesuite-seo-network storesuite-rank-math-social-network" role="group" aria-labelledby="<?php echo esc_attr( $storesuite_social_group_id ); ?>" data-social-network="<?php echo esc_attr( $storesuite_social_network ); ?>">
		<h4 class="storesuite-seo-network-title" id="<?php echo esc_attr( $storesuite_social_group_id ); ?>"><?php echo esc_html( $storesuite_social_labels['label'] ); ?></h4>

		<div class="storesuite-seo-social-preview" data-social-preview="<?php echo esc_attr( $storesuite_social_network ); ?>">
			<span class="storesuite-seo-preview-label"><?php echo esc_html( $storesuite_social_labels['preview'] ); ?></span>
			<div class="storesuite-seo-social-card" aria-live="polite">
				<div class="storesuite-seo-social-image"></div>
				<div class="storesuite-seo-social-body">
					<div class="storesuite-seo-social-domain"></div>
					<div class="storesuite-seo-social-title"></div>
					<div class="storesuite-seo-social-desc"></div>
				</div>
			</div>
		</div>

		<?php if ( $storesuite_social_is_x ) : ?>
			<div class="storesuite-form-group storesuite-form-switch">
				<input type="hidden" name="<?php echo esc_attr( $field_prefix . 'twitter_use_facebook' ); ?>" value="off">
				<input type="checkbox" class="storesuite-form-control storesuite-seo-social-use-facebook" id="<?php echo esc_attr( $field_prefix . 'twitter_use_facebook' ); ?>" name="<?php echo esc_attr( $field_prefix . 'twitter_use_facebook' ); ?>" value="on" <?php checked( $storesuite_social_use_fb ); ?>>
				<label for="<?php echo esc_attr( $field_prefix . 'twitter_use_facebook' ); ?>"><?php esc_html_e( 'Use the Facebook title, description and image on X', 'storesuite' ); ?></label>
			</div>
		<?php endif; ?>

		<div class="row storesuite-seo-social-fields"<?php echo $storesuite_social_is_x && $storesuite_social_use_fb ? ' hidden' : ''; ?>>
			<div class="col-md-4">
				<div class="storesuite-form-group">
					<span class="storesuite-seo-image-label"><?php echo esc_html( $storesuite_social_labels['image'] ); ?></span>
					<div class="storesuite-seo-image<?php echo $storesuite_social_image_url ? ' has-image' : ''; ?>">
						<input type="hidden" class="storesuite-seo-image-id" name="<?php echo esc_attr( $field_prefix . $storesuite_social_network . '_image_id' ); ?>" value="<?php echo esc_attr( $storesuite_social_image_id ); ?>">
						<input type="hidden" class="storesuite-seo-image-marker" name="<?php echo esc_attr( $field_prefix . $storesuite_social_network . '_image_marker' ); ?>" value="<?php echo esc_attr( $storesuite_social_marker ); ?>">
						<div class="storesuite-seo-image-preview">
							<?php if ( $storesuite_social_image_url ) : ?>
								<img src="<?php echo esc_url( $storesuite_social_image_url ); ?>" alt="">
							<?php endif; ?>
						</div>
						<div class="storesuite-seo-image-actions">
							<button type="button" class="my-storesuite-button storesuite-seo-image-select" data-select-label="<?php esc_attr_e( 'Select image', 'storesuite' ); ?>" data-replace-label="<?php esc_attr_e( 'Replace image', 'storesuite' ); ?>"><?php echo esc_html( $storesuite_social_image_url ? __( 'Replace image', 'storesuite' ) : __( 'Select image', 'storesuite' ) ); ?></button>
							<button type="button" class="my-storesuite-button storesuite-seo-image-remove"><?php esc_html_e( 'Remove image', 'storesuite' ); ?></button>
						</div>
					</div>
					<small class="storesuite-form-text"><?php echo esc_html( $storesuite_social_image_help ); ?></small>
				</div>
			</div>
			<div class="col-md-8">
				<div class="storesuite-form-group storesuite-seo-field" data-seo-field="<?php echo esc_attr( $storesuite_social_network . '_title' ); ?>">
					<div class="storesuite-seo-field-header">
						<label for="<?php echo esc_attr( $storesuite_social_title ); ?>"><?php echo esc_html( $storesuite_social_labels['title'] ); ?></label>
						<span class="storesuite-seo-field-actions">
							<button type="button" class="my-storesuite-button storesuite-seo-insert-variable" aria-haspopup="listbox" aria-expanded="false"><?php esc_html_e( 'Insert variable', 'storesuite' ); ?></button>
						</span>
					</div>
					<input type="text" class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_social_title ); ?>" name="<?php echo esc_attr( $storesuite_social_title ); ?>" value="<?php echo esc_attr( (string) ( $seo_values[ $storesuite_social_network . '_title' ] ?? '' ) ); ?>" autocomplete="off">
				</div>
				<div class="storesuite-form-group storesuite-seo-field" data-seo-field="<?php echo esc_attr( $storesuite_social_network . '_description' ); ?>">
					<div class="storesuite-seo-field-header">
						<label for="<?php echo esc_attr( $storesuite_social_desc ); ?>"><?php echo esc_html( $storesuite_social_labels['desc'] ); ?></label>
						<span class="storesuite-seo-field-actions">
							<button type="button" class="my-storesuite-button storesuite-seo-insert-variable" aria-haspopup="listbox" aria-expanded="false"><?php esc_html_e( 'Insert variable', 'storesuite' ); ?></button>
						</span>
					</div>
					<textarea class="storesuite-form-control" id="<?php echo esc_attr( $storesuite_social_desc ); ?>" name="<?php echo esc_attr( $storesuite_social_desc ); ?>" rows="3"><?php echo esc_textarea( (string) ( $seo_values[ $storesuite_social_network . '_description' ] ?? '' ) ); ?></textarea>
					<small class="storesuite-form-text"><?php esc_html_e( 'Leave the title and description blank to share the SEO title and meta description.', 'storesuite' ); ?></small>
				</div>
			</div>
		</div>
	</div>
<?php endforeach; ?>
