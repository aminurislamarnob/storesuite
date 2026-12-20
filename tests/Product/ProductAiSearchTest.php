<?php
/**
 * AI product search tests: a sentence becomes the Products list's own filters (#383).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Assets;
use PluginizeLab\StoreSuite\Product\ProductAI;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Sends the search box's request. No AI provider is involved: the
 * `storesuite_ai_text_generator` filter supplies the model's answer.
 */
class ProductAiSearchTest extends StoreSuiteAjaxTestCase {

	/**
	 * What the model answers: text, or a WP_Error for a provider failure.
	 *
	 * @var string|\WP_Error
	 */
	private $answer = '{}';

	/**
	 * What each call to the model was given.
	 *
	 * @var array<int,array{prompt:string,instruction:string}>
	 */
	private $calls = array();

	/**
	 * Sign in as a store owner of a store with text AI.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		$this->create_dashboard_page();
		$this->create_storesuite_users();
		wp_set_current_user( $this->shop_manager_id );

		add_filter( 'storesuite_ai_text_generator', array( $this, 'supply_model' ) );
		ProductAI::reset_ai_support_cache();
	}

	/**
	 * Forget the page a test visited and that text AI was available.
	 */
	public function tear_down() {
		$GLOBALS['wp_scripts']     = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standard test-suite reset.
		$GLOBALS['wp']->query_vars = array();

		parent::tear_down();
		ProductAI::reset_ai_support_cache();
	}

	/**
	 * The stand-in for the AI provider.
	 *
	 * @return callable
	 */
	public function supply_model() {
		return function ( $prompt, $instruction ) {
			$this->calls[] = compact( 'prompt', 'instruction' );

			return $this->answer;
		};
	}

	public function test_a_sentence_opens_the_list_with_its_filters() {
		$category     = self::factory()->term->create( array( 'taxonomy' => 'product_cat', 'name' => 'Clothing' ) );
		$brand        = self::factory()->term->create( array( 'taxonomy' => 'product_brand', 'name' => 'Northwind' ) );
		$filters      = array(
			'search_by'     => 'hoodie',
			'product_cat'   => (string) $category,
			'product_brand' => (string) $brand,
			'product_type'  => 'simple',
			'stock_status'  => 'outofstock',
			'post_status'   => 'publish',
			'price_min'     => '2.5',
			'price_max'     => '10',
			'date_from'     => '2026-01-01',
			'date_to'       => '2026-01-31',
			'orderby'       => 'price',
			'order'         => 'desc',
		);
		$this->answer = wp_json_encode( $filters );

		$response = $this->search( 'out-of-stock Northwind hoodies under $10' );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( $filters, $this->address_query( $response ) );
		$this->assertStringStartsWith( storesuite_get_navigation_url( 'products' ) . '?', $response['data']['url'] );
		$this->assertEquals( $filters, $response['data']['filters'] );
		$this->assertSame( 'out-of-stock Northwind hoodies under $10', $this->calls[0]['prompt'] );
	}

	/**
	 * @dataProvider unusable_values
	 *
	 * @param array $values Values the model answered.
	 */
	public function test_what_the_list_cannot_use_is_left_out( array $values ) {
		$this->answer = wp_json_encode( $values + array( 'stock_status' => 'instock' ) );

		$this->assertSame( array( 'stock_status' => 'instock' ), $this->searched_query() );
	}

	/**
	 * Answers with keys and values the store does not have.
	 *
	 * @return array<string,array>
	 */
	public function unusable_values() {
		return array(
			'an unknown key'             => array( array( 'vendor' => 'Acme' ) ),
			'another page'               => array( array( 'pg' => 4, 'paged' => 4 ) ),
			'a category that is not one' => array( array( 'product_cat' => 987654 ) ),
			'a category by name'         => array( array( 'product_cat' => 'Hoodies' ) ),
			'a brand that is not one'    => array( array( 'product_brand' => '987654' ) ),
			'an invented type'           => array( array( 'product_type' => 'digital' ) ),
			'a status not offered'       => array( array( 'post_status' => 'trash' ) ),
			'a price that is not one'    => array( array( 'price_max' => 'cheap' ) ),
			'a negative price'           => array( array( 'price_min' => -5 ) ),
			'two prices in one value'    => array( array( 'price_max' => '10 to 20' ) ),
			'a day that does not exist'  => array( array( 'date_from' => '2026-02-30' ) ),
			'a date in words'            => array( array( 'date_to' => 'yesterday' ) ),
			'an unknown sort column'     => array( array( 'orderby' => 'rating', 'order' => 'desc' ) ),
			'a direction without a sort' => array( array( 'order' => 'desc' ) ),
			'empty values'               => array( array( 'search_by' => ' ', 'product_cat' => null, 'price_min' => '' ) ),
			'lists and flags'            => array( array( 'search_by' => array( 'hoodie' ), 'product_cat' => true, 'orderby' => array( 'price' ) ) ),
		);
	}

