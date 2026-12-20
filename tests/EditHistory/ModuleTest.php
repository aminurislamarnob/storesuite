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
	 * Start with every module off, signed in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Manager::ACTIVE_OPTION );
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

	public function test_activating_creates_the_tables_and_deactivating_keeps_the_history() {
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		$manager = pluginizelab_storesuite()->modules;

		$this->assertTrue( $manager->activate( 'edit-history' ) );
		$this->switch_module_on();
		$this->edit_status_inline( 'Beanie', 'draft' );
		$manager->deactivate( 'edit-history' );
		$manager->activate( 'edit-history' );

		$this->assertSame( 'Beanie', $this->history_entries()[0]['summary'] );
	}
}
