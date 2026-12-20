<?php
/**
 * Edit History module tests: switched off it leaves no trace, switched on it
 * adds its page, menu item and permission.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\DashboardMenu;
use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Modules\EditHistory\Retention;
use PluginizeLab\StoreSuite\Permission\PermissionList;
use PluginizeLab\StoreSuite\Permission\Registry;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Tests for the module as the Modules screen and the dashboard see it.
 */
class ModuleTest extends StoreSuiteAjaxTestCase {

	use EditHistoryPage;

	/**
	 * What the Products list got back for the last edit.
	 *
	 * @var array
	 */
	private $edit_response;

	/**
	 * Start without the tables: activating creates them, inside each test as
	 * temporary tables.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::uninstall();
	}

	/**
	 * Put the tables back for the other test classes.
	 */
	public static function wpTearDownAfterClass() {
		Installer::install();
	}

	/**
	 * Start with every module off and no job scheduled, signed in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Manager::ACTIVE_OPTION );
		as_unschedule_all_actions( Retention::HOOK );
		$this->create_dashboard_page();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Change a product's status on the Products list.
	 *
	 * @param string $name   Product name.
	 * @param string $status New status.
	 * @return int Product ID.
	 */
	private function edit_status_inline( $name, $status ) {
		$product_id = self::factory()->product->create( array( 'name' => $name ) )->get_id();
		$response   = $this->do_ajax(
			'storesuite_product_inline_edit',
			array(
				'product_id' => $product_id,
				'field'      => 'status',
				'value'      => $status,
			)
		);
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->edit_response = $response['data'];

		return $product_id;
	}

	public function test_the_module_is_listed_and_starts_switched_off() {
		$manager = pluginizelab_storesuite()->modules;
		$module  = $manager->get_all()['edit-history'] ?? null;

		$this->assertNotNull( $module );
		$this->assertSame( 'Edit History', $module->get_name() );
		$this->assertNotEmpty( $module->get_description() );
		$this->assertSame( array( 'woocommerce/woocommerce.php' ), $module->get_requires() );
		$this->assertFalse( $manager->is_active( 'edit-history' ) );
	}

	public function test_switched_off_it_records_nothing_and_adds_nothing_to_the_dashboard() {
		$product_id = $this->edit_status_inline( 'Beanie', 'draft' );

		$this->assertSame( 'draft', get_post_status( $product_id ), 'The edit itself works as before.' );
		$this->assertSame( array( 'message', 'row' ), array_keys( $this->edit_response ), 'No Undo is offered.' );
		$this->assertFalse( has_action( 'wp_ajax_storesuite_undo_edit' ) );
		$this->assertArrayNotHasKey( 'edit-history', ( new DashboardMenu() )->get_dashboard_menus() );
		$this->assertArrayNotHasKey( 'history', Registry::areas() );
		$this->assertArrayNotHasKey( 'endpoint:edit-history', PermissionList::all() );
		$this->assertStringNotContainsString( 'storesuite-history', $this->history_page() );
		$this->assertStringNotContainsString( 'storesuite-history', $this->dashboard_page( 'edit-product', $product_id ) );

		$this->switch_module_on();
		$this->assertSame( array(), $this->history_entries(), 'The edit made before is not listed.' );
	}

	public function test_switched_on_it_adds_the_history_page_and_its_permission() {
		$this->switch_module_on();

		$item = ( new DashboardMenu() )->get_dashboard_menus()['edit-history'];
		$this->assertSame( 'History', $item['title'] );
		$this->assertSame( storesuite_get_navigation_url( 'edit-history' ), $item['url'] );
		$this->assertSame( 'storesuite_history_view', $item['permission'] );

		$area = Registry::areas()['history'];
		$this->assertSame( 'History', $area['label'] );
		$this->assertSame( array( 'view' ), $area['actions'] );

		$this->assertSame( 'History', apply_filters( 'storesuite_endpoint_edit-history_title', '' ) );
	}

	/**
	 * Let modules be switched on as on the Modules screen, with WooCommerce
	 * counted as active.
	 *
	 * @return Manager
	 */
	private function manager() {
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );

		return pluginizelab_storesuite()->modules;
	}

	/**
	 * Go through a new page request: whatever is done in it meets only the
	 * hooks of the modules that are active when it starts.
	 *
	 * @param callable $request What happens in the request.
	 * @return mixed What it returns.
	 */
	private function in_a_new_request( callable $request ) {
		global $wp_filter;

		$copy = static function ( $hooks ) {
			return array_map(
				static function ( $hook ) {
					return clone $hook;
				},
				$hooks
			);
		};
		$kept = $copy( $wp_filter );

		// Only the modules act on this `init`, the rest of the site has booted.
		$wp_filter['init'] = new \WP_Hook();
		( new Manager() )->boot_active();
		do_action( 'init' );

		try {
			return $request();
		} finally {
			$wp_filter = $kept;
		}
	}

	/**
	 * When the daily clean-up runs next.
	 *
	 * @return int|bool Timestamp, false when it is not scheduled.
	 */
	private function next_cleanup() {
		return as_next_scheduled_action( Retention::HOOK, array(), 'storesuite' );
	}

	public function test_deactivating_keeps_the_history_and_stops_recording() {
		$manager = $this->manager();

		$this->assertTrue( $manager->activate( 'edit-history' ) );
		$this->in_a_new_request(
			function () {
				$this->edit_status_inline( 'Beanie', 'draft' );
			}
		);

		$manager->deactivate( 'edit-history' );
		$this->in_a_new_request(
			function () {
				$this->edit_status_inline( 'Cap', 'draft' );
				$this->assertStringNotContainsString( 'Beanie', $this->history_page() );
			}
		);

		$manager->activate( 'edit-history' );
		$listed = $this->in_a_new_request( array( $this, 'history_entries' ) );
		$this->assertSame( array( 'Beanie' ), wp_list_pluck( $listed, 'summary' ) );
	}

	public function test_the_daily_cleanup_is_scheduled_while_the_module_is_on() {
		$manager = $this->manager();
		$this->assertFalse( $this->next_cleanup() );

		$manager->activate( 'edit-history' );
		$this->assertIsInt( $this->next_cleanup() );

		$manager->deactivate( 'edit-history' );
		$this->assertFalse( $this->next_cleanup() );

		$this->in_a_new_request( '__return_true' );
		$this->assertFalse( $this->next_cleanup(), 'Nothing schedules it again while the module is off.' );
	}

	public function test_a_module_switched_on_before_there_was_a_cleanup_gets_one_on_the_next_request() {
		$this->manager()->activate( 'edit-history' );
		as_unschedule_all_actions( Retention::HOOK );
		$this->assertFalse( $this->next_cleanup() );

		$this->in_a_new_request( '__return_true' );
		$scheduled = $this->next_cleanup();
		$this->assertIsInt( $scheduled );
		$this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, $scheduled );

		$this->in_a_new_request( '__return_true' );
		$jobs = as_get_scheduled_actions(
			array(
				'hook'   => Retention::HOOK,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			)
		);
		$this->assertCount( 1, $jobs, 'A later request adds no second one.' );
		$this->assertSame( DAY_IN_SECONDS, (int) reset( $jobs )->get_schedule()->get_recurrence() );
	}
}
