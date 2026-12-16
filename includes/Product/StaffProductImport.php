<?php
/**
 * Restrict staff CSV imports to their own uploads, new parent products and
 * the tags, attributes and attribute values they may create.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

defined( 'ABSPATH' ) || exit;

class StaffProductImport {

	const SKIPPED_VARIATION = 'storesuite_import_parent_requires_edit';

	const VALUES_LEFT_OUT = 'storesuite_import_values_left_out';

	/** @var string Transient key for the uploaded file and user. */
	private $key;

	/** @var array<int,bool> Products created by prior batches of this file. */
	private $new_products;

	/** @var array{tags:bool,attributes:bool} Whether the user may create tags and attributes. */
	private $can_create = array(
		'tags'       => true,
		'attributes' => true,
	);

	/** @var array<int,array{row:string,items:string[]}> Values left out, by row. */
	private $left_out = array();

	/** @var string|null Row being imported; null while rows are being read. */
	private $row;

	/** @var int|null Index in $left_out of the row being imported. */
	private $row_entry;

	/** @var string[] Values left out of the row being read. */
	private $pending = array();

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

		$this->can_create = array(
			'tags'       => storesuite_current_user_can( 'tags', 'create' ),
			'attributes' => storesuite_current_user_can( 'attributes', 'create' ),
		);
		$this->left_out   = array();
		$limit_terms      = in_array( false, $this->can_create, true );
		if ( $limit_terms ) {
			$this->add_term_limits();
		}

		try {
			$importer = ProductImportWizard::get_importer( $file, $params );
			$results  = $importer->import();
		} finally {
			remove_action( 'woocommerce_new_product', array( $this, 'track_product' ) );
			remove_filter( 'woocommerce_product_import_get_product_object', array( $this, 'check_parent' ), PHP_INT_MAX );
			if ( $limit_terms ) {
				$this->remove_term_limits();
			}
			set_transient( $this->key, $this->new_products, DAY_IN_SECONDS );
		}

		foreach ( $results['failed'] as $key => $error ) {
			if ( self::SKIPPED_VARIATION === $error->get_error_code() ) {
				$results['skipped'][] = $error;
				unset( $results['failed'][ $key ] );
			}
		}

		$results['left_out'] = $this->left_out_notes();

		return array( $importer, $results );
	}

	/**
	 * Hook the checks that keep new tags, attributes and attribute values out.
	 *
	 * WooCommerce creates tags while it reads the rows, a missing global
	 * attribute while it sets a product's data, and missing attribute values
	 * when it saves the product.
	 *
	 * @return void
	 */
	private function add_term_limits() {
		add_action( 'woocommerce_product_importer_before_set_parsed_data', array( $this, 'start_reading_row' ) );
		add_filter( 'woocommerce_product_importer_parsed_data', array( $this, 'finish_reading_row' ) );
		add_action( 'woocommerce_product_import_before_process_item', array( $this, 'start_importing_row' ) );
		add_filter( 'pre_insert_term', array( $this, 'refuse_new_term' ), PHP_INT_MAX, 2 );
		if ( ! $this->can_create['attributes'] ) {
			add_filter( 'woocommerce_product_import_process_item_data', array( $this, 'drop_new_attributes' ), PHP_INT_MAX );
		}
	}

	/**
	 * Remove the checks added by add_term_limits().
	 *
	 * @return void
	 */
	private function remove_term_limits() {
		remove_action( 'woocommerce_product_importer_before_set_parsed_data', array( $this, 'start_reading_row' ) );
		remove_filter( 'woocommerce_product_importer_parsed_data', array( $this, 'finish_reading_row' ) );
		remove_action( 'woocommerce_product_import_before_process_item', array( $this, 'start_importing_row' ) );
		remove_filter( 'pre_insert_term', array( $this, 'refuse_new_term' ), PHP_INT_MAX );
		remove_filter( 'woocommerce_product_import_process_item_data', array( $this, 'drop_new_attributes' ), PHP_INT_MAX );
		$this->row       = null;
		$this->row_entry = null;
	}

	/**
	 * Start collecting what is left out of the next row WooCommerce reads.
	 *
	 * @return void
	 */
	public function start_reading_row() {
		$this->row     = null;
		$this->pending = array();
	}

	/**
	 * Record what was left out of a row once WooCommerce has read it.
	 *
	 * @param array $data Parsed row.
	 * @return array
	 */
	public function finish_reading_row( $data ) {
		if ( $this->pending ) {
			$this->left_out[] = array(
				'row'   => self::row_label( (array) $data ),
				'items' => $this->pending,
			);
			$this->pending    = array();
		}

		return $data;
	}

	/**
	 * Note the row WooCommerce starts importing.
	 *
	 * @param array $data Parsed row.
	 * @return void
	 */
	public function start_importing_row( $data ) {
		$this->row       = self::row_label( (array) $data );
		$this->row_entry = null;
	}

	/**
	 * Refuse a new tag or attribute value the user may not create.
	 *
	 * @param string|\WP_Error $term     Term name.
	 * @param string           $taxonomy Taxonomy.
	 * @return string|\WP_Error
	 */
	public function refuse_new_term( $term, $taxonomy ) {
		if ( is_wp_error( $term ) || ! is_scalar( $term ) ) {
			return $term;
		}

		if ( 'product_tag' === $taxonomy && ! $this->can_create['tags'] ) {
			/* translators: %s: tag name. */
			$item = sprintf( __( 'Tag: %s', 'storesuite' ), $term );
		} elseif ( 0 === strpos( (string) $taxonomy, 'pa_' ) && ! $this->can_create['attributes'] ) {
			$item = wc_attribute_label( $taxonomy ) . ': ' . $term;
		} else {
			return $term;
		}

		$this->note( $item );

		return new \WP_Error( self::VALUES_LEFT_OUT, __( 'You do not have permission to add this value.', 'storesuite' ) );
	}

	/**
	 * Remove global attributes that do not exist yet from a product row, as
	 * WooCommerce would create them. Variation rows never create one, so
	 * they are left as they are.
	 *
	 * @param array $data Parsed row.
	 * @return array
	 */
	public function drop_new_attributes( $data ) {
		if ( ! is_array( $data ) || empty( $data['raw_attributes'] ) || self::is_variation_row( $data ) ) {
			return $data;
		}

		foreach ( $data['raw_attributes'] as $index => $attribute ) {
			if ( empty( $attribute['taxonomy'] ) || ! isset( $attribute['name'] ) || self::global_attribute_exists( (string) $attribute['name'] ) ) {
				continue;
			}

			/* translators: %s: attribute name. */
			$this->note( sprintf( __( 'Attribute: %s', 'storesuite' ), $attribute['name'] ) );
			unset( $data['raw_attributes'][ $index ] );
		}

		$data['raw_attributes'] = array_values( $data['raw_attributes'] );

		return $data;
	}

	/**
	 * Record a value left out of the current row.
	 *
	 * @param string $item Description of the value.
	 * @return void
	 */
	private function note( $item ) {
		if ( null === $this->row ) {
			$this->pending[] = $item;
			return;
		}

		if ( null === $this->row_entry ) {
			$this->left_out[] = array(
				'row'   => $this->row,
				'items' => array(),
			);
			$this->row_entry  = count( $this->left_out ) - 1;
		}

		$this->left_out[ $this->row_entry ]['items'][] = $item;
	}

	/**
	 * One import log note per row with values left out.
	 *
	 * @return \WP_Error[]
	 */
	private function left_out_notes() {
		// Tags are left out while a row is read, attributes while it is imported.
		$rows = array();
		foreach ( $this->left_out as $entry ) {
			$rows[ $entry['row'] ] = array_merge( $rows[ $entry['row'] ] ?? array(), $entry['items'] );
		}

		$notes = array();
		foreach ( $rows as $row => $items ) {
			$notes[] = new \WP_Error(
				self::VALUES_LEFT_OUT,
				/* translators: %s: semicolon-separated list such as "Tag: Sale; Color: Neon Pink". */
				sprintf( __( 'Imported without %s, because you do not have permission to add new tags, attributes or attribute values.', 'storesuite' ), implode( '; ', array_unique( $items ) ) ),
				array( 'row' => (string) $row )
			);
		}

		return $notes;
	}

	/**
	 * Whether a global attribute named in a CSV row exists, resolved the way
	 * WooCommerce's importer resolves it: by label first, then by name.
	 *
	 * @param string $raw_name Attribute name or label.
	 * @return bool
	 */
	private static function global_attribute_exists( $raw_name ) {
		$labels = wp_list_pluck( wc_get_attribute_taxonomies(), 'attribute_label', 'attribute_name' );
		$name   = array_search( $raw_name, $labels, true );

		return 0 < wc_attribute_taxonomy_id_by_name( $name ? (string) $name : wc_sanitize_taxonomy_name( $raw_name ) );
	}

	/**
	 * Whether WooCommerce will import a row as a variation, decided the way
	 * its importer decides: the row's type, else the product it updates.
	 *
	 * @param array $data Parsed row.
	 * @return bool
	 */
	private static function is_variation_row( array $data ) {
		if ( ! empty( $data['type'] ) ) {
			return 'variation' === $data['type'];
		}

		$id = ! empty( $data['id'] ) ? absint( $data['id'] ) : 0;
		if ( ! $id && ! empty( $data['sku'] ) ) {
			$id = wc_get_product_id_by_sku( $data['sku'] );
		}

		return $id && 'variation' === \WC_Product_Factory::get_product_type( $id );
	}

	/**
	 * Identify a row in the import log, as WooCommerce does.
	 *
	 * @param array $data Parsed row.
	 * @return string
	 */
	private static function row_label( array $data ) {
		$parts = array();
		if ( ! empty( $data['name'] ) ) {
			$parts[] = (string) $data['name'];
		}
		if ( ! empty( $data['id'] ) ) {
			/* translators: %d: product ID. */
			$parts[] = sprintf( __( 'ID %d', 'storesuite' ), absint( $data['id'] ) );
		}
		if ( ! empty( $data['sku'] ) ) {
			/* translators: %s: product SKU. */
			$parts[] = sprintf( __( 'SKU %s', 'storesuite' ), $data['sku'] );
		}

		return implode( ', ', $parts );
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
