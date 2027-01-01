<?php
/**
 * Employee Manager REST tests: permissions, the employees routes, the staff
 * role routes, the activity feed, and the guards against changing your own
 * account or granting permissions you do not hold.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\LoginHandler;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\RestController;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Tests for the storesuite/v1/employees endpoints, dispatched through a real
 * REST server. The module is not active in the test install, so each test
 * registers the routes on rest_api_init the way Module::boot() does.
 */
class RestControllerTest extends WP_UnitTestCase {

	/**
	 * User with manage_woocommerce, which holds every StoreSuite area.
	 *
	 * @var int
	 */
	private static $manager_id;

	/**
	 * User without the manage-employees area.
	 *
	 * @var int
	 */
	private static $customer_id;

	/**
	 * Create the module tables (real DDL, outside any test transaction) and
	 * the shared users.
	 *
	 * @param \WP_UnitTest_Factory $factory Fixture factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		Installer::install();

		self::$manager_id  = $factory->user->create( array( 'role' => 'shop_manager' ) );
		self::$customer_id = $factory->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * Fresh REST server with the Team routes, and the staff roles.
	 */
	public function set_up() {
		parent::set_up();
		storesuite_tests_select_employee_manager();

		// Roles live in an option the test transaction rolls back; reload them
		// so roles another test added are gone, then add the predefined ones.
		wp_roles()->for_site();
		Roles::install();

		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		add_action(
			'rest_api_init',
			function () {
				( new RestController() )->register_routes();
			}
		);

		// Module::boot() registers the Team and Roles areas.
		$module = require STORESUITE_DIR . '/modules/employee-manager/module.php';
		add_filter( 'storesuite_capability_registry', array( $module, 'register_areas' ) );

		wp_set_current_user( self::$manager_id );
	}

