<?php

namespace PluginizeLab\StoreSuite\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PluginizeLab\StoreSuite\Order\OrderPermissions;
use WC_Order;

/**
 * Surfaces third-party PDF-invoice / packing-slip document actions inside the
 * StoreSuite frontend order list and order details pages.
 *
 * Supported plugins (detected dynamically, whichever are active):
 * - WooCommerce PDF Invoices & Packing Slips (WPO).
 * - WebToffee Print Invoices, Packing Slips, Delivery Notes & Shipping Labels.
 *
 * The class is fully self-contained: the order templates only expose generic
 * StoreSuite extension hooks, and this integration injects the document links.
 */
class PdfInvoicesIntegration {

	/**
	 * Constructor. Bails unless at least one supported plugin is active.
	 */
	public function __construct() {
		if ( ! $this->is_wpo_active() && ! $this->is_webtoffee_active() ) {
			return;
		}

		add_action( 'storesuite_order_list_row_actions', array( $this, 'render_list_row_actions' ) );
		// Priority 5 so the Documents card appears above notes / customer-history (default 10).
		add_action( 'storesuite_after_order_details_action', array( $this, 'render_order_details_documents' ), 5 );
		// Priority 5 so the Documents card sits above later cards on the edit order form, as on the details page.
		add_action( 'storesuite_after_order_form_submit', array( $this, 'render_order_form_documents' ), 5 );

		// Staff who may view an order download its documents through each plugin's own check.
		add_filter( 'wpo_wcpdf_check_privs', array( $this, 'allow_wpo_document' ), 10, 2 );
		add_filter( 'wf_pklist_alter_admin_print_role_access', array( $this, 'allow_webtoffee_print' ) );
		add_action( 'wt_print_doc', array( $this, 'guard_webtoffee_invoice' ), 0, 2 );
	}

