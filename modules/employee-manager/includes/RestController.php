<?php
/**
 * Employee Manager — REST controller for the Team React app.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Employees, staff roles and the activity log under `storesuite/v1/employees`.
 *
 * Every route needs the manage-employees area. On top of that, nobody can
 * change their own role or status or remove themselves, and a role or an
 * employee can only be given areas the current user holds.
 */
class RestController extends WP_REST_Controller {

	/**
	 * HTTP status for each domain error code. Other codes are a 400.
	 */
	const ERROR_STATUS = array(
		'storesuite_not_employee'  => 404,
		'storesuite_email_exists'  => 409,
		'storesuite_role_exists'   => 409,
		'storesuite_role_in_use'   => 409,
		'storesuite_not_custom'    => 403,
		'storesuite_cannot_grant'  => 403,
		'storesuite_own_account'   => 403,
		'storesuite_email_failed'  => 500,
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'storesuite/v1';
		$this->rest_base = 'employees';
	}

	/**
	 * Register routes. Called on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		$base     = '/' . $this->rest_base;
		$employee = $base . '/(?P<id>\d+)';
		$id       = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		$name     = array(
			'type'              => 'string',
			'maxLength'         => 100,
			'sanitize_callback' => 'sanitize_text_field',
		);
		$role     = array(
			'type'              => 'string',
			'maxLength'         => 64,
			'sanitize_callback' => 'sanitize_key',
		);

		register_rest_route(
			$this->namespace,
			$base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->page_args( 20 ) + array(
						'search' => array(
							'type'              => 'string',
							'maxLength'         => 100,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'email'      => array(
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 100,
						),
						'first_name' => $name,
						'last_name'  => $name,
						'role'       => $role + array( 'required' => true ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$employee,
			array(
				'args' => $id,
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'first_name' => $name,
						'last_name'  => $name,
						'role'       => $role,
						'status'     => array(
							'type' => 'string',
							'enum' => array( 'active', 'suspended' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$employee . '/invite',
			array(
				'args' => $id,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'send_invite' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$base . '/roles',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_roles' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_role' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->role_args(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$base . '/roles/(?P<slug>[a-z0-9_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_role' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->role_args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_role' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$base . '/activity',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_activity' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => $this->page_args( 30 ),
				),
			)
		);
	}

	/**
	 * Every route needs the manage-employees area.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function permissions_check( $request ) {
		unset( $request );
		return storesuite_current_user_can( Module::AREA );
	}

	/* -----------------------------------------------------------------
	 * Employees
	 * --------------------------------------------------------------- */

