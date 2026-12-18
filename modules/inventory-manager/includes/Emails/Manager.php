<?php
/**
 * Inventory Manager — WooCommerce email registration.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the module's emails with WooCommerce so they appear (and are
 * configured) under WooCommerce → Settings → Emails, and keeps the recurring
 * daily-digest action in step with the digest email's enabled state.
 *
 * The WC_Email subclasses are required lazily inside the
 * `woocommerce_email_classes` callback because WC_Email itself is only loaded
 * once the WooCommerce mailer boots.
 */
class Manager {

	const DIGEST_HOOK  = 'storesuite_inventory_digest';
	const QUEUE_OPTION = 'storesuite_inventory_digest_queue';
	const AS_GROUP     = 'storesuite';

	/**
	 * Options WooCommerce stores each email's settings under
	 * (`woocommerce_{email_id}_settings`).
	 */
	const ALERT_SETTINGS_OPTION  = 'woocommerce_storesuite_low_stock_alert_settings';
	const DIGEST_SETTINGS_OPTION = 'woocommerce_storesuite_daily_stock_digest_settings';

	/**
	 * WooCommerce → Settings → Emails sections for each email.
	 */
	const ALERT_SETTINGS_URL  = 'admin.php?page=wc-settings&tab=email&section=storesuite_email_low_stock_alert';
	const DIGEST_SETTINGS_URL = 'admin.php?page=wc-settings&tab=email&section=storesuite_email_daily_stock_digest';

	/**
	 * Register hooks. Called from Module::boot().
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register_emails' ), 35 );
		add_filter( 'woocommerce_email_actions', array( $this, 'register_email_actions' ) );
		add_filter( 'woocommerce_template_directory', array( $this, 'set_template_directory' ), 15, 2 );

		// Fires after the digest email's settings form saves in wp-admin.
		add_action( 'woocommerce_update_options_email_storesuite_daily_stock_digest', array( __CLASS__, 'sync_digest_schedule' ) );

		// Self-heal a missing recurring action while the digest is enabled
		// (Action Scheduler can't accept new actions before `init`).
		if ( self::is_digest_enabled() ) {
			add_action( 'init', array( __CLASS__, 'sync_digest_schedule' ) );
		}
	}

	/**
	 * Add the module's emails to the WooCommerce mailer.
	 *
	 * @param array $emails Email instances keyed by class-name-style ids.
	 * @return array
	 */
	public function register_emails( $emails ) {
		require_once __DIR__ . '/LowStockAlert.php';
		require_once __DIR__ . '/DailyStockDigest.php';

		$emails['StoreSuite_Email_Low_Stock_Alert']    = new LowStockAlert();
		$emails['StoreSuite_Email_Daily_Stock_Digest'] = new DailyStockDigest();

		return $emails;
	}

	/**
	 * Register the digest action so WooCommerce loads the mailer and fires
	 * `{action}_notification` when Action Scheduler runs it. The low/no-stock
	 * actions are already WooCommerce core email actions.
	 *
	 * @param array $actions Email-triggering action hooks.
	 * @return array
	 */
	public function register_email_actions( $actions ) {
		if ( is_array( $actions ) ) {
			$actions[] = self::DIGEST_HOOK;
		}
		return $actions;
	}

	/**
	 * Route theme overrides of our email templates to a `storesuite/`
	 * subfolder instead of `woocommerce/`.
	 *
	 * @param string $template_directory Default directory name.
	 * @param string $template           Template being located.
	 * @return string
	 */
	public function set_template_directory( $template_directory, $template ) {
		$own = array( 'low-stock-alert.php', 'daily-stock-digest.php' );

		if ( in_array( basename( (string) $template ), $own, true ) ) {
			return 'storesuite';
		}

		return $template_directory;
	}

	/**
	 * Whether an email is enabled in WooCommerce → Settings → Emails. Reads
	 * the raw option so it works before/without the mailer being loaded.
	 *
	 * @param string $option_name The `woocommerce_{email_id}_settings` option.
	 * @param bool   $default     Enabled state when the email was never saved.
	 * @return bool
	 */
	// phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Preserve the public parameter name.
	public static function is_email_enabled( $option_name, $default = false ) {
		$settings = get_option( $option_name, array() );

		if ( ! is_array( $settings ) || ! isset( $settings['enabled'] ) ) {
			return $default;
		}

		return 'yes' === $settings['enabled'];
	}

	/**
	 * Flip an email's enabled flag in its WooCommerce settings option,
	 * preserving any other saved fields (recipient, subject, …).
	 *
	 * @param string $option_name The `woocommerce_{email_id}_settings` option.
	 * @param bool   $enabled     New enabled state.
	 * @return void
	 */
	public static function set_email_enabled( $option_name, $enabled ) {
		$settings = get_option( $option_name, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings['enabled'] = $enabled ? 'yes' : 'no';
		update_option( $option_name, $settings );
	}

	/**
	 * Whether the digest email is enabled in WooCommerce → Settings → Emails.
	 *
	 * @return bool
	 */
	public static function is_digest_enabled() {
		return self::is_email_enabled( self::DIGEST_SETTINGS_OPTION, false );
	}

	/**
	 * Reconcile the recurring digest action with the email's enabled state, so
	 * toggling it never strands queued alerts or leaves an orphan action.
	 *
	 * @return void
	 */
	public static function sync_digest_schedule() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		// Clean up the legacy WP-Cron event from pre-Action Scheduler versions.
		$legacy_ts = wp_next_scheduled( self::DIGEST_HOOK );
		if ( $legacy_ts ) {
			wp_unschedule_event( $legacy_ts, self::DIGEST_HOOK );
			\storesuite_log( '[inventory-manager] Migrated digest schedule from WP-Cron to Action Scheduler.', 'info' );
		}

		if ( self::is_digest_enabled() ) {
			if ( false === as_next_scheduled_action( self::DIGEST_HOOK, array(), self::AS_GROUP ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::DIGEST_HOOK, array(), self::AS_GROUP, true );
				\storesuite_log( '[inventory-manager] Scheduled the recurring daily digest action.', 'info' );
			}
			return;
		}

		// Digest disabled — the user opted out of it; discard anything queued.
		$queue = (array) get_option( self::QUEUE_OPTION, array() );
		if ( ! empty( $queue ) ) {
			\storesuite_log(
				sprintf( '[inventory-manager] Digest email disabled with %d queued item(s) — discarding the digest queue.', count( $queue ) ),
				'info'
			);
			delete_option( self::QUEUE_OPTION );
		}

		if ( false !== as_next_scheduled_action( self::DIGEST_HOOK, array(), self::AS_GROUP ) ) {
			as_unschedule_all_actions( self::DIGEST_HOOK, array(), self::AS_GROUP );
			\storesuite_log( '[inventory-manager] Unscheduled the daily digest action (digest email is off).', 'info' );
		}
	}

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
	public static function unschedule_action( $hook, $group = self::AS_GROUP ) {
		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( 'ActionScheduler', false ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( $hook, array(), $group );
		} else {
			self::cancel_actions_via_sql( $hook, $group );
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
	public static function cancel_actions_via_sql( $hook, $group = self::AS_GROUP ) {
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

	/**
	 * Clear the digest schedule. Called on module deactivate.
	 *
	 * @return void
	 */
	public static function unschedule() {
		self::unschedule_action( self::DIGEST_HOOK, self::AS_GROUP );
	}
}
