<?php
/**
 * Products list tests: sorting by a column heading, the filter drawer and the address.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Product\Products;
use PluginizeLab\StoreSuite\Test\StoreSuiteFixtures;
use WP_UnitTestCase;

/**
 * Requests the Products page the way a browser does and reads the rendered list.
 */
class ProductListSortingTest extends WP_UnitTestCase {

	use StoreSuiteFixtures;

	/**
	 * A store owner on a site with pretty permalinks.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * Request an address of the Products list and read the page.
	 *
	 * @param string $url Address; the part after the list's own address when it starts with '?' or 'page/'.
	 * @return \DOMXPath
	 */
	private function visit( $url ) {
		$this->go_to( 0 === strpos( $url, 'http' ) ? $url : storesuite_get_navigation_url( 'products' ) . $url );

		ob_start();
		storesuite_get_template_part( 'products/products' );
		$document = new \DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?>' . ob_get_clean(), LIBXML_NOERROR );
		return new \DOMXPath( $document );
	}

	/**
	 * Names of the products a page lists, in order.
	 *
	 * @param string|\DOMXPath $page Address to request, or a page already read.
	 * @return string[]
	 */
	private function listed_products( $page ) {
		$names = array();
		$page  = is_string( $page ) ? $this->visit( $page ) : $page;
		foreach ( $page->query( '//td[contains(@class, "tbl-product-name")]/a' ) as $link ) {
			$names[] = trim( $link->textContent );
		}
		return $names;
	}

	/**
	 * The column headings of a page that sort the list.
	 *
	 * @param \DOMXPath $page Page read by visit().
	 * @return array<string, array{link: string, state: string}> Address and `aria-sort` by heading text.
	 */
	private function sort_headings( $page ) {
		$headings = array();
		foreach ( $page->query( '//table/thead//th[a]' ) as $heading ) {
			$headings[ trim( $heading->textContent ) ] = array(
				'link'  => $page->query( 'a', $heading )->item( 0 )->getAttribute( 'href' ),
				'state' => $heading->getAttribute( 'aria-sort' ),
			);
		}
		return $headings;
	}

	/**
	 * A select of the filter drawer.
	 *
	 * @param \DOMXPath $page  Page read by visit().
	 * @param string    $label Label of the select.
	 * @return array{name: string, options: array<string, string>, selected: string[]} Field name, choices by value, values marked as selected.
	 */
	private function drawer_select( $page, $label ) {
		$field_id = $page->query( "//*[@id='storesuite-filter-offcanvas']//form//label[normalize-space()='$label']" )->item( 0 )->getAttribute( 'for' );
		$select   = $page->query( "//select[@id='$field_id']" )->item( 0 );
		$field    = array(
			'name'     => $select->getAttribute( 'name' ),
			'options'  => array(),
			'selected' => array(),
		);
		foreach ( $page->query( './/option', $select ) as $option ) {
			$field['options'][ $option->getAttribute( 'value' ) ] = trim( $option->textContent );
			if ( $option->hasAttribute( 'selected' ) ) {
				$field['selected'][] = $option->getAttribute( 'value' );
			}
		}
		return $field;
	}

	/**
	 * Save a simple product.
	 *
	 * @param string $name  Product name.
	 * @param array  $props Product props, e.g. array( 'sku' => 'MUG-1' ).
	 * @return \WC_Product_Simple
	 */
	private function add_product( $name, array $props = array() ) {
		$product = new \WC_Product_Simple();
		$product->set_props( array( 'name' => $name ) + $props );
		$product->save();
		return $product;
	}

	public function test_the_list_sorts_by_name_in_both_directions() {
		$this->add_product( 'Blue Mug' );
		$this->add_product( 'apron' );
		$this->add_product( 'Cup' );

		$this->assertSame( array( 'apron', 'Blue Mug', 'Cup' ), $this->listed_products( '?orderby=title&order=asc' ) );
		$this->assertSame( array( 'Cup', 'Blue Mug', 'apron' ), $this->listed_products( '?orderby=title&order=desc' ) );
	}

	public function test_the_list_sorts_by_creation_date_in_both_directions() {
		$this->add_product( 'Second', array( 'date_created' => '2024-05-02 10:00:00' ) );
		$this->add_product( 'First', array( 'date_created' => '2024-05-01 10:00:00' ) );
		$this->add_product(
			'Third',
			array(
				'date_created' => '2024-05-02 11:00:00',
				'status'       => 'draft',
			)
		);

		$this->assertSame( array( 'First', 'Second', 'Third' ), $this->listed_products( '?orderby=date&order=asc' ) );
		$this->assertSame( array( 'Third', 'Second', 'First' ), $this->listed_products( '?orderby=date&order=desc' ) );
	}

