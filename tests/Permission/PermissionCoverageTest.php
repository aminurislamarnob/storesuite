<?php
/**
 * Permission coverage: every request on the permission list refuses staff
 * without what it needs and lets through staff holding exactly that.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Permission;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Permission\PermissionList;
use PluginizeLab\StoreSuite\Permission\Registry;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Walks Permission\PermissionList and sends each listed request for real, as
 * a staff user built for the check:
 *
 * - refused: holding everything except what the entry needs;
 * - allowed: holding exactly what it needs, plus dashboard access.
 *
 * A request "gets past the check" when the gate lets it through: a page
 * renders something other than "Permission denied", a REST request reaches
 * its handler (which the test stops there, so nothing is written), an AJAX
 * request or form post is not refused (it then fails its nonce, which the
 * test never sends).
 *
 * The Customers, Inventory, Employee Manager, Product Reviews and Edit History
 * modules are booted for each test, so their areas, pages, routes and list
 * entries are live.
 */
class PermissionCoverageTest extends StoreSuiteAjaxTestCase {

	/**
	 * Modules whose requests are on the list.
	 */
	const MODULES = array( 'customers', 'inventory-manager', 'employee-manager', 'product-reviews', 'edit-history' );

	/**
	 * What a REST handler returns once the test stops it after the check.
	 */
	const REACHED = 'storesuite-test-reached-handler';

	/**
	 * StoreSuite's template_redirect callbacks that handle no form.
	 */
	const NOT_FORMS = array(
		// Makes the new order the add-order page shows; endpoint:add-new-order.
		'CreateNewOrder::maybe_create_empty_order' => true,
		// Sends signed-out visitors of the dashboard to sign in.
		'Main::redirect_if_not_logged_in_manager'  => true,
	);

	/**
	 * Create the module tables outside any test transaction, so booting the
	 * modules runs no DDL.
	 */
	public static function wpSetUpBeforeClass() {
		\PluginizeLab\StoreSuite\Modules\Customers\Installer::install();
		\PluginizeLab\StoreSuite\Modules\InventoryManager\Installer::install();
		\PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer::install();
		\PluginizeLab\StoreSuite\Modules\EditHistory\Installer::install();
		if ( class_exists( '\WC_Advanced_Shipment_Tracking_Install' ) ) {
			\WC_Advanced_Shipment_Tracking_Install::get_instance()->create_shippment_tracking_table();
		}
	}

	/**
	 * Objects the list's `@name` request values stand for: name => ID.
	 *
	 * @var array<string,int>
	 */
	private $fixtures = array();

	/**
	 * Boot the modules, stub the dashboard screens and stop REST handlers
	 * right after their permission check.
	 */
	public function set_up() {
		parent::set_up();
		storesuite_tests_select_employee_manager();

		wp_roles()->for_site();
		$this->fixtures = $this->create_fixtures();
		add_filter( 'woocommerce_rest_should_lazy_load_namespace', '__return_false' );

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		foreach ( self::MODULES as $slug ) {
			( require STORESUITE_DIR . '/modules/' . $slug . '/module.php' )->boot();
		}

		// The gate runs before a screen; stand an empty template in for every
		// screen so only the gate's own output is left.
		$stub = dirname( __DIR__ ) . '/fixtures/empty-template.php';
		add_filter(
			'storesuite_get_template_part',
			static function ( $template, $slug ) use ( $stub ) {
				return 'global/no-permission' === $slug ? $template : $stub;
			},
			10,
			2
		);
		// The import screen keeps its own check (update existing products
		// needs edit), so it stays.
		foreach ( array( 'new_product', 'edit_product', 'coupons', 'notifications' ) as $screen ) {
			remove_all_actions( 'storesuite_load_' . $screen . '_template' );
		}

		// WordPress validates params before the permission check and skips
		// the check when they fail; the test sends no params, so let the
		// check run anyway.
		add_filter(
			'rest_request_before_callbacks',
			static function ( $response ) {
				return is_wp_error( $response ) && in_array( $response->get_error_code(), array( 'rest_missing_callback_param', 'rest_invalid_param' ), true ) ? null : $response;
			}
		);
		// Stop each request once it got past the check.
		add_filter(
			'rest_dispatch_request',
			static function () {
				return new WP_REST_Response( self::REACHED );
			}
		);
	}