	public function test_a_category_of_another_taxonomy_is_left_out() {
		$brand        = self::factory()->term->create( array( 'taxonomy' => 'product_brand' ) );
		$this->answer = wp_json_encode( array( 'product_cat' => $brand, 'product_type' => 'variable' ) );

		$this->assertSame( array( 'product_type' => 'variable' ), $this->searched_query() );
	}

	public function test_an_invented_stock_status_is_left_out() {
		$this->answer = '{"stock_status":"low","product_type":"variable"}';

		$this->assertSame( array( 'product_type' => 'variable' ), $this->searched_query() );
	}

	/**
	 * @dataProvider untidy_values
	 *
	 * @param array $values   Values the model answered.
	 * @param array $expected Values in the address.
	 */
	public function test_values_are_put_in_the_lists_own_form( array $values, array $expected ) {
		$this->answer = wp_json_encode( $values );

		$this->assertSame( $expected, $this->searched_query() );
	}

	/**
	 * Usable values written in another way than the list's address does.
	 *
	 * @return array<string,array>
	 */
	public function untidy_values() {
		return array(
			'a price with symbol and separators' => array( array( 'price_min' => '$1,299.50' ), array( 'price_min' => '1299.5' ) ),
			'a price with its currency'          => array( array( 'price_max' => '10 USD' ), array( 'price_max' => '10' ) ),
			'a maximum price of nothing'         => array( array( 'price_max' => 0 ), array( 'price_max' => '0' ) ),
			'a date without leading zeros'       => array( array( 'date_from' => '2026-1-5' ), array( 'date_from' => '2026-01-05' ) ),
			'a date with a time'                 => array( array( 'date_to' => '2026-01-05T23:59:59Z' ), array( 'date_to' => '2026-01-05' ) ),
			'a direction in capitals'            => array( array( 'orderby' => 'date', 'order' => 'DESC' ), array( 'orderby' => 'date', 'order' => 'desc' ) ),
			'a sort without a direction'         => array( array( 'orderby' => 'title' ), array( 'orderby' => 'title', 'order' => 'asc' ) ),
			'a search longer than a sentence'    => array( array( 'search_by' => str_repeat( 'é', 400 ) ), array( 'search_by' => str_repeat( 'é', 300 ) ) ),
			'a search with address characters'   => array( array( 'search_by' => 'black & white + 50% #1' ), array( 'search_by' => 'black & white + 50% #1' ) ),
		);
	}

	public function test_a_price_is_read_with_the_stores_decimal_separator() {
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', '.' );
		$this->answer = wp_json_encode( array( 'price_min' => 2.5, 'price_max' => '1.299,50 €' ) );

		$this->assertSame( array( 'price_min' => '2.5', 'price_max' => '1299.5' ), $this->searched_query() );
	}

	/**
	 * @dataProvider wrapped_answers
	 *
	 * @param string $answer Model's answer.
	 */
	public function test_an_answer_with_more_than_the_filters_is_read( $answer ) {
		$this->answer = $answer;

		$this->assertSame( array( 'stock_status' => 'outofstock' ), $this->searched_query() );
	}

	/**
	 * One answer in the ways models wrap it.
	 *
	 * @return array<string,string[]>
	 */
	public function wrapped_answers() {
		return array(
			'fenced'            => array( "```json\n{\n  \"stock_status\": \"outofstock\"\n}\n```" ),
			'with text around'  => array( "Sure, here are the filters:\n{\"stock_status\":\"outofstock\"}\nLet me know if that helps." ),
		);
	}

	/**
	 * @dataProvider answers_without_a_filter
	 *
	 * @param string $answer Model's answer.
	 */
	public function test_a_sentence_without_a_filter_suggests_what_to_name( $answer ) {
		$this->answer = $answer;

		$response = $this->search( 'something nice' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'no_filters', $response['data']['reason'] );
		$this->assertStringContainsString( 'category, brand, product type, stock status', $response['data']['message'] );
		$this->assertArrayNotHasKey( 'url', $response['data'] );
	}

