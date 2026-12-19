<?php
/**
 * Inventory Manager — settings helper.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager;

use PluginizeLab\StoreSuite\Module\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the `storesuite_inventory_manager_settings` option.
 */
class Settings {

	const OPTION_KEY = 'storesuite_inventory_manager_settings';

	/**
	 * Defaults without the translated schema, so the module can read its
	 * settings while it boots, before `init`.
	 */
	const DEFAULTS = array(
		'enable_low_stock_alert_email'    => true,
		'enable_daily_stock_digest_email' => false,
		'enable_stock_log'                => true,
		'log_retention_days'              => 180,
	);

	/**
	 * Virtual fields mirroring the enabled flag of the module's WooCommerce
	 * emails. They render as toggles on the module settings screen but are
	 * stored in the emails' own `woocommerce_{email_id}_settings` options
	 * (the source of truth), never in OPTION_KEY.
	 *
	 * @return array key => [option, default]
	 */
	private static function email_toggle_fields() {
		return array(
			'enable_low_stock_alert_email'   => array(
				'option'  => Emails\Manager::ALERT_SETTINGS_OPTION,
				'default' => self::DEFAULTS['enable_low_stock_alert_email'],
			),
			'enable_daily_stock_digest_email' => array(
				'option'  => Emails\Manager::DIGEST_SETTINGS_OPTION,
				'default' => self::DEFAULTS['enable_daily_stock_digest_email'],
			),
		);
	}

	/**
	 * @return array
	 */
	public static function get_schema() {
		return array(
			// The two email toggles mirror (and write to) each email's
			// enabled flag under WooCommerce → Settings → Emails; recipients,
			// subjects and templates are managed there.
			'enable_low_stock_alert_email' => array(
				'type'        => 'toggle',
				'label'       => __( 'Immediate low-stock alert email', 'storesuite' ),
				'description' => __( 'Email a notification the moment a product drops to or below its low-stock threshold or runs out of stock.', 'storesuite' ),
				'default'     => self::DEFAULTS['enable_low_stock_alert_email'],
				'link'        => array(
					'url'   => admin_url( Emails\Manager::ALERT_SETTINGS_URL ),
					'label' => __( 'Configure this email in WooCommerce →', 'storesuite' ),
				),
			),
			'enable_daily_stock_digest_email' => array(
				'type'        => 'toggle',
				'label'       => __( 'Daily stock digest email', 'storesuite' ),
				'description' => __( 'Send one daily email listing every product that went low on stock or out of stock since the previous digest.', 'storesuite' ),
				'default'     => self::DEFAULTS['enable_daily_stock_digest_email'],
				'link'        => array(
					'url'   => admin_url( Emails\Manager::DIGEST_SETTINGS_URL ),
					'label' => __( 'Configure this email in WooCommerce →', 'storesuite' ),
				),
			),
			'enable_stock_log'            => array(
				'type'        => 'toggle',
				'label'       => __( 'Record stock movement log', 'storesuite' ),
				'description' => __( 'Log every stock change with quantity, reason and who made it.', 'storesuite' ),
				'default'     => self::DEFAULTS['enable_stock_log'],
			),
			'log_retention_days'          => array(
				'type'        => 'number',
				'label'       => __( 'Stock log retention (days)', 'storesuite' ),
				'description' => __( 'Older movement entries are purged daily. Use 0 to keep forever.', 'storesuite' ),
				'default'     => self::DEFAULTS['log_retention_days'],
				'min'         => 0,
				'max'         => 3650,
			),
		);
	}

	/**
	 * @return array
	 */
	public static function get_defaults() {
		return self::DEFAULTS;
	}

	/**
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		// Only keys the schema still has: a stored value of a removed setting
		// (such as the former default low-stock threshold) is ignored.
		$defaults = self::get_defaults();
		$values   = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );

		// The email toggles always reflect the WooCommerce email settings.
		foreach ( self::email_toggle_fields() as $key => $email ) {
			$values[ $key ] = Emails\Manager::is_email_enabled( $email['option'], $email['default'] );
		}

		return $values;
	}

	/**
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array $data Raw input.
	 * @return array
	 */
	public static function update( array $data ) {
		$schema = self::get_schema();
		// Stored values the schema no longer lists stay stored: get() ignores
		// them, and a save changes only what the schema names.
		$stored = get_option( self::OPTION_KEY, array() );
		$clean  = array_merge( is_array( $stored ) ? $stored : array(), self::get() );

		$email_toggles = self::email_toggle_fields();

		foreach ( $schema as $key => $field ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}

			// Email toggles write through to the WooCommerce email settings
			// (the source of truth) instead of this module's option.
			if ( isset( $email_toggles[ $key ] ) ) {
				Emails\Manager::set_email_enabled( $email_toggles[ $key ]['option'], (bool) $data[ $key ] );
				continue;
			}

			$clean[ $key ] = SettingsRegistry::sanitize_value( $data[ $key ], $field );
		}

		foreach ( array_keys( $email_toggles ) as $key ) {
			unset( $clean[ $key ] );
		}

		update_option( self::OPTION_KEY, $clean );

		// Keep the scheduled actions in step with the new settings.
		Emails\Manager::sync_digest_schedule();
		StockLog::sync_schedule();
		return self::get();
	}
}
