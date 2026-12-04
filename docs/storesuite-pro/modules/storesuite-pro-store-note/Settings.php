<?php
/**
 * Store Note storage and sanitization.
 *
 * @package StoreSuitePro
 */

namespace PluginizeLab\StoreSuitePro\Modules\StoreNote;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores one private note per site, as plain text with line breaks.
 */
final class Settings {

	const OPTION = 'storesuite_pro_store_note';

	/**
	 * Read the note in the shape expected by the StoreSuite settings screen.
	 *
	 * @return array
	 */
	public static function get() {
		return array( 'note' => (string) get_option( self::OPTION, '' ) );
	}

	/**
	 * Update the note when the request supplies a string value.
	 *
	 * @param array $values Submitted module settings.
	 * @return array
	 */
	public static function update( array $values ) {
		if ( isset( $values['note'] ) && is_string( $values['note'] ) ) {
			update_option( self::OPTION, sanitize_textarea_field( $values['note'] ), false );
		}

		return self::get();
	}
}