	/**
	 * Answers that hold nothing the list can use.
	 *
	 * @return array<string,string[]>
	 */
	public function answers_without_a_filter() {
		return array(
			'no filters'        => array( '{}' ),
			'only unknown keys' => array( '{"vendor":"Acme","post_status":"trash"}' ),
			'no object'         => array( 'I do not understand the question.' ),
			'a broken object'   => array( '{"stock_status":"instock",}' ),
			'a list'            => array( '["instock"]' ),
			'an empty answer'   => array( '' ),
			'a blank answer'    => array( " \n" ),
		);
	}

	public function test_a_provider_failure_asks_to_try_again() {
		$failures = array(
			new \WP_Error( 'prompt_network_error', 'cURL error 28: api.example.test' ),
			null,
		);

		foreach ( $failures as $failure ) {
			$this->answer = $failure;

			$response = $this->search( 'hoodies' );

			$this->assertFalse( $response['success'] );
			$this->assertSame( 'failed', $response['data']['reason'] );
			$this->assertStringContainsString( 'try again', $response['data']['message'] );
			$this->assertStringNotContainsString( 'cURL', $response['data']['message'] );
		}
	}

	public function test_a_sentence_holds_up_to_300_characters() {
		$this->answer = '{"stock_status":"instock"}';

		$this->assertTrue( $this->search( str_repeat( 'é', 300 ) )['success'] );

		$response = $this->search( str_repeat( 'é', 301 ) );
		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( '300', $response['data']['message'] );
		$this->assertCount( 1, $this->calls, 'The model is not asked about a sentence that is too long.' );
	}

	public function test_an_empty_sentence_is_refused() {
		$this->assertFalse( $this->search( "  \n " )['success'] );
		$this->assertSame( array(), $this->calls );
	}

	public function test_the_model_reads_the_sentence_as_typed() {
		$this->answer = '{"price_min":5,"price_max":10}';

		$this->search( 'O\'Neill tees, price <10 and >5' );

		$this->assertSame( 'O\'Neill tees, price <10 and >5', $this->calls[0]['prompt'] );
	}

	public function test_the_search_is_refused_without_text_ai() {
		remove_filter( 'storesuite_ai_text_generator', array( $this, 'supply_model' ) );
		ProductAI::reset_ai_support_cache();

		$this->assertSame( 'unavailable', $this->search( 'hoodies' )['data']['reason'] );
	}

	public function test_the_search_is_refused_while_its_setting_is_off() {
		$this->set_storesuite_option( 'storesuite_ai_field_product_search', 'no' );

		$this->assertSame( 'unavailable', $this->search( 'hoodies' )['data']['reason'] );
		$this->assertSame( array(), $this->calls );
	}

	public function test_the_model_is_told_the_stores_own_values() {
		update_option( 'woocommerce_currency', 'EUR' );
		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		$category = self::factory()->term->create( array( 'taxonomy' => 'product_cat', 'name' => 'Black & White' ) );
		$brand    = self::factory()->term->create( array( 'taxonomy' => 'product_brand', 'name' => 'Café "Nord"' ) );

		$this->search( 'hoodies' );

		$instruction = $this->calls[0]['instruction'];
		$this->assertStringContainsString( '"' . $category . '":"Black & White"', $instruction );
		$this->assertStringContainsString( '"' . $brand . '":"Café \\"Nord\\""', $instruction );
		foreach ( array( 'variable', 'grouped', 'outofstock', 'onbackorder', 'pending', 'private', 'title', 'sku', 'EUR' ) as $value ) {
			$this->assertStringContainsString( $value, $instruction );
		}
		$this->assertStringContainsString( ( new \DateTime( 'now', new \DateTimeZone( 'Pacific/Kiritimati' ) ) )->format( 'Y-m-d' ), $instruction );
		$this->assertStringNotContainsString( 'trash', $instruction );
	}

	public function test_the_model_is_told_about_the_200_categories_with_the_most_products() {
		$categories = self::factory()->term->create_many( 201, array( 'taxonomy' => 'product_cat' ) );
		$used       = end( $categories );
		$product    = new \WC_Product_Simple();
		$product->set_name( 'Mug' );
		$product->set_category_ids( array( $used ) );
		$product->save();

		$this->search( 'mugs' );

		$listed = array_filter(
			$categories,
			function ( $category ) {
				return false !== strpos( $this->calls[0]['instruction'], '"' . $category . '":' );
			}
		);
		$this->assertContains( $used, $listed );
		$this->assertLessThanOrEqual( 200, count( $listed ) );
		$this->assertGreaterThan( 190, count( $listed ) );
	}

