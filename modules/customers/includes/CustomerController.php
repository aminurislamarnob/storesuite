<?php
/**
 * Customers directory, profiles, account updates and CSV downloads.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\Customers;

use WC_Customer;
use WC_Data_Exception;
use WC_Emails;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes the CRM through StoreSuite's customer permissions.
 */
class CustomerController extends WP_REST_Controller {

	/**
	 * @var CustomerDirectory Customer directory.
	 */
	private $directory;

	/**
	 * Initialize the module's REST controller.
	 */
	public function __construct() {
		$this->namespace = 'storesuite/v1';
		$this->rest_base = 'customers';
		$this->directory = new CustomerDirectory();
	}

	/**
	 * Register directory, profile and action routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$base        = '/' . $this->rest_base;
		$profile     = $base . '/(?P<id>' . CustomerDirectory::KEY_PATTERN . ')';
		$filters     = array(
			'search' => array(
				'type' => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'type'   => array(
				'type' => 'string',
				'enum' => array( '', 'registered', 'guest' ),
			),
			'tag'    => array(
				'type' => 'integer',
				'minimum' => 1,
			),
		);
		$pagination  = array(
			'page'     => array(
				'type' => 'integer',
				'minimum' => 1,
				'maximum' => 10000000,
				'default' => 1,
			),
			'per_page' => array(
				'type' => 'integer',
				'minimum' => 1,
				'maximum' => 100,
			),
		);
		$fields      = array(
			'first_name' => array(
				'type' => 'string',
				'maxLength' => 100,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'last_name'  => array(
				'type' => 'string',
				'maxLength' => 100,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'email'      => array(
				'type' => 'string',
				'format' => 'email',
			),
		);
		$create      = $fields;
		$create['email']['required'] = true;
		$create['invite'] = array(
			'type' => 'boolean',
			'default' => false,
		);
		$update = $fields;
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$properties = array_fill_keys(
				self::address_fields( $type ), array(
					'type' => 'string',
					'maxLength' => 200,
				)
			);
			$update[ $type ] = array(
				'type'                 => 'object',
				'properties'           => $properties,
				'additionalProperties' => false,
			);
		}

		register_rest_route(
			$this->namespace, $base, array(
				$this->route( WP_REST_Server::READABLE, 'get_items', 'view', $filters + $pagination ),
				$this->route( WP_REST_Server::CREATABLE, 'create_item', 'create', $create ),
			)
		);
		register_rest_route(
			$this->namespace, $profile, array(
				$this->route( WP_REST_Server::READABLE, 'get_item', 'view' ),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => $update,
				),
			)
		);
		register_rest_route( $this->namespace, $profile . '/orders', $this->route( WP_REST_Server::READABLE, 'get_orders', 'view', $pagination ) );
		register_rest_route(
			$this->namespace, $base . '/export', array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static function () {
					return storesuite_current_user_can( Module::AREA, 'export' );
				},
				'args'                => $filters,
			)
		);
	}

	/**
	 * Build a REST route requiring one Customers action.
	 *
	 * @param string $methods  Accepted HTTP verbs.
	 * @param string $callback Endpoint method.
	 * @param string $action   Customers action the route needs.
	 * @param array  $args     Request schema.
	 * @return array
	 */
	private function route( $methods, $callback, $action, array $args = array() ) {
		return array(
			'methods'             => $methods,
			'callback'            => array( $this, $callback ),
			'permission_callback' => static function () use ( $action ) {
				return storesuite_current_user_can( Module::AREA, $action );
			},
			'args'                => $args,
		);
	}

