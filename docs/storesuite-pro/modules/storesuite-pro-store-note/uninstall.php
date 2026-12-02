<?php
/**
 * Remove Store Note data owned by the companion plugin.
 *
 * @package StoreSuitePro
 */

use PluginizeLab\StoreSuitePro\Modules\StoreNote\Settings;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/Settings.php';
delete_option( Settings::OPTION );
