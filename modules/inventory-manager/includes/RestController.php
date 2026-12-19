<?php
/**
 * Inventory Manager — REST controller.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\InventoryManager;

use WP_REST_Controller;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `storesuite/v1/inventory` routes behind the Inventory screen: the stock
 * list, single and bulk stock updates, and the movement log.
 */
class RestController extends WP_REST_Controller {

	const MAX_ITEMS = 100;

	/**
	 * The fields the single-item route writes, each with whether it needs
	 * stock management on (true) or off (false). A field sent for an item it
	 * does not apply to refuses the whole request.
	 *
	 * @var array<string,bool>
	 */
	const ITEM_FIELDS = array(
		'qty'              => true,
		'low_stock_amount' => true,
		'backorders'       => true,
		// WooCommerce derives a stock-managed item's status from its quantity.
		'stock_status'     => false,
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'storesuite/v1';
		$this->rest_base = 'inventory';
	}

	/**
	 * Register routes. Called on rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		$view = $this->allow( 'view' );
		$edit = $this->allow( 'edit' );

		// Paginated stock list for the React screen.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_list' ),
					'permission_callback' => $view,
					'args'                => $this->list_args(),
				),
			)
		);

		// The stock list as a CSV download: every item the list's search,
		// filters and sort name, from all pages.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export' ),
					'permission_callback' => $this->allow( 'export' ),
					'args'                => $this->stock_query_args(),
				),
			)
		);

		// Change one item's stock: any of the ITEM_FIELDS that apply to it.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/stock',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_item_stock' ),
					'permission_callback' => $edit,
					'args'                => $this->item_args(),
				),
			)
		);

		// Bulk stock update across selected items.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_update' ),
					'permission_callback' => $edit,
					'args'                => array(
						'ids' => array(
							'required' => true,
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => self::MAX_ITEMS,
						),
						'op'  => array(
							'type'    => 'string',
							'enum'    => array( 'set', 'increase', 'decrease' ),
							'default' => 'set',
						),
						'qty' => array(
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Movement log.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/log',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_log' ),
					'permission_callback' => $view,
					'args'                => array(
						'product'  => array(
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'type'     => array(
							'type'    => 'string',
							'enum'    => array_merge( array( '' ), array_keys( StockLog::type_labels() ) ),
							'default' => '',
						),
						'page'     => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'default'           => 30,
							'maximum'           => self::MAX_ITEMS,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Argument schema for the list route: the stock query plus paging.
	 *
	 * @return array
	 */
	private function list_args() {
		return array_merge(
			$this->stock_query_args(),
			array(
				'page'     => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'per_page' => array(
					'type'              => 'integer',
					'default'           => 20,
					'maximum'           => self::MAX_ITEMS,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'absint',
				),
			)
		);
	}

	/**
	 * Argument schema for which stock items to read and in what order: search,
	 * filters and sort, shared by every route that reads the stock list.
	 *
	 * @return array
	 */
	private function stock_query_args() {
		return array(
			'search'       => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			// One product or variation, by ID: exactly that item, where a
			// search matches part of a name.
			'product'      => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'stock_status' => array(
				'type'    => 'string',
				'enum'    => array_merge( array( '' ), array_keys( wc_get_product_stock_status_options() ) ),
				'default' => '',
			),
			'low_only'     => array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'orderby'      => array(
				'type'    => 'string',
				'enum'    => StockRepository::ORDERBY,
				'default' => StockRepository::ORDERBY[0],
			),
			'order'        => array(
				'type'    => 'string',
				'enum'    => StockRepository::ORDER,
				'default' => StockRepository::ORDER[0],
			),
		);
	}

	/**
	 * Argument schema for the single-item write route, one entry per
	 * ITEM_FIELDS key. Every field is optional; the ones sent are the changes.
	 *
	 * @return array
	 */
	private function item_args() {
		return array(
			'qty'              => array(
				'type'              => 'number',
				'sanitize_callback' => 'wc_stock_amount',
			),
			'stock_status'     => array(
				'type' => 'string',
				'enum' => array_keys( wc_get_product_stock_status_options() ),
			),
			'low_stock_amount' => array(
				'description'       => __( 'The item\'s own low-stock amount; empty clears it, so the store-wide threshold applies.', 'storesuite' ),
				'type'              => array( 'integer', 'string', 'null' ),
				'validate_callback' => static function ( $value, $request, $param ) {
					unset( $request );
					$whole = ( is_int( $value ) && $value >= 0 ) || ( is_string( $value ) && ctype_digit( $value ) );
					if ( null === $value || '' === $value || $whole ) {
						return true;
					}

					return new \WP_Error(
						'rest_invalid_param',
						/* translators: %s: parameter name */
						sprintf( __( '%s must be a whole number of 0 or more, or empty.', 'storesuite' ), $param )
					);
				},
				'sanitize_callback' => static function ( $value ) {
					return ( null === $value || '' === $value ) ? '' : absint( $value );
				},
			),
			'backorders'       => array(
				'description' => __( 'Whether the item sells without stock: not allowed, allowed with a notice to the customer, or allowed.', 'storesuite' ),
				'type'        => 'string',
				'enum'        => array_keys( wc_get_product_backorder_options() ),
			),
		);
	}

