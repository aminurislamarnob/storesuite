<?php
/**
 * Product Reviews Module tests: registration, the permission area, the
 * dashboard page and its menu, the app config and the settings.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Modules\ProductReviews\Module;
use PluginizeLab\StoreSuite\Modules\ProductReviews\ReviewRepository;
use PluginizeLab\StoreSuite\Modules\ProductReviews\Settings;
use PluginizeLab\StoreSuite\Permission\Registry;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Modules\ProductReviews\Module.
 */
class ModuleTest extends StoreSuiteTestCase {

	/**
	 * Build a module instance pointing at the real bootstrap file.
	 *
	 * @return Module
	 */
	private function make_module() {
		return new Module( STORESUITE_DIR . '/modules/product-reviews/module.php' );
	}

	public function test_the_module_is_listed_and_starts_switched_off() {
		delete_option( Manager::ACTIVE_OPTION );
		$manager = pluginizelab_storesuite()->modules;

		$this->assertArrayHasKey( 'product-reviews', $manager->get_all() );
		$this->assertFalse( $manager->is_active( 'product-reviews' ) );
	}

	public function test_module_metadata() {
		$module = $this->make_module();

		$this->assertSame( 'product-reviews', $module->get_slug() );
		$this->assertSame( 'Product Reviews', $module->get_name() );
		$this->assertNotEmpty( $module->get_description() );
		$this->assertSame( array( 'woocommerce/woocommerce.php' ), $module->get_requires() );
		$this->assertSame( 'reviews', $module->get_icon() );
		$this->assertTrue( $module->has_settings() );
		$this->assertSame( Settings::get_schema(), $module->get_settings_schema() );
	}

	public function test_booting_adds_the_reviews_page_menu_area_and_routes() {
		$before = $this->dashboard_surface();
		$this->assertArrayNotHasKey( 'reviews', $before['menus'] );
		$this->assertArrayNotHasKey( 'reviews', $before['query_vars'] );

		$this->make_module()->boot();
		$after = $this->dashboard_surface();

		$this->assertArrayHasKey( 'reviews', $after['menus'] );
		$this->assertSame( 'reviews', $after['query_vars']['reviews'] );
		$this->assertSame( array( 'reviews', 'view' ), $after['endpoint_areas']['reviews'] );
		$this->assertArrayHasKey( 'reviews', Registry::areas() );
		$this->assertArrayHasKey( 'endpoint:reviews', $after['permission_list'] );
		$this->assertSame( array( 'needs' => 'reviews.view' ), $after['permission_list']['rest:GET /storesuite/v1/reviews'] );
		$this->assertTrue( has_action( 'rest_api_init' ) > 0 );
	}

	/**
	 * What the dashboard filters return right now.
	 *
	 * @return array
	 */
	private function dashboard_surface() {
		return array(
			'menus'           => apply_filters( 'storesuite_dashboard_menus', array() ),
			'query_vars'      => apply_filters( 'storesuite_query_var_filter', array() ),
			'endpoint_areas'  => apply_filters( 'storesuite_endpoint_capability_map', array() ),
			'permission_list' => apply_filters( 'storesuite_permission_list', array() ),
		);
	}

	public function test_the_menu_item_opens_all_reviews_for_users_with_reviews_view() {
		$menus = $this->make_module()->register_menu( array() );
		$item  = $menus['reviews'];

		$this->assertSame( 'Reviews', $item['title'] );
		$this->assertSame( storesuite_get_navigation_url( 'reviews' ), $item['url'] );
		$this->assertSame( 'storesuite_reviews_view', $item['permission'] );
		$this->assertSame( array( 'all-reviews', 'ratings-by-product' ), array_keys( $item['submenu'] ) );
		$this->assertSame(
			array(
				'title'      => 'All reviews',
				'url'        => storesuite_get_navigation_url( 'reviews' ),
				'permission' => 'storesuite_reviews_view',
				'endpoint'   => 'reviews',
				'view'       => 'list',
				'default'    => true,
			),
			$item['submenu']['all-reviews']
		);
	}

