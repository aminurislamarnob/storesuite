<?php
/**
 * Employee Manager — frontend asset loader.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EmployeeManager;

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
		if ( ! storesuite_is_endpoint_url( Module::ENDPOINT ) || ! storesuite_current_user_can( Module::AREA ) ) {
			return;
		}

		$build_dir  = $this->path . '/assets/build';
		$build_url  = $this->url . '/assets/build';
		$asset_file = $build_dir . '/script.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = include $asset_file;

		wp_enqueue_script( self::HANDLE, $build_url . '/script.js', $asset['dependencies'], $asset['version'], true );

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
	 * Settings the app reads on load.
	 *
	 * @return array
	 */
	public function get_config() {
		$areas = array();
		foreach ( Capabilities::all_areas() as $key => $label ) {
			$areas[] = array(
				'key'   => $key,
				'label' => $label,
			);
		}

		return array(
			'apiRoot'            => esc_url_raw( rest_url() ),
			'nonce'              => wp_create_nonce( 'wp_rest' ),
			'view'               => Module::get_current_view(),
			'perPage'            => self::page_size( 'storesuite_employees_per_page', 20 ),
			'logPerPage'         => self::page_size( 'storesuite_activity_log_per_page', 30 ),
			'areas'              => $areas,
			'grantable'          => Capabilities::grantable_areas(),
			'activityLogEnabled' => (bool) Settings::value( 'enable_activity_log' ),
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
