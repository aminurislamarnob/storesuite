<?php
/**
 * Products list tests: the status, creation date and price filters of the filter drawer.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Renders the Products page with filters in its address.
 */
class ProductListFiltersTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * The address before the test.
	 *
	 * @var array
	 */
	private $original_get;

	/**
	 * Sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->original_get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test setup.
		$this->create_dashboard_page();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * Put the address back.
	 */
	public function tear_down() {
		$_GET = $this->original_get;
		parent::tear_down();
	}

	/**
	 * The Products page for an address with the given query.
	 *
	 * @param array $query Query values, e.g. array( 'post_status' => 'draft' ).
	 * @return string
	 */
	private function render_page( array $query ) {
		$_GET = wp_slash( $query );
		ob_start();
		storesuite_get_template_part( 'products/products' );
		return ob_get_clean();
	}

	/**
	 * Names of the products listed for an address with the given query, sorted.
	 *
	 * @param array $query Query values.
	 * @return string[]
	 */
	private function listed_products( array $query ) {
		preg_match_all( '#<td class="tbl-product-name"[^>]*>\s*<a [^>]*>([^<]*)</a>#', $this->render_page( $query ), $matches );
		sort( $matches[1] );
		return $matches[1];
	}

	/**
	 * What the list says when it shows no product.
	 *
	 * @param array $query Query values of the address.
	 * @return string
	 */
	private function empty_list_title( array $query ) {
		preg_match( '#class="storesuite-no-data-found.*?<h2[^>]*>([^<]*)</h2>#s', $this->render_page( $query ), $matches );
		return isset( $matches[1] ) ? trim( $matches[1] ) : '';
	}

	/**
	 * The fields of the filter drawer, by field name.
	 *
	 * @param array $query Query values of the address.
	 * @return array<string, array{value: string, options: string[]}> Current value of each field, and the choices of a select.
	 */
	private function drawer_fields( array $query ) {
		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $this->render_page( $query ), LIBXML_NOERROR );
		$xpath  = new \DOMXPath( $document );
		$form   = $xpath->query( '//*[@id="storesuite-filter-offcanvas"]//form' )->item( 0 );
		$fields = array();

		foreach ( $xpath->query( './/input', $form ) as $input ) {
			$fields[ $input->getAttribute( 'name' ) ] = array(
				'value'   => $input->getAttribute( 'value' ),
				'options' => array(),
			);
		}
		foreach ( $xpath->query( './/select', $form ) as $select ) {
			$options = array();
			$value   = '';
			foreach ( $xpath->query( './/option', $select ) as $option ) {
				$options[] = $option->getAttribute( 'value' );
				if ( $option->hasAttribute( 'selected' ) ) {
					$value = $option->getAttribute( 'value' );
				}
			}
			$fields[ $select->getAttribute( 'name' ) ] = array(
				'value'   => $value,
				'options' => $options,
			);
		}

		return $fields;
	}

	/**
	 * Save a simple product.
	 *
	 * @param string $name  Product name.
	 * @param array  $props Product props, e.g. array( 'status' => 'draft' ).
	 * @return \WC_Product_Simple
	 */
	private function add_product( $name, array $props = array() ) {
		$product = new \WC_Product_Simple();
		$product->set_props( array( 'name' => $name ) + $props );
		$product->save();
		return $product;
	}

	/**
	 * Save a variable product with one variation per price.
	 *
	 * @param string   $name   Product name.
	 * @param string[] $prices Variation prices; '' for a variation without one.
	 */
	private function add_variable_product( $name, array $prices ) {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array_map( 'strval', array_keys( $prices ) ) );
		$attribute->set_variation( true );

		$product = new \WC_Product_Variable();
		$product->set_name( $name );
		$product->set_attributes( array( $attribute ) );
		$product->save();

		foreach ( $prices as $size => $price ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( 'size' => (string) $size ) );
			$variation->set_regular_price( $price );
			$variation->save();
		}

		\WC_Product_Variable::sync( $product->get_id() );
	}

	public function test_the_status_filter_narrows_the_list() {
		$this->add_product( 'Online Mug' );
		$this->add_product( 'Draft Mug', array( 'status' => 'draft' ) );
		$this->add_product( 'Pending Mug', array( 'status' => 'pending' ) );
		$this->add_product( 'Staff Mug', array( 'status' => 'private' ) );

		$this->assertSame( array( 'Draft Mug', 'Online Mug', 'Pending Mug', 'Private: Staff Mug' ), $this->listed_products( array() ) );
		$this->assertSame( array( 'Online Mug' ), $this->listed_products( array( 'post_status' => 'publish' ) ) );
		$this->assertSame( array( 'Draft Mug' ), $this->listed_products( array( 'post_status' => 'draft' ) ) );
		$this->assertSame( array( 'Pending Mug' ), $this->listed_products( array( 'post_status' => 'pending' ) ) );
		$this->assertSame( array( 'Private: Staff Mug' ), $this->listed_products( array( 'post_status' => 'private' ) ) );
	}

	public function test_the_drawer_offers_the_statuses_the_product_form_allows() {
		$status = $this->drawer_fields( array() )['post_status'];

		$this->assertEqualsCanonicalizing( array( '', 'publish', 'pending', 'draft', 'private' ), $status['options'] );
		$this->assertSame( '', $status['value'] );
		$this->assertSame( 'pending', $this->drawer_fields( array( 'post_status' => 'pending' ) )['post_status']['value'] );
	}

	public function test_the_date_filter_keeps_products_created_on_or_between_the_two_days() {
		update_option( 'timezone_string', 'America/New_York' );
		$this->add_product( 'April Mug', array( 'date_created' => '2024-04-30 23:59:59' ) );
		$this->add_product( 'First Mug', array( 'date_created' => '2024-05-01 00:00:00' ) );
		$this->add_product(
			'Last Mug',
			array(
				'date_created' => '2024-05-31 23:59:59',
				'status'       => 'draft',
			)
		);
		$this->add_product( 'June Mug', array( 'date_created' => '2024-06-01 00:00:00' ) );

		$this->assertSame(
			array( 'First Mug', 'Last Mug' ),
			$this->listed_products(
				array(
					'date_from' => '2024-05-01',
					'date_to'   => '2024-05-31',
				)
			)
		);
		$this->assertSame( array( 'June Mug', 'Last Mug' ), $this->listed_products( array( 'date_from' => '2024-05-31' ) ) );
		$this->assertSame( array( 'April Mug', 'First Mug' ), $this->listed_products( array( 'date_to' => '2024-05-01' ) ) );
	}

	public function test_the_price_filter_keeps_products_inside_the_range() {
		$this->add_product( 'Cheap Mug', array( 'regular_price' => '9.99' ) );
		$this->add_product( 'Fair Mug', array( 'regular_price' => '10' ) );
		$this->add_product(
			'Sale Mug',
			array(
				'regular_price' => '150',
				'sale_price'    => '20.50',
			)
		);
		$this->add_product( 'Dear Mug', array( 'regular_price' => '100' ) );
		$this->add_product( 'Free Mug', array( 'regular_price' => '0' ) );
		$this->add_product( 'Unpriced Mug' );

		$this->assertSame(
			array( 'Fair Mug', 'Sale Mug' ),
			$this->listed_products(
				array(
					'price_min' => '10',
					'price_max' => '20.50',
				)
			)
		);
		$this->assertSame( array( 'Dear Mug', 'Sale Mug' ), $this->listed_products( array( 'price_min' => '20.5' ) ) );
		$this->assertSame( array( 'Cheap Mug', 'Free Mug' ), $this->listed_products( array( 'price_max' => '9.99' ) ) );
		$this->assertSame( array( 'Free Mug' ), $this->listed_products( array( 'price_max' => '0' ) ), 'A maximum of 0 is a filter too.' );
		$this->assertSame(
			array( 'Cheap Mug', 'Dear Mug', 'Fair Mug', 'Free Mug', 'Sale Mug' ),
			$this->listed_products( array( 'price_min' => '0' ) ),
			'A product without a price has none to compare.'
		);
	}

	public function test_a_variable_product_matches_when_its_price_range_overlaps_the_filter() {
		$this->add_variable_product( 'Wide Shirt', array( '20', '80' ) );

		$matching = array(
			'the range lies between two variation prices' => array( '40', '60' ),
			'the range covers the lowest price'           => array( '10', '30' ),
			'the range covers the highest price'          => array( '70', '90' ),
			'the range covers every price'                => array( '10', '90' ),
			'the range starts at the highest price'       => array( '80', '' ),
			'the range ends at the lowest price'          => array( '', '20' ),
		);
		foreach ( $matching as $case => list( $min, $max ) ) {
			$this->assertSame(
				array( 'Wide Shirt' ),
				$this->listed_products(
					array(
						'price_min' => $min,
						'price_max' => $max,
					)
				),
				$case
			);
		}

		$other = array(
			'the range lies below every price' => array( '', '19.99' ),
			'the range lies above every price' => array( '80.01', '' ),
			'the minimum is above the maximum' => array( '60', '40' ),
		);
		foreach ( $other as $case => list( $min, $max ) ) {
			$this->assertSame(
				array(),
				$this->listed_products(
					array(
						'price_min' => $min,
						'price_max' => $max,
					)
				),
				$case
			);
		}
	}

	public function test_a_variation_without_a_price_does_not_count_as_free() {
		$this->add_variable_product( 'Half Shirt', array( '', '50' ) );

		$this->assertSame( array(), $this->listed_products( array( 'price_max' => '10' ) ) );
		$this->assertSame( array( 'Half Shirt' ), $this->listed_products( array( 'price_max' => '50' ) ) );
	}

	/**
	 * Addresses with a filter value the list cannot use.
	 *
	 * @return array
	 */
	public function unusable_filters() {
		return array(
			'a status the product form refuses' => array( 'post_status', 'trash' ),
			'an unknown status'                 => array( 'post_status', 'nonsense' ),
			'a list of statuses'                => array( 'post_status', array( 'draft' ) ),
			'a word as the first day'           => array( 'date_from', 'tomorrow' ),
			'a word as the last day'            => array( 'date_to', 'yesterday' ),
			'a day the calendar lacks'          => array( 'date_from', '2024-02-30' ),
			'a date in another order'           => array( 'date_to', '01-01-2020' ),
			'a date with something after it'    => array( 'date_to', '2020-01-01 OR 1=1' ),
			'a list of dates'                   => array( 'date_from', array( '2030-01-01' ) ),
			'a negative minimum price'          => array( 'price_min', '-5' ),
			'a negative maximum price'          => array( 'price_max', '-5' ),
			'a word as the minimum price'       => array( 'price_min', 'cheap' ),
			'a price with a unit'               => array( 'price_max', '5usd' ),
			'a price past every number'         => array( 'price_min', '1e999' ),
			'a list of prices'                  => array( 'price_max', array( '5' ) ),
			'a category that is gone'           => array( 'product_cat', '999999' ),
			'a brand that is gone'              => array( 'product_brand', '999999' ),
			'a product type that is gone'       => array( 'product_type', 'subscription' ),
			'a list of product types'           => array( 'product_type', array( 'simple' ) ),
			'a stock status that is gone'       => array( 'stock_status', 'preorder' ),
			'a list of stock statuses'          => array( 'stock_status', array( 'instock' ) ),
		);
	}

	/**
	 * A bad link still shows a usable list.
	 *
	 * @dataProvider unusable_filters
	 *
	 * @param string       $key   Address key.
	 * @param string|array $value Address value.
	 */
	public function test_a_filter_value_the_list_cannot_use_is_ignored( $key, $value ) {
		$this->add_product( 'Online Mug', array( 'regular_price' => '10' ) );
		$this->add_product( 'Draft Mug', array( 'status' => 'draft' ) );

		$this->assertSame( array( 'Draft Mug', 'Online Mug' ), $this->listed_products( array( $key => $value ) ) );
		$this->assertSame( '', $this->drawer_fields( array( $key => $value ) )[ $key ]['value'], 'The drawer does not show it as active.' );
	}

	public function test_the_new_filters_combine_with_the_existing_filters_and_search() {
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$brand    = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$match    = array(
			'status'        => 'draft',
			'regular_price' => '15',
			'date_created'  => '2024-05-10 12:00:00',
			'category_ids'  => array( $category ),
			'brand_ids'     => array( $brand ),
			'stock_status'  => 'outofstock',
		);
		$address  = array(
			'search_by'     => 'mug',
			'product_cat'   => (string) $category,
			'product_brand' => (string) $brand,
			'product_type'  => 'simple',
			'stock_status'  => 'outofstock',
			'post_status'   => 'draft',
			'date_from'     => '2024-05-01',
			'date_to'       => '2024-05-31',
			'price_min'     => '10',
			'price_max'     => '20',
		);

		$this->add_product( 'Right Mug', $match );
		$this->add_product( 'Wrong name', $match );
		$others = array(
			'product_cat'   => array( 'category_ids' => array() ),
			'product_brand' => array( 'brand_ids' => array() ),
			'stock_status'  => array( 'stock_status' => 'instock' ),
			'post_status'   => array( 'status' => 'publish' ),
			'date_from'     => array( 'date_created' => '2024-04-10 12:00:00' ),
			'date_to'       => array( 'date_created' => '2024-06-10 12:00:00' ),
			'price_min'     => array( 'regular_price' => '5' ),
			'price_max'     => array( 'regular_price' => '25' ),
		);
		foreach ( $others as $key => $props ) {
			$this->add_product( "Mug off on $key", $props + $match );
		}

		$this->assertSame( array( 'Right Mug' ), $this->listed_products( $address ) );

		foreach ( array_keys( $others ) as $key ) {
			$without = $address;
			unset( $without[ $key ] );
			$this->assertSame( array( "Mug off on $key", 'Right Mug' ), $this->listed_products( $without ), "Every filter but $key." );
		}
	}

	public function test_the_drawer_shows_the_active_filters_and_reset_clears_them() {
		$address = array(
			'post_status' => 'draft',
			'date_from'   => '2024-05-01',
			'date_to'     => '2024-05-31',
			'price_min'   => '0',
			'price_max'   => '19.99',
		);

		$fields = $this->drawer_fields( $address );

		foreach ( $address as $key => $value ) {
			$this->assertSame( $value, $fields[ $key ]['value'], $key );
		}
		$this->assertSame( 1, preg_match( '#<a href="([^"]*)"[^>]*>Reset</a>#', $this->render_page( $address ), $reset ) );
		$this->assertSame( storesuite_get_navigation_url( 'products' ), html_entity_decode( $reset[1] ), 'Reset opens the list without any filter.' );
	}

	/**
	 * The taxonomies the drawer filters by.
	 *
	 * @return array[] Address key, taxonomy.
	 */
	public function term_filters() {
		return array(
			'category' => array( 'product_cat' ),
			'brand'    => array( 'product_brand' ),
		);
	}

	/**
	 * @dataProvider term_filters
	 *
	 * @param string $taxonomy Taxonomy, and its key in the address.
	 */
	public function test_the_drawer_lists_the_term_in_use_even_without_published_products( $taxonomy ) {
		$terms = array();
		foreach ( array( 'Mugs', 'Drafts Only', 'Empty' ) as $name ) {
			$terms[ $name ] = (string) self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'name'     => $name,
				)
			);
		}
		wp_set_object_terms( $this->add_product( 'Mug' )->get_id(), (int) $terms['Mugs'], $taxonomy );
		wp_set_object_terms( $this->add_product( 'Draft Mug', array( 'status' => 'draft' ) )->get_id(), (int) $terms['Drafts Only'], $taxonomy );

		$field = $this->drawer_fields( array( $taxonomy => $terms['Drafts Only'] ) )[ $taxonomy ];
		$this->assertSame( $terms['Drafts Only'], $field['value'] );
		$this->assertSame( array( '', $terms['Drafts Only'], $terms['Mugs'] ), $field['options'], 'By name, and only the one in use is added.' );

		$field = $this->drawer_fields( array( $taxonomy => $terms['Mugs'] ) )[ $taxonomy ];
		$this->assertSame( $terms['Mugs'], $field['value'] );
		$this->assertSame( array( '', $terms['Mugs'] ), $field['options'] );
	}

	public function test_an_empty_result_is_told_apart_from_an_empty_store() {
		$this->assertSame( 'No matching products.', $this->empty_list_title( array( 'post_status' => 'draft' ) ) );
		$this->assertSame( 'No matching products.', $this->empty_list_title( array( 'price_max' => '0' ) ) );
		$this->assertSame( 'No products yet.', $this->empty_list_title( array( 'price_max' => '-1' ) ), 'An ignored filter is not a filter.' );
		$this->assertSame( 'No products yet.', $this->empty_list_title( array( 'product_cat' => '' ) ) );
	}

	public function test_the_next_page_keeps_the_new_filters() {
		for ( $i = 1; $i <= 11; $i++ ) {
			$this->add_product(
				"Mug $i",
				array(
					'regular_price' => '15',
					'status'        => 'draft',
					'date_created'  => '2024-05-10 12:00:00',
				)
			);
		}
		$address = array(
			'post_status' => 'draft',
			'date_from'   => '2024-05-01',
			'date_to'     => '2024-05-31',
			'price_min'   => '10',
			'price_max'   => '19.99',
		);

		$original_uri           = $_SERVER['REQUEST_URI'];
		$_SERVER['REQUEST_URI'] = '/storesuite-dashboard/products/?' . http_build_query( $address );
		$html                   = $this->render_page( $address );
		$_SERVER['REQUEST_URI'] = $original_uri;

		$this->assertSame( 1, preg_match( '#<a class="next page-numbers" href="([^"]+)"#', $html, $link ), 'There is a next page.' );
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $link[1] ), PHP_URL_QUERY ), $query );
		$this->assertSame( $address, array_intersect_key( $query, $address ) );
	}

	public function test_staff_with_products_view_can_filter() {
		$this->add_product( 'Online Mug', array( 'regular_price' => '10' ) );
		$this->add_product(
			'Draft Mug',
			array(
				'regular_price' => '10',
				'status'        => 'draft',
			)
		);
		$this->add_product( 'Dear Mug', array( 'regular_price' => '90' ) );
		$this->sign_in_as_staff( 'products.view' );

		$this->assertSame( array( 'Draft Mug' ), $this->listed_products( array( 'post_status' => 'draft' ) ) );
		$this->assertSame( array( 'Dear Mug' ), $this->listed_products( array( 'price_min' => '50' ) ) );
		$this->assertArrayHasKey( 'post_status', $this->drawer_fields( array() ) );
	}

	public function test_the_status_filter_cannot_show_a_status_an_extension_keeps_off_the_list() {
		$this->add_product( 'Online Mug' );
		$this->add_product( 'Staff Mug', array( 'status' => 'private' ) );
		add_filter(
			'storesuite_product_listing_post_statuses',
			static function () {
				return array( 'publish', 'draft' );
			}
		);

		$this->assertSame( array(), $this->listed_products( array( 'post_status' => 'private' ) ) );
		$this->assertSame( array( 'Online Mug' ), $this->listed_products( array( 'post_status' => 'publish' ) ) );
	}
}
