<?php
/**
 * Base class for REST tests that inject FixtureModule instances into the
 * singleton module manager.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Fixtures;

use PluginizeLab\StoreSuite\Module\Manager;
use ReflectionClass;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Dispatches real REST requests against the routes StoreSuite registers,
 * with a clean module registry and REST server for every test.
 */
abstract class ModuleRestTestCase extends WP_UnitTestCase {

	const FAKE_DEP = 'fake-dependency/fake-dependency.php';

	/**
	 * User ID with manage_options.
	 *
	 * @var int
	 */
	protected static $admin_id;

	/**
	 * User ID with manage_woocommerce but not manage_options.
	 *
	 * @var int
	 */
	protected static $shop_manager_id;

	/**
	 * Create shared users once for the class.
	 *
	 * @param \WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id        = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$shop_manager_id = $factory->user->create( array( 'role' => 'shop_manager' ) );
	}

	/**
	 * Fresh REST server + a clean singleton module registry per test.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( Manager::ACTIVE_OPTION );
		$this->reset_rest_server();
		$this->reset_singleton_manager();
	}

	/**
	 * Leave the singleton manager empty-but-resettable for whoever runs next.
	 */
	public function tear_down() {
		$this->reset_singleton_manager();
		delete_option( Manager::ACTIVE_OPTION );
		$this->reset_rest_server();

		parent::tear_down();
	}

	/**
	 * Drop the REST server so the next request registers routes again.
	 */
	private function reset_rest_server() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Blank out the singleton manager's memoized discovery so the filters a
	 * test adds are honored on the next `get_all()`.
	 */
	protected function reset_singleton_manager() {
		$manager    = pluginizelab_storesuite()->modules;
		$reflection = new ReflectionClass( Manager::class );

		$discovered = $reflection->getProperty( 'discovered' );
		$discovered->setAccessible( true );
		$discovered->setValue( $manager, false );

		$modules = $reflection->getProperty( 'modules' );
		$modules->setAccessible( true );
		$modules->setValue( $manager, array() );
	}

	/**
	 * Register fixture modules with the singleton manager and log in as admin.
	 *
	 * @param FixtureModule[] $modules Fixtures to expose over REST.
	 * @param string[]|null   $active  Slugs to mark active; null leaves the
	 *                                 active-modules option alone.
	 */
	protected function install_fixtures( array $modules, ?array $active = null ) {
		add_filter(
			'storesuite_modules_dir',
			function () {
				return sys_get_temp_dir() . '/storesuite-tests-no-such-dir';
			}
		);
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $modules ) {
				foreach ( $modules as $module ) {
					$registered[ $module->get_slug() ] = $module;
				}
				return $registered;
			}
		);

		if ( null !== $active ) {
			update_option( Manager::ACTIVE_OPTION, $active );
		}

		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Dispatch a request through the real REST server.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route below the namespace, e.g. '/modules'.
	 * @param array  $body   JSON body for POST requests.
	 * @return \WP_REST_Response
	 */
	protected function dispatch( $method, $route, array $body = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1' . $route );

		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}

		return rest_get_server()->dispatch( $request );
	}
}
