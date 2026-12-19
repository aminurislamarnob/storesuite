<?php
/**
 * The registered and guest customer directory.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

defined( 'ABSPATH' ) || exit;

/**
 * Reads current customer identities without requiring Analytics permissions or
 * a completed Analytics import.
 */
class CustomerDirectory {

	const KEY_PATTERN = 'r-[1-9][0-9]*|g-[a-f0-9]{64}|[1-9][0-9]*';

	/**
	 * Return a consistent REST error for an unavailable customer.
	 *
	 * @return \WP_Error
	 */
	public static function missing() {
		return new \WP_Error( 'storesuite_customer_not_found', __( 'Customer not found.', 'storesuite' ), array( 'status' => 404 ) );
	}

	/**
	 * Find or allocate the numeric ID used by the module's existing metadata.
	 *
	 * @param string $key Stable CRM key.
	 * @param bool   $create Allocate the identity when missing.
	 * @return int
	 */
	public static function identity_id( $key, $create = false ) {
		global $wpdb;
		$table = Installer::identity_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- The table name is internal.
		if ( $create ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (customer_key) VALUES (%s)", $key ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE customer_key = %s", $key ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Look up tags for a batch of customer records.
	 *
	 * @param string[] $keys CRM keys.
	 * @return array
	 */
	public function tag_names( array $keys ) {
		global $wpdb;
		if ( ! $keys ) {
			return array();
		}
		$identities   = Installer::identity_table();
		$relations    = Installer::tag_rel_table();
		$tags         = Installer::tags_table();
		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery -- The names and placeholders are generated above.
		$rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT i.customer_key, t.name FROM {$identities} i
			INNER JOIN {$relations} r ON r.customer_id = i.id INNER JOIN {$tags} t ON t.id = r.tag_id
			WHERE i.customer_key IN ({$placeholders}) ORDER BY t.name, t.id",
                $keys
            )
        );
		// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery

		$names = array();
		foreach ( $rows as $row ) {
			$names[ $row->customer_key ][] = $row->name;
		}
		return $names;
	}

	/**
	 * Find a directory customer, accepting bookmarks from the original module.
	 *
	 * @param string $key CRM key or legacy Analytics ID.
	 * @return array|null
	 */
	public function find( $key ) {
		global $wpdb;

		if ( ctype_digit( $key ) ) {
			$legacy = $wpdb->prefix . 'wc_customer_lookup';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$key = $wpdb->get_var( $wpdb->prepare( "SELECT CASE WHEN user_id > 0 THEN CONCAT('r-', user_id) ELSE CONCAT('g-', SHA2(LOWER(TRIM(email)), 256)) END FROM {$legacy} WHERE customer_id = %d", $key ) );
		}

		if ( ! $key ) {
			return null;
		}

		$result = $this->query( array( 'key' => $key ), 1, 1, false );
		return $result['items'][0] ?? null;
	}

