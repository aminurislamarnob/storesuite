<?php
/**
 * Restrict staff CSV imports to their own uploads, new parent products and
 * the categories, tags, brands, attributes and attribute values they may
 * create, and to existing shipping classes.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Product;

defined( 'ABSPATH' ) || exit;

class StaffProductImport {

	const SKIPPED_VARIATION = 'storesuite_import_parent_requires_edit';

	const VALUES_LEFT_OUT = 'storesuite_import_values_left_out';

	/** Parsed row field each limited taxonomy is read into. */
	const TERM_FIELDS = array(
		'product_cat'            => 'category_ids',
		'product_tag'            => 'tag_ids',
		'product_brand'          => 'brand_ids',
		'product_shipping_class' => 'shipping_class_id',
	);

	/** @var string Transient key for the uploaded file and user. */
	private $key;

	/** @var array<int,bool> Products created by prior batches of this file. */
	private $new_products;

	/** @var array<string,bool> Whether the user may create terms, by permission area. */
	private $can_create = array(
		'categories' => true,
		'tags'       => true,
		'brands'     => true,
		'attributes' => true,
	);

	/** @var \WP_Error[] One import log note per saved row with values left out. */
	private $left_out = array();

	/** @var string Import log name of the row being imported. */
	private $row_label = '';

	/** @var string[] Values left out of the row being read or imported. */
	private $row_items = array();

	/** @var array<string,bool> Taxonomies with a value left out of the row being read. */
	private $row_taxonomies = array();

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

		foreach ( array_keys( $this->can_create ) as $area ) {
			$this->can_create[ $area ] = storesuite_current_user_can( $area, 'create' );
		}
		$this->left_out = array();
		$this->add_term_limits();

		try {
			$importer = ProductImportWizard::get_importer( $file, $params );
			$results  = $importer->import();
		} finally {
			remove_action( 'woocommerce_new_product', array( $this, 'track_product' ) );
			remove_filter( 'woocommerce_product_import_get_product_object', array( $this, 'check_parent' ), PHP_INT_MAX );
			$this->remove_term_limits();
			set_transient( $this->key, $this->new_products, DAY_IN_SECONDS );
		}

		foreach ( $results['failed'] as $key => $error ) {
			if ( self::SKIPPED_VARIATION === $error->get_error_code() ) {
				$results['skipped'][] = $error;
				unset( $results['failed'][ $key ] );
			}
		}

		$results['left_out'] = $this->left_out;

		return array( $importer, $results );
	}

	/**
	 * Hook the checks that keep new terms and attributes out.
	 *
	 * WooCommerce creates categories, tags, brands and shipping classes while
	 * it reads the rows, a missing global attribute while it sets a product's
	 * data, and missing attribute values when it looks them up to save the
	 * product.
	 *
	 * @return void
	 */
	private function add_term_limits() {
		add_filter( 'woocommerce_product_importer_formatting_callbacks', array( $this, 'look_up_terms' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_product_importer_before_set_parsed_data', array( $this, 'start_reading_row' ) );
		add_filter( 'woocommerce_product_importer_parsed_data', array( $this, 'finish_reading_row' ) );
		add_action( 'woocommerce_product_import_before_process_item', array( $this, 'start_importing_row' ) );
		add_action( 'woocommerce_product_import_inserted_product_object', array( $this, 'finish_importing_row' ) );
		add_filter( 'pre_insert_term', array( $this, 'refuse_new_term' ), PHP_INT_MAX, 2 );
		if ( ! $this->can_create['attributes'] ) {
			add_filter( 'woocommerce_product_import_process_item_data', array( $this, 'drop_new_attributes' ), PHP_INT_MAX );
			add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'keep_current_attributes' ), PHP_INT_MAX, 2 );
		}
	}

	/**
	 * Remove the checks added by add_term_limits().
	 *
	 * @return void
	 */
	private function remove_term_limits() {
		remove_filter( 'woocommerce_product_importer_formatting_callbacks', array( $this, 'look_up_terms' ), PHP_INT_MAX );
		remove_action( 'woocommerce_product_importer_before_set_parsed_data', array( $this, 'start_reading_row' ) );
		remove_filter( 'woocommerce_product_importer_parsed_data', array( $this, 'finish_reading_row' ) );
		remove_action( 'woocommerce_product_import_before_process_item', array( $this, 'start_importing_row' ) );
		remove_action( 'woocommerce_product_import_inserted_product_object', array( $this, 'finish_importing_row' ) );
		remove_filter( 'pre_insert_term', array( $this, 'refuse_new_term' ), PHP_INT_MAX );
		remove_filter( 'woocommerce_product_import_process_item_data', array( $this, 'drop_new_attributes' ), PHP_INT_MAX );
		remove_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'keep_current_attributes' ), PHP_INT_MAX );
	}

	/**
	 * Start collecting what is left out of the next row WooCommerce reads.
	 *
	 * @return void
	 */
	public function start_reading_row() {
		$this->row_items      = array();
		$this->row_taxonomies = array();
	}

	/**
	 * Take a field out of the row when every value in its cell was left out,
	 * so an update keeps the product's current terms instead of clearing
	 * them. What was left out stays with the row until it is imported.
	 *
	 * @param array $data Parsed row.
	 * @return array
	 */
	public function finish_reading_row( $data ) {
		if ( ! $this->row_items || ! is_array( $data ) ) {
			return $data;
		}

		foreach ( array_intersect_key( self::TERM_FIELDS, $this->row_taxonomies ) as $field ) {
			if ( empty( $data[ $field ] ) ) {
				unset( $data[ $field ] );
			}
		}

		$data[ self::VALUES_LEFT_OUT ] = $this->row_items;

		return $data;
	}

	/**
	 * Pick up what was left out of a row when WooCommerce starts importing it.
	 *
	 * @param array $data Parsed row.
	 * @return void
	 */
	public function start_importing_row( $data ) {
		$this->row_label = self::row_label( (array) $data );
		$this->row_items = (array) ( $data[ self::VALUES_LEFT_OUT ] ?? array() );
	}

	/**
	 * Add the import log note of a saved row. Rows WooCommerce skips or fails
	 * to import have their own.
	 *
	 * @return void
	 */
	public function finish_importing_row() {
		if ( ! $this->row_items ) {
			return;
		}

		$this->left_out[] = new \WP_Error(
			self::VALUES_LEFT_OUT,
			/* translators: %s: semicolon-separated list such as "Tag: Sale; Color: Neon Pink". */
			sprintf( __( 'Imported without %s, because you do not have permission to add them to the store.', 'storesuite' ), implode( '; ', array_unique( $this->row_items ) ) ),
			array( 'row' => $this->row_label )
		);
		$this->row_items = array();
	}

	/**
	 * Only look categories and brands up when the user may not create them.
	 *
	 * WooCommerce's own parsers create the missing ones for anyone with
	 * `manage_product_terms`, which staff hold through any term area, and
	 * assign none at all to anyone without it.
	 *
	 * @param callable[]               $callbacks Parser of each CSV column.
	 * @param \WC_Product_CSV_Importer $importer  Importer.
	 * @return callable[]
	 */
	public function look_up_terms( $callbacks, $importer ) {
		foreach ( $importer->get_mapped_keys() as $index => $field ) {
			if ( 'category_ids' === $field && ! $this->can_create['categories'] ) {
				$callbacks[ $index ] = array( $this, 'find_categories' );
			} elseif ( 'brand_ids' === $field && ! $this->can_create['brands'] ) {
				$callbacks[ $index ] = array( $this, 'find_brands' );
			}
		}

		return $callbacks;
	}

	/**
	 * IDs of the existing categories in a CSV cell.
	 *
	 * @param string $value Cell value.
	 * @return int[]
	 */
	public function find_categories( $value ) {
		/* translators: %s: category name or path, such as "Clothing > Hoodies". */
		return $this->find_terms( $value, 'product_cat', __( 'Category: %s', 'storesuite' ) );
	}

	/**
	 * IDs of the existing brands in a CSV cell.
	 *
	 * @param string $value Cell value.
	 * @return int[]
	 */
	public function find_brands( $value ) {
		/* translators: %s: brand name or path. */
		return $this->find_terms( $value, 'product_brand', __( 'Brand: %s', 'storesuite' ) );
	}

	/**
	 * Look up a cell's comma-separated "Parent > Child" paths, and record the
	 * ones that do not exist as left out.
	 *
	 * @param string $value    Cell value; a comma in a name is escaped with a backslash.
	 * @param string $taxonomy Taxonomy.
	 * @param string $label    Import log text for a left-out path.
	 * @return int[]
	 */
	private function find_terms( $value, $taxonomy, $label ) {
		$term_ids = array();

		foreach ( preg_split( '/(?<!\\\\),/', (string) $value ) as $path ) {
			$path = trim( str_replace( '\\,', ',', $path ) );
			if ( '' === $path ) {
				continue;
			}

			$term_id = 0;
			foreach ( explode( '>', $path ) as $name ) {
				$term_id = self::find_term( trim( $name ), $taxonomy, $term_id );
				if ( ! $term_id ) {
					break;
				}
			}

			if ( $term_id ) {
				$term_ids[] = $term_id;
			} else {
				$this->row_items[]                 = sprintf( $label, $path );
				$this->row_taxonomies[ $taxonomy ] = true;
			}
		}

		return $term_ids;
	}

	/**
	 * Find a term by name under a parent. Names are compared the way
	 * wp_insert_term() does before it calls a term a duplicate; slugs are
	 * not, as "T Shirts" is a new name next to "T-Shirts".
	 *
	 * @param string $name      Term name.
	 * @param string $taxonomy  Taxonomy.
	 * @param int    $parent_id Parent term ID; 0 for the top level.
	 * @return int Term ID, or 0 if there is none.
	 */
	private static function find_term( $name, $taxonomy, $parent_id ) {
		if ( '' === $name || ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'name'       => $name,
				'parent'     => $parent_id,
				'hide_empty' => false,
			)
		);
		$name  = strtolower( wp_unslash( sanitize_term_field( 'name', $name, 0, $taxonomy, 'db' ) ) );

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( strtolower( $term->name ) === $name ) {
				return $term->term_id;
			}
		}

		return 0;
	}

	/**
	 * Refuse a new tag or attribute value the user may not create, and any
	 * new shipping class: those are store settings, which staff never manage.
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
		} elseif ( 'product_shipping_class' === $taxonomy ) {
			/* translators: %s: shipping class name. */
			$item = sprintf( __( 'Shipping class: %s', 'storesuite' ), $term );
		} elseif ( 0 === strpos( (string) $taxonomy, 'pa_' ) && ! $this->can_create['attributes'] ) {
			$item = wc_attribute_label( $taxonomy ) . ': ' . $term;
		} else {
			return $term;
		}

		$this->row_items[]                 = $item;
		$this->row_taxonomies[ $taxonomy ] = true;

		return new \WP_Error( self::VALUES_LEFT_OUT, __( 'You do not have permission to add this value.', 'storesuite' ) );
	}

	/**
	 * Remove global attributes that do not exist yet from a product row, as
	 * WooCommerce would create them. A row left with no attributes keeps the
	 * product's current ones.
	 *
	 * A variation row can only use its parent's attributes, so there the
	 * attribute is read as the parent's own instead. Newer WooCommerce does
	 * the same; older versions, such as 10.4, would create it.
	 *
	 * @param array $data Parsed row.
	 * @return array
	 */
	public function drop_new_attributes( $data ) {
		if ( ! is_array( $data ) || empty( $data['raw_attributes'] ) ) {
			return $data;
		}

		$is_variation = self::is_variation_row( $data );

		foreach ( $data['raw_attributes'] as $index => $attribute ) {
			if ( empty( $attribute['taxonomy'] ) || ! isset( $attribute['name'] ) || self::global_attribute_exists( (string) $attribute['name'] ) ) {
				continue;
			}

			if ( $is_variation ) {
				$data['raw_attributes'][ $index ]['taxonomy'] = false;
				continue;
			}

			/* translators: %s: attribute name. */
			$this->row_items[] = sprintf( __( 'Attribute: %s', 'storesuite' ), $attribute['name'] );
			unset( $data['raw_attributes'][ $index ] );
		}

		if ( $data['raw_attributes'] ) {
			$data['raw_attributes'] = array_values( $data['raw_attributes'] );
		} else {
			unset( $data['raw_attributes'] );
		}

		return $data;
	}

	/**
	 * Keep a product's current values of an attribute, and its default, when
	 * the row only names new ones, which are left out.
	 *
	 * @param \WC_Product $product Product about to be saved.
	 * @param array       $data    Parsed row.
	 * @return \WC_Product
	 */
	public function keep_current_attributes( $product, $data ) {
		if ( ! $product instanceof \WC_Product || empty( $data['raw_attributes'] ) ) {
			return $product;
		}

		if ( $product->is_type( 'variation' ) ) {
			$this->keep_current_variation_values( $product, $data['raw_attributes'] );
			return $product;
		}

		$saved      = $product->get_data();
		$defaults   = $product->get_default_attributes( 'edit' );
		$attributes = array();
		$has_values = false;
		$has_empty  = false;

		// WooCommerce holds null for the attributes the row removes.
		foreach ( array_filter( $product->get_attributes( 'edit' ) ) as $key => $attribute ) {
			if ( ! $attribute->is_taxonomy() || ! taxonomy_exists( $attribute->get_name() ) ) {
				$attributes[] = $attribute;
				$has_values   = true;
				continue;
			}

			// Looking the values up refuses, and records, the new ones.
			$term_ids = wp_list_pluck( $attribute->get_terms(), 'term_id' );
			$current  = $saved['attributes'][ $key ] ?? null;
			$use_old  = ! $term_ids && $current;
			if ( $use_old ) {
				$term_ids = $current->get_options();
			}

			$attribute->set_options( array_values( array_unique( $term_ids ) ) );
			$has_values = $has_values || $term_ids;
			$has_empty  = $has_empty || ! $term_ids;

			// Variations may still name the value, so only they need the attribute without one.
			if ( $term_ids || $product->is_type( 'variable' ) ) {
				$attributes[] = $attribute;
			}

			$name    = $attribute->get_name();
			$default = $defaults[ $name ] ?? '';
			$slugs   = $attribute->get_slugs();
			if ( $use_old || ( '' !== $default && ! in_array( $default, $slugs, true ) ) ) {
				unset( $defaults[ $name ] );
				$default = $saved['default_attributes'][ $name ] ?? '';
				if ( in_array( $default, $slugs, true ) ) {
					$defaults[ $name ] = $default;
				}
			}
		}

		// No value in the row could be used, so leave all the attributes alone.
		if ( $has_empty && ! $has_values && $saved['attributes'] ) {
			$attributes = $saved['attributes'];
			$defaults   = $saved['default_attributes'];
		}

		$product->set_attributes( $attributes );
		if ( $product->is_type( 'variable' ) ) {
			$product->set_default_attributes( $defaults );
		}

		return $product;
	}

	/**
	 * Keep a variation's current attribute value when the row's value does
	 * not exist: WooCommerce would store it without creating it, and nobody
	 * could pick the variation.
	 *
	 * @param \WC_Product $variation      Variation about to be saved.
	 * @param array       $raw_attributes Attributes in the row.
	 * @return void
	 */
	private function keep_current_variation_values( $variation, array $raw_attributes ) {
		$saved  = $variation->get_data()['attributes'];
		$values = $variation->get_attributes( 'edit' );

		foreach ( $values as $taxonomy => $slug ) {
			if ( '' === (string) $slug || ! isset( $saved[ $taxonomy ] ) || $saved[ $taxonomy ] === $slug || ! taxonomy_exists( $taxonomy ) || get_term_by( 'slug', $slug, $taxonomy ) ) {
				continue;
			}

			$values[ $taxonomy ] = $saved[ $taxonomy ];
			foreach ( $raw_attributes as $attribute ) {
				$name = current( (array) ( $attribute['value'] ?? array() ) );
				if ( is_string( $name ) && sanitize_title( $name ) === $slug ) {
					$slug = $name;
					break;
				}
			}
			$this->row_items[] = wc_attribute_label( $taxonomy ) . ': ' . $slug;
		}

		$variation->set_attributes( $values );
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