	/**
	 * The StockRepository::get_paginated() arguments a request names through
	 * stock_query_args(), without paging.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function stock_query( $request ) {
		return array(
			'search'       => (string) $request->get_param( 'search' ),
			'product_id'   => absint( $request->get_param( 'product' ) ),
			'stock_status' => (string) $request->get_param( 'stock_status' ),
			'low_only'     => (bool) $request->get_param( 'low_only' ),
			'orderby'      => (string) $request->get_param( 'orderby' ),
			'order'        => (string) $request->get_param( 'order' ),
		);
	}

	/**
	 * A permission callback requiring one Inventory action: view to read the
	 * stock list and log, edit to change stock, export to download the list.
	 *
	 * @param string $action Action key.
	 * @return callable
	 */
	private function allow( $action ) {
		return static function () use ( $action ) {
			return storesuite_current_user_can( Module::AREA, $action );
		};
	}

	/**
	 * GET the paginated stock list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_list( $request ) {
		$query    = $this->stock_query( $request );
		$low_only = $query['low_only'];

		$result = StockRepository::get_paginated(
			$query + array(
				'paged'    => max( 1, (int) $request->get_param( 'page' ) ),
				'per_page' => max( 1, min( self::MAX_ITEMS, (int) $request->get_param( 'per_page' ) ) ),
			)
		);

		$response = rest_ensure_response(
			array(
				'items'       => $result['items'],
				'total'       => $result['total'],
				'total_pages' => $result['total_pages'],
				// Low-stock total for the banner. When already filtering
				// low-only it's just the current total.
				'totals'      => array( 'low' => $low_only ? $result['total'] : $this->low_total() ),
				// The product the list is filtered to, named even when it is
				// not listed, so the screen can say what it shows.
				'product'     => $query['product_id'] ? array(
					'id'   => $query['product_id'],
					'name' => $this->filter_product_name( $query['product_id'] ),
				) : null,
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * GET the stock list as a CSV file: every item the request's search,
	 * filters and sort name, read in batches and written to a temporary
	 * stream, then served as the download (see Customer CRM's export).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export( $request ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream to a local temporary resource.
		$stream = fopen( 'php://temp', 'w+b' );
		if ( ! $stream ) {
			return new \WP_Error( 'storesuite_csv_open_failed', __( 'The CSV could not be generated.', 'storesuite' ), array( 'status' => 500 ) );
		}

		fputcsv(
			$stream,
			array(
				__( 'ID', 'storesuite' ),
				__( 'Product', 'storesuite' ),
				__( 'SKU', 'storesuite' ),
				__( 'Type', 'storesuite' ),
				__( 'Stock managed', 'storesuite' ),
				__( 'Status', 'storesuite' ),
				__( 'Stock', 'storesuite' ),
				__( 'Low threshold', 'storesuite' ),
				__( 'Backorders', 'storesuite' ),
			),
			',',
			'"',
			''
		);

		$query = $this->stock_query( $request );
		/**
		 * How many stock items the CSV export reads at a time.
		 *
		 * @param int $batch_size Items per batch. Default 100.
		 */
		$batch = max( 1, (int) apply_filters( 'storesuite_inventory_export_batch_size', 100 ) );
		$page  = 1;
		do {
			$result = StockRepository::get_paginated(
				$query + array(
					'paged'    => $page++,
					'per_page' => $batch,
				)
			);
			foreach ( $result['items'] as $item ) {
				fputcsv( $stream, $this->csv_row( $item ), ',', '"', '' );
			}
		} while ( $page <= $result['total_pages'] );

