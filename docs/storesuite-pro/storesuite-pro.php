<?php
/**
 * Plugin Name: StoreSuite Pro
 * Description: A standalone StoreSuite companion plugin with a working Store Note module.
 * Version: 0.1.0
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * WC requires at least: 10.4.3
 * Requires Plugins: woocommerce, storesuite
 * Text Domain: storesuite-pro
 * License: GPL-2.0-or-later
 *
 * @package StoreSuitePro
 */

namespace PluginizeLab\StoreSuitePro;

use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Module\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check the StoreSuite features this companion uses: the module collection
 * action and the unified Settings screen (`#/settings/*`) its modules'
 * settings appear in.
 *
 * @return bool
 */
function supports_store_suite() {
	return defined( Manager::class . '::REGISTRATION_ACTION' )
		&& class_exists( SettingsRegistry::class );
}

/**
 * Contribute this plugin's modules to the StoreSuite registry.
 *
 * @param callable $collect Accepts a StoreSuite module instance.
 * @return void
 */
function collect_modules( callable $collect ) {
	if ( ! supports_store_suite() ) {
		return;
	}

	$bootstraps = glob( __DIR__ . '/modules/*/module.php' );
	if ( false === $bootstraps ) {
		return;
	}

	foreach ( $bootstraps as $bootstrap ) {
		$collect( require $bootstrap );
	}
}

add_action( 'storesuite_collect_modules', __NAMESPACE__ . '\collect_modules' );

/**
 * Tell plugin administrators when the StoreSuite build needs to be updated.
 *
 * @return void
 */
function show_compatibility_notice() {
	if ( supports_store_suite() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	esc_html_e( 'StoreSuite Pro requires a StoreSuite build with companion module support.', 'storesuite-pro' );
	echo '</p></div>';
}

add_action( 'admin_notices', __NAMESPACE__ . '\show_compatibility_notice' );
add_action( 'network_admin_notices', __NAMESPACE__ . '\show_compatibility_notice' );
