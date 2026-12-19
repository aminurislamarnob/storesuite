<?php
/**
 * Customer CRM — schema installer.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the CRM tables:
 *   {prefix}storesuite_customer_notes    — internal notes per customer.
 *   {prefix}storesuite_customer_tags     — tag definitions.
 *   {prefix}storesuite_customer_tag_rel  — customer <-> tag relations.
 *
 * An identity table keeps the existing numeric note and tag foreign keys
 * independent of WooCommerce Analytics imports and customer attribution.
 */
class Installer {

	const SCHEMA_VERSION        = '1.1.0';
	const SCHEMA_VERSION_OPTION = 'storesuite_customers_db_version';

	/**
	 * @return string
	 */
	public static function notes_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_customer_notes';
	}

	/**
	 * @return string
	 */
	public static function tags_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_customer_tags';
	}

	/**
	 * @return string
	 */
	public static function tag_rel_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_customer_tag_rel';
	}

	/**
	 * Get the table mapping durable CRM keys to note and tag owner IDs.
	 *
	 * @return string
	 */
	public static function identity_table() {
		global $wpdb;
		return $wpdb->prefix . 'storesuite_customer_identity';
	}

	/**
	 * Create or upgrade the schema. Idempotent.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$notes           = self::notes_table();
		$tags            = self::tags_table();
		$rel             = self::tag_rel_table();
		$identities      = self::identity_table();

		$notes_sql = "CREATE TABLE {$notes} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			customer_id BIGINT(20) UNSIGNED NOT NULL,
			author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			note TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY customer_id (customer_id)
		) {$charset_collate};";

		$tags_sql = "CREATE TABLE {$tags} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(100) NOT NULL DEFAULT '',
			slug VARCHAR(100) NOT NULL DEFAULT '',
			color VARCHAR(7) NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) {$charset_collate};";

		$rel_sql = "CREATE TABLE {$rel} (
			customer_id BIGINT(20) UNSIGNED NOT NULL,
			tag_id BIGINT(20) UNSIGNED NOT NULL,
			PRIMARY KEY  (customer_id,tag_id),
			KEY tag_id (tag_id)
		) {$charset_collate};";

		$identity_sql = "CREATE TABLE {$identities} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			customer_key VARCHAR(80) NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY customer_key (customer_key)
		) {$charset_collate};";

		dbDelta( $notes_sql );
		dbDelta( $tags_sql );
		dbDelta( $rel_sql );
		dbDelta( $identity_sql );

		if ( '1.0.0' === get_option( self::SCHEMA_VERSION_OPTION ) && ! self::migrate_identities() ) {
			return;
		}

		update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Retain the metadata attached to the old Analytics IDs, including
	 * duplicate guest lookup rows that now resolve to the same email.
	 *
	 * @return bool
	 */
	private static function migrate_identities() {
		global $wpdb;
		$identities = self::identity_table();
		$notes      = self::notes_table();
		$relations  = self::tag_rel_table();
		$lookup     = $wpdb->prefix . 'wc_customer_lookup';
		$legacy     = "SELECT ids.id,
			CASE WHEN l.user_id > 0 THEN CONCAT('r-', l.user_id)
			WHEN l.email <> '' THEN CONCAT('g-', SHA2(LOWER(TRIM(l.email)), 256))
			ELSE CONCAT('legacy-', ids.id) END AS customer_key
			FROM (SELECT customer_id AS id FROM {$notes} UNION SELECT customer_id FROM {$relations}) ids
			LEFT JOIN {$lookup} l ON l.customer_id = ids.id";

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- The migration uses internal schema identifiers only.
		return false !== $wpdb->query(
            "INSERT IGNORE INTO {$identities} (id, customer_key)
			SELECT MIN(legacy.id), legacy.customer_key FROM ({$legacy}) legacy GROUP BY legacy.customer_key"
        )
			&& false !== $wpdb->query(
                "INSERT IGNORE INTO {$relations} (customer_id, tag_id)
				SELECT i.id, r.tag_id FROM {$relations} r INNER JOIN ({$legacy}) legacy ON legacy.id = r.customer_id
				INNER JOIN {$identities} i ON i.customer_key = legacy.customer_key WHERE r.customer_id <> i.id"
            )
			&& false !== $wpdb->query(
                "UPDATE {$notes} n INNER JOIN ({$legacy}) legacy ON legacy.id = n.customer_id
				INNER JOIN {$identities} i ON i.customer_key = legacy.customer_key SET n.customer_id = i.id WHERE n.customer_id <> i.id"
            )
			&& false !== $wpdb->query( "DELETE r FROM {$relations} r LEFT JOIN {$identities} i ON i.id = r.customer_id WHERE i.id IS NULL" );
		// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Run dbDelta only when the stored schema version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::SCHEMA_VERSION_OPTION );
		if ( version_compare( (string) $installed, self::SCHEMA_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 * Drop all CRM tables and forget the schema version. Uninstall only.
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;

		foreach ( array( self::notes_table(), self::tags_table(), self::tag_rel_table(), self::identity_table() ) as $table ) {
			// Identifiers come from the trusted $wpdb prefix + hard-coded suffixes.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		delete_option( self::SCHEMA_VERSION_OPTION );
	}
}