	/**
	 * Return a page of directory entries.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$settings        = Settings::get();
		$result          = $this->directory->query( self::filters( $request ), $request['page'], $request['per_page'] ?? $settings['per_page'] );
		$result['items'] = $this->directory->with_metrics( $result['items'] );
		return rest_ensure_response( $result );
	}

	/**
	 * Return the customer profile with metrics and addresses.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$customer = $this->directory->find( $request->get_url_params()['id'] );
		return $customer ? rest_ensure_response( $this->profile( $customer ) ) : CustomerDirectory::missing();
	}

	/**
	 * Return a page of a customer's orders.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_orders( $request ) {
		$customer = $this->directory->find( $request->get_url_params()['id'] );
		return $customer
			? rest_ensure_response( OrderSource::history( $customer, $request['page'], $request['per_page'] ?? 10 ) )
			: CustomerDirectory::missing();
	}

	/**
	 * Create a WooCommerce customer account and optionally send its invitation.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$customer = new WC_Customer();
		$email    = $request['email'];
		if ( email_exists( $email ) ) {
			return self::duplicate_email();
		}

		// Remove WooCommerce's dispatcher for this event during quiet creation,
		// including its deferred path. Keep the customer lifecycle hooks intact.
		$dispatchers = array();
		if ( ! $request['invite'] ) {
			foreach ( array( 'send_transactional_email', 'queue_transactional_email' ) as $method ) {
				$callback = array( WC_Emails::class, $method );
				$priority = has_action( 'woocommerce_created_customer', $callback );
				if ( false !== $priority ) {
					remove_action( 'woocommerce_created_customer', $callback, $priority );
					$dispatchers[ $method ] = $priority;
				}
			}
		}

		try {
			$customer->set_role( 'customer' );
			$customer->set_email( $email );
			$customer->set_first_name( $request['first_name'] ?? '' );
			$customer->set_last_name( $request['last_name'] ?? '' );
			$name = trim( $customer->get_first_name() . ' ' . $customer->get_last_name() );
			$customer->set_username(
				wc_create_new_customer_username(
					$email, array(
						'first_name' => $customer->get_first_name(),
						'last_name'  => $customer->get_last_name(),
					)
				)
			);
			$customer->set_display_name( '' !== $name ? $name : $customer->get_username() );
			$customer->save();
		} catch ( WC_Data_Exception $error ) {
			return new WP_Error( $error->getErrorCode(), $error->getMessage(), array( 'status' => 400 ) );
		} finally {
			foreach ( $dispatchers as $method => $priority ) {
				add_action( 'woocommerce_created_customer', array( WC_Emails::class, $method ), $priority, 10 );
			}
		}

		return new WP_REST_Response( array( 'id' => 'r-' . $customer->get_id() ), 201 );
	}

	/**
	 * Require Customers edit and limit login email changes to store owners.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public function update_item_permissions_check( $request ) {
		if ( ! storesuite_current_user_can( Module::AREA, 'edit' ) ) {
			return false;
		}
		if ( ! $request->has_param( 'email' ) ) {
			return true;
		}

		$record = $this->directory->find( $request->get_url_params()['id'] );
		$customer = ! empty( $record['user_id'] ) ? get_userdata( $record['user_id'] ) : false;
		if ( $customer && $request['email'] !== $customer->user_email && ! self::can_change_login_email( $customer->ID ) ) {
			$message = current_user_can( 'manage_woocommerce' )
				? __( 'Only a network administrator can change a customer’s login email.', 'storesuite' )
				: __( 'Only the store owner can change a customer’s login email.', 'storesuite' );
			return new WP_Error( 'storesuite_forbidden', $message, array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Save registered account details and future checkout defaults.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$record = $this->directory->find( $request->get_url_params()['id'] );
		if ( ! $record || ! $record['user_id'] ) {
			return CustomerDirectory::missing();
		}
		if ( ! self::can_edit_account( $record['user_id'] ) ) {
			return new WP_Error( 'storesuite_customer_edit_forbidden', __( 'You do not have permission to edit this account.', 'storesuite' ), array( 'status' => 403 ) );
		}

		$customer = new WC_Customer( $record['user_id'] );
		$email    = self::can_change_login_email( $record['user_id'] ) ? $request['email'] : null;
		$owner    = $email ? (int) email_exists( $email ) : 0;
		if ( $owner && $owner !== $customer->get_id() ) {
			return self::duplicate_email();
		}

		$props = array_intersect_key( $request->get_params(), array_flip( array( 'first_name', 'last_name' ) ) );
		if ( null !== $email ) {
			$props['email'] = $email;
		}
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = $request[ $type ];
			if ( null === $address ) {
				continue;
			}
			if ( ! empty( $address['email'] ) && ! is_email( $address['email'] ) ) {
				return new WP_Error( 'storesuite_invalid_billing_email', __( 'Enter a valid billing email address.', 'storesuite' ), array( 'status' => 400 ) );
			}

			$country = strtoupper( trim( $address['country'] ?? $customer->{"get_{$type}_country"}() ) );
			if ( $country && ! isset( WC()->countries->get_countries()[ $country ] ) ) {
				return new WP_Error( 'storesuite_invalid_country', __( 'Select a valid country.', 'storesuite' ), array( 'status' => 400 ) );
			}
			if ( isset( $address['country'] ) ) {
				$address['country'] = $country;
			}
			foreach ( $address as $field => $value ) {
				$props[ $type . '_' . $field ] = sanitize_text_field( $value );
			}
		}

		$errors = $customer->set_props( $props );
		if ( is_wp_error( $errors ) ) {
			$errors->add_data( array( 'status' => 400 ) );
			return $errors;
		}

		$name = trim( $customer->get_first_name() . ' ' . $customer->get_last_name() );
		$customer->set_display_name( '' !== $name ? $name : $customer->get_username() );
		$customer->save();

		$record = $this->directory->find( $record['id'] );
		if ( ! $record || ( $email && 0 !== strcasecmp( $email, $record['email'] ) ) ) {
			return new WP_Error( 'storesuite_customer_save_failed', __( 'The customer account could not be updated.', 'storesuite' ), array( 'status' => 409 ) );
		}
		return rest_ensure_response( $this->profile( $record ) );
	}

	/**
	 * Stage CSV rows in batches, then serve a download from the REST endpoint.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export( $request ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream to a local temporary resource.
		$stream = fopen( 'php://temp', 'w+b' );
		if ( ! $stream ) {
			return new WP_Error( 'storesuite_csv_open_failed', __( 'The CSV could not be generated.', 'storesuite' ), array( 'status' => 500 ) );
		}

		$labels = array(
			__( 'Name', 'storesuite' ),
			__( 'Email', 'storesuite' ),
			__( 'Customer type', 'storesuite' ),
			__( 'Tags', 'storesuite' ),
			__( 'Order count', 'storesuite' ),
			__( 'Total spent', 'storesuite' ),
			__( 'Average order value', 'storesuite' ),
			__( 'Last order', 'storesuite' ),
		);
		fputcsv( $stream, $labels, ',', '"', '' );
		$filters = self::filters( $request );
		$limit   = 100;
		$page    = 1;
		do {
			$result = $this->directory->query( $filters, $page++, $limit, false );
			$items  = $this->directory->with_metrics( $result['items'] );
			$tags   = $this->directory->tag_names( array_column( $items, 'id' ) );
			foreach ( $items as $item ) {
				fputcsv(
					$stream, array(
						self::csv_text( $item['name'] ),
						self::csv_text( $item['email'] ),
						'registered' === $item['type'] ? __( 'Registered', 'storesuite' ) : __( 'Guest', 'storesuite' ),
						self::csv_text( implode( ', ', $tags[ $item['id'] ] ?? array() ) ),
						$item['orders_count'],
						wc_format_decimal( $item['total_spend'], wc_get_price_decimals() ),
						wc_format_decimal( $item['avg_order_value'], wc_get_price_decimals() ),
						$item['date_last_order'] ?? '',
					), ',', '"', ''
				);
			}
			$batch_size = count( $items );
		} while ( $batch_size === $limit );

		$response = new WP_REST_Response();
		$response->header( 'Content-Type', 'text/csv; charset=UTF-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="storesuite-customers.csv"' );
		$response->header( 'Cache-Control', 'private, no-store' );
		add_filter(
			'rest_pre_serve_request', static function ( $served, $result, $current_request ) use ( $stream, $request ) {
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
			}, 10, 3
		);
		return $response;
	}

	/**
	 * Shape profile data without exposing the WooCommerce customer user object.
	 *
	 * @param array $record Directory record.
	 * @return array
	 */
	private function profile( array $record ) {
		$profile = $this->directory->with_metrics( array( $record ) )[0];
		if ( $record['user_id'] ) {
			$customer = new WC_Customer( $record['user_id'] );
			$profile['can_edit']   = storesuite_current_user_can( Module::AREA, 'edit' ) && self::can_edit_account( $record['user_id'] );
			$profile['can_edit_login_email'] = $profile['can_edit'] && self::can_change_login_email( $record['user_id'] );
			$profile['first_name'] = $customer->get_first_name();
			$profile['last_name']  = $customer->get_last_name();
			$profile['billing']    = $customer->get_billing( 'edit' );
			$profile['shipping']   = $customer->get_shipping( 'edit' );
		} else {
			$order               = wc_get_order( $record['latest_order_id'] );
			$profile['billing']  = $order ? $order->get_address( 'billing' ) : array();
			$profile['shipping'] = $order ? $order->get_address( 'shipping' ) : array();
		}
		return $profile;
	}

