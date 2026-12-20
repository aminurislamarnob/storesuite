<?php

namespace PluginizeLab\StoreSuite\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product bulk edit service class.
 */
class ProductBulkEdit {
	/**
	 * WooCommerce bulk-edit request fields offered by the dashboard popup.
	 */
	const WC_BULK_FIELDS = array(
		'woocommerce_bulk_edit',
		'woocommerce_quick_edit_nonce',
		'change_regular_price',
		'_regular_price',
		'change_sale_price',
		'_sale_price',
		'change_cogs_value',
		'_cogs_value',
		'_tax_status',
		'_tax_class',
		'change_weight',
		'_weight',
		'change_dimensions',
		'_length',
		'_width',
		'_height',
		'_shipping_class',
		'_visibility',
		'_featured',
		'_stock_status',
		'_manage_stock',
		'change_stock',
		'_stock',
		'_backorders',
		'_sold_individually',
	);

	const EXTENSION_SECTIONS        = array( 'start', 'end' );
	const EXTENSION_FIELDS_INPUT    = 'storesuite_bulk_fields';
	const EXTENSION_SIGNATURE_INPUT = 'storesuite_bulk_signature';
	const EXTENSION_NONCE_PREFIX    = 'storesuite_bulk_fields_';

	/**
	 * Render WooCommerce extension controls and sign their submitted field names.
	 *
	 * @param string $section Start or end of the WooCommerce field group.
	 */
	public static function render_extension_fields( $section ) {
		if ( ! in_array( $section, self::EXTENSION_SECTIONS, true ) ) {
			return;
		}
		ob_start();
		if ( 'start' === $section ) {
			do_action( 'woocommerce_product_bulk_edit_start' );
		} else {
			do_action( 'woocommerce_product_bulk_edit_end' );
		}
		$html = ob_get_clean();
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup rendered by WooCommerce extension callbacks.

		$tags  = new \WP_HTML_Tag_Processor( $html );
		$names = array();
		while ( $tags->next_tag() ) {
			if ( ! in_array( $tags->get_tag(), array( 'INPUT', 'SELECT', 'TEXTAREA' ), true ) ) {
				continue;
			}
			$name = $tags->get_attribute( 'name' );
			if ( is_string( $name ) && preg_match( '/^([a-zA-Z0-9_-]+)(?:\[[^\]]*\])*$/D', $name, $matches ) ) {
				$names[] = $matches[1];
			}
		}
		if ( $names ) {
			$list = implode( ',', array_unique( $names ) );
			printf(
				'<input type="hidden" name="%1$s[%2$s]" value="%3$s"><input type="hidden" name="%4$s[%2$s]" value="%5$s">',
				esc_attr( self::EXTENSION_FIELDS_INPUT ),
				esc_attr( $section ),
				esc_attr( $list ),
				esc_attr( self::EXTENSION_SIGNATURE_INPUT ),
				esc_attr( wp_create_nonce( self::EXTENSION_NONCE_PREFIX . $list ) )
			);
		}
	}

	/**
	 * The constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_storesuite_bulk_edit_products', array( $this, 'handle_bulk_edit_products_ajax' ) );
		add_action( 'wp_ajax_storesuite_bulk_trash_products', array( $this, 'handle_bulk_trash_products_ajax' ) );
	}

	/**
	 * AJAX: bulk edit products from the dashboard modal (core bulk_edit_posts + WooCommerce bulk meta).
	 *
	 * @return void
	 */
	public function handle_bulk_edit_products_ajax() {
		storesuite_ajax_require( 'products', 'edit' );
		check_ajax_referer( 'storesuite_bulk_edit_products', 'security' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- bulk_edit_posts / WC sanitize internally.
		$post_data = wp_unslash( $_POST );

		$result = $this->run_product_bulk_edit( $post_data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		$response = array(
			'message' => $this->format_bulk_edit_result_message( $result ),
			'updated' => count( $result['updated'] ),
			'skipped' => count( $result['skipped'] ),
			'locked'  => count( $result['locked'] ),
		);

		/** This filter is documented in includes/Product/ProductInlineEdit.php */
		wp_send_json_success( apply_filters( 'storesuite_dashboard_edit_response', $response, 'bulk_edit', 'product', $result['updated'] ) );
	}

	/**
	 * AJAX: bulk move products to trash from list actions.
	 *
	 * @return void
	 */
	public function handle_bulk_trash_products_ajax() {
		storesuite_ajax_require( 'products', 'delete' );
		check_ajax_referer( 'storesuite_bulk_trash_products', 'security' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array sanitized below.
		$product_ids = isset( $_POST['product_ids'] ) ? (array) wp_unslash( $_POST['product_ids'] ) : array();
		$product_ids = array_map( 'absint', $product_ids );
		$product_ids = array_values( array_unique( array_filter( $product_ids ) ) );

		if ( empty( $product_ids ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'No products selected.', 'storesuite' ),
				),
				400
			);
		}

		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}

		$trashed = 0;
		$locked  = 0;

		foreach ( $product_ids as $post_id ) {
			if ( 'product' !== get_post_type( $post_id ) ) {
				continue;
			}

			if ( ! current_user_can( 'delete_post', $post_id ) ) {
				continue;
			}

			if ( wp_check_post_lock( $post_id ) ) {
				++$locked;
				continue;
			}

			if ( wp_trash_post( $post_id ) ) {
				++$trashed;
				/** This action is documented in includes/Product/ProductController.php */
				do_action( 'storesuite_product_deleted', $post_id );
			}
		}

		wp_send_json_success(
			array(
				'message' => $this->format_bulk_trash_result_message( $trashed, $locked ),
				'trashed' => $trashed,
				'locked'  => $locked,
			)
		);
	}

