<?php
/**
 * Customer CRM — frontend asset loader.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use PluginizeLab\StoreSuite\Permission\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ships the Customers React bundle and its store settings to the dashboard.
 */
class Assets {

	const ENDPOINT = 'customers';
	const HANDLE   = 'storesuite-customers';

	/**
	 * Register hooks. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the CRM bundle on the customers endpoint for permitted users.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! storesuite_is_endpoint_url( self::ENDPOINT ) ) {
			return;
		}

		if ( ! storesuite_current_user_can( Module::AREA ) ) {
			return;
		}

		$build_dir  = STORESUITE_DIR . '/modules/customers/assets/build';
		$build_url  = STORESUITE_PLUGIN_URL . 'modules/customers/assets/build';
		$asset_file = $build_dir . '/script.asset.php';
		$asset      = file_exists( $asset_file ) ? include $asset_file : array();
		$deps       = array_merge( $asset['dependencies'] ?? array(), array( 'selectWoo' ) );
		$version    = $asset['version'] ?? STORESUITE_PLUGIN_VERSION;

		wp_register_script( self::HANDLE, $build_url . '/script.js', $deps, $version, true );
		wp_register_style( self::HANDLE, $build_url . '/style-script.css', array( 'wp-components', 'select2' ), $version );

		wp_enqueue_script( self::HANDLE );
		if ( file_exists( $build_dir . '/style-script.css' ) ) {
			wp_enqueue_style( self::HANDLE );
		}
		wp_set_script_translations( self::HANDLE, 'storesuite', STORESUITE_DIR . '/languages' );

		wp_add_inline_script(
			self::HANDLE,
			'var storeSuiteCustomersConfig = ' . wp_json_encode(
				array(
					'assetsPath'      => $build_url . '/',
					'wcApiRoot'       => esc_url_raw( rest_url() ),
					'nonce'           => wp_create_nonce( 'wp_rest' ),
					'settings'        => Settings::get(),
					// The Customers actions the user holds; the app shows only their controls.
					'can'             => Registry::current_user_actions( Module::AREA ),
					'currency'        => get_woocommerce_currency(),
					'currencyDecimals' => wc_get_price_decimals(),
					'dateFormat'      => get_option( 'date_format' ),
					'countries'       => WC()->countries->get_countries(),
					'states'          => WC()->countries->get_states(),
					// The empty-list illustration, with the Customers icon.
					'emptyImage'      => storesuite_get_not_found_image( 'customers' ),
				)
			),
			'before'
		);
	}
}