	/**
	 * Query a page with the same filters for the directory and export.
	 *
	 * @param array $filters Directory filters.
	 * @param int   $page Page number.
	 * @param int   $limit Page size.
	 * @param bool  $count Calculate the matching total.
	 * @return array
	 */
	public function query( array $filters, $page, $limit, $count = true ) {
		global $wpdb;

		$settings = Settings::get();
		$type     = $filters['type'] ?? '';
		$key      = $filters['key'] ?? '';
		$sources  = array();
		// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- SQL structure is fixed; request values are prepared where introduced.
		if ( 'guest' !== $type && 0 !== strpos( $key, 'g-' ) ) {
			$sources[] = $this->registered_sql( $key );
		}
		if ( $settings['show_guest_customers'] && 'registered' !== $type && 0 !== strpos( $key, 'r-' ) ) {
			$sources[] = $this->guest_sql( $key );
		}
		if ( ! $sources ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$source = implode( ' UNION ALL ', $sources );
		$where  = 'WHERE 1 = 1';
		if ( '' !== ( $filters['search'] ?? '' ) ) {
			$like   = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (d.name LIKE %s OR d.email LIKE %s)', $like, $like );
		}
		if ( ! empty( $filters['tag'] ) ) {
			$identities = Installer::identity_table();
			$relations  = Installer::tag_rel_table();
			$where     .= $wpdb->prepare(
                " AND EXISTS (
				SELECT 1 FROM {$identities} i INNER JOIN {$relations} r ON r.customer_id = i.id
				WHERE i.customer_key = d.customer_key AND r.tag_id = %d
			)", $filters['tag']
            );
		}

		$total = $count ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM ({$source}) d {$where}" ) : 0;
		$sort  = array(
			'last_active' => 'd.date_last_active',
			'total_spend' => 'COALESCE(m.total_spend, 0)',
			'orders'      => 'COALESCE(m.orders_count, 0)',
		);
		$order = $key ? 'd.date_last_active' : ( $sort[ $settings['default_sort'] ] ?? 'd.date_last_active' );
		$join  = '';
		if ( 0 === strpos( $order, 'COALESCE(m.' ) ) {
			$metrics = ( new OrderSource() )->metrics_sql();
			$join    = "LEFT JOIN ({$metrics}) m ON m.customer_key = d.customer_key";
		}

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.* FROM ({$source}) d {$join} {$where}
				ORDER BY {$order} DESC, d.customer_key ASC LIMIT %d OFFSET %d",
				$limit,
				( $page - 1 ) * $limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery

		foreach ( $items as &$item ) {
			$item['id']      = $item['customer_key'];
			$item['user_id'] = (int) $item['user_id'];
			$item['type']    = $item['user_id'] ? 'registered' : 'guest';
			unset( $item['customer_key'] );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Add lifetime Analytics metrics to a batch of directory items.
	 *
	 * @param array $items Directory items.
	 * @return array
	 */
	public function with_metrics( array $items ) {
		global $wpdb;
		if ( ! $items ) {
			return $items;
		}

		$sql = ( new OrderSource() )->metrics_sql( array_column( $items, 'id' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- The reporting query prepares its key filter.
		$rows = $wpdb->get_results( $sql, OBJECT_K );

		foreach ( $items as &$item ) {
			$metrics                 = $rows[ $item['id'] ] ?? null;
			$item['orders_count']    = (int) ( $metrics->orders_count ?? 0 );
			$item['total_spend']     = (float) ( $metrics->total_spend ?? 0 );
			$item['avg_order_value'] = $item['orders_count'] ? $item['total_spend'] / $item['orders_count'] : 0;
			$item['date_last_order'] = $metrics->date_last_order ?? null;
		}
		return $items;
	}

	/**
	 * Query actual WooCommerce customer accounts, including those with no orders.
	 *
	 * @param string $key Optional registered identity.
	 * @return string
	 */
	private function registered_sql( $key ) {
		global $wpdb;

		$role_key = $wpdb->get_blog_prefix() . 'capabilities';
		$role     = '%' . $wpdb->esc_like( '"customer";b:1;' ) . '%';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names.
		$sql = $wpdb->prepare(
			"SELECT CONCAT('r-', u.ID) AS customer_key, u.ID AS user_id, u.user_email AS email,
			COALESCE(NULLIF(TRIM(CONCAT_WS(' ', f.meta_value, l.meta_value)), ''), u.display_name) AS name,
			COALESCE(b.meta_value, '') AS country, u.user_registered AS date_registered,
			COALESCE(FROM_UNIXTIME(a.meta_value), u.user_registered) AS date_last_active, NULL AS latest_order_id
			FROM {$wpdb->users} u
			LEFT JOIN {$wpdb->usermeta} f ON f.user_id = u.ID AND f.meta_key = 'first_name'
			LEFT JOIN {$wpdb->usermeta} l ON l.user_id = u.ID AND l.meta_key = 'last_name'
			LEFT JOIN {$wpdb->usermeta} b ON b.user_id = u.ID AND b.meta_key = 'billing_country'
			LEFT JOIN {$wpdb->usermeta} a ON a.user_id = u.ID AND a.meta_key = 'wc_last_active'
			WHERE EXISTS (SELECT 1 FROM {$wpdb->usermeta} r WHERE r.user_id = u.ID AND r.meta_key = %s AND r.meta_value LIKE %s)",
			$role_key,
			$role
		);

		return $key ? $sql . $wpdb->prepare( ' AND u.ID = %d', substr( $key, 2 ) ) : $sql;
	}

	/**
	 * Group actual guest orders and match guest data to the latest order.
	 *
	 * @param string $key Optional guest identity.
	 * @return string
	 */
	private function guest_sql( $key ) {
		global $wpdb;
		$placed = OrderSource::placed_sql();
		$orders = OrderSource::orders_sql();
		$filter = $key ? $wpdb->prepare( " AND CONCAT('g-', SHA2(o.email, 256)) = %s", $key ) : '';
		$latest = "SELECT o.email, MAX(o.placed_at) AS last_active,
			CAST(RIGHT(MAX(CONCAT(COALESCE(o.placed_at, '0000-00-00 00:00:00'), LPAD(o.id, 20, '0'))), 20) AS UNSIGNED) AS order_id
			FROM ({$orders}) o WHERE {$placed} AND o.user_id = 0 AND o.email <> '' {$filter} GROUP BY o.email";

		if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$name    = "TRIM(CONCAT_WS(' ', b.first_name, b.last_name))";
			$country = "COALESCE(b.country, '')";
			$join    = "LEFT JOIN {$wpdb->prefix}wc_order_addresses b ON b.order_id = latest.order_id AND b.address_type = 'billing'";
		} else {
			$name    = "TRIM(CONCAT_WS(' ', f.meta_value, l.meta_value))";
			$country = "COALESCE(b.meta_value, '')";
			$join    = "LEFT JOIN {$wpdb->postmeta} f ON f.post_id = latest.order_id AND f.meta_key = '_billing_first_name'
				LEFT JOIN {$wpdb->postmeta} l ON l.post_id = latest.order_id AND l.meta_key = '_billing_last_name'
				LEFT JOIN {$wpdb->postmeta} b ON b.post_id = latest.order_id AND b.meta_key = '_billing_country'";
		}

		return "SELECT CONCAT('g-', SHA2(latest.email, 256)) AS customer_key, 0 AS user_id, latest.email,
			{$name} AS name, {$country} AS country, NULL AS date_registered, latest.last_active AS date_last_active,
			latest.order_id AS latest_order_id FROM ({$latest}) latest {$join}";
	}
}
