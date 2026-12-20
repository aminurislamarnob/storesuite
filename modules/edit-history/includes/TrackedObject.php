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
 * A type of record whose edits are recorded and can be undone. One class per
 * type, listed in ObjectTypes.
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
	 * Whether a field changed between two snapshots, for the history to list.
	 *
	 * @param string $field     Field key.
	 * @param string $old_value Value in the first snapshot, empty when the field was not there.
	 * @param string $new_value Value in the second.
	 * @return bool
	 */
	public function is_change( $field, $old_value, $new_value );

	/**
	 * Whether the current user holds the permission that putting some changes
	 * back takes when it is done by hand.
	 *
	 * @param object[] $changes Change rows (`object_id`, `field`, `old_value`, `new_value`).
	 * @return bool
	 */
	public function can_restore( array $changes );

	/**
	 * What putting some changes back leaves as it is, for the user to know
	 * before they confirm.
	 *
	 * @param object[] $changes Change rows (`object_id`, `field`, `old_value`, `new_value`).
	 * @return string A sentence; empty when there is nothing to say.
	 */
	public function undo_note( array $changes );

	/**
	 * Put fields of one record back to an earlier value, the way the dashboard
	 * would write them.
	 *
	 * A value that cannot be put back is left out: the record is gone or is
	 * not the user's to change, the value is no longer valid, or writing it
	 * would change another tracked field that is not being put back. The
	 * caller compares snapshots to learn what was written.
	 *
	 * @param int                  $id     Record ID.
	 * @param array<string,string> $values Field key => value, as in a snapshot.
	 * @return void
	 */
	public function restore( $id, array $values );

	/**
	 * The record's row on its dashboard list, to refresh it in place.
	 *
	 * @param int $id Record ID.
	 * @return string HTML of one table row with its `id`; empty for none.
	 */
	public function list_row( $id );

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
	 * A record can have several fields of one kind, with keys like `kind:12`.
	 * The line that sums an entry up asks for the name of `kind` instead.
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