	public function test_the_menu_item_has_a_ratings_by_product_view() {
		$menus = $this->make_module()->register_menu( array() );

		$this->assertSame(
			array(
				'title'      => 'Ratings by product',
				'url'        => add_query_arg( 'view', 'ratings', storesuite_get_navigation_url( 'reviews' ) ),
				'permission' => 'storesuite_reviews_view',
				'endpoint'   => 'reviews',
				'view'       => 'ratings',
			),
			$menus['reviews']['submenu']['ratings-by-product']
		);
	}

	public function test_both_views_and_the_ratings_route_are_on_the_permission_list() {
		$entries = $this->make_module()->register_permission_list( array() );

		$this->assertSame(
			array(
				array(
					'label'   => 'reviews list',
					'request' => array(),
					'needs'   => 'reviews.view',
				),
				array(
					'label'   => 'ratings by product',
					'request' => array( 'view' => 'ratings' ),
					'needs'   => 'reviews.view',
				),
			),
			$entries['endpoint:reviews']['variants']
		);
		$this->assertSame( array( 'needs' => 'reviews.view' ), $entries['rest:GET /storesuite/v1/reviews/products'] );
	}

	public function test_the_menu_item_follows_coupons() {
		$menus = $this->make_module()->register_menu(
			array_fill_keys( array( 'dashboard', 'products', 'orders', 'coupons', 'analytics', 'edit-account-details' ), array() )
		);

		$this->assertSame( array( 'dashboard', 'products', 'orders', 'coupons', 'reviews', 'analytics', 'edit-account-details' ), array_keys( $menus ) );
	}

	public function test_the_menu_item_goes_before_account_details_without_coupons() {
		$menus = $this->make_module()->register_menu( array_fill_keys( array( 'dashboard', 'edit-account-details', 'logout' ), array() ) );

		$this->assertSame( array( 'dashboard', 'reviews', 'edit-account-details', 'logout' ), array_keys( $menus ) );

		$menus = $this->make_module()->register_menu( array_fill_keys( array( 'dashboard' ), array() ) );
		$this->assertSame( array( 'dashboard', 'reviews' ), array_keys( $menus ) );
	}

	public function test_the_page_title_names_the_view() {
		$module = $this->make_module();

		$this->assertSame( 'All reviews', $module->endpoint_title( '' ) );

		$_GET['view'] = 'ratings';
		$this->assertSame( 'Ratings by product', $module->endpoint_title( '' ) );

		$_GET['view'] = 'unknown';
		$this->assertSame( 'All reviews', $module->endpoint_title( '' ), 'Unknown views fall back to the list.' );
		unset( $_GET['view'] );
	}

	/**
	 * Render load_template() output for the current user.
	 *
	 * @param array $query_vars Query vars to pass.
	 * @return string
	 */
	private function render_template( array $query_vars ) {
		ob_start();
		$this->make_module()->load_template( $query_vars );
		return ob_get_clean();
	}

	public function test_the_page_renders_nothing_off_the_reviews_endpoint() {
		$this->assertSame( '', $this->render_template( array( 'products' => '' ) ) );
	}

	public function test_the_page_needs_reviews_view() {
		$this->sign_in_as_staff( 'products.view', 'reviews.reply' );
		$this->assertStringContainsString( 'Permission denied', $this->render_template( array( 'reviews' => '' ) ) );

		$this->sign_in_as_staff( 'reviews.view' );
		$html = $this->render_template( array( 'reviews' => '' ) );
		$this->assertStringNotContainsString( 'Permission denied', $html );
		$this->assertStringContainsString( 'id="storesuite-reviews-app"', $html );
	}

	public function test_the_ratings_view_needs_reviews_view() {
		$_GET['view'] = 'ratings';

		$this->sign_in_as_staff( 'products.view' );
		$this->assertStringContainsString( 'Permission denied', $this->render_template( array( 'reviews' => '' ) ) );

		$this->sign_in_as_staff( 'reviews.view' );
		$this->assertStringContainsString( 'id="storesuite-reviews-app"', $this->render_template( array( 'reviews' => '' ) ) );

		unset( $_GET['view'] );
	}

