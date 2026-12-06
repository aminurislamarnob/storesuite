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

		// Change one item's stock fields: any of those in item_args().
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
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Argument schema for the list route.
	 *
	 * @return array
	 */
	private function list_args() {
		return array(
			'search'       => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'stock_status' => array(
				'type'    => 'string',
				'enum'    => array( '', 'instock', 'outofstock', 'onbackorder' ),
				'default' => '',
			),
			'low_only'     => array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'page'         => array(
				'type'              => 'integer',
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page'     => array(
				'type'              => 'integer',
				'default'           => 20,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Argument schema for the single-item write route. Every field is
	 * optional; the ones sent are the changes (see StockRepository::update_item()).
	 *
	 * @return array
	 */
	private function item_args() {
		return array(
			'qty'              => array(
				'type'              => 'number',
				'sanitize_callback' => 'wc_stock_amount',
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
				'enum'        => array( 'no', 'notify', 'yes' ),
			),
		);
	}

	/**
	 * A permission callback requiring one Inventory action: view to read the
	 * stock list and log, edit to change stock.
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
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$paged    = max( 1, (int) $request->get_param( 'page' ) );
		$low_only = (bool) $request->get_param( 'low_only' );

		$result = StockRepository::get_paginated(
			array(
				'search'       => (string) $request->get_param( 'search' ),
				'stock_status' => (string) $request->get_param( 'stock_status' ),
				'low_only'     => $low_only,
				'paged'        => $paged,
				'per_page'     => $per_page,
			)
		);

		// Low-stock total for the banner. When already filtering low-only it's
		// just the current total; otherwise run a cheap count-only query.
		if ( $low_only ) {
			$low_total = $result['total'];
		} else {
			$low_total = StockRepository::get_paginated(
				array(
					'low_only' => true,
					'per_page' => 1,
					'paged'    => 1,
				)
			)['total'];
		}

		$response = rest_ensure_response(
			array(
				'items'       => $result['items'],
				'total'       => $result['total'],
				'total_pages' => $result['total_pages'],
				'totals'      => array( 'low' => (int) $low_total ),
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * POST — change one item's stock fields: the ones the request sends.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function set_item_stock( $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$changes = array();
		foreach ( array_keys( $this->item_args() ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$changes[ $field ] = $request->get_param( $field );
			}
		}
		if ( ! $changes ) {
			return new \WP_Error(
				'storesuite_nothing_to_update',
				__( 'Nothing to update.', 'storesuite' ),
				array( 'status' => 400 )
			);
		}

		$result = StockRepository::update_item( $id, $changes );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return rest_ensure_response(
			array(
				'message' => __( 'Stock updated.', 'storesuite' ),
				'item'    => StockRepository::describe( $id ),
			)
		);
	}

	/**
	 * POST — bulk stock update across selected items.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_update( $request ) {
		$ids = array_map( 'absint', (array) $request->get_param( 'ids' ) );
		$ids = array_filter( $ids );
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
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}

			// No quantity to change, and stock management stays as it is.
			if ( ! StockRepository::is_managed( $product ) ) {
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
				'per_page'   => max( 1, (int) $request->get_param( 'per_page' ) ),
			)
		);

		$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$items       = array();
		foreach ( $result['items'] as $row ) {
			$user = get_userdata( (int) $row['user_id'] );

			$items[] = array(
				'id'                => (int) $row['id'],
				'product_id'        => (int) $row['product_id'],
				'product_name'      => $this->log_product_name( (int) $row['product_id'] ),
				'qty_before'        => null === $row['qty_before'] ? null : (int) $row['qty_before'],
				'qty_after'         => null === $row['qty_after'] ? null : (int) $row['qty_after'],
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
					'name' => $this->log_product_name( $product_id ),
				) : null,
			)
		);
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['total_pages'] );

		return $response;
	}

	/**
	 * A product's name for the log; a deleted product is named by its ID.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return string
	 */
	private function log_product_name( $product_id ) {
		$product = wc_get_product( $product_id );

		return $product ? $product->get_name() : '#' . $product_id;
	}
}
