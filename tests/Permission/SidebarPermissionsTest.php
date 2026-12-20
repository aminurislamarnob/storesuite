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
		storesuite_tests_select_employee_manager();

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
		$this->assertSame(
			array( 'All reviews', 'Ratings by product' ),
			array_slice( $titles, array_search( 'All reviews', $titles, true ), 2 ),
			'Ratings by product follows All reviews.'
		);

		$titles = $this->titles( $this->sidebar_for( array( 'storesuite_products_view', 'storesuite_reviews_reply' ) ) );
		$this->assertNotContains( 'Reviews', $titles );
		$this->assertNotContains( 'All reviews', $titles );
		$this->assertNotContains( 'Ratings by product', $titles );
	}

	public function test_history_shows_only_with_history_view_while_the_module_runs() {
		$this->assertNotContains( 'History', $this->titles( $this->sidebar_for( array( 'storesuite_history_view' ) ) ), 'No History item while the module is off.' );

		( require STORESUITE_DIR . '/modules/edit-history/module.php' )->boot();

		$this->assertContains( 'History', $this->titles( $this->sidebar_for( array( 'storesuite_history_view' ) ) ) );
		$this->assertNotContains( 'History', $this->titles( $this->sidebar_for( array( 'storesuite_products_view' ) ) ) );
	}

	/**
	 * Add a comment to a post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Comment fields.
	 * @return int Comment ID.
	 */
	private function add_comment( $post_id, array $args = array() ) {
		return self::factory()->comment->create(
			array_merge(
				array(
					'comment_post_ID'  => $post_id,
					'comment_type'     => 'review',
					'comment_approved' => '0',
				),
				$args
			)
		);
	}

	/**
	 * The Reviews badge as the sidebar prints it.
	 *
	 * @param int    $count Number shown.
	 * @param string $label What screen readers hear.
	 * @return string
	 */
	private function reviews_badge( $count, $label ) {
		return '<span>Reviews</span> <span class="storesuite-menu-count"><span aria-hidden="true">' . $count . '</span><span class="screen-reader-text">' . $label . '</span></span>';
	}

	public function test_the_reviews_item_counts_reviews_waiting_for_approval() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$post    = self::factory()->post->create();

		$first = $this->add_comment( $product );
		$this->add_comment( $product );
		$this->add_comment( $product, array( 'comment_approved' => '1' ) );
		$this->add_comment( $product, array( 'comment_approved' => 'spam' ) );
		$this->add_comment( $product, array( 'comment_approved' => 'trash' ) );
		$this->add_comment( $product, array( 'comment_parent' => $first ) );
		$this->add_comment( $product, array( 'comment_type' => 'comment' ) );
		$this->add_comment( $post );

		$this->assertStringContainsString(
			$this->reviews_badge( 2, '2 reviews waiting for approval' ),
			$this->sidebar_for( array( 'storesuite_reviews_view' ) ),
			'Only pending top-level reviews on products count; replies, other comments and other statuses do not.'
		);
	}

	public function test_the_reviews_count_goes_only_to_users_with_reviews_view() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
		$this->add_comment( self::factory()->post->create( array( 'post_type' => 'product' ) ) );

		$this->assertStringContainsString(
			$this->reviews_badge( 1, '1 review waiting for approval' ),
			$this->sidebar_for( array( 'storesuite_reviews_view' ) )
		);

		$this->sidebar_for( array( 'storesuite_products_view', 'storesuite_reviews_reply' ) );
		$this->assertArrayNotHasKey( 'count', ( new DashboardMenu() )->get_dashboard_menus()['reviews'], 'Without Reviews view the number is not even looked up.' );

		add_filter(
			'storesuite_user_can',
			static function ( $allowed, $area ) {
				return 'reviews' === $area ? false : $allowed;
			},
			10,
			2
		);
		$this->assertStringNotContainsString(
			'storesuite-menu-count',
			$this->sidebar_for( array( 'storesuite_reviews_view' ) ),
			'Staff refused Reviews view (e.g. suspended) get no count.'
		);
	}

	public function test_store_owners_see_the_reviews_count() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->add_comment( $product );
		$this->add_comment( $product );
		$this->add_comment( $product );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		ob_start();
		( new DashboardMenu() )->add_dashboard_navigations();

		$this->assertStringContainsString( $this->reviews_badge( 3, '3 reviews waiting for approval' ), ob_get_clean() );
	}

	public function test_no_badge_when_no_review_waits() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
		$this->add_comment( self::factory()->post->create( array( 'post_type' => 'product' ) ), array( 'comment_approved' => '1' ) );

		$html = $this->sidebar_for( array( 'storesuite_reviews_view' ) );

		$this->assertContains( 'Reviews', $this->titles( $html ) );
		$this->assertStringNotContainsString( 'storesuite-menu-count', $html );
	}

	public function test_the_reviews_count_follows_every_review_change() {
		( require STORESUITE_DIR . '/modules/product-reviews/module.php' )->boot();
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$first   = $this->add_comment( $product );
		$this->sidebar_for( array( 'storesuite_reviews_view' ) );

		$count = static function () {
			ob_start();
			( new DashboardMenu() )->add_dashboard_navigations();
			preg_match( '#<span>Reviews</span> <span class="storesuite-menu-count"><span aria-hidden="true">(\d+)</span>#', ob_get_clean(), $matches );
			return $matches ? (int) $matches[1] : 0;
		};

		$this->assertSame( 1, $count() );

		$second = $this->add_comment( $product );
		$this->assertSame( 2, $count(), 'A new review.' );

		wp_set_comment_status( $first, 'approve' );
		$this->assertSame( 1, $count(), 'Approved.' );

		wp_set_comment_status( $first, 'hold' );
		$this->assertSame( 2, $count(), 'Unapproved.' );

		wp_spam_comment( $second );
		$this->assertSame( 1, $count(), 'Spammed.' );

		wp_unspam_comment( $second );
		$this->assertSame( 2, $count(), 'Not spam after all.' );

		wp_trash_comment( $first );
		$this->assertSame( 1, $count(), 'Trashed.' );

		wp_untrash_comment( $first );
		$this->assertSame( 2, $count(), 'Restored.' );

		wp_delete_comment( $second, true );
		$this->assertSame( 1, $count(), 'Deleted.' );

		$third = $this->add_comment( $product );
		$this->assertSame( 2, $count() );
		wp_update_comment(
			array(
				'comment_ID'       => $third,
				'comment_parent'   => $first,
				'comment_approved' => '0',
			)
		);
		$this->assertSame( 1, $count(), 'Edited into a reply.' );

		wp_trash_post( $product );
		$this->assertSame( 0, $count(), 'The product went to the trash with its reviews.' );

		wp_untrash_post( $product );
		$this->assertSame( 1, $count(), 'The product came back with its reviews.' );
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
