<?php
/**
 * Takes module jobs off the Action Scheduler schedule.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clears the recurring jobs of modules. Works while StoreSuite is being
 * deleted too, when WooCommerce, which brings Action Scheduler, may be off.
 */
class ScheduledActions {

	/**
	 * Action Scheduler group of StoreSuite's jobs.
	 */
	const GROUP = 'storesuite';

	/**
	 * Clear a scheduled Action Scheduler hook (plus any legacy WP-Cron event).
	 *
	 * Falls back to canceling rows directly in Action Scheduler's tables when
	 * WooCommerce / Action Scheduler is unavailable or not yet initialized.
	 *
	 * @param string $hook  Hook name.
	 * @param string $group Action Scheduler group slug.
	 * @return void
	 */
	public static function unschedule( $hook, $group = self::GROUP ) {
		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( $hook, array(), $group );
		} else {
			self::cancel_via_sql( $hook, $group );
		}

		// Also clear any legacy WP-Cron event from pre-Action Scheduler versions.
		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Cancel pending or in-progress Action Scheduler rows directly via SQL.
	 *
	 * @param string $hook  Hook name.
	 * @param string $group Action Scheduler group slug.
	 * @return void
	 */
	public static function cancel_via_sql( $hook, $group = self::GROUP ) {
		global $wpdb;

		$actions_table = $wpdb->prefix . 'actionscheduler_actions';
		$groups_table  = $wpdb->prefix . 'actionscheduler_groups';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking Action Scheduler table presence when WC is not loaded.
		$has_actions = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $actions_table ) ) === $actions_table;

		if ( ! $has_actions ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking Action Scheduler group table presence when WC is not loaded.
		$has_groups = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $groups_table ) ) === $groups_table;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table names come from $wpdb->prefix + hard-coded AS suffixes.
		if ( $has_groups ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$actions_table} a INNER JOIN {$groups_table} g ON a.group_id = g.group_id SET a.status = 'canceled' WHERE a.hook = %s AND g.slug = %s AND a.status IN ('pending', 'in-progress')",
					$hook,
					$group
				)
			);
		} else {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$actions_table} SET status = 'canceled' WHERE hook = %s AND status IN ('pending', 'in-progress')",
					$hook
				)
			);
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
