<?php
/**
 * Edit History — takes a recorded edit back.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts the fields an entry changed back to their old values, and records that
 * as an entry of its own.
 */
class Undo {

	/**
	 * The kind of edit an undo is recorded as.
	 */
	const ACTION = 'undo';

	/**
	 * Whether the current user may undo an entry: they hold what the reverse
	 * changes take by hand, and see the entry on the History page or made it.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return bool
	 */
	public static function is_allowed( $entry, array $changes ) {
		$tracker = ObjectTypes::get( $entry->object_type );
		if ( ! $tracker || ! $tracker->can_restore( $changes ) ) {
			return false;
		}

		return storesuite_current_user_can( Module::AREA ) || (int) $entry->user_id === get_current_user_id();
	}

	/**
	 * Whether to offer the current user to undo an entry: they may, and it is
	 * not undone yet.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return bool
	 */
	public static function is_offered( $entry, array $changes ) {
		return null === $entry->undone_at && self::is_allowed( $entry, $changes );
	}

	/**
	 * Undo an entry: each change whose field still holds the value the entry
	 * wrote goes back to its old value, the others are skipped.
	 *
	 * Two requests cannot undo an entry both. What is written is recorded
	 * record by record, and the entry is marked undone at the end. So when the
	 * server ends the request halfway through a large entry, the history holds
	 * what was put back, and undoing the entry again does the rest.
	 *
	 * @param object   $entry   Entry row.
	 * @param object[] $changes Its change rows.
	 * @return array{reverted:int,skipped:int}|\WP_Error Numbers of changes; an error when the entry is undone already or being undone.
	 */
	public static function run( $entry, array $changes ) {
		$entry_id = (int) $entry->id;
		if ( ! EntryRepository::claim_undo( $entry_id ) ) {
			return self::refusal( $entry_id );
		}

		// It can take as long as the edit did.
		wc_set_time_limit( 0 );

		$tracker  = ObjectTypes::get( $entry->object_type );
		$goes_on  = null !== $entry->undoing_at; // An undo that was interrupted.
		$undo_id  = 0;
		$written  = array();
		$reverted = 0;

		foreach ( self::by_record( $changes ) as $object_id => $record_changes ) {
			$current = (array) $tracker->snapshot( $object_id );
			if ( $goes_on ) {
				$reverted += self::count_put_back( $record_changes, $current );
			}

			$values = self::unchanged_since( $record_changes, $current );
			if ( ! $values ) {
				continue;
			}

			try {
				$tracker->restore( $object_id, $values );
			} catch ( \Throwable $e ) {
				// The other records can still be put back.
				storesuite_log( sprintf( 'Undo of edit %1$d failed on %2$s %3$d: %4$s', $entry_id, $entry->object_type, $object_id, $e->getMessage() ), 'error' );
			}

			$restored  = (array) $tracker->snapshot( $object_id );
			$reverted += count( array_intersect_assoc( $values, $restored ) );

			$differences = Recorder::differences( $tracker, array( $object_id => $current ), array( $object_id => $restored ) );
			if ( $differences ) {
				$written = array_merge( $written, $differences );
				$undo_id = $undo_id ? $undo_id : EntryRepository::start( self::ACTION, $entry->object_type, $entry_id );
				if ( $undo_id ) {
					EntryRepository::add_changes( $undo_id, $entry->object_type, Recorder::summary( $tracker, $written ), $differences );
				}
			}
			EntryRepository::renew_undo( $entry_id );
		}

		// When nothing was put back it can be tried again.
		EntryRepository::finish_undo( $entry_id, $written || $reverted );
		if ( $written ) {
			self::announce( $entry, $tracker, $undo_id, $written );
		}

		return array(
			'reverted' => $reverted,
			'skipped'  => count( $changes ) - $reverted,
		);
	}

	/**
	 * Why an entry cannot be claimed.
	 *
	 * @param int $entry_id Entry ID.
	 * @return \WP_Error
	 */
	private static function refusal( $entry_id ) {
		$entry = EntryRepository::find( $entry_id );
		if ( $entry && null === $entry->undone_at ) {
			return new \WP_Error( 'storesuite_edit_being_undone', __( 'This edit is being undone right now. If that was interrupted, try again in a few minutes.', 'storesuite' ) );
		}

		return new \WP_Error( 'storesuite_edit_already_undone', __( 'This edit was already undone.', 'storesuite' ) );
	}

	/**
	 * How many changes hold their old value again, put back by an undo that
	 * was interrupted.
	 *
	 * @param object[]             $changes Change rows of one record.
	 * @param array<string,string> $current The record's fields now, empty when it is gone.
	 * @return int
	 */
	private static function count_put_back( array $changes, array $current ) {
		return count( array_intersect_assoc( wp_list_pluck( $changes, 'old_value', 'field' ), $current ) );
	}

	/**
	 * The old values of the fields that still hold what the entry wrote.
	 *
	 * @param object[]             $changes Change rows of one record.
	 * @param array<string,string> $current The record's fields now, empty when it is gone.
	 * @return array<string,string> Field key => old value.
	 */
	private static function unchanged_since( array $changes, array $current ) {
		$values = array();
		foreach ( $changes as $change ) {
			if ( isset( $current[ $change->field ] ) && $current[ $change->field ] === $change->new_value ) {
				$values[ $change->field ] = $change->old_value;
			}
		}

		return $values;
	}

	/**
	 * Announce an undo that is through.
	 *
	 * @param object        $entry   The entry undone.
	 * @param TrackedObject $tracker Tracker of the records' type.
	 * @param int           $undo_id The entry the undo is recorded as, 0 when it could not be stored.
	 * @param array[]       $written Changes the undo made.
	 * @return void
	 */
	private static function announce( $entry, TrackedObject $tracker, $undo_id, array $written ) {
		if ( $undo_id ) {
			EntryRepository::announce( $undo_id, self::ACTION, $entry->object_type, $written );
		}

		/**
		 * Fires after an edit was undone from the dashboard.
		 *
		 * @param int    $entry_id    The entry that was undone.
		 * @param int    $undo_id     The entry the undo is recorded as, 0 when it could not be stored.
		 * @param string $object_type Type of the records, e.g. `product`.
		 * @param int[]  $object_ids  IDs of the records the undo changed.
		 * @param string $summary     The records by name, as on the History page.
		 */
		do_action( 'storesuite_edit_undone', (int) $entry->id, $undo_id, $entry->object_type, array_values( array_unique( wp_list_pluck( $written, 'object_id' ) ) ), Recorder::summary( $tracker, $written ) );
	}

	/**
	 * Group changes by the record they were made to.
	 *
	 * @param object[] $changes Change rows.
	 * @return array<int,object[]> Record ID => its change rows.
	 */
	private static function by_record( array $changes ) {
		$records = array();
		foreach ( $changes as $change ) {
			$records[ (int) $change->object_id ][] = $change;
		}

		return $records;
	}
}