	/**
	 * Run bulk_edit_posts() for product post data.
	 *
	 * @param array<string, mixed> $post_data Unslashed POST-shaped array (must include post[], post_type, etc.).
	 * @return array<string, int[]>|\WP_Error Result array from bulk_edit_posts or error.
	 */
	private function run_product_bulk_edit( array $post_data ) {
		if ( empty( $post_data['post'] ) || ! is_array( $post_data['post'] ) ) {
			return new \WP_Error(
				'storesuite_bulk_no_posts',
				__( 'No products selected.', 'storesuite' )
			);
		}

		$requested_ids = array_values( array_unique( array_filter( array_map( 'absint', $post_data['post'] ) ) ) );
		if ( empty( $requested_ids ) ) {
			return new \WP_Error(
				'storesuite_bulk_no_posts',
				__( 'No products selected.', 'storesuite' )
			);
		}

		$raw_status = isset( $post_data['_status'] ) && is_scalar( $post_data['_status'] )
			? trim( (string) $post_data['_status'] )
			: '-1';

		if ( '' === $raw_status || '-1' === $raw_status ) {
			$status = '-1';
		} elseif ( ProductManager::is_allowed_status( $raw_status ) ) {
			$status = $raw_status;
		} else {
			return new \WP_Error(
				'storesuite_invalid_product_status',
				__( 'Invalid product status.', 'storesuite' )
			);
		}

		$product_ids = array();
		$non_product = array();
		foreach ( $requested_ids as $candidate_id ) {
			if ( 'product' === get_post_type( $candidate_id ) ) {
				$product_ids[] = $candidate_id;
			} else {
				$non_product[] = $candidate_id;
			}
		}

		if ( empty( $product_ids ) ) {
			return array(
				'updated' => array(),
				'skipped' => $non_product,
				'locked'  => array(),
			);
		}

		require_once ABSPATH . 'wp-admin/includes/post.php';

		if ( ! class_exists( 'WC_Admin_Post_Types', false ) ) {
			require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-post-types.php';
		}

		$core_bulk_data = array(
			'post_type' => 'product',
			'post'      => $product_ids,
			'_status'   => $status,
		);

		foreach ( array(
			'comment_status' => 'comments',
			'ping_status' => 'trackbacks',
		) as $discussion_field => $support ) {
			if ( post_type_supports( 'product', $support ) && isset( $post_data[ $discussion_field ] ) && is_scalar( $post_data[ $discussion_field ] ) ) {
				$value = (string) $post_data[ $discussion_field ];
				if ( in_array( $value, array( 'open', 'closed' ), true ) ) {
					$core_bulk_data[ $discussion_field ] = $value;
				}
			}
		}

		$scoped_request = array(
			'action' => 'storesuite_bulk_edit_products',
		);
		$hidden = array();
		if ( ! wc_tax_enabled() ) {
			$hidden = array( '_tax_status', '_tax_class' );
		}
		if ( ! wc_product_weight_enabled() ) {
			$hidden = array_merge( $hidden, array( 'change_weight', '_weight' ) );
		}
		if ( ! wc_product_dimensions_enabled() ) {
			$hidden = array_merge( $hidden, array( 'change_dimensions', '_length', '_width', '_height' ) );
		}
		if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
			$hidden = array_merge( $hidden, array( '_manage_stock', 'change_stock', '_stock', '_backorders' ) );
		}
		if ( ! wc_get_container()->get( \Automattic\WooCommerce\Internal\CostOfGoodsSold\CostOfGoodsSoldController::class )->feature_is_enabled() ) {
			$hidden = array_merge( $hidden, array( 'change_cogs_value', '_cogs_value' ) );
		}

