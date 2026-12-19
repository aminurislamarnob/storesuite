<?php
/**
 * Core Installer + Upgrader + Helper tests: dashboard page creation and
 * reuse, page-state labelling, page-ID lookup, and version migrations.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests;

use PluginizeLab\StoreSuite\Helper;
use PluginizeLab\StoreSuite\Installer;
use PluginizeLab\StoreSuite\Upgrader;
use WP_UnitTestCase;

/**
 * Tests for PluginizeLab\StoreSuite\Installer, Upgrader, and Helper.
 */
class InstallerUpgraderTest extends WP_UnitTestCase {

	/**
	 * Create WooCommerce's HPOS tables before PHPUnit starts its transaction.
	 */
	public static function wpSetUpBeforeClass() {
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
	}

	/**
	 * Clean the options the installer/upgrader write.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( 'storesuite_myshopdashboard_page_id' );
		delete_option( 'storesuite_settings' );
		delete_option( Upgrader::DB_VERSION_OPTION );
		delete_option( 'storesuite_flush_rewrite_rules' );
	}

	/*
	|-----------------------------------------------------------------------
	| Installer::create_plugin_page()
	|-----------------------------------------------------------------------
	*/

	public function test_create_plugin_page_creates_the_dashboard_page_with_the_shortcode() {
		Installer::create_plugin_page();

		$page_id = (int) get_option( 'storesuite_myshopdashboard_page_id' );
		$this->assertGreaterThan( 0, $page_id );

		$page = get_post( $page_id );
		$this->assertSame( 'page', $page->post_type );
		$this->assertSame( 'publish', $page->post_status );
		$this->assertStringContainsString( '[storesuite_dashboard]', $page->post_content );

		// The page ID is mirrored into the settings option (read by
		// storesuite_get_navigation_url / storesuite_is_dashboard_page).
		$this->assertSame( $page_id, (int) storesuite_get_option_by_key( 'storesuite_dashboard_page_id' ) );
	}

	public function test_create_plugin_page_reuses_a_valid_existing_page() {
		Installer::create_plugin_page();
		$first_id = (int) get_option( 'storesuite_myshopdashboard_page_id' );

		Installer::create_plugin_page();

		$this->assertSame( $first_id, (int) get_option( 'storesuite_myshopdashboard_page_id' ), 'Reinstalling must not create a duplicate page.' );
	}