		$response = new \WP_REST_Response();
		$response->header( 'Content-Type', 'text/csv; charset=UTF-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="storesuite-inventory.csv"' );
		$response->header( 'Cache-Control', 'private, no-store' );
		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $current_request ) use ( $stream, $request ) {
				if ( $request !== $current_request || 200 !== $result->get_status() ) {
					return $served;
				}
				if ( ! $served && 'HEAD' !== $current_request->get_method() ) {
					rewind( $stream );
					fpassthru( $stream );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the temporary stream.
				fclose( $stream );
				return true;
			},
			10,
			3
		);

		return $response;
	}

	/**
	 * One stock item as a row of the CSV, in readable words. An item without
	 * stock management has no quantity and no threshold.
	 *
	 * @param array $item StockRepository::describe() row.
	 * @return array
	 */
	private function csv_row( array $item ) {
		$types      = wc_get_product_types() + array( 'variation' => __( 'Variation', 'storesuite' ) );
		$backorders = wc_get_product_backorder_options();

		return array(
			$item['id'],
			self::csv_text( $item['name'] ),
			self::csv_text( $item['sku'] ),
			$types[ $item['type'] ] ?? $item['type'],
			$item['managed'] ? __( 'Yes', 'storesuite' ) : __( 'No', 'storesuite' ),
			StockLog::status_label( $item['stock_status'] ),
			$item['stock_qty'],
			$item['low_stock'],
			// Backorders only apply to a stock-managed item; empty otherwise, as on screen.
			$item['managed'] ? ( $backorders[ $item['backorders'] ] ?? $item['backorders'] ) : '',
		);
	}

	/**
	 * Keep untrusted text from being run as a spreadsheet formula, as the
	 * Customer CRM export does.
	 *
	 * @param string $value CSV text.
	 * @return string
	 */
	private static function csv_text( $value ) {
		$value = (string) $value;

		return preg_match( '/^[\x00-\x20]*[=+@-]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * POST — change one item's stock: the quantity, low-stock amount and
	 * backorder mode of a stock-managed item, the stock status of one
	 * without stock management. Every field sent is checked before anything
	 * is written.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_item_stock( $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$product = $this->stock_product( $id );
		if ( ! $product ) {
			return new \WP_Error( 'storesuite_no_product', __( 'Product not found.', 'storesuite' ), array( 'status' => 400 ) );
		}

		$changes = array();
		foreach ( array_keys( self::ITEM_FIELDS ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request->get_param( $field );
			}
		}
		if ( empty( $changes ) ) {
			return new \WP_Error( 'storesuite_nothing_to_update', __( 'Nothing to update.', 'storesuite' ), array( 'status' => 400 ) );
		}

		$refused = $this->refuse_item_changes( $product, $changes );
		if ( $refused ) {
			return $refused;
		}

		$result  = null;
		$managed = array_intersect_key( $changes, array_filter( self::ITEM_FIELDS ) );
		if ( $managed ) {
			$result = StockRepository::update_item( $id, $managed );
		}
		if ( array_key_exists( 'stock_status', $changes ) ) {
			$result = StockRepository::set_stock_status( $id, (string) $changes['stock_status'] );
		}
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return rest_ensure_response(
			array(
				'message' => __( 'Stock updated.', 'storesuite' ),
				'item'    => StockRepository::describe( $id ),
				// The save may move the item into or out of the low state.
				'totals'  => array( 'low' => $this->low_total() ),
			)
		);
	}

	/**
	 * How many items are low on stock across the whole list: the low-stock
	 * banner's number.
	 *
	 * @return int
	 */
	private function low_total() {
		return (int) StockRepository::get_paginated(
			array(
				'low_only' => true,
				'per_page' => 1,
				'paged'    => 1,
			)
		)['total'];
	}

	/**
	 * The 400 for the first field sent that does not apply to the item (see
	 * StockRepository::refuse_change()), checked before anything is written.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param array       $changes Field => value, for the fields sent.
	 * @return \WP_Error|null
	 */
	private function refuse_item_changes( $product, array $changes ) {
		foreach ( array_keys( $changes ) as $field ) {
			$refused = StockRepository::refuse_change( $product, self::ITEM_FIELDS[ $field ] );
			if ( $refused ) {
				$refused->add_data( array( 'status' => 400 ) );
				return $refused;
			}
		}

		return null;
	}

	/**
	 * POST — bulk stock update across selected items.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_update( $request ) {
		$ids = (array) $request->get_param( 'ids' );
		if ( count( $ids ) > self::MAX_ITEMS ) {
			return new \WP_Error( 'storesuite_bulk_limit', __( 'Select at most 100 inventory items.', 'storesuite' ), array( 'status' => 400 ) );
		}

		$ids = array_filter( array_map( 'absint', $ids ) );
		$op  = (string) $request->get_param( 'op' );
		$qty = (int) $request->get_param( 'qty' );

		if ( empty( $ids ) ) {
			return new \WP_Error(
				'storesuite_no_products',
				__( 'No products selected.', 'storesuite' ),
				array( 'status' => 400 )
			);
		}

		$updated = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			$product = $this->stock_product( $id );
			if ( ! $product ) {
				continue;
			}

			// No quantity to change, and stock management stays as it is.
			if ( ! StockRepository::manages_own_stock( $product ) ) {
				++$skipped;
				continue;
			}

			$current = (int) $product->get_stock_quantity();
			switch ( $op ) {
				case 'increase':
					$new = $current + $qty;
					break;
				case 'decrease':
					$new = max( 0, $current - $qty );
					break;
				case 'set':
				default:
					$new = $qty;
					break;
			}

			if ( ! is_wp_error( StockRepository::set_quantity( $id, $new, 'bulk' ) ) ) {
				++$updated;
			}
		}

		/* translators: %d: number of products updated */
		$message = sprintf( _n( '%d product updated.', '%d products updated.', $updated, 'storesuite' ), $updated );
		if ( $skipped ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of selected products whose stock is not managed */
				_n( '%d skipped because its stock is not managed.', '%d skipped because their stock is not managed.', $skipped, 'storesuite' ),
				$skipped
			);
		}

		return rest_ensure_response(
			array(
				'message' => $message,
				'updated' => $updated,
				'skipped' => $skipped,
			)
		);
	}

	/**
	 * GET the movement log, with rows enriched for display.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_log( $request ) {
		$product_id = absint( $request->get_param( 'product' ) );
		$result     = StockLog::query(
			array(
				'product_id' => $product_id,
				'type'       => (string) $request->get_param( 'type' ),
				'paged'      => max( 1, (int) $request->get_param( 'page' ) ),
				'per_page'   => max( 1, min( self::MAX_ITEMS, (int) $request->get_param( 'per_page' ) ) ),
			)
		);

		$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$items       = array();
		foreach ( $result['items'] as $row ) {
			$user   = get_userdata( (int) $row['user_id'] );
			$status = StockLog::status_change( $row );

			$items[] = array(
				'id'                => (int) $row['id'],
				'product_id'        => (int) $row['product_id'],
				'product_name'      => $this->product_name( (int) $row['product_id'] ),
				'qty_before'        => null === $row['qty_before'] ? null : (int) $row['qty_before'],
				'qty_after'         => null === $row['qty_after'] ? null : (int) $row['qty_after'],
				// A status change has no quantities: the statuses it moved between.
				'status_before'     => $status ? StockLog::status_label( $status['before'] ) : null,
				'status_after'      => $status ? StockLog::status_label( $status['after'] ) : null,
				'change_type'       => $row['change_type'],
				'change_type_label' => StockLog::type_label( $row['change_type'] ),
				'reference'         => $row['reference'],
				'user_name'         => $user ? $user->display_name : __( 'System', 'storesuite' ),
				'created_at'        => date_i18n( $date_format, strtotime( $row['created_at'] ) ),
			);
		}

		$response = rest_ensure_response(
			array(
				'items'       => $items,
				'total'       => $result['total'],
				'total_pages' => $result['total_pages'],
				// The product the log is filtered to, named even before it has
				// any movements, so the screen can say whose history it shows.
				'product'     => $product_id ? array(
					'id'   => $product_id,
					'name' => $this->filter_product_name( $product_id ),
				) : null,
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * Resolve an item the current user can update or identify in the log.
	 *
	 * @param int $id Product or variation ID.
	 * @return \WC_Product|false
	 */
	private function stock_product( $id ) {
		$product = wc_get_product( $id );
		return current_user_can( 'manage_woocommerce' ) || StockRepository::is_listed_product( $product )
			? $product
			: false;
	}

	/**
	 * The name of a log row's product; a deleted product is named by its ID.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return string
	 */
	private function product_name( $product_id ) {
		$product = $this->stock_product( $product_id );

		return $product ? $product->get_name() : '#' . $product_id;
	}

	/**
	 * The name of the product a list or log filter names, which comes from
	 * the address and so can be any ID. Only a product the stock list could
	 * hold is named (published, and for a variation its parent too); any
	 * other is named by its ID, so guessing IDs reveals no draft, private or
	 * trashed product.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return string
	 */
	private function filter_product_name( $product_id ) {
		$product = $this->stock_product( $product_id );
		$public  = $product && 'publish' === get_post_status( $product->get_id() )
			&& ( ! $product->get_parent_id() || 'publish' === get_post_status( $product->get_parent_id() ) );

		return $public ? $product->get_name() : '#' . $product_id;
	}
}
