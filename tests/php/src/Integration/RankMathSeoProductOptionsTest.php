<?php
/**
 * Tests for the product-only Rank Math options on the StoreSuite product
 * form: Pillar Content and the primary term.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Rank Math is not installed on CI, so its touch points (active check,
 * settings, capabilities) are overridden by a test double. Products are
 * saved through the real product form AJAX actions, and the results are
 * read from Rank Math's native post meta.
 *
 * @covers \PluginizeLab\StoreSuite\Integration\RankMathSeoIntegration
 * @group storesuite-rank-math
 * @group storesuite-ajax
 */
class RankMathSeoProductOptionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Category term IDs by name.
	 *
	 * @var array<string, int>
	 */
	private $categories = array();

	/**
	 * Set up the test fixture.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'Hoodies', 'Jackets', 'Sale' ) as $name ) {
			$this->categories[ $name ] = (int) self::factory()->term->create(
				array(
					'taxonomy' => 'product_cat',
					'name'     => $name,
				)
			);
		}
	}

	/**
	 * Tear down the test fixture.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Build the integration with Rank Math reported as the selected editor.
	 *
	 * @param array $options Rank Math settings keyed by dotted key, plus
	 *                       `__caps` (granted `rank_math_*` capabilities without the prefix).
	 *
	 * @return RankMathSeoIntegration
	 */
	private function make_integration( array $options = array() ): RankMathSeoIntegration {
		$options = wp_parse_args(
			$options,
			array(
				'titles.pt_product_add_meta_box'    => true,
				'titles.pt_product_primary_taxonomy' => 'product_cat',
				'__caps'                             => array( 'onpage_general' ),
			)
		);

		return new class( $options ) extends RankMathSeoIntegration {
			use RankMathFakeEnvironment;
		};
	}

	/**
	 * The card's fields as the product form posts them, keyed by Rank Math meta key (without prefix).
	 *
	 * @param array $fields Card field values.
	 *
	 * @return array Posted fields including the card marker.
	 */
	private function card( array $fields ): array {
		$posted = array( RankMathSeoIntegration::FORM_MARKER => '1' );

		foreach ( $fields as $key => $value ) {
			$posted[ RankMathSeoIntegration::FIELD_PREFIX . $key ] = $value;
		}

		return $posted;
	}

	/**
	 * Submit the add-product form as a shop manager.
	 *
	 * @param array $fields Posted product fields.
	 *
	 * @return array Decoded response.
	 */
	private function add_product( array $fields ): array {
		$this->_setRole( 'shop_manager' );

		return $this->do_ajax(
			'storesuite_add_product_action',
			array_merge( array( 'product_title' => 'Blue Hoodie' ), $fields ),
			'_storesuite_add_product_',
			'storesuite_add_product_nonce'
		);
	}

	/**
	 * Submit the edit-product form as a shop manager.
	 *
	 * @param int   $product_id Product to edit.
	 * @param array $fields     Posted product fields.
	 *
	 * @return array Decoded response.
	 */
	private function edit_product( int $product_id, array $fields ): array {
		$this->_setRole( 'shop_manager' );

		return $this->do_ajax(
			'storesuite_edit_product_action',
			array_merge(
				array(
					'product_id'    => $product_id,
					'product_title' => 'Blue Hoodie',
				),
				$fields
			),
			'_storesuite_edit_product_',
			'storesuite_edit_product_nonce'
		);
	}

	/**
	 * ID of the product the last add-product response created.
	 *
	 * @param array $response Decoded response.
	 *
	 * @return int
	 */
	private function created_id( array $response ): int {
		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$products = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'any',
				'title'       => 'Blue Hoodie',
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $products );

		return (int) $products[0];
	}

	public function test_a_product_created_as_pillar_content_is_pillar_content_in_rank_math() {
		$this->make_integration();

		$id = $this->created_id( $this->add_product( $this->card( array( 'pillar_content' => 'on' ) ) ) );

		$this->assertSame( 'on', get_post_meta( $id, 'rank_math_pillar_content', true ) );
	}

	public function test_unticking_pillar_content_on_the_edit_form_removes_it() {
		$this->make_integration();
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $id, 'rank_math_pillar_content', 'on' );

		$response = $this->edit_product( $id, $this->card( array( 'pillar_content' => 'off' ) ) );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_pillar_content' ) );
	}

	public function test_an_editor_without_rank_maths_general_capability_cannot_change_pillar_content() {
		$this->make_integration( array( '__caps' => array( 'onpage_social' ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $id, 'rank_math_pillar_content', 'on' );

		$this->edit_product( $id, $this->card( array( 'pillar_content' => 'off' ) ) );

		$this->assertSame( 'on', get_post_meta( $id, 'rank_math_pillar_content', true ) );
	}

	public function test_a_new_product_keeps_the_primary_category_chosen_from_its_selected_categories() {
		$this->make_integration();

		$id = $this->created_id(
			$this->add_product(
				array_merge(
					array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
					$this->card( array( 'primary_product_cat' => (string) $this->categories['Sale'] ) )
				)
			)
		);

		$this->assertSame( $this->categories['Sale'], (int) get_post_meta( $id, 'rank_math_primary_product_cat', true ) );
	}

	public function test_a_primary_category_the_product_is_not_given_is_refused_before_anything_is_saved() {
		$this->make_integration();

		$response = $this->add_product(
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'] ) ),
				$this->card(
					array(
						'primary_product_cat' => (string) $this->categories['Jackets'],
						'pillar_content'      => 'on',
					)
				)
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'The primary category must be one of those selected for this product.' ), $response['data']['errors'] );
		$this->assertCount( 0, get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'title' => 'Blue Hoodie' ) ) );
	}

	public function test_a_canonical_url_that_is_not_a_full_web_address_is_refused_before_anything_is_saved() {
		$this->make_integration( array( '__caps' => array( 'onpage_general', 'onpage_advanced' ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $id, 'rank_math_canonical_url', 'https://example.com/kept' );

		foreach ( array( 'example.com/hoodie', '/hoodie', 'ftp://example.com/hoodie', 'javascript:alert(1)' ) as $url ) {
			$response = $this->edit_product( $id, $this->card( array( 'canonical_url' => $url, 'title' => 'Not saved' ) ) );

			$this->assertFalse( $response['success'], $url );
			$this->assertSame( array( 'The canonical URL must be a full web address starting with https:// or http://.' ), $response['data']['errors'], $url );
			$this->assertSame( 'https://example.com/kept', get_post_meta( $id, 'rank_math_canonical_url', true ), $url );
			$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_title' ), $url );
		}
	}

	public function test_a_canonical_url_posted_by_an_editor_who_may_not_edit_it_is_ignored_rather_than_refused() {
		$this->make_integration( array( '__caps' => array( 'onpage_general' ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );

		$response = $this->edit_product( $id, $this->card( array( 'canonical_url' => 'example.com/hoodie' ) ) );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_canonical_url' ) );
	}

	/**
	 * A stored product in Hoodies and Sale, with Sale as its primary category.
	 *
	 * @return int Product ID.
	 */
	private function product_with_primary_sale(): int {
		$id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		wp_set_object_terms( $id, array( $this->categories['Hoodies'], $this->categories['Sale'] ), 'product_cat' );
		update_post_meta( $id, 'rank_math_primary_product_cat', $this->categories['Sale'] );

		return $id;
	}

	public function test_choosing_none_clears_the_primary_category() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
				$this->card( array( 'primary_product_cat' => '' ) )
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_primary_product_cat' ) );
	}

	public function test_removing_the_primary_category_from_the_product_clears_it() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		// The form drops a removed category from the primary choices, so "None" is posted.
		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'] ) ),
				$this->card( array( 'primary_product_cat' => '' ) )
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( array( $this->categories['Hoodies'] ), wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_primary_product_cat' ) );
	}

	public function test_removing_the_primary_category_while_still_submitting_it_is_refused() {
		$this->make_integration();
		$id = $this->product_with_primary_sale();

		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'] ) ),
				$this->card( array( 'primary_product_cat' => (string) $this->categories['Sale'] ) )
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'The primary category must be one of those selected for this product.' ), $response['data']['errors'] );
		$this->assertSame( $this->categories['Sale'], (int) get_post_meta( $id, 'rank_math_primary_product_cat', true ) );
	}

	public function test_a_primary_term_that_does_not_end_up_assigned_in_the_primary_taxonomy_is_not_kept() {
		$this->make_integration();
		$tag = (int) self::factory()->term->create( array( 'taxonomy' => 'product_tag' ) );
		$id  = $this->product_with_primary_sale();

		// A tag ID smuggled into the category field passes the form check but is never a category of the product.
		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $tag ) ),
				$this->card( array( 'primary_product_cat' => (string) $tag ) )
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertNotContains( $tag, wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_primary_product_cat' ) );
	}

	public function test_an_editor_without_rank_maths_general_capability_keeps_the_stored_primary_category() {
		$this->make_integration( array( '__caps' => array( 'onpage_social' ) ) );
		$id = $this->product_with_primary_sale();

		$response = $this->edit_product(
			$id,
			array_merge(
				array( 'product_category' => array( $this->categories['Hoodies'], $this->categories['Sale'] ) ),
				$this->card( array( 'primary_product_cat' => (string) $this->categories['Hoodies'] ) )
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( $this->categories['Sale'], (int) get_post_meta( $id, 'rank_math_primary_product_cat', true ) );
	}

	public function test_without_a_primary_taxonomy_for_products_no_primary_term_is_written() {
		$this->make_integration( array( 'titles.pt_product_primary_taxonomy' => false ) );

		$id = $this->created_id(
			$this->add_product(
				array_merge(
					array( 'product_category' => array( $this->categories['Hoodies'] ) ),
					$this->card( array( 'primary_product_cat' => (string) $this->categories['Hoodies'] ) )
				)
			)
		);

		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_primary_product_cat' ) );
	}

	public function test_the_primary_term_follows_the_taxonomy_rank_math_is_configured_with() {
		$this->make_integration( array( 'titles.pt_product_primary_taxonomy' => 'product_tag' ) );
		$tags = array(
			(int) self::factory()->term->create( array( 'taxonomy' => 'product_tag' ) ),
			(int) self::factory()->term->create( array( 'taxonomy' => 'product_tag' ) ),
		);

		$id = $this->created_id(
			$this->add_product(
				array_merge(
					array(
						'product_category' => array( $this->categories['Hoodies'] ),
						'product_tags'     => $tags,
					),
					$this->card(
						array(
							'primary_product_cat' => (string) $this->categories['Hoodies'],
							'primary_product_tag' => (string) $tags[1],
						)
					)
				)
			)
		);

		$this->assertSame( $tags[1], (int) get_post_meta( $id, 'rank_math_primary_product_tag', true ) );
		$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_primary_product_cat' ) );
	}

	/**
	 * Render the card and return its HTML.
	 *
	 * @param RankMathSeoIntegration $integration Integration.
	 * @param int                    $product_id  Product to edit, 0 for the add form.
	 *
	 * @return string
	 */
	private function render( RankMathSeoIntegration $integration, int $product_id = 0 ): string {
		wp_set_current_user( $this->shop_manager_id );
		ob_start();
		$integration->render_card( $product_id ? wc_get_product( $product_id ) : null, (bool) $product_id );
		return (string) ob_get_clean();
	}

	/**
	 * The primary term select of a rendered card.
	 *
	 * @param string $html     Card HTML.
	 * @param string $taxonomy Taxonomy slug.
	 *
	 * @return string The select's HTML, '' when absent.
	 */
	private function primary_select( string $html, string $taxonomy = 'product_cat' ): string {
		$name = RankMathSeoIntegration::FIELD_PREFIX . 'primary_' . $taxonomy;

		return preg_match( '/<select[^>]+name="' . $name . '".*?<\/select>/s', $html, $match ) ? $match[0] : '';
	}

	public function test_the_add_form_offers_pillar_content_unticked_and_a_primary_category_fed_by_the_category_field() {
		$html = $this->render( $this->make_integration() );

		$this->assertMatchesRegularExpression( '/<input type="hidden" name="storesuite_rank_math_pillar_content" value="off">/', $html );
		$this->assertMatchesRegularExpression( '/<input type="checkbox"[^>]+name="storesuite_rank_math_pillar_content" value="on"(?![^>]*checked)[^>]*>/', $html );

		$select = $this->primary_select( $html );
		$this->assertStringContainsString( 'data-primary-term-source="#product_category"', $select );
		// Nothing is selected on a new product yet: only "None" until categories are chosen.
		$this->assertSame( 1, substr_count( $select, '<option' ) );
		$this->assertMatchesRegularExpression( '/<option value="0"[^>]*>/', $select );
	}

	public function test_the_edit_form_offers_only_the_products_categories_with_the_stored_primary_selected() {
		$id = $this->product_with_primary_sale();
		update_post_meta( $id, 'rank_math_pillar_content', 'on' );

		$html   = $this->render( $this->make_integration(), $id );
		$select = $this->primary_select( $html );

		$this->assertMatchesRegularExpression( '/<input type="checkbox"[^>]+name="storesuite_rank_math_pillar_content" value="on"[^>]*checked/', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $this->categories['Sale'] . '"\s+selected=\'selected\'>Sale<\/option>/', $select );
		$this->assertMatchesRegularExpression( '/<option value="' . $this->categories['Hoodies'] . '"\s*>Hoodies<\/option>/', $select );
		$this->assertStringNotContainsString( 'Jackets', $select );
	}

	public function test_a_stored_primary_category_the_product_no_longer_has_is_not_offered() {
		$id = $this->product_with_primary_sale();
		wp_set_object_terms( $id, array( $this->categories['Hoodies'] ), 'product_cat' );

		$select = $this->primary_select( $this->render( $this->make_integration(), $id ) );

		$this->assertStringNotContainsString( 'Sale', $select );
		$this->assertStringNotContainsString( 'selected', $select );
	}

	public function test_no_primary_term_choice_without_a_primary_taxonomy_for_products() {
		$this->assertSame( '', $this->primary_select( $this->render( $this->make_integration( array( 'titles.pt_product_primary_taxonomy' => false ) ) ) ) );

		add_filter( 'rank_math/admin/disable_primary_term', '__return_true' );
		$this->assertSame( '', $this->primary_select( $this->render( $this->make_integration() ) ) );
	}

	public function test_a_brand_primary_taxonomy_is_fed_by_the_brand_field() {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			$this->markTestSkipped( 'This WooCommerce version has no product brands.' );
		}

		$select = $this->primary_select( $this->render( $this->make_integration( array( 'titles.pt_product_primary_taxonomy' => 'product_brand' ) ) ), 'product_brand' );

		$this->assertStringContainsString( 'data-primary-term-source="#product_brand"', $select );
	}
}