	public function test_the_list_sorts_by_sku_with_products_without_one_last() {
		$this->add_product( 'Plain Mug' );
		$this->add_product( 'Mug C', array( 'sku' => 'c-300' ) );
		$this->add_product( 'Mug A', array( 'sku' => 'A-100' ) );
		$this->add_product( 'Mug B', array( 'sku' => 'B-200' ) );
		delete_post_meta( $this->add_product( 'Bare Mug' )->get_id(), '_sku' );

		$this->assertSame( array( 'Mug A', 'Mug B', 'Mug C', 'Bare Mug', 'Plain Mug' ), $this->listed_products( '?orderby=sku&order=asc' ) );
		$this->assertSame( array( 'Mug C', 'Mug B', 'Mug A', 'Bare Mug', 'Plain Mug' ), $this->listed_products( '?orderby=sku&order=desc' ) );
	}

	public function test_the_list_sorts_by_stock_quantity_with_products_without_one_last() {
		$quantities = array(
			'Ten'     => 10,
			'Nine'    => 9,
			'Nothing' => 0,
			'Owed'    => -2,
		);
		foreach ( $quantities as $name => $quantity ) {
			$this->add_product(
				$name,
				array(
					'manage_stock'   => true,
					'stock_quantity' => $quantity,
					'backorders'     => 'yes',
				)
			);
		}
		$this->add_product( 'Unmanaged' );
		// A quantity left behind when stock management was switched off is not shown in the list either.
		update_post_meta( $this->add_product( 'Formerly managed' )->get_id(), '_stock', '5' );

		$this->assertSame( array( 'Owed', 'Nothing', 'Nine', 'Ten', 'Formerly managed', 'Unmanaged' ), $this->listed_products( '?orderby=stock&order=asc' ) );
		$this->assertSame( array( 'Ten', 'Nine', 'Nothing', 'Owed', 'Formerly managed', 'Unmanaged' ), $this->listed_products( '?orderby=stock&order=desc' ) );
	}

	public function test_the_stock_sort_tells_fractions_apart() {
		remove_filter( 'woocommerce_stock_amount', 'intval' );
		add_filter( 'woocommerce_stock_amount', 'floatval' );
		foreach ( array( 'Half a metre' => 0.5, 'A bit more' => 0.75, 'A bit less' => 0.25 ) as $name => $quantity ) {
			$this->add_product(
				$name,
				array(
					'manage_stock'   => true,
					'stock_quantity' => $quantity,
				)
			);
		}

		$this->assertSame( array( 'A bit less', 'Half a metre', 'A bit more' ), $this->listed_products( '?orderby=stock&order=asc' ) );
	}

	public function test_the_list_sorts_by_price_with_products_without_one_last() {
		$this->add_product( 'Dear Mug', array( 'regular_price' => '100' ) );
		$this->add_product( 'Cheap Mug', array( 'regular_price' => '9.50' ) );
		$this->add_product( 'Free Mug', array( 'regular_price' => '0' ) );
		$this->add_product(
			'Sale Mug',
			array(
				'regular_price' => '150',
				'sale_price'    => '9.75',
			)
		);
		$this->add_product( 'Unpriced Mug' );
		$group = new \WC_Product_Grouped();
		$group->set_name( 'Empty Group' );
		$group->save();

		$this->assertSame( array( 'Free Mug', 'Cheap Mug', 'Sale Mug', 'Dear Mug', 'Empty Group', 'Unpriced Mug' ), $this->listed_products( '?orderby=price&order=asc' ) );
		$this->assertSame( array( 'Dear Mug', 'Sale Mug', 'Cheap Mug', 'Free Mug', 'Empty Group', 'Unpriced Mug' ), $this->listed_products( '?orderby=price&order=desc' ) );
	}

	public function test_a_variable_product_is_listed_once_by_its_lowest_price_up_and_its_highest_price_down() {
		$this->add_product( 'Mug 30', array( 'regular_price' => '30' ) );
		$this->add_product( 'Mug 70', array( 'regular_price' => '70' ) );
		$shirt = new \WC_Product_Variable();
		$shirt->set_name( 'Shirt 20 to 80' );
		$shirt->save();
		foreach ( array( '50', '20', '80', '' ) as $price ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $shirt->get_id() );
			$variation->set_regular_price( $price );
			$variation->save();
		}
		\WC_Product_Variable::sync( $shirt->get_id() );