	public function test_the_app_config_carries_the_users_review_actions() {
		$this->create_dashboard_page();
		update_option( Settings::OPTION_KEY, array( 'per_page' => 15 ) );
		$this->sign_in_as_staff( 'reviews.view', 'reviews.reply' );
		// The area is registered while the module runs.
		$this->make_module()->boot();

		$config = $this->make_module()->get_app_config();

		$this->assertSame( array( 'view', 'reply' ), $config['can'] );
		$this->assertSame( 15, $config['perPage'] );
		$this->assertSame( storesuite_get_navigation_url( 'reviews' ), $config['baseUrl'] );
		$this->assertSame(
			array(
				array(
					'key'   => 'list',
					'label' => 'All reviews',
				),
				array(
					'key'   => 'ratings',
					'label' => 'Ratings by product',
				),
			),
			$config['views']
		);
		$this->assertSame( esc_url_raw( rest_url() ), $config['root'] );
		$this->assertNotEmpty( $config['nonce'] );
		$this->assertStringContainsString( '<svg', $config['emptyImage'] );
		$this->assertNotSame( storesuite_get_not_found_image( 'no-such-icon' ), $config['emptyImage'], 'The empty list shows the Reviews icon.' );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertSame( array( 'view', 'moderate', 'edit', 'reply', 'delete' ), $this->make_module()->get_app_config()['can'], 'Store owners hold every action.' );
	}

	public function test_the_app_config_says_whether_new_reviews_are_on() {
		update_option( 'woocommerce_enable_reviews', 'yes' );
		$this->assertTrue( $this->make_module()->get_app_config()['reviewsEnabled'] );

		update_option( 'woocommerce_enable_reviews', 'no' );
		$this->assertFalse( $this->make_module()->get_app_config()['reviewsEnabled'] );
	}

	public function test_switching_the_module_back_on_counts_waiting_reviews_afresh() {
		$product = self::factory()->product->create();
		$review  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product->get_id(),
				'comment_type'     => 'review',
				'comment_approved' => '0',
			)
		);
		$this->assertSame( 1, ReviewRepository::pending_count() );

		// The review is approved while the module is off, so nothing watches.
		wp_set_comment_status( $review, 'approve' );
		$this->make_module()->activate();

		$this->assertSame( 0, ReviewRepository::pending_count() );
	}

	public function test_uninstall_deletes_the_settings_and_keeps_the_reviews() {
		$product = self::factory()->product->create();
		$review  = self::factory()->comment->create(
			array(
				'comment_post_ID' => $product->get_id(),
				'comment_type'    => 'review',
			)
		);
		update_option( Settings::OPTION_KEY, array( 'per_page' => 30 ) );

		$this->make_module()->uninstall();

		$this->assertFalse( get_option( Settings::OPTION_KEY ) );
		$this->assertNotNull( get_comment( $review ) );
	}

	public function test_the_reviews_area_offers_view_moderate_edit_reply_and_delete() {
		add_filter( 'storesuite_capability_registry', array( $this->make_module(), 'register_capability' ) );

		$areas = Registry::areas();

		$this->assertSame( 'Reviews', $areas['reviews']['label'] );
		$this->assertSame( array( 'view', 'moderate', 'edit', 'reply', 'delete' ), $areas['reviews']['actions'] );
		$this->assertSame( array( 'reviews', 'moderate' ), Registry::parse_cap( 'storesuite_reviews_moderate' ) );
		$this->assertSame( array( 'reviews', 'reply' ), Registry::parse_cap( 'storesuite_reviews_reply' ) );
		$this->assertSame(
			array( 'reviews' => array( 'view', 'reply' ) ),
			Registry::normalize( array( 'reviews' => array( 'reply' ) ) ),
			'Moderate, edit, reply and delete imply view.'
		);
	}
}
