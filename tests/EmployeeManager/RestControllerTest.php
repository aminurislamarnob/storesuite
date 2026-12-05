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
	 * Sign in as an employee whose role holds only the manage-employees area.
	 *
	 * @return int User ID.
	 */
	private function sign_in_as_team_lead() {
		$this->assertSame( 'storesuite_custom_team_lead', Roles::save_custom_role( 'Team lead', array( 'manage_employees' ) ) );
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

	public function test_every_route_needs_the_manage_employees_area() {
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
			array( 'id', 'name', 'first_name', 'last_name', 'email', 'role', 'role_label', 'status', 'last_login', 'last_login_display', 'is_current_user' ),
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
		$this->assertSame( array( 'access_dashboard', 'orders' ), $roles['storesuite_order_fulfiller']['areas'] );
		$this->assertFalse( $roles['storesuite_order_fulfiller']['is_custom'] );
	}

	public function test_creates_updates_and_deletes_a_custom_role() {
		$created = $this->dispatch(
			'POST',
			'/employees/roles',
			array(
				'label' => 'Packers',
				'areas' => array( 'orders', 'not-an-area' ),
			)
		);
		$this->assertSame( 201, $created->get_status() );
		$this->assertSame( 'storesuite_custom_packers', $created->get_data()['slug'] );
		$this->assertSame( array( 'access_dashboard', 'orders' ), $created->get_data()['areas'], 'Dashboard access comes with every role; unknown areas are dropped.' );
		$this->assertTrue( $created->get_data()['is_custom'] );

		$this->assertError( 409, 'storesuite_role_exists', $this->dispatch( 'POST', '/employees/roles', array( 'label' => 'Packers' ) ) );
		$this->assertError( 400, 'storesuite_invalid_role', $this->dispatch( 'POST', '/employees/roles', array( 'label' => '!!!' ) ) );

		$updated = $this->dispatch(
			'PUT',
			'/employees/roles/storesuite_custom_packers',
			array(
				'label' => 'Packing team',
				'areas' => array( 'orders', 'coupons' ),
			)
		);
		$this->assertSame( 200, $updated->get_status() );
		$this->assertSame( 'Packing team', $updated->get_data()['label'] );
		$this->assertSame( array( 'access_dashboard', 'orders', 'coupons' ), $updated->get_data()['areas'] );

		$this->assertSame( array( 'deleted' => true ), $this->dispatch( 'DELETE', '/employees/roles/storesuite_custom_packers' )->get_data() );
		$this->assertNull( get_role( 'storesuite_custom_packers' ) );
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
					'label' => 'Packers',
					'areas' => array( 'orders' ),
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
					'label' => 'Team lead',
					'areas' => array( 'manage_employees', 'analytics' ),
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
					'label' => 'Recruiters',
					'areas' => array( 'manage_employees' ),
				)
			)->get_status()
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
