<?php

namespace PluginizeLab\StoreSuite\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin order controller class
 */
class OrderController {

	/**
	 * The Orders list's search and filter keys in the address.
	 *
	 * @var string[]
	 */
	const LIST_FILTER_KEYS = array(
		'search_by',
		'search-filter',
		'order_status',
		'_customer_user',
		'order_channel',
		'm',
		'date_from',
		'date_to',
		'payment_method',
		'shipping_method',
		'coupon_code',
	);

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'storesuite_dashboard_order_form', array( $this, 'load_order_add_form' ) );
		add_action( 'storesuite_dashboard_order_edit_form', array( $this, 'load_order_edit_form' ) );
		add_action( 'wp_ajax_storesuite_add_order_note', array( $this, 'handle_add_order_note' ) );
		add_action( 'wp_ajax_storesuite_delete_order_note', array( $this, 'handle_delete_order_note' ) );
		add_action( 'wp_ajax_storesuite_add_shipping_to_order', array( $this, 'storesuite_add_shipping_to_order' ) );
		add_action( 'wp_ajax_storesuite_create_order', array( $this, 'storesuite_create_order' ) );
		add_action( 'template_redirect', array( $this, 'handle_order_bulk_actions' ) );
		add_action( 'storesuite_dashboard_title_after', array( $this, 'render_title_order_actions' ) );
	}

	/**
	 * Render Add Order + Export + Filter buttons beside the Orders title on mobile.
	 *
	 * @return void
	 */
	public function render_title_order_actions() {
		$query = pluginizelab_storesuite()->get_storesuite_query();
		if ( ! $query || 'orders' !== $query->get_current_endpoint() ) {
			return;
		}
		?>
		<div class="storesuite-title-action storesuite-orders-title-actions">
			<?php
			if ( storesuite_current_user_can( 'orders', 'create' ) ) {
				storesuite_get_template_part(
					'shared/list-add-button',
					'',
					array(
						'url'   => storesuite_get_navigation_url( 'add-new-order' ),
						'label' => __( 'Add Order', 'storesuite' ),
					)
				);
			}
			storesuite_get_template_part( 'orders/order-export-button' );
			?>
			<button type="button" class="my-storesuite-button storesuite-filter-toggle" id="storesuite-order-filter-toggle-title" aria-label="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" title="<?php esc_attr_e( 'Filter', 'storesuite' ); ?>" aria-controls="storesuite-order-filter-offcanvas" aria-expanded="false">
				<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
					<path d="M1.5 1.5A.5.5 0 0 1 2 1h12a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.128.334L10 8.692V13.5a.5.5 0 0 1-.342.474l-3 1A.5.5 0 0 1 6 14.5V8.692L1.628 3.834A.5.5 0 0 1 1.5 3.5zm1 .5v1.308l4.372 4.858A.5.5 0 0 1 7 8.5v5.306l2-.666V8.5a.5.5 0 0 1 .128-.334L13.5 3.308V2z"/>
				</svg>
			</button>
		</div>
		<?php
	}

	public function load_order_add_form() {
		global $theorder;

		$template_args = array(
			'order'   => $theorder,
			'context' => 'add',
		);

		storesuite_get_template_part( 'orders/order-form', '', $template_args );
	}

	public function load_order_edit_form( $query_vars ) {
		if ( ! isset( $query_vars['edit-order'] ) ) {
			return;
		}

		$order_id = absint( $query_vars['edit-order'] );

		if ( ! $order_id ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$template_args = array(
			'order'   => $order,
			'context' => 'edit',
		);

		storesuite_get_template_part( 'orders/order-form', '', $template_args );
	}

	/**
	 * Handle the AJAX request for adding a new order note.
	 */
	public function handle_add_order_note() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
		OrderPermissions::require_change( $order_id ? wc_get_order( $order_id ) : false );

		// Verify the nonce.
		if ( ! isset( $_POST['storesuite_add_order_note_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['storesuite_add_order_note_nonce'] ) ), '_storesuite_add_order_note_' ) ) {
			wp_send_json_error( array( 'error' => __( 'Nonce verification failed', 'storesuite' ) ) );
		}

		// Validate inputs.
		$order_note       = isset( $_POST['order_note'] ) ? wp_kses_post( trim( wp_unslash( $_POST['order_note'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by wp_kses_post().
		$note_type        = isset( $_POST['order_note_type'] ) ? sanitize_text_field( wp_unslash( $_POST['order_note_type'] ) ) : '';
		$is_customer_note = ( 'customer' === $note_type ) ? 1 : 0;

		if ( empty( $order_note ) ) {
			wp_send_json_error( array( 'error' => __( 'Order note is required', 'storesuite' ) ) );
		}

		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );

			if ( ! $order instanceof \WC_Order ) {
				wp_send_json_error( array( 'error' => __( 'Invalid order.', 'storesuite' ) ) );
			}

			$comment_id = $order->add_order_note( $order_note, $is_customer_note, true );
			$note       = wc_get_order_note( $comment_id );

			$note_classes   = array( 'note' );
			$note_classes[] = $is_customer_note ? 'customer-note' : '';
			$note_classes   = apply_filters( 'woocommerce_order_note_class', array_filter( $note_classes ), $note );

			// Capture the <li> markup.
			ob_start();
			?>
			<li rel="<?php echo absint( $note->id ); ?>" data-id="<?php echo absint( $note->id ); ?>" class="<?php echo esc_attr( implode( ' ', $note_classes ) ); ?>">
				<div class="note_content">
				<?php echo wp_kses_post( wpautop( wptexturize( make_clickable( $note->content ) ) ) ); ?>
				</div>
				<p class="meta">
					<abbr class="exact-date" title="<?php echo esc_attr( $note->date_created->date( 'Y-m-d H:i:s' ) ); ?>">
					<?php
					printf(
						/* translators: $1: Date created, $2 Time created */
						esc_html__( '%1$s at %2$s', 'storesuite' ),
						esc_html( $note->date_created->date_i18n( wc_date_format() ) ),
						esc_html( $note->date_created->date_i18n( wc_time_format() ) )
					);
					?>
					</abbr>
						<?php
						if ( 'system' !== $note->added_by ) :
							/* translators: %s: note author */
							printf( ' ' . esc_html__( 'by %s', 'storesuite' ), esc_html( $note->added_by ) );
						endif;
						?>
					<a href="#" class="delete_note" x-on:click.prevent="handleDeleteNote" role="button"><?php esc_html_e( 'Delete note', 'storesuite' ); ?></a>
				</p>
			</li>
			<?php
			$note_html = ob_get_clean();

			// Send JSON success with the HTML.
			wp_send_json_success(
				array(
					'message'   => __( 'Order note successfully created', 'storesuite' ),
					'note_id'   => absint( $note->id ),
					'note_html' => $note_html,
				)
			);
		}
	}

	/**
	 * Delete order note via ajax.
	 */
	public static function handle_delete_order_note() {
		$note_id = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
		OrderPermissions::require_change( OrderPermissions::order_of_note( $note_id ) );

		// Verify the nonce.
		if ( ! isset( $_POST['storesuite_delete_order_note_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['storesuite_delete_order_note_nonce'] ) ), '_storesuite_delete_nonce_' ) ) {
			wp_send_json_error( array( 'error' => __( 'Nonce verification failed', 'storesuite' ) ) );
		}

		// Only comments that are actual order notes on an order may be deleted through this handler.
		if ( ! OrderPermissions::order_of_note( $note_id ) ) {
			wp_send_json_error( array( 'error' => __( 'Invalid order note.', 'storesuite' ) ) );
		}

		$is_deleted = wc_delete_order_note( $note_id );

		if ( ! $is_deleted ) {
			wp_send_json_error( array( 'error' => __( 'Failed to delete order note', 'storesuite' ) ) );
		} else {
			wp_send_json_success( array( 'message' => __( 'Note successfully deleted', 'storesuite' ) ) );
		}
	}

	/**
	 * Add shipping to order
	 */
	public function storesuite_add_shipping_to_order() {
		$order_id     = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
		$order        = $order_id ? wc_get_order( $order_id ) : false;
		$raw_status   = isset( $_POST['order_status'] ) && is_scalar( $_POST['order_status'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['order_status'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
			: 'wc-pending';
		$clean_status = OrderPermissions::normalize_order_status( $raw_status );

		OrderPermissions::require_change( $order );
		if ( 'refunded' === $clean_status && ! OrderPermissions::current_user_can_set_status( $clean_status, $order ) ) {
			storesuite_ajax_require( 'orders', 'refund' );
		}

		// Verify nonce
		check_ajax_referer( 'order-item', 'security' );

		$response = array();

		try {
			if ( ! $order ) {
				throw new \Exception( __( 'Invalid order', 'storesuite' ) );
			}

			if ( '' === $clean_status ) {
				throw new \Exception( __( 'Invalid order status.', 'storesuite' ), 400 );
			}

			$shipping_method_title = isset( $_POST['shipping_method_title'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_method_title'] ) ) : __( 'Shipping', 'storesuite' );
			$shipping_method_id    = isset( $_POST['shipping_method'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_method'] ) ) : '';
			$shipping_cost         = isset( $_POST['shipping_cost'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['shipping_cost'] ) ) : 0;

			// Create shipping item
			$shipping_item = new \WC_Order_Item_Shipping();
			$shipping_item->set_method_title( $shipping_method_title );
			$shipping_item->set_method_id( $shipping_method_id );
			$shipping_item->set_total( $shipping_cost );

			// Add to order
			$order->add_item( $shipping_item );
			$order->calculate_totals();
			$order->save();

			ob_start();
			include WC()->plugin_path() . '/includes/admin/meta-boxes/views/html-order-items.php';
			$response['html'] = ob_get_clean();
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'error' => $e->getMessage() ) );
		}

		// wp_send_json_success must be outside the try block not to break phpunit tests.
		wp_send_json_success( $response );
	}

	/**
	 * Handle the AJAX request for creating a new order.
	 */
	public function storesuite_create_order() {
		// Serves the add and edit forms: saving a new draft needs Orders
		// add, saving a saved order needs Orders edit.
		$order_id     = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
		$order        = $order_id ? wc_get_order( $order_id ) : false;
		$raw_status   = isset( $_POST['order_status'] ) && is_scalar( $_POST['order_status'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['order_status'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
			: 'wc-pending';
		$clean_status = OrderPermissions::normalize_order_status( $raw_status );

		OrderPermissions::require_change( $order );
		if ( 'refunded' === $clean_status && ! OrderPermissions::current_user_can_set_status( $clean_status, $order ) ) {
			storesuite_ajax_require( 'orders', 'refund' );
		}

		// Staff give an order to customer accounts only, or leave it as it is.
		$customer_id = isset( $_POST['customer_id'] ) && is_numeric( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Decides the permission; the nonce is verified next.
		if ( $order && $customer_id && OrderPermissions::is_staff() && $order->get_customer_id() !== $customer_id && ! OrderPermissions::can_lookup_customer( $customer_id ) ) {
			storesuite_ajax_forbidden( __( 'Select a customer account for this order.', 'storesuite' ) );
		}

		// Verify nonce
		check_ajax_referer( 'order-item', 'security' );

		$response = array();

		try {
			if ( ! $order ) {
				throw new \Exception( __( 'Invalid order', 'storesuite' ) );
			}

			if ( '' === $clean_status ) {
				throw new \Exception( __( 'Invalid order status.', 'storesuite' ), 400 );
			}

			$is_new = OrderPermissions::is_new_draft( $order );

			// Set customer id.
			if ( isset( $_POST['customer_id'] ) ) {
				$order->set_customer_id( $customer_id );
			}

			// Handle button actions.
			if ( ! empty( $_POST['order_action'] ) ) { // @codingStandardsIgnoreLine

				$action = wc_clean( wp_unslash( $_POST['order_action'] ) ); // @codingStandardsIgnoreLine

				if ( 'send_order_details' === $action ) {
					/**
					 * Fires before an order email is resent.
					 *
					 * @since 1.0.0
					 */
					do_action( 'woocommerce_before_resend_order_emails', $order, 'customer_invoice' );

					// Send the customer invoice email.
					WC()->payment_gateways();
					WC()->shipping();
					WC()->mailer()->customer_invoice( $order );

					// Note the event.
					$order->add_order_note( __( 'Order details manually sent to customer.', 'storesuite' ), false, true );

					/**
					 * Fires after an order email has been resent.
					 *
					 * @since 1.0.0
					 */
					do_action( 'woocommerce_after_resend_order_email', $order, 'customer_invoice' );
				} elseif ( 'send_order_details_admin' === $action ) {
					do_action( 'woocommerce_before_resend_order_emails', $order, 'new_order' );

					WC()->payment_gateways();
					WC()->shipping();
					add_filter( 'woocommerce_new_order_email_allows_resend', '__return_true' );
					WC()->mailer()->emails['WC_Email_New_Order']->trigger( $order->get_id(), $order, true );
					remove_filter( 'woocommerce_new_order_email_allows_resend', '__return_true' );

					do_action( 'woocommerce_after_resend_order_email', $order, 'new_order' );
				} elseif ( 'regenerate_download_permissions' === $action ) {
					$data_store = \WC_Data_Store::load( 'customer-download' );
					$data_store->delete_by_order_id( $order_id );
					wc_downloadable_product_permissions( $order_id, true );
				} elseif ( ! did_action( 'woocommerce_order_action_' . sanitize_title( $action ) ) ) {
					do_action( 'woocommerce_order_action_' . sanitize_title( $action ), $order );
				}
			}

			// Update date.
			if ( empty( $_POST['order_date'] ) ) {
				$date = time();
			} else {
				if ( ! isset( $_POST['order_date_hour'] ) || ! isset( $_POST['order_date_minute'] ) || ! isset( $_POST['order_date_second'] ) ) {
					throw new \Exception( __( 'Order date, hour, minute and/or second are missing.', 'storesuite' ), 400 );
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$date = gmdate( 'Y-m-d H:i:s', strtotime( sanitize_text_field( wp_unslash( $_POST['order_date'] ) ) . ' ' . absint( $_POST['order_date_hour'] ) . ':' . absint( $_POST['order_date_minute'] ) . ':' . absint( $_POST['order_date_second'] ) ) );
			}

			// Map and set billing address
			$billing_fields = array(
				'first_name',
				'last_name',
				'company',
				'address_1',
				'address_2',
				'city',
				'postcode',
				'country',
				'state',
				'email',
				'phone',
			);

			foreach ( $billing_fields as $field ) {
				$key = '_billing_' . $field;
				if ( isset( $_POST[ $key ] ) ) {
					$setter = "set_billing_{$field}";
					$value  = is_array( $_POST[ $key ] ) ? '' : sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
					if ( method_exists( $order, $setter ) ) {
						$order->$setter( $value );
					}
				}
			}

			// Map and set shipping address
			$shipping_fields = array(
				'first_name',
				'last_name',
				'company',
				'address_1',
				'address_2',
				'city',
				'postcode',
				'country',
				'state',
				'phone',
			);

			foreach ( $shipping_fields as $field ) {
				$key = '_shipping_' . $field;
				if ( isset( $_POST[ $key ] ) ) {
					$setter = "set_shipping_{$field}";
					$value  = is_array( $_POST[ $key ] ) ? '' : sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
					if ( method_exists( $order, $setter ) ) {
						$order->$setter( $value );
					}
				}
			}

			// Set customer note
			if ( isset( $_POST['customer_note'] ) ) {
				$order->set_customer_note( sanitize_textarea_field( wp_unslash( $_POST['customer_note'] ) ) );
			}

			// Set payment method
			if ( isset( $_POST['_payment_method'] ) ) {
				$order->set_payment_method( sanitize_text_field( wp_unslash( $_POST['_payment_method'] ) ) );
			}

			// Set transaction id
			if ( isset( $_POST['_transaction_id'] ) ) {
				$order->set_transaction_id( sanitize_text_field( wp_unslash( $_POST['_transaction_id'] ) ) );
			}

			// Set to order
			$order->set_date_created( $date );
			$order->set_status( $clean_status );
			// $order->calculate_totals();
			$order->save();

			/**
			 * Fires after an order was saved from the dashboard's order form:
			 * `storesuite_order_created` on a new order's first save, else
			 * `storesuite_order_updated`.
			 *
			 * @param int       $order_id Order ID.
			 * @param \WC_Order $order    Order.
			 */
			do_action( $is_new ? 'storesuite_order_created' : 'storesuite_order_updated', $order_id, $order );

			ob_start();
			include WC()->plugin_path() . '/includes/admin/meta-boxes/views/html-order-items.php';
			$items_html = ob_get_clean();

			ob_start();
			$notes = wc_get_order_notes( array( 'order_id' => $order_id ) );
			include WC()->plugin_path() . '/includes/admin/meta-boxes/views/html-order-notes.php';
			$notes_html = ob_get_clean();

			$response = array(
				'html'       => $items_html,
				'notes_html' => $notes_html,
			);

			if ( isset( $_POST['context'] ) && sanitize_text_field( wp_unslash( $_POST['context'] ) ) === 'add' ) {
				// Staff who may add but not edit orders land on the order's details.
				$response['redirect_url'] = esc_url( storesuite_get_navigation_url( storesuite_current_user_can( 'orders', 'edit' ) ? 'edit-order' : 'order-details' ) . $order_id );
				$response['message']      = __( 'Order created successfully!', 'storesuite' );
				$response['context']      = 'add';
				$response['is_order_editable'] = $order->is_editable();
			} else {
				$response['message'] = __( 'Order updated successfully!', 'storesuite' );
				$response['context'] = 'edit';
				$response['is_order_editable'] = $order->is_editable();
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'error' => $e->getMessage() ) );
		}

		// wp_send_json_success must be outside the try block not to break phpunit tests.
		wp_send_json_success( $response );
	}

	/**
	 * The Orders actions a bulk action needs: delete to move orders to the
	 * trash, export to export them, edit to change their status, and edit +
	 * refund to mark orders as refunded.
	 *
	 * @param string $action Bulk action value.
	 * @return string[] Orders actions, or empty array for an unknown bulk action.
	 */
	public static function bulk_action_needs( $action ) {
		if ( 'trash' === $action ) {
			return array( 'delete' );
		}

		if ( 'export' === $action ) {
			return array( 'export' );
		}

		if ( 0 !== strpos( (string) $action, 'mark_' ) ) {
			return array();
		}

		if ( 'refunded' === OrderPermissions::normalize_order_status( substr( (string) $action, 5 ) ) ) {
			return array( 'edit', 'refund' );
		}

		return array( 'edit' );
	}

	/**
	 * The Orders list's address with the search and filters of the current
	 * request: the bulk form posts to the address of the list it is on.
	 *
	 * @return string
	 */
	private function current_list_url() {
		$filters = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		foreach ( self::LIST_FILTER_KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) && '' !== $_GET[ $key ] ) {
				$filters[ $key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return add_query_arg( $filters, storesuite_get_navigation_url( 'orders' ) );
	}

	/**
	 * Apply a bulk action to one order.
	 *
	 * @param string $action   Bulk action value: `trash` or `mark_{status}`.
	 * @param int    $order_id Submitted order ID.
	 * @return bool Whether the order changed. False for an ID that is not an
	 *              order, and for an order that already is as the action leaves it.
	 */
	private function apply_bulk_action( $action, $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() ) {
			return false;
		}

		if ( 'trash' === $action ) {
			if ( 'trash' === $order->get_status() || ! $order->delete() ) {
				return false;
			}

			/**
			 * Fires after an order was moved to the trash from the dashboard.
			 *
			 * @param int $order_id Order ID.
			 */
			do_action( 'storesuite_order_deleted', $order_id );

			return true;
		}

		// Generic "mark_{status}" handling: valid for any registered order
		// status, so custom statuses (e.g. from an order-status module) work
		// without extending this method.
		$status = OrderPermissions::normalize_order_status( substr( $action, 5 ) );

		return '' !== $status
			&& $order->get_status() !== $status
			&& OrderPermissions::current_user_can_set_status( $status, $order )
			&& $order->update_status( $status );
	}

	/**
	 * Handle order bulk actions.
	 */
	public function handle_order_bulk_actions() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! isset( $_POST['storesuite_bulk_action_nonce'] ) ) {
			return;
		}

		// Moving to the trash needs Orders delete; a status change needs
		// Orders edit (plus Orders refund for mark_refunded). Checked before the nonce.
		$action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$needs  = self::bulk_action_needs( $action );
		foreach ( $needs as $need ) {
			storesuite_form_require( 'orders', $need );
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['storesuite_bulk_action_nonce'] ) ), 'storesuite_order_bulk_action' ) ) {
			wp_safe_redirect( $this->current_list_url() );
			exit;
		}

		if ( ! isset( $_POST['bulk_order_ids'] ) || empty( $_POST['bulk_order_ids'] ) ) {
			wp_safe_redirect( $this->current_list_url() );
			exit;
		}

		// The export runs in its own dialog, so here it has nothing to do.
		if ( empty( $needs ) || 'export' === $action ) {
			wp_safe_redirect( $this->current_list_url() );
			exit;
		}

		$order_ids = array_unique( array_map( 'absint', (array) wp_unslash( $_POST['bulk_order_ids'] ) ) );
		$is_edit   = 'trash' !== $action;
		$done      = 0;
		$skipped   = 0;

		if ( $is_edit ) {
			/** This action is documented in includes/Product/ProductInlineEdit.php */
			do_action( 'storesuite_before_dashboard_edit', 'bulk_status_change', 'order', $order_ids );
		}

		try {
			foreach ( $order_ids as $order_id ) {
				if ( $this->apply_bulk_action( $action, $order_id ) ) {
					++$done;
				} else {
					++$skipped;
				}
			}
		} finally {
			// Also after an error in the middle, as the orders before it are changed.
			if ( $is_edit ) {
				/** This action is documented in includes/Product/ProductInlineEdit.php */
				do_action( 'storesuite_after_dashboard_edit', 'bulk_status_change', 'order', $order_ids );
			}
		}

		$result = array(
			( 'trash' === $action ? 'trashed' : 'updated' ) => $done,
			'skipped' => $skipped,
		);

		// Back to the same filtered list, which reports the counts.
		$url = add_query_arg( array_filter( $result ), $this->current_list_url() );

		if ( $is_edit ) {
			/**
			 * Filter the address the dashboard goes to after an edit made on one
			 * of its lists that answers with a redirect, announced by
			 * `storesuite_after_dashboard_edit`. An added key that is for that
			 * page load only belongs in `storesuite_one_time_query_args` too.
			 *
			 * @param string $url         Address of the list, with the result of the edit.
			 * @param string $action      Kind of edit, e.g. `bulk_status_change`.
			 * @param string $object_type Type of the records, e.g. `order`.
			 * @param int[]  $object_ids  IDs submitted; one that is not a record of the type was skipped.
			 */
			$url = apply_filters( 'storesuite_dashboard_edit_redirect', $url, 'bulk_status_change', 'order', $order_ids );
		}

		wp_safe_redirect( $url );
		exit;
	}
}