		$this->assertSame( array( 'Shirt 20 to 80', 'Mug 30', 'Mug 70' ), $this->listed_products( '?orderby=price&order=asc' ) );
		$this->assertSame( array( 'Shirt 20 to 80', 'Mug 70', 'Mug 30' ), $this->listed_products( '?orderby=price&order=desc' ) );
	}

	/**
	 * Every sort the address can hold.
	 *
	 * @return array[]
	 */
	public function sorts() {
		$sorts = array();
		foreach ( array( 'title', 'date', 'price', 'sku', 'stock' ) as $column ) {
			foreach ( array( 'asc', 'desc' ) as $direction ) {
				$sorts[ "$column $direction" ] = array( $column, $direction );
			}
		}
		return $sorts;
	}

	/**
	 * @dataProvider sorts
	 *
	 * @param string $column    Sort column.
	 * @param string $direction Sort direction.
	 */
	public function test_products_with_the_same_value_keep_one_order_across_the_pages( $column, $direction ) {
		add_filter(
			'storesuite_products_per_page',
			static function () {
				return 3;
			},
			99
		);
		$ids = array();
		for ( $i = 0; $i < 8; $i++ ) {
			$ids[] = (string) $this->add_product(
				'Same Mug',
				array(
					'date_created'  => '2024-05-01 10:00:00',
					'regular_price' => '10',
				)
			)->get_id();
		}

		$shown = array();
		foreach ( array( '', 'page/2/', 'page/3/' ) as $page ) {
			foreach ( $this->visit( "{$page}?orderby={$column}&order={$direction}" )->query( '//input[@name="bulk_product_ids[]"]' ) as $checkbox ) {
				$shown[] = $checkbox->getAttribute( 'value' );
			}
		}

		// The order they were added in, turned around with the list for the columns every product has.
		$turned = 'desc' === $direction && in_array( $column, array( 'title', 'date' ), true );
		$this->assertSame( $turned ? array_reverse( $ids ) : $ids, $shown );
	}

	/**
	 * Addresses without a sort the list can use.
	 *
	 * @return array[]
	 */
	public function addresses_without_a_sort() {
		return array(
			'no sort'                     => array( '' ),
			'empty sort fields'           => array( '?orderby=&order=asc' ),
			'a direction without a sort'  => array( '?order=asc' ),
			'a column that cannot sort'   => array( '?orderby=category&order=asc' ),
			'a WordPress sort'            => array( '?orderby=rand&order=asc' ),
			'SQL in place of a sort'      => array( '?orderby=title,ID&order=asc' ),
			'a list of sorts'             => array( '?orderby[]=title&order=asc' ),
			'a sort in an unknown casing' => array( '?orderby=Title&order=asc' ),
		);
	}

	/**
	 * @dataProvider addresses_without_a_sort
	 *
	 * @param string $address Address of the list.
	 */
	public function test_the_list_keeps_its_own_order_without_a_sort_it_can_use( $address ) {
		$this->add_product( 'B in the middle', array( 'date_created' => '2024-05-02 10:00:00' ) );
		$this->add_product( 'C newest', array( 'date_created' => '2024-05-03 10:00:00' ) );
		$this->add_product( 'A oldest', array( 'date_created' => '2024-05-01 10:00:00' ) );

		$this->assertSame( array( 'C newest', 'B in the middle', 'A oldest' ), $this->listed_products( $address ) );
	}

	public function test_the_sort_of_an_address_is_read_with_its_filters() {
		$sort_of = static function ( array $query ) {
			return array_intersect_key(
				Products::get_filters_from_address( $query ),
				array_flip( array( 'orderby', 'order' ) )
			);
		};

		$this->assertSame(
			array(
				'orderby' => 'price',
				'order'   => 'desc',
			),
			$sort_of(
				array(
					'orderby' => 'price',
					'order'   => 'desc',
				)
			)
		);
		$this->assertSame(
			array(
				'orderby' => 'stock',
				'order'   => 'asc',
			),
			$sort_of( array( 'orderby' => 'stock' ) )
		);
		$this->assertSame(
			array(
				'orderby' => '',
				'order'   => '',
			),
			$sort_of(
				array(
					'orderby' => 'rating',
					'order'   => 'desc',
				)
			),
			'A direction alone is not a sort.'
		);
	}

	public function test_an_unknown_direction_sorts_ascending() {
		$this->add_product( 'Cup' );
		$this->add_product( 'Apron' );
		$this->add_product( 'Bowl' );

		foreach ( array( '', '&order=', '&order=sideways', '&order[]=desc' ) as $direction ) {
			$this->assertSame( array( 'Apron', 'Bowl', 'Cup' ), $this->listed_products( '?orderby=title' . $direction ), $direction );
		}
	}

	public function test_a_sort_is_not_a_filter_on_an_empty_store() {
		$titles = array();
		foreach ( array( '?orderby=price&order=desc', '?order=desc', '?orderby=price&order=desc&post_status=draft' ) as $address ) {
			$titles[] = trim( $this->visit( $address )->query( '//*[contains(@class, "storesuite-no-data-found")]//h2' )->item( 0 )->textContent );
		}

		$this->assertSame( array( 'No products yet.', 'No products yet.', 'No matching products.' ), $titles );
	}

	/**
	 * The headings that sort, with the products of add_sortable_products() in ascending order.
	 *
	 * @return array[]
	 */
	public function sort_headings_and_orders() {
		return array(
			'Name'  => array( 'Name', array( 'Apron', 'Bowl', 'Cup' ) ),
			'SKU'   => array( 'SKU', array( 'Bowl', 'Cup', 'Apron' ) ),
			'Stock' => array( 'Stock', array( 'Cup', 'Apron', 'Bowl' ) ),
			'Price' => array( 'Price', array( 'Cup', 'Bowl', 'Apron' ) ),
		);
	}

	/**
	 * Three products, each sort putting them in another order.
	 */
	private function add_sortable_products() {
		foreach ( array(
			'Apron' => array( 'K-3', 9, '300' ),
			'Bowl'  => array( 'K-1', 10, '20' ),
			'Cup'   => array( 'K-2', 8, '10' ),
		) as $name => list( $sku, $stock, $price ) ) {
			$this->add_product(
				$name,
				array(
					'sku'            => $sku,
					'manage_stock'   => true,
					'stock_quantity' => $stock,
					'regular_price'  => $price,
				)
			);
		}
	}

	/**
	 * @dataProvider sort_headings_and_orders
	 *
	 * @param string   $heading   Column heading.
	 * @param string[] $ascending Names in ascending order.
	 */
	public function test_a_heading_sorts_ascending_then_descending( $heading, $ascending ) {
		$this->add_sortable_products();

		$page = $this->visit( '' );
		$this->assertSame( '', $this->sort_headings( $page )[ $heading ]['state'] );

		$page = $this->visit( $this->sort_headings( $page )[ $heading ]['link'] );
		$this->assertSame( $ascending, $this->listed_products( $page ) );

		$page = $this->visit( $this->sort_headings( $page )[ $heading ]['link'] );
		$this->assertSame( array_reverse( $ascending ), $this->listed_products( $page ) );

		$page = $this->visit( $this->sort_headings( $page )[ $heading ]['link'] );
		$this->assertSame( $ascending, $this->listed_products( $page ) );
	}

	public function test_only_the_heading_the_list_is_sorted_by_says_so() {
		$this->add_sortable_products();
		$states = function ( $address ) {
			return array_map( 'strval', array_column( $this->sort_headings( $this->visit( $address ) ), 'state' ) );
		};

		$this->assertSame( array( 'Name', 'SKU', 'Stock', 'Price' ), array_keys( $this->sort_headings( $this->visit( '' ) ) ) );
		$this->assertSame( array( '', '', '', '' ), $states( '' ) );
		$this->assertSame( array( '', '', 'ascending', '' ), $states( '?orderby=stock&order=asc' ) );
		$this->assertSame( array( '', '', '', 'descending' ), $states( '?orderby=price&order=desc' ) );
		$this->assertSame( array( '', '', '', '' ), $states( '?orderby=date&order=desc' ), 'The list has no date column.' );
		$this->assertSame( array( '', '', '', '' ), $states( '?orderby=rating&order=desc' ) );
	}

	public function test_sorting_keeps_the_filters_and_search_and_returns_to_the_first_page() {
		add_filter(
			'storesuite_products_per_page',
			static function () {
				return 2;
			},
			99
		);
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$brand    = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$match    = array(
			'status'       => 'draft',
			'date_created' => '2024-05-10 12:00:00',
			'category_ids' => array( $category ),
			'brand_ids'    => array( $brand ),
		);
		foreach ( array( '12', '18', '10', '14', '16' ) as $price ) {
			$this->add_product( "50% off & more $price", array( 'regular_price' => $price ) + $match );
		}
		foreach ( array(
			'online'  => array( 'status' => 'publish' ),
			'older'   => array( 'date_created' => '2024-04-10 12:00:00' ),
			'cheaper' => array( 'regular_price' => '5' ),
			'plain'   => array( 'category_ids' => array() ),
		) as $name => $props ) {
			$this->add_product( "50% off & more $name", $props + array( 'regular_price' => '11' ) + $match );
		}
		$this->add_product( 'Another name', array( 'regular_price' => '11' ) + $match );
		$query = array(
			'search_by'     => '50% off & more',
			'product_cat'   => (string) $category,
			'product_type'  => 'simple',
			'stock_status'  => 'instock',
			'product_brand' => (string) $brand,
			'post_status'   => 'draft',
			'date_from'     => '2024-05-01',
			'date_to'       => '2024-05-31',
			'price_min'     => '10',
			'price_max'     => '20',
		);

		$page = $this->visit( 'page/2/?' . http_build_query( $query ) );
		$this->assertCount( 2, $this->listed_products( $page ) );
		$link = $this->sort_headings( $page )['Price']['link'];

		list( $address, $link_query ) = explode( '?', $link );
		parse_str( $link_query, $link_values );
		$this->assertSame( storesuite_get_navigation_url( 'products' ), $address );
		$this->assertSame(
			$query + array(
				'orderby' => 'price',
				'order'   => 'asc',
			),
			$link_values
		);

		$page   = $this->visit( $link );
		$listed = $this->listed_products( $page );
		foreach ( array( '2', '3' ) as $number ) {
			$page   = $this->visit( $page->query( "//a[contains(@class, 'page-numbers')][normalize-space()='$number']" )->item( 0 )->getAttribute( 'href' ) );
			$listed = array_merge( $listed, $this->listed_products( $page ) );
		}
		$this->assertSame(
			array( '50% off & more 10', '50% off & more 12', '50% off & more 14', '50% off & more 16', '50% off & more 18' ),
			array_map( 'html_entity_decode', $listed ),
			'Each page goes on in the order of the one before.'
		);
		$this->assertSame( 'ascending', $this->sort_headings( $page )['Price']['state'] );
	}

	public function test_the_drawer_offers_every_sort_and_shows_the_current_one() {
		$page      = $this->visit( '' );
		$sort_by   = $this->drawer_select( $page, 'Sort by' );
		$direction = $this->drawer_select( $page, 'Sort direction' );

		$this->assertSame( 'orderby', $sort_by['name'] );
		$this->assertSame(
			array(
				''      => 'Default order',
				'title' => 'Name',
				'date'  => 'Date created',
				'price' => 'Price',
				'sku'   => 'SKU',
				'stock' => 'Stock',
			),
			$sort_by['options']
		);
		$this->assertSame( array(), $sort_by['selected'] );
		$this->assertSame( 'order', $direction['name'] );
		$this->assertSame(
			array(
				'asc'  => 'Ascending',
				'desc' => 'Descending',
			),
			$direction['options']
		);

		$page = $this->visit( '?orderby=date&order=desc' );
		$this->assertSame( array( 'date' ), $this->drawer_select( $page, 'Sort by' )['selected'] );
		$this->assertSame( array( 'desc' ), $this->drawer_select( $page, 'Sort direction' )['selected'] );

		$page = $this->visit( '?orderby=rating&order=desc' );
		$this->assertSame( array(), $this->drawer_select( $page, 'Sort by' )['selected'], 'An ignored sort is not shown as active.' );
	}

	public function test_staff_with_products_view_can_sort() {
		$this->add_sortable_products();
		$this->sign_in_as_staff( 'products.view' );

		$page = $this->visit( '' );
		$this->assertSame( 'Sort by', trim( $page->query( '//label[@for="storesuite-filter-orderby"]' )->item( 0 )->textContent ) );

		$page = $this->visit( $this->sort_headings( $page )['Price']['link'] );
		$this->assertSame( array( 'Cup', 'Bowl', 'Apron' ), $this->listed_products( $page ) );
	}
}
