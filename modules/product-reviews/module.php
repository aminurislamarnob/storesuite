<?php
/**
 * Module Name: Product Reviews
 * Description: Moderate, edit and reply to product reviews from the StoreSuite dashboard, with rating summaries.
 * Version: 1.0.0
 * Author: StoreSuite
 *
 * @package StoreSuite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/Settings.php';
require_once __DIR__ . '/includes/ReviewRepository.php';
require_once __DIR__ . '/includes/ReviewModeration.php';
require_once __DIR__ . '/includes/ReviewDeletion.php';
require_once __DIR__ . '/includes/ProductRatings.php';
require_once __DIR__ . '/includes/ReviewEditor.php';
require_once __DIR__ . '/includes/ReviewReplies.php';
require_once __DIR__ . '/includes/RestController.php';
require_once __DIR__ . '/includes/Module.php';

return new \PluginizeLab\StoreSuite\Modules\ProductReviews\Module( __FILE__ );