	/**
	 * Drop the REST server global and the roles this test added.
	 */
	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		parent::tear_down();
		wp_roles()->for_site();
	}

	/**
	 * Dispatch a request through the real REST server.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route below /storesuite/v1.
	 * @param array  $params Request params.
	 * @return \WP_REST_Response
	 */
	private function dispatch( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1' . $route );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Add an employee through the domain class.
	 *
	 * @param string $email Email address.
	 * @param string $role  Staff role slug.
	 * @param string $first First name.
	 * @return int User ID.
	 */
	private function add_employee( $email, $role = 'storesuite_order_fulfiller', $first = 'Rina' ) {
		$user_id = EmployeeManager::create(
			array(
				'email'      => $email,
				'first_name' => $first,
				'last_name'  => 'Tester',
				'role'       => $role,
			)
		);
		$this->assertIsInt( $user_id );

		return $user_id;
	}

	/**
	 * The permissions of the team lead role: run the team and its roles,
	 * nothing in the store.
	 */
	const TEAM_LEAD = array(
		'team'  => array( 'view', 'create', 'edit' ),
		'roles' => array( 'view', 'create', 'edit' ),
	);

	/**
	 * Sign in as an employee whose role holds only Team and Roles permissions.
	 *
	 * @return int User ID.
	 */
	private function sign_in_as_team_lead() {
		$this->assertSame( 'storesuite_custom_team_lead', Roles::save_custom_role( 'Team lead', self::TEAM_LEAD ) );
		$user_id = $this->add_employee( 'lead@example.test', 'storesuite_custom_team_lead' );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Assert a response is an error with the given status and code.
	 *
	 * @param int                $status   Expected HTTP status.
	 * @param string             $code     Expected error code.
	 * @param \WP_REST_Response $response Response.
	 * @param string             $message  Failure message.
	 */
	private function assertError( $status, $code, $response, $message = '' ) {
		$this->assertSame( $status, $response->get_status(), $message );
		$this->assertSame( $code, $response->get_data()['code'], $message );
	}

	/*
	|-----------------------------------------------------------------------
	| Permissions
	|-----------------------------------------------------------------------
	*/

	public function test_every_route_refuses_users_without_team_or_roles_permissions() {
		$employee = $this->add_employee( 'rina@example.test' );

		// Required params are checked before permissions, so send valid ones.
		$new = array(
			'email' => 'new@example.test',
			'role'  => 'storesuite_read_only',
		);

		wp_set_current_user( self::$customer_id );
		foreach ( array(
			array( 'GET', '/employees' ),
			array( 'POST', '/employees', $new ),
			array( 'PUT', '/employees/' . $employee ),
			array( 'DELETE', '/employees/' . $employee ),
			array( 'POST', '/employees/' . $employee . '/invite' ),
			array( 'GET', '/employees/roles' ),
			array( 'POST', '/employees/roles', array( 'label' => 'Packers' ) ),
			array( 'GET', '/employees/activity' ),
		) as $route ) {
			$this->assertSame( 403, $this->dispatch( $route[0], $route[1], $route[2] ?? array() )->get_status(), $route[0] . ' ' . $route[1] );
		}

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'GET', '/employees' )->get_status() );
	}

	/*
	|-----------------------------------------------------------------------
	| Employees
	|-----------------------------------------------------------------------
	*/

	public function test_lists_searches_and_pages_employees() {
		$this->add_employee( 'rina@example.test', 'storesuite_order_fulfiller', 'Rina' );
		$this->add_employee( 'zed@example.test', 'storesuite_product_editor', 'Zed' );

		$data = $this->dispatch( 'GET', '/employees' )->get_data();
		$this->assertSame( 2, $data['total'] );
		$this->assertSame(
			array( 'id', 'name', 'first_name', 'last_name', 'email', 'role', 'role_label', 'status', 'last_login', 'last_login_display', 'is_current_user', 'can_manage' ),
			array_keys( $data['items'][0] )
		);
		$this->assertSame( 'Rina Tester', $data['items'][0]['name'] );
		$this->assertSame( 'Order Fulfiller', $data['items'][0]['role_label'] );
		$this->assertSame( 'active', $data['items'][0]['status'] );
		$this->assertSame( '', $data['items'][0]['last_login_display'], 'A never-used account has no last login.' );

		$found = $this->dispatch( 'GET', '/employees', array( 'search' => 'zed' ) )->get_data();
		$this->assertSame( 1, $found['total'] );
		$this->assertSame( 'zed@example.test', $found['items'][0]['email'] );

		$page = $this->dispatch(
			'GET',
			'/employees',
			array(
				'page'     => 2,
				'per_page' => 1,
			)
		)->get_data();
		$this->assertSame( 2, $page['total'] );
		$this->assertSame( 'Zed Tester', $page['items'][0]['name'] );
	}

	public function test_creates_an_employee() {
		$response = $this->dispatch(
			'POST',
			'/employees',
			array(
				'email'      => 'new@example.test',
				'first_name' => 'Nia',
				'last_name'  => 'Rahman',
				'role'       => 'storesuite_order_fulfiller',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Nia Rahman', $data['name'] );
		$this->assertSame( 'storesuite_order_fulfiller', $data['role'] );
		$this->assertTrue( EmployeeManager::is_employee( $data['id'] ) );
		$this->assertContains( 'storesuite_order_fulfiller', get_userdata( $data['id'] )->roles );
	}

	public function test_create_reports_bad_input_with_the_right_status() {
		$this->add_employee( 'taken@example.test' );

		$this->assertError(
			400,
			'storesuite_invalid_email',
			$this->dispatch(
				'POST',
				'/employees',
				array(
					'email' => 'not-an-email',
					'role'  => 'storesuite_order_fulfiller',
				)
			)
		);
		$this->assertError(
			409,
			'storesuite_email_exists',
			$this->dispatch(
				'POST',
				'/employees',
				array(
					'email' => 'taken@example.test',
					'role'  => 'storesuite_order_fulfiller',
				)
			)
		);
		$this->assertError(
			400,
			'storesuite_invalid_role',
			$this->dispatch(
				'POST',
				'/employees',
				array(
					'email' => 'fresh@example.test',
					'role'  => 'administrator',
				)
			)
		);
	}

	public function test_suspension_ends_sessions_and_blocks_authentication_until_reactivated() {
		( new LoginHandler() )->register();
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$user_id = $this->add_employee( 'suspended@example.test' );
		$user    = get_userdata( $user_id );
		$pass    = 'fixture-password';
		wp_set_password( $pass, $user_id );

		$this->assertTrue( wp_is_application_passwords_available_for_user( $user ) );
		$sessions = \WP_Session_Tokens::get_instance( $user_id );
		$token    = $sessions->create( time() + HOUR_IN_SECONDS );
		$this->assertIsArray( \WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'Test client' ) ) );

		$response = $this->dispatch( 'PUT', '/employees/' . $user_id, array( 'status' => 'suspended' ) );
		$this->assertSame( 200, $response->get_status() );

		$result = wp_authenticate( $user->user_login, $pass );
		$this->assertWPError( $result );
		$this->assertSame( 'storesuite_employee_suspended', $result->get_error_code() );
		$this->assertStringContainsString( 'contact the store owner', $result->get_error_message() );
		$this->assertFalse( $sessions->verify( $token ) );
		$this->assertSame( array(), \WP_Application_Passwords::get_user_application_passwords( $user_id ) );
		$this->assertFalse( wp_is_application_passwords_available_for_user( $user ) );

		$this->assertSame( 200, $this->dispatch( 'PUT', '/employees/' . $user_id, array( 'status' => 'active' ) )->get_status() );
		$this->assertSame( $user_id, wp_authenticate( $user->user_login, $pass )->ID );
	}

	public function test_non_employees_can_authenticate_normally() {
		( new LoginHandler() )->register();
		$pass = 'fixture-password';
		wp_set_password( $pass, self::$customer_id );
		$user = get_userdata( self::$customer_id );

		$this->assertSame( $user->ID, wp_authenticate( $user->user_login, $pass )->ID );
	}

	public function test_application_password_sign_in_of_a_suspended_employee_does_not_loop() {
		LoginHandler::register_authentication();
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		add_filter( 'application_password_is_api_request', '__return_true' );
		$user_id = $this->add_employee( 'suspended-api@example.test' );
		\WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'Test client' ) );
		EmployeeManager::set_status( $user_id, 'suspended' );

		// A capability filter that asks who is signed in (Yoast SEO has one)
		// used to start application-password sign-in again, without end.
		$depth = 0;
		add_filter(
			'map_meta_cap',
			function ( $caps ) use ( &$depth ) {
				if ( ++$depth > 5 ) {
					throw new \RuntimeException( 'Application-password sign-in started again from a capability check.' );
				}
				wp_get_current_user();
				--$depth;
				return $caps;
			}
		);

		$_SERVER['PHP_AUTH_USER'] = get_userdata( $user_id )->user_login;
		$_SERVER['PHP_AUTH_PW']   = 'abcd efgh ijkl mnop qrst uvwx';
		$GLOBALS['current_user']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Signed-in user not yet known, as at the start of a request.

		try {
			$this->assertSame( 0, get_current_user_id() );
		} finally {
			unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );
			// Core keeps the failed sign-in for the REST server, which would
			// refuse every later request in the run with it.
			$GLOBALS['wp_rest_application_password_status'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_rest_application_password_uuid']   = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	public function test_updates_name_role_and_status() {
		$user_id = $this->add_employee( 'rina@example.test' );

		$response = $this->dispatch(
			'PUT',
			'/employees/' . $user_id,
			array(
				'first_name' => 'Rani',
				'role'       => 'storesuite_product_editor',
				'status'     => 'suspended',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'Rani Tester', $data['name'] );
		$this->assertSame( 'storesuite_product_editor', $data['role'] );
		$this->assertSame( 'suspended', $data['status'] );
		$this->assertNotContains( 'storesuite_order_fulfiller', get_userdata( $user_id )->roles, 'The old staff role is replaced.' );

		$this->assertSame( 'active', $this->dispatch( 'PUT', '/employees/' . $user_id, array( 'status' => 'active' ) )->get_data()['status'] );
	}

	public function test_removes_an_employee_but_keeps_the_account() {
		$user_id = $this->add_employee( 'rina@example.test' );

		$response = $this->dispatch( 'DELETE', '/employees/' . $user_id );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['deleted'] );
		$this->assertSame( 'rina@example.test', $response->get_data()['previous']['email'] );
		$this->assertFalse( EmployeeManager::is_employee( $user_id ) );
		$this->assertSame( array( 'customer' ), array_values( get_userdata( $user_id )->roles ) );
	}

	public function test_an_employee_whose_role_changed_in_wp_admin_is_managed_by_the_role_they_hold() {
		$lead_role = Roles::save_custom_role(
			'Order lead',
			array(
				'team'   => array( 'edit', 'delete' ),
				'orders' => array( 'view', 'edit' ),
			)
		);
		$lead     = $this->add_employee( 'lead@example.test', $lead_role );
		$promoted = $this->add_employee( 'promoted@example.test' );
		$demoted  = $this->add_employee( 'demoted@example.test', 'storesuite_shop_manager' );
		$owner    = $this->add_employee( 'owner@example.test' );
		get_userdata( $promoted )->set_role( 'storesuite_shop_manager' );
		get_userdata( $demoted )->set_role( 'storesuite_order_fulfiller' );
		get_userdata( $owner )->set_role( 'shop_manager' );

		wp_set_current_user( $lead );
		$list = array_column( $this->dispatch( 'GET', '/employees' )->get_data()['items'], null, 'id' );
		$this->assertSame( 'storesuite_shop_manager', $list[ $promoted ]['role'] );
		$this->assertFalse( $list[ $promoted ]['can_manage'] );
		$this->assertTrue( $list[ $demoted ]['can_manage'] );
		$this->assertFalse( $list[ $owner ]['can_manage'] );
		$this->assertError( 403, 'storesuite_forbidden', $this->dispatch( 'DELETE', '/employees/' . $promoted ) );
		$this->assertError( 403, 'storesuite_forbidden', $this->dispatch( 'PUT', '/employees/' . $owner, array( 'first_name' => 'X' ) ) );
		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch( 'PUT', '/employees/' . $demoted, array( 'role' => 'storesuite_shop_manager' ) ),
			'The role on record is not one they still hold.'
		);
		$this->assertSame( 200, $this->dispatch( 'PUT', '/employees/' . $demoted, array( 'first_name' => 'Dina' ) )->get_status() );

		wp_set_current_user( self::$manager_id );
		$this->assertSame( 200, $this->dispatch( 'DELETE', '/employees/' . $promoted )->get_status() );
		$this->assertSame( array( 'customer' ), array_values( get_userdata( $promoted )->roles ) );
		$this->assertFalse( user_can( $promoted, 'storesuite_access_dashboard' ) );

		$this->assertSame( 200, $this->dispatch( 'DELETE', '/employees/' . $owner )->get_status() );
		$this->assertSame( array( 'shop_manager' ), array_values( get_userdata( $owner )->roles ), 'Roles from outside StoreSuite stay.' );
	}

	public function test_an_unknown_employee_is_a_404() {
		$customer = self::$customer_id;

		$this->assertError( 404, 'storesuite_not_employee', $this->dispatch( 'PUT', '/employees/' . $customer, array( 'first_name' => 'X' ) ) );
		$this->assertError( 404, 'storesuite_not_employee', $this->dispatch( 'DELETE', '/employees/' . $customer ) );
		$this->assertError( 404, 'storesuite_not_employee', $this->dispatch( 'POST', '/employees/' . $customer . '/invite' ) );
	}

	public function test_resends_the_setup_email() {
		$user_id = $this->add_employee( 'rina@example.test' );
		reset_phpmailer_instance();

		$response = $this->dispatch( 'POST', '/employees/' . $user_id . '/invite' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'sent' => true ), $response->get_data() );
		$this->assertSame( 'rina@example.test', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
	}

	public function test_list_marks_only_employees_whose_permissions_are_held_by_the_manager() {
		$lead_role = Roles::save_custom_role( 'Order lead', array( 'team' => array( 'edit', 'delete' ), 'orders' => array( 'view', 'edit' ) ) );
		$lead      = $this->add_employee( 'lead@example.test', $lead_role );
		$junior    = $this->add_employee( 'junior@example.test' );
		$senior    = $this->add_employee( 'senior@example.test', 'storesuite_shop_manager' );

		wp_set_current_user( $lead );
		$list  = $this->dispatch( 'GET', '/employees' )->get_data()['items'];
		$flags = array_column( $list, 'can_manage', 'id' );
		$this->assertTrue( $flags[ $junior ] );
		$this->assertFalse( $flags[ $senior ] );

		wp_set_current_user( self::$manager_id );
		$list  = $this->dispatch( 'GET', '/employees' )->get_data()['items'];
		$flags = array_column( $list, 'can_manage', 'id' );
		$this->assertTrue( $flags[ $senior ] );
	}

	public function test_nobody_can_change_their_own_role_or_status_or_remove_themselves() {
		$self = $this->add_employee( 'self@example.test', 'storesuite_shop_manager' );
		wp_set_current_user( $self );

		$list = $this->dispatch( 'GET', '/employees' )->get_data();
		$this->assertTrue( $list['items'][0]['is_current_user'] );

		$this->assertError( 403, 'storesuite_own_account', $this->dispatch( 'PUT', '/employees/' . $self, array( 'status' => 'suspended' ) ) );
		$this->assertError( 403, 'storesuite_own_account', $this->dispatch( 'PUT', '/employees/' . $self, array( 'role' => 'storesuite_read_only' ) ) );
		$this->assertError( 403, 'storesuite_own_account', $this->dispatch( 'DELETE', '/employees/' . $self ) );

		$renamed = $this->dispatch(
			'PUT',
			'/employees/' . $self,
			array(
				'first_name' => 'Selma',
				'role'       => 'storesuite_shop_manager',
				'status'     => 'active',
			)
		);
		$this->assertSame( 200, $renamed->get_status(), 'Sending the current role and status back unchanged is fine.' );
		$this->assertSame( 'Selma Tester', $renamed->get_data()['name'] );
	}

	public function test_employees_only_get_roles_within_the_current_users_areas() {
		Roles::save_custom_role( 'Viewer', array() );
		$this->sign_in_as_team_lead();

		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'POST',
				'/employees',
				array(
					'email' => 'packer@example.test',
					'role'  => 'storesuite_order_fulfiller',
				)
			)
		);

		$viewer = $this->dispatch(
			'POST',
			'/employees',
			array(
				'email' => 'viewer@example.test',
				'role'  => 'storesuite_custom_viewer',
			)
		);
		$this->assertSame( 201, $viewer->get_status(), 'A role holding only dashboard access can be given.' );

		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch( 'PUT', '/employees/' . $viewer->get_data()['id'], array( 'role' => 'storesuite_shop_manager' ) )
		);
	}

	/*
	|-----------------------------------------------------------------------
	| Roles
	|-----------------------------------------------------------------------
	*/

	public function test_lists_roles_with_their_employee_counts() {
		$this->add_employee( 'one@example.test', 'storesuite_order_fulfiller' );
		$this->add_employee( 'two@example.test', 'storesuite_order_fulfiller' );

		$roles = array_column( $this->dispatch( 'GET', '/employees/roles' )->get_data(), null, 'slug' );

		$this->assertSame( array( 'storesuite_shop_manager', 'storesuite_order_fulfiller', 'storesuite_product_editor', 'storesuite_read_only' ), array_keys( $roles ) );
		$this->assertSame( 2, $roles['storesuite_order_fulfiller']['members'] );
		$this->assertSame( 0, $roles['storesuite_read_only']['members'] );
		$this->assertSame( array( 'orders' => array( 'view', 'edit' ) ), $roles['storesuite_order_fulfiller']['permissions'] );
		$this->assertFalse( $roles['storesuite_order_fulfiller']['is_custom'] );
	}

	public function test_the_ready_made_roles_hold_their_permission_sets() {
		$crud  = array( 'view', 'create', 'edit', 'delete' );
		$roles = array_column( $this->dispatch( 'GET', '/employees/roles' )->get_data(), 'permissions', 'slug' );

		$this->assertSame( array( 'orders' => array( 'view', 'edit' ) ), $roles['storesuite_order_fulfiller'] );
		$this->assertSame(
			array(
				'products'   => array( 'view', 'create', 'edit', 'delete', 'export' ),
				'categories' => $crud,
				'tags'       => $crud,
				'brands'     => $crud,
				'attributes' => $crud,
			),
			$roles['storesuite_product_editor'],
			'Inventory is listed only while its module registers the area.'
		);
		$this->assertTrue( get_role( 'storesuite_product_editor' )->has_cap( 'storesuite_inventory_edit' ), 'The role holds Inventory edit for when the module is on.' );
		$this->assertSame( array( 'view' ), array_unique( array_merge( ...array_values( $roles['storesuite_read_only'] ) ) ), 'Read Only holds view only.' );
		$this->assertTrue( get_role( 'storesuite_read_only' )->has_cap( 'storesuite_customers_view' ) );
		$this->assertFalse( get_role( 'storesuite_read_only' )->has_cap( 'storesuite_customers_export' ) );

		$shop_manager = get_role( 'storesuite_shop_manager' );
		foreach ( array( 'storesuite_orders_refund', 'storesuite_customers_export', 'storesuite_inventory_export', 'storesuite_team_delete', 'storesuite_roles_delete', 'storesuite_analytics_view' ) as $cap ) {
			$this->assertTrue( $shop_manager->has_cap( $cap ), $cap );
		}
	}

	public function test_ready_made_roles_rebuild_when_their_definition_version_changes() {
		get_role( 'storesuite_order_fulfiller' )->add_cap( 'storesuite_orders_refund' );

		Roles::maybe_upgrade();
		$this->assertTrue( get_role( 'storesuite_order_fulfiller' )->has_cap( 'storesuite_orders_refund' ), 'Same version: nothing is rebuilt.' );

		update_option( Roles::VERSION_OPTION, '1' );
		Roles::maybe_upgrade();
		$this->assertFalse( get_role( 'storesuite_order_fulfiller' )->has_cap( 'storesuite_orders_refund' ) );
		$this->assertSame( Roles::DEFINITION_VERSION, get_option( Roles::VERSION_OPTION ) );
	}

	public function test_creates_updates_and_deletes_a_custom_role() {
		$created = $this->dispatch(
			'POST',
			'/employees/roles',
			array(
				'label'       => 'Packers',
				'permissions' => array(
					'orders'      => array( 'edit' ),
					'coupons'     => array( 'fly' ),
					'not-an-area' => array( 'view' ),
				),
			)
		);
		$this->assertSame( 201, $created->get_status() );
		$this->assertSame( 'storesuite_custom_packers', $created->get_data()['slug'] );
		$this->assertSame( array( 'orders' => array( 'view', 'edit' ) ), $created->get_data()['permissions'], 'Edit implies view; unknown areas and actions are dropped.' );
		$this->assertTrue( $created->get_data()['is_custom'] );
		$this->assertSame( 0, $created->get_data()['members'] );
		$this->assertTrue( get_role( 'storesuite_custom_packers' )->has_cap( 'storesuite_access_dashboard' ), 'Dashboard access comes with every role.' );

		$this->assertError( 409, 'storesuite_role_exists', $this->dispatch( 'POST', '/employees/roles', array( 'label' => 'Packers' ) ) );
		$this->assertError( 400, 'storesuite_invalid_role', $this->dispatch( 'POST', '/employees/roles', array( 'label' => '!!!' ) ) );

		$renamed = $this->dispatch( 'PUT', '/employees/roles/storesuite_custom_packers', array( 'label' => 'Packing team' ) );
		$this->assertSame( 'Packing team', $renamed->get_data()['label'] );
		$this->assertSame( array( 'orders' => array( 'view', 'edit' ) ), $renamed->get_data()['permissions'], 'Permissions left out stay as they are.' );

		$updated = $this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_packers',
			array(
				'label'       => 'Packing team',
				'permissions' => array(
					'orders'  => array( 'refund' ),
					'coupons' => array( 'create' ),
				),
			)
		);
		$this->assertSame( 200, $updated->get_status() );
		$this->assertSame(
			array(
				'orders'  => array( 'view', 'refund' ),
				'coupons' => array( 'view', 'create' ),
			),
			$updated->get_data()['permissions']
		);

		$cleared = $this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_packers',
			array(
				'label'       => 'Packing team',
				'permissions' => (object) array(),
			)
		);
		$this->assertSame( array(), $cleared->get_data()['permissions'], 'An empty map clears the role.' );
		$this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_packers',
			array(
				'label' => 'Packing team',
				'areas' => array( 'orders' ),
			)
		);
		$this->assertSame( array(), Roles::all()['storesuite_custom_packers']['permissions'], 'The old areas input is gone.' );
		$this->assertArrayNotHasKey( 'areas', $cleared->get_data() );

		$this->assertSame( array( 'deleted' => true ), $this->dispatch( 'DELETE', '/employees/roles/storesuite_custom_packers' )->get_data() );
		$this->assertNull( get_role( 'storesuite_custom_packers' ) );
	}

	public function test_editing_a_role_keeps_what_it_holds_beyond_the_editor() {
		Roles::save_custom_role(
			'Refunders',
			array(
				'orders'   => array( 'view', 'edit', 'refund' ),
				'products' => array( 'view' ),
			)
		);
		$this->sign_in_as_team_lead();
		Roles::save_custom_role( 'Team lead', self::TEAM_LEAD + array( 'orders' => array( 'view', 'edit' ) ), 'storesuite_custom_team_lead' );
		wp_set_current_user( 0 );
		wp_set_current_user( get_user_by( 'email', 'lead@example.test' )->ID );

		$kept = $this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_refunders',
			array(
				'label'       => 'Refunders',
				'permissions' => array(
					'orders'   => array( 'view', 'refund' ),
					'products' => array( 'view' ),
				),
			)
		);
		$this->assertSame( 200, $kept->get_status(), 'Taking away Orders edit, which the lead holds, is fine.' );
		$this->assertSame(
			array(
				'products' => array( 'view' ),
				'orders'   => array( 'view', 'refund' ),
			),
			$kept->get_data()['permissions']
		);

		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'PUT',
				'/employees/roles/storesuite_custom_refunders',
				array(
					'label'       => 'Refunders',
					'permissions' => array( 'orders' => array( 'view', 'refund' ) ),
				)
			),
			'Taking away Products view, which the lead lacks, is refused.'
		);
	}

	public function test_saving_a_role_keeps_permissions_of_modules_that_are_off() {
		Roles::save_custom_role( 'Helpdesk', array( 'orders' => array( 'view' ) ) );
		get_role( 'storesuite_custom_helpdesk' )->add_cap( 'storesuite_customers_export' );

		$this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_helpdesk',
			array(
				'label'       => 'Helpdesk',
				'permissions' => array( 'orders' => array( 'view', 'edit' ) ),
			)
		);

		$role = get_role( 'storesuite_custom_helpdesk' );
		$this->assertTrue( $role->has_cap( 'storesuite_orders_edit' ) );
		$this->assertTrue( $role->has_cap( 'storesuite_customers_export' ), 'Customers is off in the test install; its permission waits for it.' );
	}

	public function test_roles_say_whether_the_current_user_may_give_them() {
		$this->sign_in_as_team_lead();
		Roles::save_custom_role( 'Viewer', array() );

		$roles = array_column( $this->dispatch( 'GET', '/employees/roles' )->get_data(), 'assignable', 'slug' );

		$this->assertTrue( $roles['storesuite_custom_viewer'] );
		$this->assertTrue( $roles['storesuite_custom_team_lead'] );
		$this->assertFalse( $roles['storesuite_order_fulfiller'] );
		$this->assertFalse( $roles['storesuite_read_only'], 'Read Only holds Customers and Inventory view, which the lead lacks.' );
	}

	public function test_listing_roles_is_open_to_whoever_may_add_or_edit_employees() {
		Roles::save_custom_role( 'Recruiter', array( 'team' => array( 'create' ) ) );
		wp_set_current_user( $this->add_employee( 'recruiter@example.test', 'storesuite_custom_recruiter' ) );

		$this->assertSame( 200, $this->dispatch( 'GET', '/employees/roles' )->get_status() );
		$this->assertError( 403, 'rest_forbidden', $this->dispatch( 'POST', '/employees/roles', array( 'label' => 'Packers' ) ), 'Adding a role needs Roles create.' );
		$this->assertSame( 200, $this->dispatch( 'GET', '/employees/activity' )->get_status(), 'Team create comes with Team view.' );
		$this->assertError( 403, 'rest_forbidden', $this->dispatch( 'DELETE', '/employees/' . $this->add_employee( 'leaver@example.test' ) ), 'Removing needs Team delete.' );
	}

	public function test_only_existing_custom_roles_can_be_changed() {
		foreach ( array( 'administrator', 'storesuite_shop_manager', 'storesuite_custom_missing' ) as $slug ) {
			$this->assertError(
				403,
				'storesuite_not_custom',
				$this->dispatch(
					'PUT',
					'/employees/roles/' . $slug,
					array(
						'label' => 'Hijacked',
						'areas' => array(),
					)
				),
				$slug
			);
			$this->assertError( 403, 'storesuite_not_custom', $this->dispatch( 'DELETE', '/employees/roles/' . $slug ) );
		}

		$this->assertTrue( get_role( 'administrator' )->has_cap( 'manage_options' ), 'The administrator role is untouched.' );
		$this->assertNull( get_role( 'storesuite_custom_missing' ), 'No role is created by an update.' );
	}

	public function test_a_role_someone_holds_cannot_be_deleted() {
		Roles::save_custom_role( 'Packers', array( 'orders' ) );
		$this->add_employee( 'packer@example.test', 'storesuite_custom_packers' );

		$response = $this->dispatch( 'DELETE', '/employees/roles/storesuite_custom_packers' );

		$this->assertError( 409, 'storesuite_role_in_use', $response );
		$this->assertStringContainsString( '1 employee has this role', $response->get_data()['message'] );
		$this->assertNotNull( get_role( 'storesuite_custom_packers' ) );
	}

	public function test_roles_only_get_areas_the_current_user_holds() {
		$this->sign_in_as_team_lead();

		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'POST',
				'/employees/roles',
				array(
					'label'       => 'Packers',
					'permissions' => array( 'orders' => array( 'view' ) ),
				)
			)
		);
		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'PUT',
				'/employees/roles/storesuite_custom_team_lead',
				array(
					'label'       => 'Team lead',
					'permissions' => self::TEAM_LEAD + array( 'analytics' => array( 'view' ) ),
				)
			),
			'The lead cannot widen their own role either.'
		);
		$this->assertSame(
			201,
			$this->dispatch(
				'POST',
				'/employees/roles',
				array(
					'label'       => 'Recruiters',
					'permissions' => array( 'team' => array( 'create' ) ),
				)
			)->get_status()
		);
		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'POST',
				'/employees/roles',
				array(
					'label'       => 'Removers',
					'permissions' => array( 'team' => array( 'delete' ) ),
				)
			),
			'Permissions are checked per action, not per area.'
		);
	}

	public function test_a_role_holding_a_permission_of_a_module_that_is_off_cannot_be_given_without_it() {
		$this->sign_in_as_team_lead();

		// Customers is off in the test install, so its area is not registered;
		// the role still holds the capability for when it comes back on.
		Roles::save_custom_role( 'Helpdesk', array() );
		get_role( 'storesuite_custom_helpdesk' )->add_cap( 'storesuite_customers_view' );

		$this->assertError(
			403,
			'storesuite_cannot_grant',
			$this->dispatch(
				'POST',
				'/employees',
				array(
					'email' => 'help@example.test',
					'role'  => 'storesuite_custom_helpdesk',
				)
			)
		);
	}

	/*
	|-----------------------------------------------------------------------
	| Activity log
	|-----------------------------------------------------------------------
	*/

	public function test_lists_activity_with_names_and_readable_actions() {
		global $wpdb;

		$user_id = $this->add_employee( 'rina@example.test' );
		foreach ( array( '2026-12-01 09:00:00', '2026-12-02 10:30:00' ) as $time ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				Installer::activity_log_table(),
				array(
					'user_id'    => $user_id,
					'action'     => 'login',
					'summary'    => 'signed in',
					'created_at' => $time,
				)
			);
		}

		$data = $this->dispatch(
			'GET',
			'/employees/activity',
			array( 'per_page' => 1 )
		)->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertCount( 1, $data['items'] );
		$this->assertSame( 'Rina Tester', $data['items'][0]['user_name'] );
		$this->assertSame( 'Signed in', $data['items'][0]['action_label'] );
		$this->assertSame( '2026-12-02 10:30:00', $data['items'][0]['created_at'], 'Newest first.' );
		$this->assertSame( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), '2026-12-02 10:30:00' ), $data['items'][0]['created_display'] );
	}
}
