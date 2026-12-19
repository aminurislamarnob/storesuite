<?php
/**
 * Add action for a dashboard list.
 *
 * @package StoreSuite
 *
 * @var string $url   URL of the add form.
 * @var string $label Button text.
 * @var string $class Optional additional CSS class.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<a href="<?php echo esc_url( $url ); ?>" class="<?php echo esc_attr( trim( 'my-storesuite-button ' . ( $class ?? '' ) ) ); ?>">
	<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">
		<path d="M23,11H13V1a1,1,0,0,0-1-1h0a1,1,0,0,0-1,1V11H1a1,1,0,0,0-1,1H0a1,1,0,0,0,1,1H11V23a1,1,0,0,0,1,1h0a1,1,0,0,0,1-1V13H23a1,1,0,0,0,1-1h0A1,1,0,0,0,23,11Z"/>
	</svg>
	<?php echo esc_html( $label ); ?>
</a>
