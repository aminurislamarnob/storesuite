<?php
/**
 * Store Note module entry point.
 *
 * @package StoreSuitePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/includes/Module.php';

return new \PluginizeLab\StoreSuitePro\Modules\StoreNote\Module( __FILE__ );