	/**
	 * Forget the REST server, query vars and roles of this test.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp']->query_vars = array();
		$_GET                      = array();
		$_POST                     = array();
		$_REQUEST                  = array();

		parent::tear_down();
		wp_roles()->for_site();
	}

	public function test_every_listed_request_refuses_staff_without_what_it_needs() {
		$failures = array();

		foreach ( $this->checks() as $check ) {
			foreach ( $this->refusal_cases( $check['needs'] ) as $case => $caps ) {
				if ( null === $caps ) {
					continue;
				}

				$this->sign_in_as( $caps );
				if ( $this->gets_past( $check ) ) {
					$failures[] = $check['label'] . ' let in staff ' . $case;
				}
			}
		}

		$this->assertSame( array(), $failures );
	}

	public function test_every_listed_request_lets_through_staff_holding_exactly_what_it_needs() {
		$failures = array();

		foreach ( $this->checks() as $check ) {
			foreach ( $this->allowed_cases( $check['needs'] ) as $case => $caps ) {
				$this->sign_in_as( $caps );

				if ( ! $this->gets_past( $check ) ) {
					$failures[] = $check['label'] . ' refused staff ' . $case;
				}
			}
		}

		$this->assertSame( array(), $failures );
	}

	public function test_store_owners_pass_every_listed_request() {
		$failures = array();

		// Shop managers pass all but the admin screens, which administrators
		// pass with everything else.
		foreach ( array( 'shop_manager', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

			foreach ( $this->checks() as $check ) {
				if ( 'shop_manager' === $role && 'admin' === $check['needs'] ) {
					continue;
				}
				if ( ! $this->gets_past( $check ) ) {
					$failures[] = $check['label'] . ' (' . $role . ')';
				}
			}
		}

		$this->assertSame( array(), $failures );
	}

	public function test_suspended_staff_are_refused_every_listed_request() {
		$user_id = EmployeeManager::create(
			array(
				'email' => 'suspended@example.test',
				'role'  => Roles::save_custom_role( 'Everything', Registry::all() ),
			)
		);
		EmployeeManager::set_status( $user_id, 'suspended' );
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );
		$failures = array();

		foreach ( $this->checks() as $check ) {
			if ( 'public' !== $check['needs'] && $this->gets_past( $check ) ) {
				$failures[] = $check['label'];
			}
		}

		$this->assertSame( array(), $failures );
	}

	public function test_every_dashboard_request_is_on_the_list() {
		global $wp_filter;

		$listed   = PermissionList::all();
		$unlisted = array();

		// AJAX: StoreSuite's own actions, and WooCommerce's it hooks into
		// (guarded order requests, the product import).
		foreach ( $wp_filter as $hook => $callbacks ) {
			if ( ! preg_match( '/^wp_ajax_(?:nopriv_)?(.+)$/', $hook, $match ) ) {
				continue;
			}
			$action = $match[1];
			if ( 0 !== strpos( $action, 'storesuite_' ) && ! $this->storesuite_callbacks( $callbacks ) ) {
				continue;
			}
			if ( ! isset( $listed[ 'ajax:' . $action ] ) && ! isset( $listed[ 'wc_ajax:' . $action ] ) ) {
				$unlisted[] = 'ajax:' . $action;
			}
		}

		// Forms: StoreSuite's handlers on template_redirect.
		foreach ( $this->storesuite_callbacks( $wp_filter['template_redirect'] ) as $handler ) {
			if ( ! isset( self::NOT_FORMS[ $handler ] ) && ! isset( $listed[ 'form:' . $handler ] ) ) {
				$unlisted[] = 'form:' . $handler;
			}
		}

		// REST: each method of each storesuite/v1 route, but WordPress's own
		// index of the namespace.
		$rest = array();
		foreach ( array_keys( $listed ) as $key ) {
			if ( 0 === strpos( $key, 'rest:' ) ) {
				list( $methods, $route ) = explode( ' ', substr( $key, 5 ), 2 );
				foreach ( explode( ',', $methods ) as $method ) {
					$rest[ $method . ' ' . $route ] = true;
				}
			}
		}
		foreach ( rest_get_server()->get_routes( 'storesuite/v1' ) as $route => $handlers ) {
			if ( '/storesuite/v1' === $route ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( array_filter( $handler['methods'] ) ) as $method ) {
					if ( ! isset( $rest[ $method . ' ' . $route ] ) ) {
						$unlisted[] = 'rest:' . $method . ' ' . $route;
					}
				}
			}
		}

		// Dashboard pages.
		foreach ( array_keys( pluginizelab_storesuite()->get_storesuite_query()->query_vars ) as $endpoint ) {
			if ( ! isset( $listed[ 'endpoint:' . $endpoint ] ) ) {
				$unlisted[] = 'endpoint:' . $endpoint;
			}
		}

		$this->assertSame( array(), array_values( array_unique( $unlisted ) ) );
	}

	public function test_listed_rest_routes_exist_with_their_methods() {
		$routes  = rest_get_server()->get_routes();
		$missing = array();

		foreach ( PermissionList::all() as $key => $entry ) {
			if ( 0 !== strpos( $key, 'rest:' ) ) {
				continue;
			}

			list( $methods, $route ) = explode( ' ', substr( $key, 5 ), 2 );
			foreach ( explode( ',', $methods ) as $method ) {
				if ( ! $this->route_supports( $routes[ $route ] ?? array(), $method ) ) {
					$missing[] = $key . ' (' . $method . ')';
				}
			}
		}

		$this->assertSame( array(), $missing );
	}

	/*
	|-----------------------------------------------------------------------
	| The list, as individual checks
	|-----------------------------------------------------------------------
	*/