	/**
	 * Let WooCommerce PDF Invoices & Packing Slips serve a document to staff
	 * who may view every order in the request.
	 *
	 * The plugin serves documents to users who may edit others' orders, and to
	 * customers for their own orders. This filter runs at the end of its
	 * document request only, so its own rules for editing document numbers and
	 * dates are untouched. The plugin's nonce is checked again here, as its
	 * link-access setting can leave it unchecked.
	 *
	 * @param bool  $allowed   Whether the plugin allows the request.
	 * @param int[] $order_ids Requested order IDs.
	 * @return bool
	 */
	public function allow_wpo_document( $allowed, $order_ids ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only restrict this request; the provider verifies its credentials.
		$type = '';
		if ( ! empty( $_REQUEST['document_type'] ) && is_string( $_REQUEST['document_type'] ) ) {
			$type = sanitize_key( wp_unslash( $_REQUEST['document_type'] ) );
		} elseif ( isset( $_REQUEST['template_type'] ) && is_string( $_REQUEST['template_type'] ) ) {
			$type = sanitize_key( wp_unslash( $_REQUEST['template_type'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( OrderPermissions::is_staff() && 'invoice' === $type && ! $this->can_access_invoices( (array) $order_ids, array( $this, 'wpo_invoice_exists' ) ) ) {
			return false;
		}

		if ( $allowed || ! is_user_logged_in() ) {
			return (bool) $allowed;
		}

		// The plugin takes its nonce from `access_key`, or `_wpnonce` on bulk links.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below.
		$key = '';
		foreach ( array( 'access_key', '_wpnonce' ) as $field ) {
			if ( ! empty( $_REQUEST[ $field ] ) ) {
				$key = sanitize_text_field( wp_unslash( $_REQUEST[ $field ] ) );
				break;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! wp_verify_nonce( $key, $this->get_wpo_nonce_action( $type, (array) $order_ids ) ) ) {
			return false;
		}

		return $this->current_user_can_view_orders( (array) $order_ids );
	}

	/**
	 * The nonce action of the WPO document link in this request.
	 *
	 * Version 6 binds each link's nonce to its document type, orders, output
	 * and context; earlier versions use one action for every link.
	 *
	 * @param string $type      Requested document type.
	 * @param int[]  $order_ids Order IDs the plugin passed to its filter.
	 * @return string
	 */
	protected function get_wpo_nonce_action( string $type, array $order_ids ): string {
		$endpoint = function_exists( 'WPO_WCPDF' ) ? WPO_WCPDF()->endpoint : null;
		if ( ! is_object( $endpoint ) || ! method_exists( $endpoint, 'get_document_nonce_action' ) ) {
			return 'generate_wpo_wcpdf';
		}

		// Read the link's own values: the plugin may reorder the IDs before its filter runs.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Builds the action the nonce is verified against.
		if ( isset( $_REQUEST['order_ids'] ) && is_string( $_REQUEST['order_ids'] ) ) {
			$order_ids = array_map( 'absint', explode( 'x', sanitize_text_field( wp_unslash( $_REQUEST['order_ids'] ) ) ) );
		}
		$output  = isset( $_REQUEST['output'] ) && is_string( $_REQUEST['output'] ) ? sanitize_key( wp_unslash( $_REQUEST['output'] ) ) : '';
		$context = '';
		if ( isset( $_REQUEST['my-account'] ) ) {
			$context = 'my-account';
		} elseif ( isset( $_REQUEST['shortcode'] ) ) {
			$context = 'shortcode';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $endpoint->get_document_nonce_action( $type, $order_ids, '' === $output ? 'pdf' : $output, $context );
	}

	/**
	 * Let WebToffee print a document for staff who may view every order in the
	 * request.
	 *
	 * The plugin prints from its admin link for users holding one of these
	 * capabilities (store owners by default); anyone else must own the order.
	 * The same list guards the plugin's settings, so the Orders view
	 * capability joins it only while the plugin handles a print request (on
	 * `init`) carrying the plugin's own valid nonce.
	 *
	 * @param mixed $capabilities Capabilities that may print any order.
	 * @return mixed
	 */
	public function allow_webtoffee_print( $capabilities ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! is_array( $capabilities ) || ! doing_action( 'init' ) || ! isset( $_REQUEST['print_packinglist'], $_REQUEST['post'], $_REQUEST['_wpnonce'] ) ) {
			return $capabilities;
		}

		$nonce     = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
		$order_ids = explode( ',', sanitize_text_field( wp_unslash( $_REQUEST['post'] ) ) );
		$action    = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! wp_verify_nonce( $nonce, $this->get_webtoffee_nonce_action() ) || ! $this->current_user_can_view_orders( $order_ids ) ) {
			return $capabilities;
		}

		if ( $this->is_webtoffee_invoice_action( $action ) && ! $this->can_access_invoices( $order_ids, array( $this, 'webtoffee_invoice_exists' ) ) ) {
			return $capabilities;
		}

		$capabilities[] = storesuite_permission_cap( 'orders', 'view' );

		return $capabilities;
	}

	/**
	 * Keep WebToffee from initializing invoices on any authorized print link
	 * before its print renderer runs.
	 *
	 * @param array  $order_ids Orders selected by WebToffee.
	 * @param string $action    Authorized print action.
	 * @return void
	 */
	public function guard_webtoffee_invoice( $order_ids, $action ) {
		if ( OrderPermissions::is_staff() && $this->is_webtoffee_invoice_action( $action ) && ! $this->can_access_invoices( (array) $order_ids, array( $this, 'webtoffee_invoice_exists' ) ) ) {
			wp_die( esc_html__( 'You need permission to edit orders to generate an invoice.', 'storesuite' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Whether a WebToffee action renders an invoice or gives the order one.
	 *
	 * A dispatch label carries the invoice number, so WebToffee numbers the
	 * order's invoice when it prints one while its invoice module is on.
	 *
	 * @param string $action Action name.
	 * @return bool
	 */
	private function is_webtoffee_invoice_action( $action ) {
		if ( in_array( $action, array( 'print_invoice', 'download_invoice', 'preview_invoice', 'print_ublinvoice', 'download_ublinvoice' ), true ) ) {
			return true;
		}

		return in_array( $action, array( 'print_dispatchlabel', 'download_dispatchlabel', 'preview_dispatchlabel' ), true ) && $this->is_webtoffee_invoice_module_active();
	}

	/**
	 * Whether WebToffee's invoice module is on.
	 *
	 * @return bool
	 */
	protected function is_webtoffee_invoice_module_active(): bool {
		return is_callable( array( 'Wf_Woocommerce_Packing_List_Public', 'module_exists' ) )
			&& \Wf_Woocommerce_Packing_List_Public::module_exists( 'invoice' );
	}

	/**
	 * A request may initialize each invoice only with Orders edit.
	 *
	 * @param array    $order_ids Order IDs.
	 * @param callable $exists    Read-only provider check.
	 * @return bool
	 */
	private function can_access_invoices( array $order_ids, $exists ) {
		if ( ! $order_ids ) {
			return false;
		}
		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( absint( $order_id ) );
			if ( ! $order instanceof WC_Order || ( ! storesuite_current_user_can( 'orders', 'edit', $order->get_id() ) && ! call_user_func( $exists, $order ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Read a WPO invoice without initializing it.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	protected function wpo_invoice_exists( WC_Order $order ): bool {
		$invoice = function_exists( 'wcpdf_get_document' ) ? wcpdf_get_document( 'invoice', $order, false ) : false;
		return $invoice && is_callable( array( $invoice, 'exists' ) ) && $invoice->exists();
	}

	/**
	 * WebToffee writes the invoice number when it initializes an invoice.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	protected function webtoffee_invoice_exists( WC_Order $order ): bool {
		$number = is_callable( array( 'Wt_Pklist_Common', 'get_order_meta' ) )
			? \Wt_Pklist_Common::get_order_meta( $order, 'wf_invoice_number', true )
			: $order->get_meta( 'wf_invoice_number' );
		return ! empty( $number );
	}

	/**
	 * The nonce action of WebToffee's print links.
	 *
	 * @return string
	 */
	protected function get_webtoffee_nonce_action(): string {
		return defined( 'WF_PKLIST_PLUGIN_NAME' ) ? (string) WF_PKLIST_PLUGIN_NAME : 'print-invoices-packing-slip-labels-for-woocommerce';
	}

	/**
	 * Whether the current user may view every order (or refund's order) listed.
	 *
	 * @param array $order_ids Order IDs.
	 * @return bool
	 */
	protected function current_user_can_view_orders( array $order_ids ): bool {
		$order_ids = array_filter( array_map( 'absint', $order_ids ) );
		if ( empty( $order_ids ) ) {
			return false;
		}

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order_Refund ) {
				$order = wc_get_order( $order->get_parent_id() );
			}

			if ( ! $order instanceof WC_Order || ! storesuite_current_user_can( 'orders', 'view', $order->get_id() ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Render the "Documents" card on the edit order form.
	 *
	 * The same hook fires on the add order form, where the order is still an
	 * unsaved draft with nothing to print.
	 *
	 * @param WC_Order $order Current order.
	 */
	public function render_order_form_documents( $order ) {
		if ( ! $order instanceof WC_Order || 'auto-draft' === $order->get_status() ) {
			return;
		}

		$this->render_order_details_documents( $order );
	}

	/**
	 * Whether WooCommerce PDF Invoices & Packing Slips (WPO) is active.
	 *
	 * @return bool
	 */
	protected function is_wpo_active(): bool {
		return function_exists( 'WPO_WCPDF' );
	}

	/**
	 * Whether WebToffee Print Invoices, Packing Slips etc. is active.
	 *
	 * @return bool
	 */
	protected function is_webtoffee_active(): bool {
		return class_exists( 'Wf_Woocommerce_Packing_List_Admin' );
	}

	/**
	 * Build the SVG icon markup for a document action.
	 *
	 * References a symbol from the shared dashboard sprite (templates/dashboard-icons.php),
	 * which is emitted once per dashboard page.
	 *
	 * @param string $icon Icon name: 'print' or 'download'.
	 *
	 * @return string SVG markup, or an empty string for an unknown icon.
	 */
	protected function get_document_icon( string $icon ): string {
		$symbols = array(
			'print'    => 'storesuite-icon-printer',
			'download' => 'storesuite-icon-cloud-download',
		);

		if ( ! isset( $symbols[ $icon ] ) ) {
			return '';
		}

		return sprintf(
			'<svg width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false"><use href="#%s"></use></svg>',
			esc_attr( $symbols[ $icon ] )
		);
	}

	/**
	 * Render document links inside the order list row-actions dropdown.
	 *
	 * @param WC_Order $order Current order.
	 */
	public function render_list_row_actions( $order ) {
		if ( ! $order instanceof WC_Order || ! storesuite_current_user_can( 'orders', 'view' ) ) {
			return;
		}

		// Trashed orders have no printable documents.
		if ( 'trash' === $order->get_status() ) {
			return;
		}

		$documents = $this->get_documents_for_order( $order, 'list_page' );

		foreach ( $documents as $document ) {
			if ( empty( $document['url'] ) ) {
				continue;
			}
			?>
			<li>
				<?php // The icon and label must not be separated by whitespace: `.dropdown-link` is a block, so a text node between them renders as a leading space and offsets the label. ?>
				<a href="<?php echo esc_url( $document['url'] ); ?>" class="dropdown-link<?php echo empty( $document['print'] ) ? '' : ' storesuite-print-document'; ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->get_document_icon( $document['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_document_icon(). ?><?php echo esc_html( $document['label'] ); ?></a>
			</li>
			<?php
		}
	}

	/**
	 * Render a "Documents" card in the order details sidebar.
	 *
	 * @param WC_Order $order Current order.
	 */
	public function render_order_details_documents( $order ) {
		if ( ! $order instanceof WC_Order || ! storesuite_current_user_can( 'orders', 'view' ) ) {
			return;
		}

		$documents = array_filter(
			$this->get_documents_for_order( $order, 'detail_page' ),
			static function ( $document ) {
				return ! empty( $document['url'] );
			}
		);

		if ( empty( $documents ) ) {
			return;
		}
		?>
		<div class="storesuite-card storesuite-order-documents">
			<div class="card-title-with-link">
				<h3 class="storesuite-card-title"><?php esc_html_e( 'Documents', 'storesuite' ); ?></h3>
			</div>
			<div class="storesuite-card-content">
				<div class="storesuite-order-documents-list">
					<?php
					foreach ( $documents as $document ) :
						$classes = 'my-storesuite-button my-storesuite-button-light';

						if ( ! empty( $document['half'] ) ) {
							$classes .= ' storesuite-document-half';
						}

						if ( ! empty( $document['print'] ) ) {
							$classes .= ' storesuite-print-document';
						}
						?>
						<a href="<?php echo esc_url( $document['url'] ); ?>" class="<?php echo esc_attr( $classes ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo $this->get_document_icon( $document['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_document_icon(). ?>
							<?php echo esc_html( $document['label'] ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Build a normalized list of documents for an order, merged from every
	 * active supported plugin.
	 *
	 * @param WC_Order $order   The order.
	 * @param string   $context Rendering context: 'list_page' or 'detail_page'.
	 *
	 * @return array<int, array{label:string, url:string, exists:bool, print:bool, icon:string, half:bool}>
	 */
	public function get_documents_for_order( WC_Order $order, string $context ): array {
		$documents = array();

		if ( $this->is_wpo_active() ) {
			$documents = array_merge( $documents, $this->get_wpo_documents( $order ) );
		}

		if ( $this->is_webtoffee_active() ) {
			$documents = array_merge( $documents, $this->get_webtoffee_documents( $order, $context ) );
		}

		return $documents;
	}

	/**
	 * Collect WooCommerce PDF Invoices & Packing Slips (WPO) documents.
	 *
	 * Mirrors the admin order-actions logic in the plugin's includes/Admin.php.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array<int, array{label:string, url:string, exists:bool, print:bool, icon:string, half:bool}>
	 */
	protected function get_wpo_documents( WC_Order $order ): array {
		$items = array();

		if ( ! function_exists( 'wcpdf_get_document' ) ) {
			return $items;
		}

		$documents = WPO_WCPDF()->documents->get_documents( 'enabled', 'any' );

		foreach ( $documents as $document ) {
			$type = $document->get_type();
			$doc  = wcpdf_get_document( $type, $order, false );

			if ( ! $doc || ! $doc->is_enabled( 'pdf' ) ) {
				continue;
			}

			if ( 'invoice' === $type && ! storesuite_current_user_can( 'orders', 'edit', $order->get_id() ) && ! $this->wpo_invoice_exists( $order ) ) {
				continue;
			}

			$items[] = array(
				'label'  => $doc->get_title(),
				'url'    => WPO_WCPDF()->endpoint->get_document_link( $order, $type ),
				'exists' => is_callable( array( $doc, 'exists' ) ) ? $doc->exists() : false,
				// WPO streams a PDF, which the browser renders in the new tab.
				'print'  => false,
				'icon'   => 'download',
				// WPO exposes few documents with short labels, so they pair up two per row.
				'half'   => true,
			);
		}

		return $items;
	}

	/**
	 * Collect WebToffee Print Invoices / Packing Slips documents.
	 *
	 * Reuses the plugin's own `wt_print_actions` button filter so every document
	 * the plugin exposes (invoice, packing slip, delivery note, shipping label,
	 * dispatch label, UBL invoice, …) is included. Each filtered entry describes
	 * an action rather than a link, so URLs are built with the plugin's own
	 * `get_print_url()` helper.
	 *
	 * @param WC_Order $order   The order.
	 * @param string   $context Rendering context: 'list_page' or 'detail_page'.
	 *
	 * @return array<int, array{label:string, url:string, exists:bool, print:bool, icon:string, half:bool}>
	 */
	protected function get_webtoffee_documents( WC_Order $order, string $context ): array {
		$items = array();

		if ( ! is_callable( array( 'Wf_Woocommerce_Packing_List_Admin', 'get_print_url' ) ) ) {
			return $items;
		}

		$order_id = $order->get_id();
		$buttons  = apply_filters( 'wt_print_actions', array(), $order, $order_id, $context );

		if ( empty( $buttons ) || ! is_array( $buttons ) ) {
			return $items;
		}

		foreach ( $buttons as $button ) {
			if ( ! is_array( $button ) ) {
				continue;
			}

			// Aggregate / dropdown buttons carry their real actions in `items`,
			// with short child labels ("Print", "Download") that only make sense
			// prefixed by the parent label ("Invoice").
			if ( ! empty( $button['items'] ) && is_array( $button['items'] ) ) {
				$parent_label = isset( $button['label'] ) ? (string) $button['label'] : '';
				$exists       = ! empty( $button['exist'] );

				foreach ( $button['items'] as $child ) {
					$item = $this->build_webtoffee_document( $child, $order_id, $parent_label, $exists );

					if ( $item ) {
						$items[] = $item;
					}
				}

				continue;
			}

			$item = $this->build_webtoffee_document( $button, $order_id, '', ! empty( $button['exist'] ) );

			if ( $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Build a normalized document entry from a single WebToffee button.
	 *
	 * @param mixed  $button       Button args, keyed by `action` and `label`.
	 * @param int    $order_id     Order ID the document belongs to.
	 * @param string $parent_label Aggregate button label, prefixed onto the child label.
	 * @param bool   $exists       Whether the document has already been generated.
	 *
	 * @return array{label:string, url:string, exists:bool, print:bool, icon:string, half:bool}|null Null when the button is not a usable link.
	 */
	protected function build_webtoffee_document( $button, int $order_id, string $parent_label, bool $exists ) {
		if ( ! is_array( $button ) || empty( $button['action'] ) ) {
			return null;
		}

		$action = (string) $button['action'];
		if ( $this->is_webtoffee_invoice_action( $action ) && ! $this->can_access_invoices( array( $order_id ), array( $this, 'webtoffee_invoice_exists' ) ) ) {
			return null;
		}

		$label = isset( $button['label'] ) ? (string) $button['label'] : '';

		if ( '' === $label ) {
			$label = isset( $button['tooltip'] ) ? (string) $button['tooltip'] : __( 'Document', 'storesuite' );
		}

		if ( '' !== $parent_label ) {
			/* translators: 1: document name, e.g. "Invoice". 2: action, e.g. "Download". */
			$label = sprintf( __( '%1$s: %2$s', 'storesuite' ), $parent_label, $label );
		}

		$url = \Wf_Woocommerce_Packing_List_Admin::get_print_url( $order_id, $action );

		if ( empty( $url ) ) {
			return null;
		}

		// `print_*` actions return printable HTML rather than a PDF stream; the
		// frontend script prints them instead of navigating to them.
		$is_print = 0 === strpos( $action, 'print_' );

		return array(
			'label'  => wp_strip_all_tags( $label ),
			'url'    => $url,
			'exists' => $exists,
			'print'  => $is_print,
			'icon'   => $is_print ? 'print' : 'download',
			// WebToffee labels ("Download Packing slip") are too long to pair up.
			'half'   => false,
		);
	}
}
