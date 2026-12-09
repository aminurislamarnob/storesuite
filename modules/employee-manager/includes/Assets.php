<?php
/**
 * Employee Manager — frontend asset loader.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

use PluginizeLab\StoreSuite\Permission\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Ships the Team React bundle and its settings to the dashboard.
 */
class Assets {

	const HANDLE = 'storesuite-employee-manager';

	/**
	 * Module directory.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Module URL.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Constructor.
	 *
	 * @param string $path Module directory, without a trailing slash.
	 * @param string $url  Module URL, without a trailing slash.
	 */
	public function __construct( $path, $url ) {
		$this->path = $path;
		$this->url  = $url;
	}

	/**
	 * Register hooks. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the Team bundle on the employees endpoint for permitted users.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! storesuite_is_endpoint_url( Module::ENDPOINT ) || ! Module::can_open_view( Module::get_current_view() ) ) {
			return;
		}

		$build_dir  = $this->path . '/assets/build';
		$build_url  = $this->url . '/assets/build';
		$asset_file = $build_dir . '/script.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = include $asset_file;

		// The row menus float through global.js (`StoreSuiteRowActions`).
		$dependencies = array_merge( $asset['dependencies'], array( 'storesuite_global_script' ) );

		wp_enqueue_script( self::HANDLE, $build_url . '/script.js', $dependencies, $asset['version'], true );

		if ( file_exists( $build_dir . '/style-script.css' ) ) {
			wp_enqueue_style( self::HANDLE, $build_url . '/style-script.css', array( 'wp-components' ), $asset['version'] );
		}

		wp_set_script_translations( self::HANDLE, 'storesuite', STORESUITE_DIR . '/languages' );

		wp_add_inline_script(
			self::HANDLE,
			'var storeSuiteTeamConfig = ' . wp_json_encode( $this->get_config() ) . ';',
			'before'
		);
	}

	/**
	 * Whom the activity log's employee filter lists: the team, A to Z, and a
	 * former member the address asks for. Only someone with entries in the
	 * log is added, so the address cannot be used to look up other accounts'
	 * names.
	 *
	 * @return array<int,array{id:int,name:string}>
	 */
	public static function team_members() {
		$members = array();
		foreach ( EmployeeManager::list( array( 'per_page' => 1000 ) )['items'] as $row ) {
			$members[] = array(
				'id'   => (int) $row['user_id'],
				'name' => $row['name'],
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$requested = isset( $_GET['employee'] ) ? absint( $_GET['employee'] ) : 0;
		if ( ! $requested || in_array( $requested, wp_list_pluck( $members, 'id' ), true ) ) {
			return $members;
		}

		$user   = get_userdata( $requested );
		$logged = ActivityLogger::query(
			array(
				'user_id'  => $requested,
				'per_page' => 1,
			)
		)['total'];
		if ( $user && $logged > 0 ) {
			$members[] = array(
				'id'   => $requested,
				'name' => $user->display_name,
			);
		}

		return $members;
	}

	/**
	 * Settings the app reads on load.
	 *
	 * @return array
	 */
	public function get_config() {
		$areas = array();
		foreach ( Registry::areas() as $key => $area ) {
			$areas[] = array(
				'key'     => $key,
				'label'   => $area['label'],
				'actions' => $area['actions'],
			);
		}

		// A user can put into a role only what they hold themselves.
		$grantable = Registry::current_user_permissions();

		$base_url = storesuite_get_navigation_url( Module::ENDPOINT );

		// What the activity log can be filtered by, in label order.
		$activity_actions = array();
		foreach ( ActivityLogger::action_labels() as $key => $label ) {
			$activity_actions[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		// The views the app may switch to in place, in menu order; any
		// other view is left to a page load and its permission check.
		$views = array();
		foreach ( Module::view_labels() as $key => $label ) {
			if ( Module::can_open_view( $key ) ) {
				$views[] = array(
					'key'   => $key,
					'label' => $label,
				);
			}
		}

		return array(
			'apiRoot'            => esc_url_raw( rest_url() ),
			'nonce'              => wp_create_nonce( 'wp_rest' ),
			'view'               => Module::get_current_view(),
			'baseUrl'            => esc_url_raw( $base_url ),
			'views'              => $views,
			// The activity log, which `employee=<user ID>` filters.
			'activityUrl'        => esc_url_raw( add_query_arg( 'view', 'activity', $base_url ) ),
			// Sent whenever the user may open the activity log, which the
			// app can switch to from any view.
			'teamMembers'        => Module::can_open_view( 'activity' ) ? self::team_members() : array(),
			// The activity log's action filter, which `action=<key>` sets.
			'activityActions'    => $activity_actions,
			'perPage'            => self::page_size( 'storesuite_employees_per_page', 20 ),
			'logPerPage'         => self::page_size( 'storesuite_activity_log_per_page', 30 ),
			'areas'              => $areas,
			'grantable'          => (object) $grantable,
			// What the user may do on the Team screens themselves.
			'can'                => array(
				'team'  => $grantable['team'] ?? array(),
				'roles' => $grantable['roles'] ?? array(),
			),
			'activityLogEnabled' => (bool) Settings::value( 'enable_activity_log' ),
			// The empty-list illustration of each list, by its icon.
			'emptyImages'        => array(
				'employees' => storesuite_get_not_found_image( 'employees' ),
				'activity'  => storesuite_get_not_found_image( 'activity' ),
			),
		);
	}

	/**
	 * A filtered page size, kept inside the REST routes' 1–100 range.
	 *
	 * @param string $filter   Filter name.
	 * @param int    $fallback Default size.
	 * @return int
	 */
	private static function page_size( $filter, $fallback ) {
		return min( 100, max( 1, (int) apply_filters( $filter, $fallback ) ) );
	}
}