	public function test_extensions_adjust_the_checked_filters() {
		add_filter(
			'storesuite_ai_product_search_filters',
			static function ( $filters, $sentence ) {
				unset( $filters['product_type'] );
				$filters['vendor'] = array( 'Acme & Co', $sentence );

				return $filters;
			},
			10,
			2
		);
		$this->answer = '{"stock_status":"instock","product_type":"simple","vendor":"made up"}';

		$this->assertSame(
			array(
				'stock_status' => 'instock',
				'vendor'       => array( 'Acme & Co', 'hoodies' ),
			),
			$this->searched_query()
		);
	}

	public function test_the_list_offers_the_search_to_everyone_who_may_open_it() {
		$this->assertSame( 1, $this->search_boxes() );
		$this->assertTrue( $this->visit_loads_script( 'products' ) );
		$this->assertFalse( $this->visit_loads_script( 'orders' ) );

		$this->sign_in_as_staff( 'products.view' );
		$this->assertSame( 1, $this->search_boxes() );
		$this->assertTrue( $this->visit_loads_script( 'products' ) );
	}

	public function test_staff_who_may_view_products_can_search() {
		$this->answer = '{"stock_status":"instock"}';

		$this->sign_in_as_staff( 'products.view' );
		$this->assertSame( array( 'stock_status' => 'instock' ), $this->searched_query() );

		$this->sign_in_as_staff( 'orders.view' );
		$this->assertSame( 'storesuite_forbidden', $this->search( 'hoodies' )['data']['code'] );
	}

	public function test_the_list_has_no_search_box_without_text_ai() {
		remove_filter( 'storesuite_ai_text_generator', array( $this, 'supply_model' ) );
		ProductAI::reset_ai_support_cache();

		$this->assertSame( 0, $this->search_boxes() );
		$this->assertFalse( $this->visit_loads_script( 'products' ) );
	}

	public function test_the_list_has_no_search_box_while_its_setting_is_off() {
		$this->set_storesuite_option( 'storesuite_ai_field_product_search', 'no' );
		$this->assertSame( 0, $this->search_boxes() );
		$this->assertFalse( $this->visit_loads_script( 'products' ) );

		$this->set_storesuite_option( 'storesuite_ai_field_product_search', 'yes' );
		$this->assertSame( 1, $this->search_boxes() );
	}

	/**
	 * How many AI search boxes the Products list shows the current user.
	 *
	 * @return int
	 */
	private function search_boxes() {
		ob_start();
		storesuite_get_template_part( 'products/products' );

		return substr_count( ob_get_clean(), 'id="storesuite-ai-search"' );
	}

	/**
	 * Whether a dashboard page loads the search box's script.
	 *
	 * @param string $endpoint Endpoint key.
	 * @return bool
	 */
	private function visit_loads_script( $endpoint ) {
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A new page starts with no scripts.

		$this->go_to( get_permalink( storesuite_get_option_by_key( 'storesuite_dashboard_page_id' ) ) );
		$GLOBALS['wp']->query_vars[ $endpoint ] = '';
		storesuite_is_dashboard_page( true );

		$assets = new Assets();
		$assets->register_all_scripts();
		$assets->enqueue_front_scripts();

		return wp_script_is( 'storesuite_product_ai_search_script', 'enqueued' );
	}

	/**
	 * Send the search box's request as the current user.
	 *
	 * @param string $sentence What the user typed.
	 * @return array Decoded response.
	 */
	private function search( $sentence ) {
		return $this->do_ajax( 'storesuite_ai_product_search', array( 'sentence' => wp_slash( $sentence ) ) );
	}

	/**
	 * The query values of the list address for the model's answer.
	 *
	 * @return array
	 */
	private function searched_query() {
		$response = $this->search( 'hoodies' );
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );

		return $this->address_query( $response );
	}

	/**
	 * The query values of the list address in a response, as PHP reads them.
	 *
	 * @param array $response Decoded response.
	 * @return array
	 */
	private function address_query( array $response ) {
		wp_parse_str( (string) wp_parse_url( $response['data']['url'], PHP_URL_QUERY ), $query );

		return $query;
	}
}