	/**
	 * Every listed request variant, one check each: a REST entry listing
	 * several methods gives one check per method.
	 *
	 * @return array<int,array{label:string,type:string,name:string,method:string,page:string,request:array,needs:mixed}>
	 */
	private function checks() {
		$checks = array();

		foreach ( PermissionList::all() as $key => $entry ) {
			list( $type, $name ) = explode( ':', $key, 2 );
			$methods             = array( '' );

			if ( 'rest' === $type ) {
				list( $methods, $name ) = explode( ' ', $name, 2 );
				$methods                = explode( ',', $methods );
			}

			$variants = $entry['variants'] ?? array(
				array(
					'label'   => '',
					'request' => array(),
					'needs'   => $entry['needs'] ?? null,
				),
			);

			foreach ( $methods as $method ) {
				foreach ( $variants as $variant ) {
					$checks[] = array(
						'label'   => trim( $type . ':' . trim( $method . ' ' . $name ) . ( '' !== $variant['label'] ? ' [' . $variant['label'] . ']' : '' ) ),
						'type'    => $type,
						'name'    => $name,
						'method'  => $method,
						'page'    => $entry['page'] ?? '',
						'request' => $variant['request'] ?? array(),
						'needs'   => $variant['needs'],
					);
				}
			}
		}

		$this->assertNotEmpty( $checks );

		return $checks;
	}

	/**
	 * Users to refuse for a requirement: case label => capability list or a
	 * user kind (see sign_in_as()), or null when the requirement refuses
	 * nobody.
	 *
	 * @param mixed $needs Requirement.
	 * @return array<string,string[]|string|null>
	 */
	private function refusal_cases( $needs ) {
		if ( 'owner' === $needs ) {
			return array( 'holding every permission' => $this->all_permissions() );
		}

		if ( 'admin' === $needs ) {
			return array(
				'holding every permission' => $this->all_permissions(),
				'a shop manager'           => 'owner',
			);
		}

		if ( 'own_account' === $needs ) {
			return array( 'a customer, without the dashboard' => 'customer' );
		}

		if ( 'public' === $needs ) {
			return array( $needs => null );
		}

		if ( is_string( $needs ) ) {
			return array( 'without ' . $needs => $this->all_permissions( array( $needs ) ) );
		}

		if ( isset( $needs['any'] ) ) {
			return array( 'without any of ' . implode( ', ', $needs['any'] ) => $this->all_permissions( $needs['any'] ) );
		}

		$cases = array();
		foreach ( $needs['all'] ?? array() as $permission ) {
			$cases[ 'without ' . $permission ] = $this->all_permissions( array( $permission ) );
		}

		$this->assertNotEmpty( $cases, 'Unknown requirement: ' . wp_json_encode( $needs ) );

		return $cases;
	}