		foreach ( self::EXTENSION_SECTIONS as $section ) {
			$list      = $post_data[ self::EXTENSION_FIELDS_INPUT ][ $section ] ?? '';
			$signature = $post_data[ self::EXTENSION_SIGNATURE_INPUT ][ $section ] ?? '';
			if ( is_string( $list ) && is_string( $signature ) && wp_verify_nonce( $signature, self::EXTENSION_NONCE_PREFIX . $list ) ) {
				foreach ( explode( ',', $list ) as $name ) {
					if ( isset( $post_data[ $name ] ) && 'action' !== $name ) {
						$scoped_request[ $name ] = wp_slash( $post_data[ $name ] );
					}
				}
			}
		}
		foreach ( self::WC_BULK_FIELDS as $field ) {
			$scoped_request[ $field ] = ! in_array( $field, $hidden, true ) && isset( $post_data[ $field ] ) && is_scalar( $post_data[ $field ] )
				? wp_slash( (string) $post_data[ $field ] )
				: '';
		}

		$written_ids = $this->writable_ids( $product_ids );
		if ( $written_ids ) {
			/** This action is documented in includes/Product/ProductInlineEdit.php */
			do_action( 'storesuite_before_dashboard_edit', 'bulk_edit', 'product', $written_ids );
		}

		$previous_post    = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$previous_request = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_POST            = $scoped_request;
		$_REQUEST         = $scoped_request;

		try {
			$done = bulk_edit_posts( $core_bulk_data );
		} finally {
			$_POST    = $previous_post;
			$_REQUEST = $previous_request;

			// Also after an error in the middle, as the products before it are written.
			if ( $written_ids ) {
				/** This action is documented in includes/Product/ProductInlineEdit.php */
				do_action( 'storesuite_after_dashboard_edit', 'bulk_edit', 'product', $written_ids );
			}
		}

		if ( ! is_array( $done ) ) {
			return new \WP_Error(
				'storesuite_bulk_failed',
				__( 'Bulk update could not be completed.', 'storesuite' )
			);
		}

		$done['skipped'] = array_merge( $done['skipped'] ?? array(), $non_product );

		return $done;
	}

	/**
	 * The products bulk_edit_posts() will write: it skips those the user may
	 * not edit and those somebody else is editing.
	 *
	 * @param int[] $product_ids Product IDs.
	 * @return int[]
	 */
	private function writable_ids( array $product_ids ) {
		return array_values(
			array_filter(
				$product_ids,
				static function ( $product_id ) {
					return current_user_can( 'edit_post', $product_id ) && ! wp_check_post_lock( $product_id );
				}
			)
		);
	}

	/**
	 * Human-readable summary for bulk edit counts (matches products list notice copy).
	 *
	 * @param array<string, int[]> $done Return value from bulk_edit_posts().
	 * @return string
	 */
	private function format_bulk_edit_result_message( array $done ) {
		$updated = isset( $done['updated'] ) ? count( $done['updated'] ) : 0;
		$skipped = isset( $done['skipped'] ) ? count( $done['skipped'] ) : 0;
		$locked  = isset( $done['locked'] ) ? count( $done['locked'] ) : 0;

		$parts = array();

		if ( $updated > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of products updated */
				_n( '%d product updated.', '%d products updated.', $updated, 'storesuite' ),
				$updated
			);
		}
		if ( $skipped > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of products skipped */
				_n(
					'%d product was not updated (permission or invalid data).',
					'%d products were not updated (permission or invalid data).',
					$skipped,
					'storesuite'
				),
				$skipped
			);
		}
		if ( $locked > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of products locked by another user */
				_n(
					'%d product not updated, currently being edited by another user.',
					'%d products not updated, currently being edited by another user.',
					$locked,
					'storesuite'
				),
				$locked
			);
		}

		if ( empty( $parts ) ) {
			return __( 'No changes were applied.', 'storesuite' );
		}

		return implode( "\n", $parts );
	}

	/**
	 * Human-readable summary for bulk trash counts.
	 *
	 * @param int $trashed Number of products moved to trash.
	 * @param int $locked  Number of products skipped due to lock.
	 * @return string
	 */
	private function format_bulk_trash_result_message( $trashed, $locked ) {
		$parts = array();

		if ( $trashed > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of products moved to trash */
				_n( '%d product moved to trash.', '%d products moved to trash.', $trashed, 'storesuite' ),
				$trashed
			);
		}

		if ( $locked > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of products not trashed because another user holds the edit lock */
				_n(
					'%d product was not moved to trash (another user is editing it).',
					'%d products were not moved to trash (another user is editing them).',
					$locked,
					'storesuite'
				),
				$locked
			);
		}

		if ( empty( $parts ) ) {
			return __( 'No changes were applied.', 'storesuite' );
		}

		return implode( "\n", $parts );
	}
}
