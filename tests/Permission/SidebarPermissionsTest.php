<?php
/**
 * Sidebar permission tests: staff see only the areas they can view.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Permission;

use PluginizeLab\StoreSuite\DashboardMenu;
use WP_UnitTestCase;

/**
 * Tests for the per-permission gating of the dashboard sidebar.
 */
class SidebarPermissionsTest extends WP_UnitTestCase {

	/**
	 * Render the sidebar for a new user holding dashboard access and the
	 * given permission caps.
	 *
	 * @param string[] $caps Capabilities.
	 * @return string Sidebar HTML.
	 */
	private function sidebar_for( array $caps ) {
		$user_id = self::factory()->user->create( array( 'role' => '' ) );
		$user    = get_user_by( 'id', $user_id );
		foreach ( array_merge( array( 'storesuite_access_dashboard' ), $caps ) as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $user_id );

		ob_start();
		( new DashboardMenu() )->add_dashboard_navigations();
		return ob_get_clean();
	}

	/**
	 * Visible item titles, in order.
	 *
	 * @param string $html Sidebar HTML.
	 * @return string[]
	 */
	private function titles( $html ) {
		preg_match_all( '#<span>([^<]+)</span>#', $html, $matches );
		return $matches[1];
	}

	public function test_staff_see_only_the_areas_they_can_view() {
		$titles = $this->titles( $this->sidebar_for( array( 'storesuite_orders_view', 'storesuite_orders_edit' ) ) );

		$this->assertContains( 'Orders', $titles );
		$this->assertContains( 'All Orders', $titles );
		$this->assertNotContains( 'Add New Order', $titles, 'Adding needs Orders create.' );
		foreach ( array( 'Products', 'Coupons', 'Analytics', 'WP Dashboard' ) as $hidden ) {
			$this->assertNotContains( $hidden, $titles );
		}
		$this->assertContains( 'Account', $titles, 'Every staff member reaches their own account.' );
	}

	public function test_a_parent_shows_through_a_child_and_links_to_it() {
		$html   = $this->sidebar_for( array( 'storesuite_brands_view' ) );
		$titles = $this->titles( $html );

		$this->assertContains( 'Products', $titles );
		$this->assertContains( 'Brands', $titles );
		$this->assertNotContains( 'All Products', $titles );
		$this->assertNotContains( 'Categories', $titles );
		$this->assertMatchesRegularExpression(
			'#<a href="' . preg_quote( esc_url( storesuite_get_navigation_url( 'brands' ) ), '#' ) . '"[^>]*data-storesuite-tooltip="Products"#',
			$html,
			'Products links to Brands, the only part the user may open.'
		);
	}

	public function test_reviews_show_only_with_reviews_view_while_the_module_runs() {
		$this->assertNotContains( 'Reviews', $this->titles( $this->sidebar_for( array( 'storesuite_reviews_view' ) ) ), 'No Reviews item while the module is off.' );

		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();

		$titles = $this->titles( $this->sidebar_for( array( 'storesuite_reviews_view' ) ) );
		$this->assertContains( 'Reviews', $titles );
		$this->assertContains( 'All reviews', $titles );

		$titles = $this->titles( $this->sidebar_for( array( 'storesuite_products_view', 'storesuite_reviews_reply' ) ) );
		$this->assertNotContains( 'Reviews', $titles );
		$this->assertNotContains( 'All reviews', $titles );
	}

	public function test_store_owners_see_every_area() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		ob_start();
		( new DashboardMenu() )->add_dashboard_navigations();
		$titles = $this->titles( ob_get_clean() );

		foreach ( array( 'Products', 'Add New Product', 'Brands', 'Orders', 'Add New Order', 'Coupons', 'Analytics' ) as $title ) {
			$this->assertContains( $title, $titles );
		}
	}
}