	/**
	 * Who must get past the check: case label => capability list or a user
	 * kind (see sign_in_as()).
	 *
	 * @param mixed $needs Requirement.
	 * @return array<string,string[]|string>
	 */
	private function allowed_cases( $needs ) {
		if ( 'owner' === $needs ) {
			return array( 'store owner' => 'owner' );
		}

		if ( 'admin' === $needs ) {
			return array( 'administrator' => 'administrator' );
		}

		if ( 'own_account' === $needs ) {
			return array( 'with dashboard access only' => array() );
		}

		if ( 'public' === $needs ) {
			return array( 'logged out' => 'logged_out' );
		}

		if ( is_string( $needs ) ) {
			return array( 'holding only ' . $needs => $this->caps( array( $needs ) ) );
		}

		if ( isset( $needs['any'] ) ) {
			$cases = array();
			foreach ( $needs['any'] as $permission ) {
				$cases[ 'holding only ' . $permission ] = $this->caps( array( $permission ) );
			}
			return $cases;
		}

		return array( 'holding only ' . implode( ' + ', $needs['all'] ) => $this->caps( $needs['all'] ) );
	}

	/**
	 * Capabilities for every registered permission except some.
	 *
	 * @param string[] $except Permissions (`area.action`) to leave out.
	 * @return string[]
	 */
	private function all_permissions( array $except = array() ) {
		$all = array();
		foreach ( Registry::all() as $area => $actions ) {
			foreach ( $actions as $action ) {
				$all[] = $area . '.' . $action;
			}
		}

		$unknown = array_diff( $except, $all );
		$this->assertSame( array(), $unknown, 'The list names permissions no area offers.' );

		return $this->caps( array_diff( $all, $except ) );
	}

	/**
	 * Capability names for `area.action` permissions.
	 *
	 * @param string[] $permissions Permissions.
	 * @return string[]
	 */
	private function caps( array $permissions ) {
		return array_map(
			static function ( $permission ) {
				list( $area, $action ) = explode( '.', $permission );
				return storesuite_permission_cap( $area, $action );
			},
			array_values( $permissions )
		);
	}

