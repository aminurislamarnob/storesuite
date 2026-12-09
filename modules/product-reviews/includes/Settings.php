<?php
/**
 * Product Reviews — settings helper.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\ProductReviews;

use PluginizeLab\StoreSuite\Module\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the `storesuite_product_reviews_settings` option. Schema-driven: the
 * admin Settings screen renders `per_page` under Settings → Pagination.
 */
class Settings {

	const OPTION_KEY = 'storesuite_product_reviews_settings';

	/**
	 * @return array
	 */
	public static function get_schema() {
		return array(
			'per_page' => array(
				'type'        => 'number',
				'label'       => __( 'Reviews per page', 'storesuite' ),
				'description' => __( 'How many reviews to show per page in the list.', 'storesuite' ),
				'default'     => 20,
				'min'         => 5,
				'max'         => 100,
				// Shown with the other list page sizes under Settings → Pagination.
				'section'     => 'pagination',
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
		$clean = self::get();

		foreach ( self::get_schema() as $key => $field ) {
			if ( array_key_exists( $key, $data ) ) {
				$clean[ $key ] = SettingsRegistry::sanitize_value( $data[ $key ], $field );
			}
		}

		update_option( self::OPTION_KEY, $clean );
		return $clean;
	}

	/**
	 * Reviews per list page, within the schema's bounds.
	 *
	 * @return int
	 */
	public static function per_page() {
		$field = self::get_schema()['per_page'];

		return (int) SettingsRegistry::sanitize_value( self::get()['per_page'], $field );
	}
}
