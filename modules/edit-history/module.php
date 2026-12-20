<?php
/**
 * Module Name: Edit History
 * Description: Record the old and new value of each field changed by inline and bulk edits, list them on a History page, and undo them.
 * Version: 1.0.0
 * Author: StoreSuite
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/Installer.php';
require_once __DIR__ . '/includes/Settings.php';
require_once __DIR__ . '/includes/TrackedObject.php';
require_once __DIR__ . '/includes/ProductFields.php';
require_once __DIR__ . '/includes/OrderStatus.php';
require_once __DIR__ . '/includes/ObjectTypes.php';
require_once __DIR__ . '/includes/EntryRepository.php';
require_once __DIR__ . '/includes/Recorder.php';
require_once __DIR__ . '/includes/Undo.php';
require_once __DIR__ . '/includes/UndoController.php';
require_once __DIR__ . '/includes/Retention.php';
require_once __DIR__ . '/includes/HistoryPage.php';
require_once __DIR__ . '/includes/ProductCard.php';
require_once __DIR__ . '/includes/Module.php';

return new \PluginizeLab\StoreSuite\Modules\EditHistory\Module( __FILE__ );
