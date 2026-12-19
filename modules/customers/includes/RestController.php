<?php
/**
 * Customer CRM — REST controller for notes & tags.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes per-customer notes and tags to the CRM React app.
 */
class RestController extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'storesuite/v1';
		$this->rest_base = 'customers';
	}

	/**
	 * Register routes. Called on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>' . CustomerDirectory::KEY_PATTERN . ')/notes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_notes' ),
					'permission_callback' => $this->allow( 'view' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_note' ),
					'permission_callback' => $this->allow( 'edit' ),
					'args'                => array(
						'note' => array(
							'type' => 'string',
							'required' => true,
							'maxLength' => 5000,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/notes/(?P<note_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_note' ),
					'permission_callback' => $this->allow( 'edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>' . CustomerDirectory::KEY_PATTERN . ')/tags',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_customer_tags' ),
					'permission_callback' => $this->allow( 'view' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'set_customer_tags' ),
					'permission_callback' => $this->allow( 'edit' ),
					'args'                => array(
						'tags' => array(
							'type'     => 'array',
							'required' => true,
							'maxItems' => 100,
							'items'    => array(
								'type' => 'string',
								'maxLength' => 100,
							),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/tags',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_all_tags' ),
					'permission_callback' => $this->allow( 'view' ),
				),
			)
		);
	}

	/**
	 * A permission callback requiring one Customers action: view to read
	 * notes and tags, edit to change them.
	 *
	 * @param string $action Action key.
	 * @return callable
	 */
	private function allow( $action ) {
		return static function () use ( $action ) {
			return storesuite_current_user_can( Module::AREA, $action );
		};
	}

	/* -----------------------------------------------------------------
	 * Notes
	 * --------------------------------------------------------------- */

	/**
	 * GET notes for a customer.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_notes( $request ) {
		global $wpdb;
		$customer = ( new CustomerDirectory() )->find( $request->get_url_params()['id'] );
		if ( ! $customer ) {
			return CustomerDirectory::missing();
		}
		$customer_id = CustomerDirectory::identity_id( $customer['id'] );
		$table       = Installer::notes_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE customer_id = %d ORDER BY created_at DESC", $customer_id ), ARRAY_A );

		$notes = array();
		foreach ( (array) $rows as $row ) {
			$author  = get_userdata( (int) $row['author_id'] );
			$notes[] = array(
				'id'          => (int) $row['id'],
				'note'        => $row['note'],
				'author'      => $author ? $author->display_name : __( 'System', 'storesuite' ),
				'created_at'  => $row['created_at'],
				'created_h'   => mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created_at'] ),
			);
		}

		return rest_ensure_response( $notes );
	}

	/**
	 * POST a new note.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_note( $request ) {
		global $wpdb;
		$customer = ( new CustomerDirectory() )->find( $request->get_url_params()['id'] );
		if ( ! $customer ) {
			return CustomerDirectory::missing();
		}
		$note = sanitize_textarea_field( $request['note'] );

		if ( '' === trim( $note ) ) {
			return new WP_Error( 'storesuite_empty_note', __( 'The note cannot be empty.', 'storesuite' ), array( 'status' => 400 ) );
		}

		$customer_id = CustomerDirectory::identity_id( $customer['id'], true );
		if ( ! $customer_id ) {
			return self::write_error();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$saved = $wpdb->insert(
			Installer::notes_table(),
			array(
				'customer_id' => $customer_id,
				'author_id'   => get_current_user_id(),
				'note'        => $note,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s' )
		);

		return $saved ? new \WP_REST_Response( array( 'id' => (int) $wpdb->insert_id ), 201 ) : self::write_error();
	}

	/**
	 * DELETE a note.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function delete_note( $request ) {
		global $wpdb;
		$notes      = Installer::notes_table();
		$identities = Installer::identity_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- These are internal table names.
		$key = $wpdb->get_var( $wpdb->prepare( "SELECT i.customer_key FROM {$notes} n INNER JOIN {$identities} i ON i.id = n.customer_id WHERE n.id = %d", $request->get_url_params()['note_id'] ) );
		if ( ! $key || ! ( new CustomerDirectory() )->find( $key ) ) {
			return new WP_Error( 'storesuite_note_not_found', __( 'Note not found.', 'storesuite' ), array( 'status' => 404 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Delete the visible note.
		$deleted = $wpdb->delete( $notes, array( 'id' => (int) $request->get_url_params()['note_id'] ), array( '%d' ) );
		return false !== $deleted ? rest_ensure_response( array( 'deleted' => true ) ) : self::write_error();
	}

	/* -----------------------------------------------------------------
	 * Tags
	 * --------------------------------------------------------------- */

	/**
	 * GET all defined tags.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_all_tags() {
		return rest_ensure_response( self::all_tags() );
	}

	/**
	 * GET a customer's tags.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_customer_tags( $request ) {
		global $wpdb;
		$customer = ( new CustomerDirectory() )->find( $request->get_url_params()['id'] );
		if ( ! $customer ) {
			return CustomerDirectory::missing();
		}
		$customer_id = CustomerDirectory::identity_id( $customer['id'] );
		$tags        = Installer::tags_table();
		$rel         = Installer::tag_rel_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.* FROM {$tags} t INNER JOIN {$rel} r ON r.tag_id = t.id WHERE r.customer_id = %d ORDER BY t.name ASC", $customer_id ), ARRAY_A );

		return rest_ensure_response( self::format_tags( $rows ) );
	}

	/**
	 * PUT a customer's full tag set (by tag names; unknown names are created).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function set_customer_tags( $request ) {
		global $wpdb;
		$customer = ( new CustomerDirectory() )->find( $request->get_url_params()['id'] );
		if ( ! $customer ) {
			return CustomerDirectory::missing();
		}
		$customer_id = CustomerDirectory::identity_id( $customer['id'], true );
		if ( ! $customer_id ) {
			return self::write_error();
		}
		$names       = $request['tags'];
		$rel         = Installer::tag_rel_table();

		$tag_ids = array();
		foreach ( $names as $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === trim( $name ) ) {
				continue;
			}
			$tag_id = self::ensure_tag( $name );
			if ( ! $tag_id ) {
				return self::write_error();
			}
			$tag_ids[] = $tag_id;
		}
		$identities = Installer::identity_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Serialize changes to this customer's tags.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::write_error();
		}
		$locked = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$identities} WHERE id = %d FOR UPDATE", $customer_id ) );
		$saved  = $locked && false !== $wpdb->delete( $rel, array( 'customer_id' => $customer_id ), array( '%d' ) );
		foreach ( array_unique( $tag_ids ) as $tag_id ) {
			$saved = $saved && false !== $wpdb->insert(
				$rel, array(
					'customer_id' => $customer_id,
					'tag_id' => $tag_id,
				), array( '%d', '%d' )
			);
		}
		if ( ! $saved || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::write_error();
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return $this->get_customer_tags( $request );
	}

	/* -----------------------------------------------------------------
	 * Helpers
	 * --------------------------------------------------------------- */

	/**
	 * Every defined tag.
	 *
	 * @return array
	 */
	private static function all_tags() {
		global $wpdb;
		$tags = Installer::tags_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT * FROM {$tags} ORDER BY name ASC", ARRAY_A );
		return self::format_tags( $rows );
	}

	/**
	 * Ensure a tag exists by name, returning its id.
	 *
	 * @param string $name Tag name.
	 * @return int
	 */
	private static function ensure_tag( $name ) {
		global $wpdb;
		$tags = Installer::tags_table();
		$slug = sanitize_title( $name );
		if ( '' === $slug || strlen( $slug ) > 100 ) {
			$slug = 'tag-' . hash( 'sha256', $name );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reuse the tag under concurrent requests.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (name, slug) VALUES (%s, %s) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
				$tags,
				$name,
				$slug
			)
		);
		return false !== $result ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Return a failed metadata write.
	 *
	 * @return WP_Error
	 */
	private static function write_error() {
		return new WP_Error( 'storesuite_customer_write_failed', __( 'Your change could not be saved. Try again.', 'storesuite' ), array( 'status' => 500 ) );
	}

	/**
	 * Shape tag rows for the API.
	 *
	 * @param array $rows DB rows.
	 * @return array
	 */
	private static function format_tags( $rows ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'    => (int) $row['id'],
				'name'  => $row['name'],
				'slug'  => $row['slug'],
				'color' => $row['color'],
			);
		}
		return $out;
	}
}
