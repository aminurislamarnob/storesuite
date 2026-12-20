<?php
/**
 * Edit History — what the module needs to know about a type of record.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A type of record whose edits are recorded. One class per type, listed in
 * ObjectTypes.
 */
interface TrackedObject {

	/**
	 * The permission area whose View shows this type's entries.
	 *
	 * @return string
	 */
	public function area();

	/**
	 * The tracked fields of a record as stored right now.
	 *
	 * Values are strings in one normal form, so equal values compare equal
	 * and a recorded value can be written back.
	 *
	 * @param int $id Record ID.
	 * @return array<string,string>|null Field key => value; null when there is no such record.
	 */
	public function snapshot( $id );

	/**
	 * Load some records at once, before their names and addresses are asked
	 * for one by one.
	 *
	 * @param int[] $ids Record IDs.
	 * @return void
	 */
	public function preload( array $ids );

	/**
	 * The record's name.
	 *
	 * @param int $id Record ID.
	 * @return string
	 */
	public function name( $id );

	/**
	 * Address of the record's dashboard page.
	 *
	 * @param int $id Record ID.
	 * @return string Empty when the current user has no page to open for it.
	 */
	public function url( $id );

	/**
	 * A field's name on the History page.
	 *
	 * @param string $field Field key.
	 * @return string
	 */
	public function field_label( $field );

	/**
	 * A recorded value the way the dashboard shows it.
	 *
	 * @param string $field Field key.
	 * @param string $value Recorded value.
	 * @return string Plain text; empty for an empty value.
	 */
	public function format_value( $field, $value );
}
