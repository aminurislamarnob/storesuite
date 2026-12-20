<?php
/**
 * Edit History — removes entries past the retention.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use PluginizeLab\StoreSuite\Module\ScheduledActions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The daily job that keeps the history to the number of days set in the
 * module's settings.
 */
class Retention {

	const HOOK = 'storesuite_edit_history_purge';

	/**
	 * Listen for the job, and see to it that it is scheduled on every request:
	 * the module may have been switched on before the job existed, or the job
	 * may have been lost.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK, array( self::class, 'purge' ) );
		// Action Scheduler takes no new actions before `init`.
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Schedule the daily job, unless it is scheduled already.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), ScheduledActions::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), ScheduledActions::GROUP, true );
		}
	}

	/**
	 * Take the daily job off the schedule.
	 *
	 * @return void
	 */
	public static function unschedule() {
		ScheduledActions::unschedule( self::HOOK );
	}

	/**
	 * Remove the entries older than the retention, with their changes.
	 *
	 * @return void
	 */
	public static function purge() {
		$days = Settings::get()['retention_days'];
		EntryRepository::delete_before( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
	}
}