	/**
	 * GET a page of employees, optionally matching a search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$result = EmployeeManager::list(
			array(
				'search'   => (string) $request['search'],
				'paged'    => $request['page'],
				'per_page' => $request['per_page'],
			)
		);

		return rest_ensure_response(
			array(
				'items' => array_map( array( $this, 'prepare_employee' ), $result['items'] ),
				'total' => $result['total'],
			)
		);
	}

	/**
	 * POST a new employee. The welcome email goes out from the
	 * `storesuite_employee_created` action.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$grant = $this->check_role_grant( $request['role'] );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}

		$user_id = EmployeeManager::create(
			array(
				'email'      => $request['email'],
				'first_name' => (string) $request['first_name'],
				'last_name'  => (string) $request['last_name'],
				'role'       => $request['role'],
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $this->error( $user_id );
		}

		$response = rest_ensure_response( $this->prepare_employee( EmployeeManager::get( $user_id ) ) );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * PUT/PATCH an employee's name, role or status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$user_id = (int) $request['id'];
		$current = EmployeeManager::get( $user_id );
		if ( ! $current ) {
			return $this->not_found();
		}

		$own_account = get_current_user_id() === $user_id;
		$new_role    = $request->has_param( 'role' ) && $request['role'] !== $current['role'];
		$new_status  = $request->has_param( 'status' ) && $request['status'] !== $current['status'];

		if ( $own_account && ( $new_role || $new_status ) ) {
			return $this->error( new WP_Error( 'storesuite_own_account', __( 'You can’t change your own role or status.', 'storesuite' ) ) );
		}

		if ( $new_role ) {
			$grant = $this->check_role_grant( $request['role'] );
			if ( is_wp_error( $grant ) ) {
				return $grant;
			}
		}

		$fields = array();
		foreach ( array( 'first_name', 'last_name', 'role' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$fields[ $key ] = (string) $request[ $key ];
			}
		}

		if ( $fields ) {
			$updated = EmployeeManager::update( $user_id, $fields );
			if ( is_wp_error( $updated ) ) {
				return $this->error( $updated );
			}
		}

		if ( $new_status ) {
			EmployeeManager::set_status( $user_id, $request['status'] );
		}

		return rest_ensure_response( $this->prepare_employee( EmployeeManager::get( $user_id ) ) );
	}

	/**
	 * DELETE an employee: the account stays, the staff role and record go.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$user_id = (int) $request['id'];
		$current = EmployeeManager::get( $user_id );
		if ( ! $current ) {
			return $this->not_found();
		}

		if ( get_current_user_id() === $user_id ) {
			return $this->error( new WP_Error( 'storesuite_own_account', __( 'You can’t remove your own account.', 'storesuite' ) ) );
		}

		$deleted = EmployeeManager::delete( $user_id );
		if ( is_wp_error( $deleted ) ) {
			return $this->error( $deleted );
		}

		return rest_ensure_response(
			array(
				'deleted'  => true,
				'previous' => $this->prepare_employee( $current ),
			)
		);
	}

	/**
	 * POST: send the account setup email again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_invite( $request ) {
		$user_id = (int) $request['id'];
		if ( ! EmployeeManager::is_employee( $user_id ) ) {
			return $this->not_found();
		}

		if ( ! ( new WelcomeEmail() )->send( $user_id ) ) {
			return $this->error( new WP_Error( 'storesuite_email_failed', __( 'The email could not be sent. Check your site email configuration.', 'storesuite' ) ) );
		}

		return rest_ensure_response( array( 'sent' => true ) );
	}

	/* -----------------------------------------------------------------
	 * Roles
	 * --------------------------------------------------------------- */

	/**
	 * GET every staff role with the number of employees holding it.
	 *
	 * @return WP_REST_Response
	 */
	public function get_roles() {
		$counts = EmployeeManager::count_by_role();
		$roles  = array();

		foreach ( Roles::all() as $slug => $role ) {
			$roles[] = $role + array( 'members' => $counts[ $slug ] ?? 0 );
		}

		return rest_ensure_response( $roles );
	}

	/**
	 * POST a new custom role.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_role( $request ) {
		$areas = (array) $request['areas'];
		$grant = $this->check_grant( $areas );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}

		$slug = Roles::save_custom_role( $request['label'], $areas );
		if ( is_wp_error( $slug ) ) {
			return $this->error( $slug );
		}

		$response = rest_ensure_response( $this->prepare_role( $slug ) );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * PUT/PATCH a custom role's name and areas.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_role( $request ) {
		$slug = $request['slug'];
		if ( ! Roles::is_custom_role( $slug ) ) {
			return $this->error( new WP_Error( 'storesuite_not_custom', __( 'Only custom roles can be changed.', 'storesuite' ) ) );
		}

		$areas = (array) $request['areas'];
		$grant = $this->check_grant( $areas );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}

		$saved = Roles::save_custom_role( $request['label'], $areas, $slug );
		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved );
		}

		return rest_ensure_response( $this->prepare_role( $slug ) );
	}

	/**
	 * DELETE a custom role nobody on the team holds.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_role( $request ) {
		$deleted = Roles::delete_custom_role( $request['slug'] );
		if ( is_wp_error( $deleted ) ) {
			return $this->error( $deleted );
		}

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/* -----------------------------------------------------------------
	 * Activity log
	 * --------------------------------------------------------------- */

