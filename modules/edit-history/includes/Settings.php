<?php
/**
 * Edit History — settings helper.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use PluginizeLab\StoreSuite\Module\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the `storesuite_edit_history_settings` option.
 */
class Settings {

	const OPTION_KEY = 'storesuite_edit_history_settings';

	/**
	 * @return array
	 */
	public static function get_schema() {
		return array(
			'retention_days' => array(
				'type'        => 'number',
				'label'       => __( 'Keep entries for (days)', 'storesuite' ),
				'description' => __( 'Older entries are removed once a day, and those edits can then no longer be undone. From 1 to 3650 days.', 'storesuite' ),
				'default'     => 90,
				'min'         => 1,
				'max'         => 3650,
			),
		);
	}

	/**
	 * Current values, each within the bounds of its field.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		$values = array();
		foreach ( self::get_schema() as $key => $field ) {
			$values[ $key ] = SettingsRegistry::sanitize_value( $stored[ $key ] ?? $field['default'], $field );
		}

		return $values;
	}

	/**
	 * @param array $data Raw input.
	 * @return array Saved values.
	 */
	public static function update( array $data ) {
		$values = self::get();
		foreach ( self::get_schema() as $key => $field ) {
			if ( array_key_exists( $key, $data ) ) {
				$values[ $key ] = SettingsRegistry::sanitize_value( $data[ $key ], $field );
			}
		}
		update_option( self::OPTION_KEY, $values );

		return $values;
	}
}