	/**
	 * Delegated CRM staff may edit standard customer accounts. Users with
	 * additional roles or individual grants require WordPress account access.
	 * So do network accounts: on multisite, roles are stored per site, and a
	 * plain customer here can run the network or another of its sites.
	 *
	 * @param int $id WordPress user ID.
	 * @return bool
	 */
	private static function can_edit_account( $id ) {
		$user = get_userdata( $id );
		if ( $user && is_multisite() && ! current_user_can( 'edit_user', $id ) && self::is_network_account( $id ) ) {
			return false;
		}

		return $user && (
			array( 'customer' ) === array_keys( array_filter( $user->caps ) )
			|| ( current_user_can( 'manage_options' ) && current_user_can( 'edit_user', $id ) )
		);
	}

	/**
	 * Whether an account runs the network or belongs to another of its sites.
	 *
	 * @param int $id WordPress user ID.
	 * @return bool
	 */
	private static function is_network_account( $id ) {
		return is_super_admin( $id ) || array_diff( array_keys( get_blogs_of_user( $id, true ) ), array( get_current_blog_id() ) );
	}

	/**
	 * Store owners may change a customer's login email. On multisite the login
	 * belongs to the whole network, so it takes WordPress's own permission to
	 * edit the account.
	 *
	 * @param int $id WordPress user ID.
	 * @return bool
	 */
	private static function can_change_login_email( $id ) {
		return current_user_can( 'manage_woocommerce' ) && ( ! is_multisite() || current_user_can( 'edit_user', $id ) );
	}

	/**
	 * Extract the shared filters from a request.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return array
	 */
	private static function filters( $request ) {
		return array_intersect_key( $request->get_params(), array_flip( array( 'search', 'type', 'tag' ) ) );
	}

	/**
	 * Get writable WooCommerce address fields.
	 *
	 * @param string $type Billing or shipping.
	 * @return string[]
	 */
	private static function address_fields( $type ) {
		$fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );
		return 'billing' === $type ? array_merge( $fields, array( 'email' ) ) : $fields;
	}

	/**
	 * Return a conflict for duplicate account email addresses.
	 *
	 * @return WP_Error
	 */
	private static function duplicate_email() {
		return new WP_Error( 'storesuite_customer_email_exists', __( 'A customer account already uses this email address.', 'storesuite' ), array( 'status' => 409 ) );
	}

	/**
	 * Keep untrusted text from being interpreted as spreadsheet formulas.
	 *
	 * @param string $value CSV text.
	 * @return string
	 */
	private static function csv_text( $value ) {
		return preg_match( '/^[\x00-\x20]*[=+@-]/', $value ) ? "'" . $value : $value;
	}
}
