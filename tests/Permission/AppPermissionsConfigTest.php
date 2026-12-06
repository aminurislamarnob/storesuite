<?php
/**
 * The Customers and Inventory apps receive the user's actions, so they show
 * only the controls the user can use.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Permission;

use PluginizeLab\StoreSuite\Modules\Customers\Assets as CustomersAssets;
use PluginizeLab\StoreSuite\Modules\Customers\Installer as CustomersInstaller;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Installer as InventoryInstaller;
use PluginizeLab\StoreSuite\Modules\InventoryManager\Module as InventoryModule;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Boots both modules and enqueues each app on its own endpoint.
 */
class AppPermissionsConfigTest extends StoreSuiteTestCase {

	/**
	 * The stand-in build file this class wrote, if the real build was missing.
	 *
	 * @var string
	 */
	private static $stub_asset_file = '';

	/**
	 * Whether this class also created the build directory.
	 *
	 * @var bool
	 */
	private static $made_build_dir = false;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		CustomersInstaller::install();
		InventoryInstaller::install();

		// The Inventory app loads only when its build exists, and a checkout
		// that never ran `npm run build` (CI) has none.
		$asset_file = self::inventory_build_dir() . '/script.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			self::$made_build_dir = ! is_dir( dirname( $asset_file ) );
			wp_mkdir_p( dirname( $asset_file ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $asset_file, "<?php return array( 'dependencies' => array(), 'version' => 'test' );\n" );
			self::$stub_asset_file = $asset_file;
		}
	}

	/**
	 * Remove the stand-in build.
	 */
	public static function wpTearDownAfterClass() {
		if ( self::$stub_asset_file ) {
			unlink( self::$stub_asset_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			if ( self::$made_build_dir ) {
				rmdir( dirname( self::$stub_asset_file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
			self::$stub_asset_file = '';
		}
	}

	/**
	 * Where the Inventory app's build lives.
	 *
	 * @return string
	 */
	private static function inventory_build_dir() {
		return STORESUITE_DIR . '/modules/inventory-manager/assets/build';
	}

	/**
	 * Boot the modules and start from an empty script registry.
	 */
	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		foreach ( array( 'customers', 'inventory-manager' ) as $slug ) {
			( require STORESUITE_DIR . '/modules/' . $slug . '/module.php' )->boot();
		}
		// The modules add their endpoints to the dashboard query vars.
		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();
	}

	/**
	 * Reset the scripts and the request's query vars.
	 */
	public function tear_down() {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp']->query_vars = array();
		parent::tear_down();
		pluginizelab_storesuite()->get_storesuite_query()->init_query_vars();
	}

	/**
	 * Pretend the request is for a dashboard endpoint, with a fresh script
	 * registry.
	 *
	 * @param string $endpoint Endpoint key.
	 */
	private function visit( $endpoint ) {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$vars                  = pluginizelab_storesuite()->get_storesuite_query()->query_vars;
		$this->assertArrayHasKey( $endpoint, $vars );
		$GLOBALS['wp']->query_vars = array( $vars[ $endpoint ] => '' );
	}

	/**
	 * The config an app was given, decoded.
	 *
	 * @param string $handle Script handle.
	 * @param string $global Config variable name.
	 * @return array|null Null when the script is not enqueued.
	 */
	private function config_of( $handle, $global ) {
		if ( ! wp_script_is( $handle, 'enqueued' ) ) {
			return null;
		}

		$inline = implode( '', (array) wp_scripts()->get_data( $handle, 'before' ) );
		$this->assertMatchesRegularExpression( '/' . preg_quote( $global, '/' ) . ' = (\{.*\});?$/s', $inline );
		preg_match( '/' . preg_quote( $global, '/' ) . ' = (\{.*?\});?$/s', $inline, $match );

		return json_decode( $match[1], true );
	}

	public function test_the_inventory_app_loads_only_with_view_and_gets_the_users_actions() {
		$module = new InventoryModule( STORESUITE_DIR . '/modules/inventory-manager/module.php' );

		$this->sign_in_as_staff( 'products.view' );
		$this->visit( 'inventory' );
		$module->enqueue_assets();
		$this->assertNull( $this->config_of( 'storesuite-inventory-manager', 'window.StoreSuiteInventory' ), 'Not loaded without Inventory view.' );

		$this->sign_in_as_staff( 'inventory.view' );
		$this->visit( 'inventory' );
		$module->enqueue_assets();
		$this->assertSame( array( 'view' ), $this->config_of( 'storesuite-inventory-manager', 'window.StoreSuiteInventory' )['can'] );

		$this->sign_in_as_staff( 'inventory.view', 'inventory.edit' );
		$this->visit( 'inventory' );
		$module->enqueue_assets();
		$this->assertSame( array( 'view', 'edit' ), $this->config_of( 'storesuite-inventory-manager', 'window.StoreSuiteInventory' )['can'] );

		$this->sign_in_as_staff( 'inventory.view', 'inventory.export' );
		$this->visit( 'inventory' );
		$module->enqueue_assets();
		$this->assertSame( array( 'view', 'export' ), $this->config_of( 'storesuite-inventory-manager', 'window.StoreSuiteInventory' )['can'], 'The Export button follows Inventory export.' );
	}

	public function test_the_customers_app_gets_the_users_actions() {
		$this->sign_in_as_staff( 'customers.view', 'customers.export' );
		$this->visit( 'customers' );
		( new CustomersAssets() )->enqueue();

		$config = $this->config_of( CustomersAssets::HANDLE, 'var storeSuiteCustomersConfig' );
		$this->assertSame( array( 'view', 'export' ), $config['can'] );
		$this->assertArrayNotHasKey( 'canExport', $config );
	}

	public function test_a_profile_is_editable_only_with_customers_edit() {
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$request     = new \WP_REST_Request( 'GET', '/storesuite/v1/customers/r-' . $customer_id );

		$this->sign_in_as_staff( 'customers.view' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertFalse( $response->get_data()['can_edit'], 'View alone shows no Edit customer.' );

		$this->sign_in_as_staff( 'customers.view', 'customers.edit' );
		$this->assertTrue( rest_get_server()->dispatch( $request )->get_data()['can_edit'] );
	}
}