	public function test_create_plugin_page_adopts_an_unlinked_page_holding_the_shortcode() {
		// The option is gone but a page with the shortcode exists (e.g. after
		// a botched migration): it must be adopted, not duplicated.
		$existing = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'My Custom Dashboard',
				'post_content' => '<!-- wp:shortcode -->[storesuite_dashboard]<!-- /wp:shortcode -->',
			)
		);

		Installer::create_plugin_page();

		$this->assertSame( $existing, (int) get_option( 'storesuite_myshopdashboard_page_id' ) );
	}

	public function test_create_plugin_page_restores_a_trashed_dashboard_page() {
		Installer::create_plugin_page();
		$page_id = (int) get_option( 'storesuite_myshopdashboard_page_id' );

		wp_trash_post( $page_id );

		Installer::create_plugin_page();

		$this->assertSame( $page_id, (int) get_option( 'storesuite_myshopdashboard_page_id' ) );
		$this->assertSame( 'publish', get_post_status( $page_id ), 'The trashed page is restored instead of recreated.' );
	}

	public function test_display_post_states_labels_the_dashboard_page() {
		Installer::create_plugin_page();
		$page_id = (int) get_option( 'storesuite_myshopdashboard_page_id' );

		$installer = new Installer();

		$states = $installer->add_display_post_states( array(), get_post( $page_id ) );
		$this->assertArrayHasKey( 'storesuite_page_for_dashboard', $states );

		$other  = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );
		$states = $installer->add_display_post_states( array(), $other );
		$this->assertArrayNotHasKey( 'storesuite_page_for_dashboard', $states );
	}

	/*
	|-----------------------------------------------------------------------
	| Helper::storesuite_get_page_id()
	|-----------------------------------------------------------------------
	*/

	public function test_helper_page_id_lookup_is_filterable_and_defaults_to_minus_one() {
		$this->assertSame( -1, Helper::storesuite_get_page_id( 'myshopdashboard' ) );

		update_option( 'storesuite_myshopdashboard_page_id', '42' );
		$this->assertSame( 42, Helper::storesuite_get_page_id( 'myshopdashboard' ) );

		add_filter(
			'storesuite_get_myshopdashboard_page_id',
			function () {
				return 7;
			}
		);
		$this->assertSame( 7, Helper::storesuite_get_page_id( 'myshopdashboard' ) );
	}

	/*
	|-----------------------------------------------------------------------
	| Upgrader::maybe_upgrade()
	|-----------------------------------------------------------------------
	*/

	public function test_upgrade_from_scratch_flags_a_rewrite_flush_and_stamps_the_version() {
		( new Upgrader() )->maybe_upgrade();

		$this->assertSame( STORESUITE_PLUGIN_VERSION, get_option( Upgrader::DB_VERSION_OPTION ) );
		$this->assertNotFalse( get_option( 'storesuite_flush_rewrite_rules' ), 'The 1.1.0 migration schedules a rewrite flush.' );
	}

	public function test_upgrade_is_skipped_when_already_current() {
		update_option( Upgrader::DB_VERSION_OPTION, STORESUITE_PLUGIN_VERSION );

		( new Upgrader() )->maybe_upgrade();

		$this->assertFalse( get_option( 'storesuite_flush_rewrite_rules' ), 'No migration may run when the DB version is current.' );
	}

	public function test_upgrade_from_a_mid_version_runs_only_the_outstanding_migrations() {
		// 1.1.2 sits between the two known migrations: only 1.1.4 should run.
		update_option( Upgrader::DB_VERSION_OPTION, '1.1.2' );

		( new Upgrader() )->maybe_upgrade();

		$this->assertNotFalse( get_option( 'storesuite_flush_rewrite_rules' ) );
		$this->assertSame( STORESUITE_PLUGIN_VERSION, get_option( Upgrader::DB_VERSION_OPTION ) );
	}
	/**
	 * Recount sales in both WooCommerce order stores.
	 *
	 * @dataProvider order_storage_modes
	 * @param string $hpos Whether HPOS is authoritative.
	 */
	public function test_sales_recount_restores_only_missing_recorded_sales( $hpos ) {
		add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', '__return_empty_string' );
		update_option( Upgrader::DB_VERSION_OPTION, '1.5.1' );
		delete_option( 'storesuite_sales_recount_cursor' );

		$restored = new \WC_Product_Simple();
		$restored->set_name( 'Restore these sales' );
		$restored->save();
		$retained = new \WC_Product_Simple();
		$retained->set_name( 'Keep these sales' );
		$retained->save();

		$order = wc_create_order();
		$order->add_product( $restored, 5 );
		$order->add_product( $retained, 2 );
		$order->update_status( 'processing' );
		$this->assertSame( 5, wc_get_product( $restored->get_id() )->get_total_sales() );

		$pending = wc_create_order();
		$pending->add_product( $restored, 7 );
		$pending->save();

		$products = \WC_Data_Store::load( 'product' );
		$products->update_product_sales( $restored->get_id(), 0 );
		$products->update_product_sales( $retained->get_id(), 10 );

		// Use WooCommerce's normal writes for the fixtures. MySQL cannot reopen
		// the temporary HPOS address table twice in the order CRUD queries.
		if ( 'yes' === $hpos ) {
			global $wpdb;
			$wpdb->insert( $wpdb->prefix . 'wc_orders', array( 'id' => $order->get_id(), 'type' => 'shop_order' ) );
			$wpdb->insert( $wpdb->prefix . 'wc_order_operational_data', array( 'order_id' => $order->get_id(), 'recorded_sales' => 1 ) );
			remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', '__return_empty_string' );
			add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static function () {
				return 'yes';
			} );
		}

		( new Upgrader() )->maybe_upgrade();
		$hook = 'storesuite_recount_product_sales';
		$this->assertTrue( as_has_scheduled_action( $hook, array( 0 ), 'storesuite' ) );
		$this->assertSame( 0, wc_get_product( $restored->get_id() )->get_total_sales() );

		do_action( $hook, 0 );
		$this->assertSame( 5, wc_get_product( $restored->get_id() )->get_total_sales() );
		$this->assertSame( 10, wc_get_product( $retained->get_id() )->get_total_sales() );

		do_action( $hook, 0 );
		$this->assertSame( 5, wc_get_product( $restored->get_id() )->get_total_sales() );
		$this->assertSame( 'complete', get_option( 'storesuite_sales_recount_cursor' ) );
	}

	public function test_sales_recount_runs_for_a_1_0_install_that_stored_no_version() {
		// 1.0.x created the dashboard page and settings but stored no DB version.
		Installer::create_plugin_page();
		delete_option( 'storesuite_sales_recount_cursor' );

		( new Upgrader() )->maybe_upgrade();

		$this->assertSame( '0', get_option( 'storesuite_sales_recount_cursor' ) );
		$this->assertTrue( as_has_scheduled_action( 'storesuite_recount_product_sales', array( 0 ), 'storesuite' ) );
	}

	public function test_sales_recount_is_skipped_on_a_first_activation() {
		delete_option( 'storesuite_sales_recount_cursor' );
		as_unschedule_all_actions( 'storesuite_recount_product_sales', null, 'storesuite' );

		pluginizelab_storesuite()->activate();
		( new Upgrader() )->maybe_upgrade();

		$this->assertSame( 'complete', get_option( 'storesuite_sales_recount_cursor' ) );
		$this->assertFalse( as_has_scheduled_action( 'storesuite_recount_product_sales', null, 'storesuite' ) );
	}

	public function test_sales_recount_runs_when_an_earlier_install_is_activated_again() {
		Installer::create_plugin_page();
		delete_option( 'storesuite_sales_recount_cursor' );

		pluginizelab_storesuite()->activate();
		( new Upgrader() )->maybe_upgrade();

		$this->assertSame( '0', get_option( 'storesuite_sales_recount_cursor' ) );
		$this->assertTrue( as_has_scheduled_action( 'storesuite_recount_product_sales', array( 0 ), 'storesuite' ) );
	}

	public function test_sales_recount_retries_when_woocommerce_updates_the_count() {
		add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', '__return_empty_string' );
		update_option( Upgrader::DB_VERSION_OPTION, '1.5.1' );
		delete_option( 'storesuite_sales_recount_cursor' );

		$product = new \WC_Product_Simple();
		$product->set_name( 'Sales update during repair' );
		$product->save();
		$order = wc_create_order();
		$order->add_product( $product, 5 );
		$order->update_status( 'processing' );

		$product_id = $product->get_id();
		$store      = \WC_Data_Store::load( 'product' );
		$store->update_product_sales( $product_id, 0 );
		( new Upgrader() )->maybe_upgrade();

		$record_sale = static function ( $query ) use ( $product_id, $store ) {
			if ( false !== strpos( $query, "post_id = {$product_id} AND meta_key = 'total_sales' AND meta_value + 0 = 0" ) ) {
				$store->update_product_sales( $product_id, 6 );
			}
			return $query;
		};
		add_filter( 'query', $record_sale );
		try {
			( new \PluginizeLab\StoreSuite\Product\SalesRecount() )->run( 0 );
			$this->fail( 'The sales repair must retry when WooCommerce has already updated the total.' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'Product sales changed', $e->getMessage() );
		} finally {
			remove_filter( 'query', $record_sale );
		}

		$this->assertSame( '0', get_option( 'storesuite_sales_recount_cursor' ) );
		( new \PluginizeLab\StoreSuite\Product\SalesRecount() )->run( 0 );
		$this->assertSame( 6, wc_get_product( $product_id )->get_total_sales() );
		$this->assertSame( 'complete', get_option( 'storesuite_sales_recount_cursor' ) );
	}

	public function test_sales_repair_resumes_order_item_index_across_jobs() {
		global $wpdb;
		$repair = new \PluginizeLab\StoreSuite\Product\SalesRecount();
		update_option( $repair::CURSOR, '0' );
		$items = $wpdb->prefix . 'woocommerce_order_items';
		self::factory()->post->create( array( 'post_type' => 'product' ) );
		for ( $i = 0; $i < $repair::ITEM_BATCH; ++$i ) {
			$wpdb->insert( $items, array( 'order_item_name' => 'Fixture', 'order_item_type' => 'line_item', 'order_id' => 1 ) );
		}
		$repair->run( 0 );
		$this->assertGreaterThan( 0, (int) get_option( $repair::ITEM_CURSOR ) );
		$this->assertSame( '0', get_option( $repair::CURSOR ) );
		$repair->run( 0 );
		$this->assertSame( 'complete', get_option( $repair::CURSOR ) );
		$this->assertFalse( get_option( $repair::ITEM_CURSOR ) );
	}

	public function test_sales_recount_checkpoints_and_schedules_another_batch() {
		update_option( Upgrader::DB_VERSION_OPTION, '1.5.1' );
		delete_option( 'storesuite_sales_recount_cursor' );
		$ids = self::factory()->post->create_many( 100, array( 'post_type' => 'product' ) );

		( new Upgrader() )->maybe_upgrade();
		do_action( 'storesuite_recount_product_sales', 0 );

		$last_id = (int) end( $ids );
		$this->assertSame( (string) $last_id, get_option( 'storesuite_sales_recount_cursor' ) );
		$this->assertTrue( as_has_scheduled_action( 'storesuite_recount_product_sales', array( $last_id ), 'storesuite' ) );

		do_action( 'storesuite_recount_product_sales', $last_id );
		$this->assertSame( 'complete', get_option( 'storesuite_sales_recount_cursor' ) );
	}

	/**
	 * WooCommerce order store fixtures.
	 *
	 * @return array
	 */
	public function order_storage_modes() {
		return array(
			'legacy orders' => array( 'no' ),
			'HPOS orders'   => array( 'yes' ),
		);
	}

}
