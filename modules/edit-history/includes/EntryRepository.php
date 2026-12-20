<?php
/**
 * Edit History — reads and writes the history tables.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entries and their changes. The tables are the module's own and always read
 * fresh, so nothing here is cached.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from the trusted $wpdb prefix and hard-coded suffixes.
 * phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- IN() lists get one placeholder per value.
 */
class EntryRepository {

	/**
	 * Changes written per INSERT, so a large bulk edit takes few queries.
	 */
	const INSERT_BATCH = 200;

	/**
	 * Entries deleted at a time.
	 */
	const DELETE_BATCH = 100;

	/**
	 * Seconds without progress after which an undo counts as interrupted, and
	 * another may go on with it.
	 */
	const UNDO_TIMEOUT = 120;

	/**
	 * Store one edit with everything it changed, as made by the current user
	 * now.
	 *
	 * @param string $action      Kind of edit, e.g. `inline_edit`.
	 * @param string $object_type Type of the changed records, e.g. `product`.
	 * @param string $summary     What was changed, in at most 255 characters.
	 * @param array  $changes     One item per changed field of a record: `object_id`, `field`, `old_value` and `new_value`.
	 * @param int    $undo_of     The entry this edit takes back, 0 for none.
	 * @return int Entry ID, 0 when the entry could not be stored.
	 */
	public static function record( $action, $object_type, $summary, array $changes, $undo_of = 0 ) {
		$entry_id = self::start( $action, $object_type, $undo_of );
		if ( $entry_id ) {
			self::add_changes( $entry_id, $object_type, $summary, $changes );
			self::announce( $entry_id, $action, $object_type, $changes );
		}

		return $entry_id;
	}

