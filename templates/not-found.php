<?php
/**
 * StoreSuite not found template
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="storesuite-no-data-found">
	<div class="not-found-image">
		<?php storesuite_get_template_part( 'not-found-image', '', array( 'icon' => isset( $icon ) ? $icon : '' ) ); ?>
	</div>
	<h2><?php echo esc_html( $title ); ?></h2>
	<p><?php echo esc_html( $desc ); ?></p>
	<?php if ( ! empty( $action_url ) && ! empty( $action_label ) ) : ?>
		<a class="my-storesuite-button mt-3" href="<?php echo esc_url( $action_url ); ?>">
			<?php echo esc_html( $action_label ); ?>
		</a>
	<?php endif; ?>
</div>
