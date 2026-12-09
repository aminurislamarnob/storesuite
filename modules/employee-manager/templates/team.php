<?php
/**
 * Employee Manager — Team app mount point.
 *
 * Rendered by Module::load_template() on the `/employees/` endpoint. The
 * employees list, roles editor and activity log are one React app (see
 * modules/employee-manager/src/), which shows the view named by `?view=`
 * and switches between views with React Router, without a page load; this
 * template only provides the dashboard shell and a mount node.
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
			<div id="storesuite-team-app" class="storesuite-team-wrapper"></div>
		</main>
	</div>
</div>
<?php do_action( 'storesuite_dashboard_wrapper_end' ); ?>