	/**
	 * GET a page of the activity log, newest first.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_activity( $request ) {
		$result = ActivityLogger::query(
			array(
				'paged'    => $request['page'],
				'per_page' => $request['per_page'],
			)
		);

		$names    = array();
		$user_ids = array_unique( array_map( 'intval', wp_list_pluck( $result['items'], 'user_id' ) ) );
		$users    = $user_ids ? get_users(
			array(
				'include' => $user_ids,
				'fields'  => array( 'ID', 'display_name' ),
			)
		) : array();

		foreach ( $users as $user ) {
			$names[ (int) $user->ID ] = $user->display_name;
		}

		$labels = ActivityLogger::action_labels();
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$items  = array();

		foreach ( $result['items'] as $row ) {
			$items[] = array(
				'id'              => (int) $row['id'],
				'user_id'         => (int) $row['user_id'],
				'user_name'       => $names[ (int) $row['user_id'] ] ?? __( 'Unknown', 'storesuite' ),
				'action'          => $row['action'],
				'action_label'    => $labels[ $row['action'] ] ?? $row['action'],
				'summary'         => $row['summary'],
				'created_at'      => $row['created_at'],
				'created_display' => mysql2date( $format, $row['created_at'] ),
			);
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => $result['total'],
			)
		);
	}

	/* -----------------------------------------------------------------
	 * Helpers
	 * --------------------------------------------------------------- */

	/**
	 * Shape an employee row for the app.
	 *
	 * @param array $row Row from EmployeeManager.
	 * @return array
	 */
	public function prepare_employee( array $row ) {
		$last_login = $row['last_login'] ?? null;

		return array(
			'id'                 => (int) $row['user_id'],
			'name'               => $row['name'],
			'first_name'         => $row['first_name'],
			'last_name'          => $row['last_name'],
			'email'              => $row['email'],
			'role'               => $row['role'],
			'role_label'         => $row['role_label'],
			'status'             => $row['status'],
			'last_login'         => $last_login,
			'last_login_display' => $last_login ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_login ) : '',
			'is_current_user'    => get_current_user_id() === (int) $row['user_id'],
		);
	}

	/**
	 * One role with its employee count.
	 *
	 * @param string $slug Role slug.
	 * @return array
	 */
	private function prepare_role( $slug ) {
		$roles = Roles::all();

		return $roles[ $slug ] + array( 'members' => EmployeeManager::count_by_role()[ $slug ] ?? 0 );
	}

	/**
	 * Refuse areas the current user does not hold, so nobody can hand out
	 * (or, through a teammate's account, gain) more access than they have.
	 *
	 * Unknown areas are left out, as Capabilities::caps_from_areas() drops them,
	 * and dashboard access comes with every role.
	 *
	 * @param string[] $areas Area identifiers.
	 * @return true|WP_Error
	 */
	private function check_grant( array $areas ) {
		$known = array_intersect( $areas, array_keys( Capabilities::all_areas() ) );

		if ( array_diff( $known, Capabilities::grantable_areas(), array( 'access_dashboard' ) ) ) {
			return $this->error( new WP_Error( 'storesuite_cannot_grant', __( 'You can only give permissions you have yourself.', 'storesuite' ) ) );
		}

		return true;
	}

	/**
	 * Run check_grant() on a staff role's areas. An unknown role passes here;
	 * EmployeeManager rejects it with its own message.
	 *
	 * @param string $role Role slug.
	 * @return true|WP_Error
	 */
	private function check_role_grant( $role ) {
		$roles = Roles::all();

		return isset( $roles[ $role ] ) ? $this->check_grant( $roles[ $role ]['areas'] ) : true;
	}

	/**
	 * Give a domain error its HTTP status.
	 *
	 * @param WP_Error $error Error from the domain classes.
	 * @return WP_Error
	 */
	private function error( WP_Error $error ) {
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			$error->add_data( array( 'status' => self::ERROR_STATUS[ $error->get_error_code() ] ?? 400 ) );
		}

		return $error;
	}

	/**
	 * The 404 for an employee that does not exist.
	 *
	 * @return WP_Error
	 */
	private function not_found() {
		return $this->error( new WP_Error( 'storesuite_not_employee', __( 'That employee could not be found.', 'storesuite' ) ) );
	}

	/**
	 * Page and page-size arguments.
	 *
	 * @param int $per_page Default page size.
	 * @return array
	 */
	private function page_args( $per_page ) {
		return array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => $per_page,
			),
		);
	}

	/**
	 * Arguments for creating or updating a custom role.
	 *
	 * @return array
	 */
	private function role_args() {
		return array(
			'label' => array(
				'type'              => 'string',
				'required'          => true,
				'maxLength'         => 100,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'areas' => array(
				'type'     => 'array',
				'default'  => array(),
				'maxItems' => 50,
				'items'    => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
			),
		);
	}
}