	/**
	 * Start an entry for an edit that is recorded while it is being made, as
	 * made by the current user now. add_changes() fills it and announce()
	 * completes it; record() does all three.
	 *
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the changed records.
	 * @param int    $undo_of     The entry this edit takes back, 0 for none.
	 * @return int Entry ID, 0 when the entry could not be stored.
	 */
	public static function start( $action, $object_type, $undo_of = 0 ) {
		global $wpdb;

		$stored = $wpdb->insert(
			Installer::entries_table(),
			array(
				'user_id'     => get_current_user_id(),
				'action'      => $action,
				'object_type' => $object_type,
				'undo_of'     => $undo_of ? $undo_of : null,
				'created_at'  => current_time( 'mysql', true ),
			)
		);

		return $stored ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Add changes to an entry.
	 *
	 * @param int    $entry_id    Entry ID.
	 * @param string $object_type Type of the changed records.
	 * @param string $summary     What the entry changed, with these changes.
	 * @param array  $changes     Changes (see record()).
	 * @return void
	 */
	public static function add_changes( $entry_id, $object_type, $summary, array $changes ) {
		global $wpdb;

		$table = Installer::changes_table();
		foreach ( array_chunk( $changes, self::INSERT_BATCH ) as $batch ) {
			$rows = array();
			foreach ( $batch as $change ) {
				$rows[] = $wpdb->prepare( '( %d, %s, %d, %s, %s, %s )', $entry_id, $object_type, $change['object_id'], $change['field'], $change['old_value'], $change['new_value'] );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each row is prepared above.
			$wpdb->query( "INSERT INTO {$table} ( entry_id, object_type, object_id, field, old_value, new_value ) VALUES " . implode( ', ', $rows ) );
		}

		$entries = Installer::entries_table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$entries} SET summary = %s, change_count = change_count + %d WHERE id = %d", $summary, count( $changes ), $entry_id ) );
	}

	/**
	 * Announce an entry that holds everything the edit changed.
	 *
	 * @param int    $entry_id    Entry ID.
	 * @param string $action      Kind of edit.
	 * @param string $object_type Type of the changed records.
	 * @param array  $changes     What it changed (see record()).
	 * @return void
	 */
	public static function announce( $entry_id, $action, $object_type, array $changes ) {
		/**
		 * Fires after an edit was recorded in the edit history.
		 *
		 * @param int    $entry_id    Entry ID.
		 * @param string $action      Kind of edit.
		 * @param string $object_type Type of the changed records.
		 * @param array  $changes     What it changed (see EntryRepository::record()).
		 */
		do_action( 'storesuite_edit_history_recorded', $entry_id, $action, $object_type, $changes );
	}

	/**
	 * One entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @return object|null Entry row, null when there is no such entry.
	 */
	public static function find( $entry_id ) {
		global $wpdb;

		$table = Installer::entries_table();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $entry_id ) );
	}

	/**
	 * Claim an entry to undo it. Of several requests at once only one
	 * succeeds. The claim runs out when its undo makes no progress (see
	 * renew_undo()), as the server may have ended that request.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool False when it is undone already, being undone, or gone.
	 */
	public static function claim_undo( $entry_id ) {
		global $wpdb;

		$table = Installer::entries_table();
		$now   = time();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET undoing_at = %s WHERE id = %d AND undone_at IS NULL AND ( undoing_at IS NULL OR undoing_at < %s )",
				gmdate( 'Y-m-d H:i:s', $now ),
				$entry_id,
				gmdate( 'Y-m-d H:i:s', $now - self::UNDO_TIMEOUT )
			)
		);
	}

	/**
	 * Keep the claim on an entry while its undo makes progress.
	 *
	 * @param int $entry_id Entry ID.
	 * @return void
	 */
	public static function renew_undo( $entry_id ) {
		global $wpdb;

		$wpdb->update( Installer::entries_table(), array( 'undoing_at' => current_time( 'mysql', true ) ), array( 'id' => $entry_id ) );
	}

	/**
	 * Give up the claim on an entry once its undo is through.
	 *
	 * @param int  $entry_id Entry ID.
	 * @param bool $undone   Whether the entry is undone now; else it can be undone again.
	 * @return void
	 */
	public static function finish_undo( $entry_id, $undone ) {
		global $wpdb;

		$wpdb->update(
			Installer::entries_table(),
			array(
				'undone_at'  => $undone ? current_time( 'mysql', true ) : null,
				'undoing_at' => null,
			),
			array( 'id' => $entry_id )
		);
	}

	/**
	 * Whether an undo of an entry was recorded.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	public static function has_undo( $entry_id ) {
		global $wpdb;

		$table = Installer::entries_table();

		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE undo_of = %d LIMIT 1", $entry_id ) );
	}

	/**
	 * Delete the entries recorded before a time, with their changes.
	 *
	 * Batch by batch, so a long history does not hold the tables, and the
	 * changes of a batch before its entries: if it stops halfway, no change is
	 * left without its entry, and the next run goes on from there. A failed
	 * delete ends the run.
	 *
	 * @param string $time UTC time, `Y-m-d H:i:s`.
	 * @return void
	 */
	public static function delete_before( $time ) {
		global $wpdb;

		$entries = Installer::entries_table();
		$changes = Installer::changes_table();

		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$entries} WHERE created_at < %s ORDER BY created_at LIMIT %d", $time, self::DELETE_BATCH ) );
			if ( ! $ids ) {
				return;
			}

			$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

			$deleted = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$changes} WHERE entry_id IN ( {$placeholders} )", $ids ) )
				&& $wpdb->query( $wpdb->prepare( "DELETE FROM {$entries} WHERE id IN ( {$placeholders} )", $ids ) );
		} while ( $deleted );
	}

	/**
	 * One page of the entries about some types of record, newest first.
	 *
	 * @param string[] $object_types Object types.
	 * @param int      $page         Page number, from 1.
	 * @param int      $per_page     Entries per page.
	 * @return object[] Entry rows.
	 */
	public static function query( array $object_types, $page, $per_page ) {
		global $wpdb;

		if ( ! $object_types ) {
			return array();
		}

		$table        = Installer::entries_table();
		$placeholders = implode( ', ', array_fill( 0, count( $object_types ), '%s' ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE object_type IN ( {$placeholders} ) ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $object_types, array( $per_page, ( $page - 1 ) * $per_page ) )
			)
		);
	}

	/**
	 * How many entries there are about some types of record.
	 *
	 * @param string[] $object_types Object types.
	 * @return int
	 */
	public static function count( array $object_types ) {
		global $wpdb;

		if ( ! $object_types ) {
			return 0;
		}

		$table        = Installer::entries_table();
		$placeholders = implode( ', ', array_fill( 0, count( $object_types ), '%s' ) );

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE object_type IN ( {$placeholders} )", $object_types ) );
	}

	/**
	 * The changes of one entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @return object[] Change rows, in the order recorded.
	 */
	public static function changes_of_entry( $entry_id ) {
		return self::changes_of( array( $entry_id ) )[ $entry_id ] ?? array();
	}

	/**
	 * The changes of some entries.
	 *
	 * @param int[] $entry_ids Entry IDs.
	 * @return array<int,object[]> Entry ID => change rows, in the order recorded.
	 */
	public static function changes_of( array $entry_ids ) {
		global $wpdb;

		if ( ! $entry_ids ) {
			return array();
		}

		$table        = Installer::changes_table();
		$placeholders = implode( ', ', array_fill( 0, count( $entry_ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE entry_id IN ( {$placeholders} ) ORDER BY id ASC", $entry_ids ) );

		$changes = array();
		foreach ( $rows as $row ) {
			$changes[ (int) $row->entry_id ][] = $row;
		}

		return $changes;
	}

	/**
	 * The latest changes of one record, newest first.
	 *
	 * @param string $object_type Type of the record.
	 * @param int    $object_id   Record ID.
	 * @param int    $limit       Changes to return at most.
	 * @return object[] Change rows, each with the `user_id`, `created_at` and `undone_at` of its entry.
	 */
	public static function changes_to( $object_type, $object_id, $limit ) {
		global $wpdb;

		$entries = Installer::entries_table();
		$changes = Installer::changes_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT changes.*, entries.user_id, entries.created_at, entries.undone_at
				FROM {$changes} AS changes
				INNER JOIN {$entries} AS entries ON entries.id = changes.entry_id
				WHERE changes.object_type = %s AND changes.object_id = %d
				ORDER BY changes.entry_id DESC, changes.id ASC
				LIMIT %d",
				$object_type,
				$object_id,
				$limit
			)
		);
	}
}
