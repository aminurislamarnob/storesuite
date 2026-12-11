<?php
/**
 * Restrict staff CSV imports to their own uploads and new parent products.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

defined( 'ABSPATH' ) || exit;

class StaffProductImport {

	const SKIPPED_VARIATION = 'storesuite_import_parent_requires_edit';

	/** @var string Transient key for the uploaded file and user. */
	private $key;

	/** @var array<int,bool> Products created by prior batches of this file. */
	private $new_products;

	/**
	 * Open the current user's import session.
	 *
	 * @param string $file Uploaded CSV path.
	 * @throws \RuntimeException If there is no session for the file.
	 */
	public function __construct( $file ) {
		$this->key          = self::key( $file );
		$this->new_products = get_transient( $this->key );
		if ( ! is_array( $this->new_products ) ) {
			throw new \RuntimeException( esc_html__( 'Upload a CSV file to start a product import.', 'storesuite' ) );
		}
	}

	/**
	 * Record a file that was just uploaded through the import wizard.
	 *
	 * @param string $file Uploaded CSV path.
	 * @return bool
	 */
	public static function track_upload( $file ) {
		return set_transient( self::key( $file ), array(), DAY_IN_SECONDS );
	}

	/**
	 * Whether a file belongs to the current user's import session.
	 *
	 * @param mixed $file Request file path.
	 * @return bool
	 */
	public static function has_upload( $file ) {
		return is_string( $file ) && '' !== $file && is_array( get_transient( self::key( $file ) ) );
	}

	/**
	 * Bind imports to the user ID and the exact uploaded path.
	 *
	 * @param string $file Uploaded CSV path.
	 * @return string
	 */
	private static function key( $file ) {
		return 'storesuite_staff_import_' . hash( 'sha256', get_current_user_id() . '|' . wp_normalize_path( $file ) );
	}

	/**
	 * Record a new product while this import runs, including placeholders.
	 *
	 * @param int $id Product ID.
	 * @return void
	 */
	public function track_product( $id ) {
		$this->new_products[ $id ] = true;
	}

	/**
	 * Require Products edit for a variation whose parent predates the upload.
	 *
	 * @param \WC_Product|\WP_Error $product Candidate product.
	 * @param array                 $data    Parsed CSV row.
	 * @return \WC_Product|\WP_Error
	 */
	public function check_parent( $product, array $data ) {
		if ( ! $product instanceof \WC_Product_Variation ) {
			return $product;
		}

		$parent_id = (int) ( $data['parent_id'] ?? $product->get_parent_id() );
		if ( $parent_id && ! isset( $this->new_products[ $parent_id ] ) && wc_get_product( $parent_id ) ) {
			return new \WP_Error( self::SKIPPED_VARIATION, __( 'Adding a variation to an existing product requires Products edit.', 'storesuite' ) );
		}

		return $product;
	}

	/**
	 * Run a batch with scoped parent checks and remember new products.
	 *
	 * @param string $file   Uploaded CSV path.
	 * @param array  $params WooCommerce importer arguments.
	 * @return array
	 */
	public function run( $file, array $params ) {
		add_action( 'woocommerce_new_product', array( $this, 'track_product' ) );
		$can_edit = storesuite_current_user_can( 'products', 'edit' );
		if ( ! $can_edit ) {
			add_filter( 'woocommerce_product_import_get_product_object', array( $this, 'check_parent' ), PHP_INT_MAX, 2 );
		}

		try {
			$importer = ProductImportWizard::get_importer( $file, $params );
			$results  = $importer->import();
		} finally {
			remove_action( 'woocommerce_new_product', array( $this, 'track_product' ) );
			remove_filter( 'woocommerce_product_import_get_product_object', array( $this, 'check_parent' ), PHP_INT_MAX );
			set_transient( $this->key, $this->new_products, DAY_IN_SECONDS );
		}

		foreach ( $results['failed'] as $key => $error ) {
			if ( self::SKIPPED_VARIATION === $error->get_error_code() ) {
				$results['skipped'][] = $error;
				unset( $results['failed'][ $key ] );
			}
		}

		return array( $importer, $results );
	}

	/**
	 * Remove placeholders and mapping metadata created by this file.
	 *
	 * @return void
	 */
	public function finish() {
		foreach ( array_keys( $this->new_products ) as $id ) {
			if ( 'importing' === get_post_status( $id ) ) {
				wp_delete_post( $id, true );
			} else {
				delete_post_meta( $id, '_original_id' );
			}
		}

		delete_transient( $this->key );
	}
}
