<?php
/**
 * Edit History — schema installer.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the module's two tables: one row per edit (an entry), and one row per
 * field it changed on each record.
 */
class Installer {

	const SCHEMA_VERSION        = '1.1.0';
	const SCHEMA_VERSION_OPTION = 'storesuite_edit_history_db_version';

	/**
	 * Entries: who did what, when.
	 *
	 * @return string
	 */
	public static function entries_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_edit_history_entries';
	}

	/**
	 * Changes: the old and new value of each field of an entry.
	 *
	 * @return string
	 */
	public static function changes_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_edit_history_changes';
	}

	/**
	 * Create or upgrade the schema. Idempotent. Times are UTC.
	 *
	 * `undo_of` is the entry an entry takes back, `undone_at` when an entry
	 * was itself taken back, and `undoing_at` when the undo now running on it
	 * last made progress.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$entries         = self::entries_table();
		$changes         = self::changes_table();

		dbDelta(
			"CREATE TABLE {$entries} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(32) NOT NULL DEFAULT '',
			object_type VARCHAR(32) NOT NULL DEFAULT '',
			summary VARCHAR(255) NOT NULL DEFAULT '',
			change_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
			undo_of BIGINT(20) UNSIGNED NULL,
			undone_at DATETIME NULL,
			undoing_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY object_type (object_type),
			KEY undo_of (undo_of),
			KEY created_at (created_at)
		) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$changes} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			entry_id BIGINT(20) UNSIGNED NOT NULL,
			object_type VARCHAR(32) NOT NULL DEFAULT '',
			object_id BIGINT(20) UNSIGNED NOT NULL,
			field VARCHAR(64) NOT NULL DEFAULT '',
			old_value LONGTEXT NOT NULL,
			new_value LONGTEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id),
			KEY object (object_type, object_id)
		) {$charset_collate};"
		);

		update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::SCHEMA_VERSION_OPTION );
		if ( version_compare( (string) $installed, self::SCHEMA_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 * Drop the tables and forget the schema version. Uninstall only.
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;

		foreach ( array( self::entries_table(), self::changes_table() ) as $table ) {
			// Identifier from the trusted $wpdb prefix + hard-coded suffix.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
		delete_option( self::SCHEMA_VERSION_OPTION );
	}
}
