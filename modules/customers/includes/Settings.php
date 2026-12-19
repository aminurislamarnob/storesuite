<?php
/**
 * Customer CRM — settings helper.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use PluginizeLab\StoreSuite\Module\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the `storesuite_customers_settings` option. Schema-driven: the admin
 * Settings screen renders `default_sort` and `show_guest_customers` under
 * Settings → Customers and `per_page` under Settings → Pagination.
 */
class Settings {

	const OPTION_KEY = 'storesuite_customers_settings';

	/**
	 * @return array
	 */
	public static function get_schema() {
		return array(
			'default_sort'         => array(
				'type'        => 'select',
				'label'       => __( 'Default sort', 'storesuite' ),
				'description' => __( 'How the customer list is ordered by default.', 'storesuite' ),
				'default'     => 'last_active',
				'options'     => array(
					'last_active' => __( 'Last active', 'storesuite' ),
					'total_spend' => __( 'Total spent', 'storesuite' ),
					'orders'      => __( 'Order count', 'storesuite' ),
				),
			),
			'per_page'             => array(
				'type'        => 'number',
				'label'       => __( 'Customers per page', 'storesuite' ),
				'description' => __( 'How many customers to show per page in the list.', 'storesuite' ),
				'default'     => 25,
				'min'         => 5,
				'max'         => 100,
				// Shown with the other list page sizes under Settings → Pagination.
				'section'     => 'pagination',
			),
			'show_guest_customers' => array(
				'type'        => 'toggle',
				'label'       => __( 'Show guest customers', 'storesuite' ),
				'description' => __( 'Include customers who checked out without an account.', 'storesuite' ),
				'default'     => true,
			),
		);
	}

	/**
	 * @return array
	 */
	public static function get_defaults() {
		$defaults = array();
		foreach ( self::get_schema() as $key => $field ) {
			$defaults[ $key ] = $field['default'] ?? '';
		}
		return $defaults;
	}

	/**
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::get_defaults(), $stored );
	}

	/**
	 * @param array $data Raw input.
	 * @return array
	 */
	public static function update( array $data ) {
		$schema = self::get_schema();
		$clean  = self::get();

		foreach ( $schema as $key => $field ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$clean[ $key ] = SettingsRegistry::sanitize_value( $data[ $key ], $field );
		}

		update_option( self::OPTION_KEY, $clean );
		return $clean;
	}
}