	/**
	 * Sign in for a case: staff holding the given capabilities, or a new
	 * `owner` (shop manager), `administrator` or `customer`, or nobody
	 * (`logged_out`).
	 *
	 * @param string[]|string $who Capability list or user kind.
	 * @return void
	 */
	private function sign_in_as( $who ) {
		$roles = array(
			'owner'         => 'shop_manager',
			'administrator' => 'administrator',
			'customer'      => 'customer',
		);

		if ( is_array( $who ) ) {
			$this->sign_in( $who );
		} elseif ( 'logged_out' === $who ) {
			wp_set_current_user( 0 );
		} else {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $roles[ $who ] ) ) );
		}
	}

	/**
	 * Sign in as a new user holding dashboard access and the given caps only.
	 *
	 * @param string[] $caps Capabilities.
	 * @return void
	 */
	private function sign_in( array $caps ) {
		$user_id = self::factory()->user->create( array( 'role' => '' ) );
		$user    = get_user_by( 'id', $user_id );

		foreach ( array_merge( array( 'storesuite_access_dashboard' ), $caps ) as $cap ) {
			$user->add_cap( $cap );
		}

		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );
	}

	/*
	|-----------------------------------------------------------------------
	| Sending a request
	|-----------------------------------------------------------------------
	*/

	/**
	 * Send a check's request as the current user and say whether it got
	 * past the permission check.
	 *
	 * @param array $check Check from checks().
	 * @return bool
	 */
	private function gets_past( array $check ) {
		switch ( $check['type'] ) {
			case 'endpoint':
				return $this->page_gets_past( $check['name'], $check['request'] );
			case 'rest':
				return $this->rest_gets_past( $check['method'], $check['name'], $this->resolve( $check['request'] ) );
			case 'ajax':
			case 'wc_ajax':
				return $this->ajax_gets_past( $check['name'], $this->resolve( $check['request'] ) );
			case 'form':
				return $this->form_gets_past( $check['page'], $this->resolve( $check['request'] ) );
		}

		$this->fail( 'No request runner for ' . $check['label'] );
	}

	/**
	 * Render a dashboard page.
	 *
	 * @param string $query_var Endpoint query var.
	 * @param array  $request   Query args.
	 * @return bool
	 */
	private function page_gets_past( $query_var, array $request ) {
		$GLOBALS['wp']->query_vars = array(
			'pagename' => 'storesuite-dashboard',
			$query_var => '',
		);
		$_GET                      = $request;
		$_REQUEST                  = $request;

		$html = do_shortcode( '[storesuite_dashboard]' );

		return false === strpos( $html, 'Permission denied' ) && false === strpos( $html, 'You have no permission to view this page' );
	}

	/**
	 * Send a dashboard AJAX request with no nonce. Handlers check the
	 * permission first, so a refusal ends with the `storesuite_forbidden`
	 * code and anything else (here, the nonce failing) got past the check
	 * without doing anything.
	 *
	 * @param string $action  AJAX action.
	 * @param array  $request POST params.
	 * @return bool
	 */
	private function ajax_gets_past( $action, array $request ) {
		$this->assertTrue( has_action( 'wp_ajax_' . $action ), 'No handler for ' . $action );

		$_POST                = $request;
		$_GET                 = array();
		$this->_last_response = '';
		$buffers              = ob_get_level();

		try {
			$this->_handleAjax( $action );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			unset( $e );
		}

		// Some WooCommerce handlers open a buffer before their nonce check
		// and die with it open.
		while ( ob_get_level() > $buffers ) {
			ob_end_clean();
		}

		$response = json_decode( $this->_last_response, true );

		return 'storesuite_forbidden' !== ( $response['data']['code'] ?? '' );
	}

	/**
	 * Post a dashboard form with no valid nonce. Form handlers check the
	 * permission first and end a refusal with "Permission denied"; anything
	 * else (here, the nonce failing and redirecting) got past the check
	 * without doing anything.
	 *
	 * @param string $page    Endpoint key of the page the form posts to, or ''.
	 * @param array  $request POST fields, including the field that triggers the handler.
	 * @return bool
	 */
	private function form_gets_past( $page, array $request ) {
		$query_vars                = pluginizelab_storesuite()->get_storesuite_query()->query_vars;
		$GLOBALS['wp']->query_vars = '' === $page ? array() : array( $query_vars[ $page ] => '' );
		$_POST                     = $request;
		$_GET                      = array();
		$_REQUEST                  = $request;
		$_SERVER['REQUEST_METHOD'] = 'POST';

		// wp_die() here goes through the AJAX die handler, which closes a
		// buffer: give it this one.
		$buffers = ob_get_level();
		ob_start();

		try {
			$this->capture_redirect(
				static function () {
					do_action( 'template_redirect' );
				}
			);
		} catch ( \WPDieException $e ) {
			return false === strpos( $e->getMessage(), 'You do not have permission to perform this action.' );
		} finally {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			while ( ob_get_level() > $buffers ) {
				ob_end_clean();
			}
		}

		return true;
	}

	/**
	 * The objects `@name` request values stand for.
	 *
	 * @return array<string,int>
	 */
	private function create_fixtures() {
		$order = wc_create_order();
		$order->set_status( 'processing' );
		$order->save();

		$draft = new \WC_Order();
		$draft->set_status( 'auto-draft' );
		$draft->save();

		$role = Roles::save_custom_role( 'Order visibility', array( 'orders' => array( 'view' ) ) );
		$employee = EmployeeManager::create( array( 'email' => 'permissions-employee@example.test', 'role' => $role ) );
		$this->assertIsInt( $employee );

		return array(
			'@customer'         => self::factory()->user->create( array( 'role' => 'customer' ) ),
			'@employee'        => $employee,
			'@customer_profile' => 'r-' . self::factory()->user->create( array( 'role' => 'customer' ) ),
			'@order'            => $order->get_id(),
			'@draft_order'      => $draft->get_id(),
			'@order_note'       => $order->add_order_note( 'Packed.' ),
			'@draft_order_note' => $draft->add_order_note( 'Started.' ),
			'@product_edit'     => $this->create_product_edit(),
			'@order_edit'       => $this->create_order_edit( 'processing' ),
			'@refunded_edit'    => $this->create_order_edit( 'refunded' ),
		);
	}

	/**
	 * An Edit history entry of a product, made by a store owner.
	 *
	 * @return int Entry ID.
	 */
	private function create_product_edit() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$entry_id = \PluginizeLab\StoreSuite\Modules\EditHistory\EntryRepository::record(
			'inline_edit',
			'product',
			'Beanie',
			array(
				array(
					'object_id' => self::factory()->product->create()->get_id(),
					'field'     => 'status',
					'old_value' => 'draft',
					'new_value' => 'publish',
				),
			)
		);
		wp_set_current_user( 0 );

		return $entry_id;
	}

	/**
	 * An Edit history entry of an order, made by a store owner.
	 *
	 * @param string $old_status Status an undo sets the order back to.
	 * @return int Entry ID.
	 */
	private function create_order_edit( $old_status ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$order_id = self::factory()->order->create( array( 'status' => 'completed' ) )->get_id();
		$entry_id = \PluginizeLab\StoreSuite\Modules\EditHistory\EntryRepository::record(
			'bulk_status_change',
			'order',
			"Order #{$order_id}",
			array(
				array(
					'object_id' => $order_id,
					'field'     => 'status',
					'old_value' => $old_status,
					'new_value' => 'completed',
				),
			)
		);
		wp_set_current_user( 0 );

		return $entry_id;
	}

	/**
	 * Replace `@name` request values with the fixtures' IDs.
	 *
	 * @param array $request Request values.
	 * @return array
	 */
	private function resolve( array $request ) {
		array_walk_recursive(
			$request,
			function ( &$value ) {
				if ( is_string( $value ) && isset( $this->fixtures[ $value ] ) ) {
					$value = $this->fixtures[ $value ];
				}
			}
		);

		return $request;
	}

	/**
	 * Dispatch a REST request to a sample URL of a route pattern.
	 *
	 * @param string $method  HTTP method.
	 * @param string $route   Route pattern as registered.
	 * @param array  $request Params.
	 * @return bool
	 */
	private function rest_gets_past( $method, $route, array $request ) {
		$request_obj = new WP_REST_Request( $method, $this->sample_path( $route, $request ) );
		foreach ( $request as $key => $value ) {
			$request_obj->set_param( $key, $value );
		}

		$response = rest_do_request( $request_obj );

		if ( self::REACHED === $response->get_data() ) {
			return true;
		}

		// A permission callback returning false gives `rest_forbidden`; one
		// returning its own refusal gives `storesuite_forbidden`.
		$this->assertContains( $response->as_error()->get_error_code(), array( 'rest_forbidden', 'storesuite_forbidden' ), $method . ' ' . $route . ' failed for another reason than its permission check.' );

		return false;
	}

	/**
	 * A URL path matching a route pattern: each named group gets the first
	 * sample value it accepts.
	 *
	 * @param string $route   Route pattern.
	 * @param array  $request Named route parameters and request values.
	 * @return string
	 */
	private function sample_path( $route, array $request ) {
		return preg_replace_callback(
			'/\(\?P<(\w+)>([^()]*)\)/',
			function ( $group ) use ( $route, $request ) {
				foreach ( array_filter( array( $request[ $group[1] ] ?? null, '1', 'sample' ) ) as $sample ) {
					if ( preg_match( '/^(?:' . $group[2] . ')$/', $sample ) ) {
						return $sample;
					}
				}
				$this->fail( 'No sample value for ' . $group[0] . ' in ' . $route );
			},
			$route
		);
	}

	/**
	 * StoreSuite's callbacks on a hook, as `ShortClass::method`.
	 *
	 * @param \WP_Hook $hook Hook.
	 * @return string[]
	 */
	private function storesuite_callbacks( $hook ) {
		$found = array();
		foreach ( $hook->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$class    = is_array( $function ) ? ( is_object( $function[0] ) ? get_class( $function[0] ) : $function[0] ) : '';
				if ( 0 === strpos( $class, 'PluginizeLab\\StoreSuite\\' ) ) {
					$found[] = substr( strrchr( '\\' . $class, '\\' ), 1 ) . '::' . $function[1];
				}
			}
		}

		return $found;
	}

	/**
	 * Whether registered route handlers accept a method.
	 *
	 * @param array  $handlers Handlers of one route.
	 * @param string $method   HTTP method.
	 * @return bool
	 */
	private function route_supports( array $handlers, $method ) {
		foreach ( $handlers as $handler ) {
			if ( ! empty( $handler['methods'][ $method ] ) ) {
				return true;
			}
		}
		return false;
	}
}
