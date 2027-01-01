<?php
/**
 * Employee Manager — REST controller for the Team React app.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use PluginizeLab\StoreSuite\Permission\Registry;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Employees, staff roles and the activity log under `storesuite/v1/employees`.
 *
 * Employee routes need the Team action for their method (view, create, edit,
 * delete), role routes the Roles action, and listing roles is also open to
 * whoever may add or edit employees, so the employee form can offer roles.
 * On top of that, nobody can change their own role or status or remove
 * themselves, and a role or an employee can only be given permissions the
 * current user holds.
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
					'permission_callback' => $this->allow( 'team', 'view' ),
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
					'permission_callback' => $this->allow( 'team', 'create' ),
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
					'permission_callback' => $this->allow_manage_employee( 'edit' ),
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
					'permission_callback' => $this->allow_manage_employee( 'delete' ),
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
					'permission_callback' => $this->allow_manage_employee( 'edit' ),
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
					'permission_callback' => array( $this, 'can_list_roles' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_role' ),
					'permission_callback' => $this->allow( 'roles', 'create' ),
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
					'permission_callback' => $this->allow( 'roles', 'edit' ),
					'args'                => $this->role_args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_role' ),
					'permission_callback' => $this->allow( 'roles', 'delete' ),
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
					'permission_callback' => $this->allow( 'team', 'view' ),
					'args'                => $this->page_args( 30 ) + array(
						'employee' => array(
							'description' => __( 'Only entries by this user.', 'storesuite' ),
							'type'        => 'integer',
							'minimum'     => 1,
						),
						'action'   => array(
							'description' => __( 'Only entries of this action.', 'storesuite' ),
							'type'        => 'string',
							'enum'        => array_keys( ActivityLogger::action_labels() ),
						),
					),
				),
			)
		);
	}

	/**
	 * A permission callback requiring one Team or Roles action.
	 *
	 * @param string $area   Area key (`team` or `roles`).
	 * @param string $action Action key.
	 * @return callable
	 */
	private function allow( $area, $action ) {
		return static function () use ( $area, $action ) {
			return storesuite_current_user_can( $area, $action );
		};
	}

	/**
	 * Require the Team action and every permission the target employee holds.
	 *
	 * @param string $action Team action.
	 * @return callable
	 */
	private function allow_manage_employee( $action ) {
		return function ( $request ) use ( $action ) {
			if ( ! storesuite_current_user_can( 'team', $action ) ) {
				return false;
			}

			$user_id = (int) $request->get_url_params()['id'];
			if ( EmployeeManager::is_employee( $user_id ) && ! $this->holds_permissions_of( $user_id ) ) {
				return new WP_Error( 'storesuite_forbidden', __( 'You can only manage employees whose permissions you hold.', 'storesuite' ), array( 'status' => 403 ) );
			}

			return true;
		};
	}

	/**
	 * Listing roles needs Roles view, or Team create or edit, so the employee
	 * form can offer roles to someone who can't change them.
	 *
	 * @return bool
	 */
	public function can_list_roles() {
		return storesuite_current_user_can( 'roles', 'view' )
			|| storesuite_current_user_can( 'team', 'create' )
			|| storesuite_current_user_can( 'team', 'edit' );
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
		$user_id = (int) $request->get_url_params()['id'];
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
			$status = EmployeeManager::set_status( $user_id, $request['status'] );
			if ( is_wp_error( $status ) ) {
				return $this->error( $status );
			}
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
		$user_id = (int) $request->get_url_params()['id'];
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
		$user_id = (int) $request->get_url_params()['id'];
		if ( ! EmployeeManager::is_employee( $user_id ) ) {
			return $this->not_found();
		}

		if ( ! ( new WelcomeEmail() )->send( $user_id ) ) {
			return $this->error( new WP_Error( 'storesuite_email_failed', __( 'The email could not be sent. Check your site email configuration.', 'storesuite' ) ) );
		}

		/**
		 * Fires after the account setup email was sent to an employee again.
		 *
		 * @param int $user_id Employee user ID.
		 */
		do_action( 'storesuite_employee_invite_resent', $user_id );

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
			$roles[] = $role + array(
				'members'    => $counts[ $slug ] ?? 0,
				'assignable' => true === $this->check_role_grant( $slug ),
			);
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
		$permissions = $this->requested_permissions( $request, array() );
		$grant       = $this->check_grant( $permissions, array() );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}

		$slug = Roles::save_custom_role( $request['label'], $permissions );
		if ( is_wp_error( $slug ) ) {
			return $this->error( $slug );
		}

		$response = rest_ensure_response( $this->prepare_role( $slug ) );
		$response->set_status( 201 );

		return $response;
	}

	/**
	 * PUT/PATCH a custom role's name and permissions. Permissions left out of
	 * the request stay as they are.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_role( $request ) {
		$slug = $request['slug'];
		if ( ! Roles::is_custom_role( $slug ) ) {
			return $this->error( new WP_Error( 'storesuite_not_custom', __( 'Only custom roles can be changed.', 'storesuite' ) ) );
		}

		$current     = Roles::all()[ $slug ]['permissions'];
		$permissions = $this->requested_permissions( $request, $current );
		$grant       = $this->check_grant( $permissions, $current );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}

		$saved = Roles::save_custom_role( $request['label'], $permissions, $slug );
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
	 * GET a page of the activity log, newest first, optionally only one
	 * employee's entries (`employee`), one action's (`action`) or both.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_activity( $request ) {
		$result = ActivityLogger::query(
			array(
				'paged'    => $request['page'],
				'per_page' => $request['per_page'],
				'user_id'  => (int) $request['employee'],
				'action'   => (string) $request['action'],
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
			'can_manage'         => $this->holds_permissions_of( (int) $row['user_id'] ),
		);
	}

	/**
	 * One role with its employee count and whether the current user may
	 * give it to an employee.
	 *
	 * @param string $slug Role slug.
	 * @return array
	 */
	private function prepare_role( $slug ) {
		$roles = Roles::all();

		return $roles[ $slug ] + array(
			'members'    => EmployeeManager::count_by_role()[ $slug ] ?? 0,
			'assignable' => true === $this->check_role_grant( $slug ),
		);
	}

	/**
	 * The permissions a role request asks for, normalised: unknown areas and
	 * actions dropped, view added to every area holding another action.
	 *
	 * @param WP_REST_Request        $request  Request.
	 * @param array<string,string[]> $fallback Permissions when the request names none.
	 * @return array<string,string[]>
	 */
	private function requested_permissions( $request, array $fallback ) {
		return Registry::normalize( null !== $request['permissions'] ? (array) $request['permissions'] : $fallback );
	}

	/**
	 * Refuse a role change that adds or takes away a permission the current
	 * user does not hold, so nobody can hand out (or, through a teammate's
	 * account, gain) more access than they have. What a role already holds
	 * beyond the user stays as it is.
	 *
	 * @param array<string,string[]> $permissions Requested permissions, normalised.
	 * @param array<string,string[]> $current     What the role holds now.
	 * @return true|WP_Error
	 */
	private function check_grant( array $permissions, array $current ) {
		foreach ( Registry::all() as $area => $actions ) {
			foreach ( $actions as $action ) {
				$changed = in_array( $action, $permissions[ $area ] ?? array(), true ) !== in_array( $action, $current[ $area ] ?? array(), true );
				if ( $changed && ! storesuite_current_user_can( $area, $action ) ) {
					return $this->cannot_grant();
				}
			}
		}

		return true;
	}

	/**
	 * Refuse giving a staff role holding anything the current user lacks,
	 * including areas of modules that are off right now. An unknown role
	 * passes here; EmployeeManager rejects it with its own message.
	 *
	 * @param string $role Role slug.
	 * @return true|WP_Error
	 */
	private function check_role_grant( $role ) {
		if ( ! isset( Roles::all()[ $role ] ) ) {
			return true;
		}

		foreach ( Roles::held_permissions( $role ) as $permission ) {
			if ( ! storesuite_current_user_can( $permission[0], $permission[1] ) ) {
				return $this->cannot_grant();
			}
		}

		return true;
	}

	/**
	 * Whether the current user holds every permission an employee's account
	 * has now, including store owner access given in wp-admin.
	 *
	 * @param int $user_id Employee user ID.
	 * @return bool
	 */
	private function holds_permissions_of( $user_id ) {
		if ( user_can( $user_id, 'manage_woocommerce' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		foreach ( EmployeeManager::get_staff_roles( $user_id ) as $role ) {
			if ( true !== $this->check_role_grant( $role ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The error for giving permissions you don't hold.
	 *
	 * @return WP_Error
	 */
	private function cannot_grant() {
		return $this->error( new WP_Error( 'storesuite_cannot_grant', __( 'You can only give permissions you have yourself.', 'storesuite' ) ) );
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
			'label'       => array(
				'type'              => 'string',
				'required'          => true,
				'maxLength'         => 100,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'permissions' => array(
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'     => 'array',
					'maxItems' => count( Registry::ACTIONS ),
					'items'    => array(
						'type'      => 'string',
						'maxLength' => 20,
					),
				),
			),
		);
	}
}
