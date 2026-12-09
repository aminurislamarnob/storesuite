<?php
/**
 * StoreSuite no-permission template.
 *
 * Rendered as the whole dashboard page when the current user lacks the
 * permission the requested screen needs. Referenced from the dashboard
 * shortcode and from module front-end templates. It draws the dashboard
 * frame (sidebar and header) like every other page, so the user can move on
 * to a page they may open.
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
			<div class="storesuite-no-data-found">
				<h2><?php esc_html_e( 'Permission denied', 'storesuite' ); ?></h2>
				<p><?php esc_html_e( 'You do not have permission to view this page.', 'storesuite' ); ?></p>
			</div>
		</main>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
