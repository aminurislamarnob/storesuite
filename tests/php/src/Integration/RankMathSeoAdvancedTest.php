<?php
/**
 * Tests for the Advanced tab of the Rank Math SEO card on the product form.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Canonical URL, robots, advanced robots and breadcrumb title on products.
 * Rank Math is not installed on CI, so its touch points are faked by
 * `RankMathFakeEnvironment`; values land in real post meta under Rank Math's
 * native keys.
 */
class RankMathSeoAdvancedTest extends StoreSuiteTestCase {

	/**
	 * Product under test.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Set up the test fixture.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->product_id = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => 'Blue Hoodie',
			)
		);
		wp_set_current_user( $this->shop_manager_id );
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
	 * Build the integration in a fake Rank Math environment.
	 *
	 * @param array $options See `RankMathFakeEnvironment`. By default the
	 *                       user may edit the General and Advanced tabs.
	 *
	 * @return RankMathSeoIntegration
	 */
	private function make_integration( array $options = array() ): RankMathSeoIntegration {
		$options = array_merge(
			array(
				'titles.pt_product_add_meta_box' => true,
				'__caps'                         => array( 'onpage_general', 'onpage_advanced' ),
			),
			$options
		);

		return new class( $options ) extends RankMathSeoIntegration {
			use RankMathFakeEnvironment;
		};
	}

	/**
	 * Post the card the way the product form does: marker plus fields, slashed like real request data.
	 *
	 * @param array $fields Field values keyed by Rank Math meta key (without prefix).
	 *
	 * @return void
	 */
	private function post_card( array $fields ): void {
		$_POST = array( RankMathSeoIntegration::FORM_MARKER => '1' );

		foreach ( $fields as $key => $value ) {
			$_POST[ RankMathSeoIntegration::FIELD_PREFIX . $key ] = wp_slash( $value );
		}
	}

	public function test_explicit_robots_directives_are_saved_as_rank_maths_directive_list() {
		$this->post_card(
			array(
				'robots' => array(
					'mode'         => 'custom',
					'index'        => 'noindex',
					'nofollow'     => '1',
					'noimageindex' => '1',
					'bogus'        => '1',
				),
			)
		);

		$this->make_integration()->save( $this->product_id );

		$this->assertSame( array( 'noindex', 'nofollow', 'noimageindex' ), get_post_meta( $this->product_id, 'rank_math_robots', true ) );
	}

	public function test_choosing_the_default_robots_clears_the_override_so_rank_maths_robots_apply_again() {
		update_post_meta( $this->product_id, 'rank_math_robots', array( 'noindex', 'nofollow' ) );
		$this->post_card(
			array(
				// The custom inputs still post when hidden; the mode decides.
				'robots' => array(
					'mode'     => 'default',
					'index'    => 'noindex',
					'nofollow' => '1',
				),
			)
		);

		$this->make_integration()->save( $this->product_id );

		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_robots' ) );
	}

	public function test_an_explicit_index_follow_is_stored_rather_than_read_as_inherit() {
		$this->post_card( array( 'robots' => array( 'mode' => 'custom' ) ) );

		$this->make_integration()->save( $this->product_id );

		$this->assertSame( array( 'index' ), get_post_meta( $this->product_id, 'rank_math_robots', true ) );
	}

	public function test_explicit_advanced_robots_are_saved_as_rank_maths_directive_map() {
		$this->post_card(
			array(
				'advanced_robots' => array(
					'mode'              => 'custom',
					'max-snippet'       => array(
						'enabled' => '1',
						'value'   => ' 120 ',
					),
					'max-video-preview' => array(
						// Unticked: its value is ignored.
						'value' => '30',
					),
					'max-image-preview' => array(
						'enabled' => '1',
						'value'   => 'standard',
					),
				),
			)
		);

		$this->make_integration()->save( $this->product_id );

		$this->assertSame(
			array(
				'max-snippet'       => '120',
				'max-image-preview' => 'standard',
			),
			get_post_meta( $this->product_id, 'rank_math_advanced_robots', true )
		);
	}

	public function test_invalid_advanced_robots_values_fall_back_to_rank_maths_own_defaults() {
		$this->post_card(
			array(
				'advanced_robots' => array(
					'mode'              => 'custom',
					'max-snippet'       => array(
						'enabled' => '1',
						'value'   => 'lots',
					),
					'max-video-preview' => array(
						'enabled' => '1',
						'value'   => '-7',
					),
					'max-image-preview' => array(
						'enabled' => '1',
						'value'   => 'huge',
					),
				),
			)
		);

		$this->make_integration()->save( $this->product_id );

		$this->assertSame(
			array(
				'max-snippet'       => '-1',
				'max-video-preview' => '-1',
				'max-image-preview' => 'large',
			),
			get_post_meta( $this->product_id, 'rank_math_advanced_robots', true )
		);
	}

	public function test_choosing_the_default_advanced_robots_clears_the_override() {
		update_post_meta( $this->product_id, 'rank_math_advanced_robots', array( 'max-snippet' => '20' ) );
		$this->post_card(
			array(
				'advanced_robots' => array(
					'mode'        => 'default',
					'max-snippet' => array(
						'enabled' => '1',
						'value'   => '20',
					),
				),
			)
		);

		$this->make_integration()->save( $this->product_id );

		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_advanced_robots' ) );
	}

	public function test_the_canonical_url_is_saved_and_clearing_it_restores_the_permalink() {
		$integration = $this->make_integration();

		$this->post_card( array( 'canonical_url' => ' https://example.com/hoodies/blue?ref=a&b=1 ' ) );
		$integration->save( $this->product_id );
		$this->assertSame( 'https://example.com/hoodies/blue?ref=a&b=1', get_post_meta( $this->product_id, 'rank_math_canonical_url', true ) );

		$this->post_card( array( 'canonical_url' => '' ) );
		$integration->save( $this->product_id );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_canonical_url' ) );
	}

	public function test_a_canonical_url_that_is_not_an_absolute_web_address_is_not_stored() {
		$integration = $this->make_integration();

		foreach ( array( 'javascript:alert(1)', '/relative/path', 'ftp://example.com/file' ) as $url ) {
			update_post_meta( $this->product_id, 'rank_math_canonical_url', 'https://example.com/kept' );
			$this->post_card( array( 'canonical_url' => $url ) );

			$integration->save( $this->product_id );

			$this->assertSame( 'https://example.com/kept', get_post_meta( $this->product_id, 'rank_math_canonical_url', true ), $url );
		}
	}

	public function test_the_breadcrumb_title_saves_only_while_rank_math_breadcrumbs_are_enabled() {
		$this->post_card( array( 'breadcrumb_title' => ' Hoodie <b>blue</b> ' ) );
		$this->make_integration( array( '__breadcrumbs' => true ) )->save( $this->product_id );
		$this->assertSame( 'Hoodie blue', get_post_meta( $this->product_id, 'rank_math_breadcrumb_title', true ) );

		$this->post_card( array( 'breadcrumb_title' => 'Ignored' ) );
		$this->make_integration( array( '__breadcrumbs' => false ) )->save( $this->product_id );
		$this->assertSame( 'Hoodie blue', get_post_meta( $this->product_id, 'rank_math_breadcrumb_title', true ) );

		$this->post_card( array( 'breadcrumb_title' => '' ) );
		$this->make_integration( array( '__breadcrumbs' => true ) )->save( $this->product_id );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_breadcrumb_title' ) );
	}

	/**
	 * Data for the Advanced gates: an editor who may change General values
	 * but not Advanced ones.
	 *
	 * @return array
	 */
	public function provide_restricted_editors(): array {
		return array(
			'no onpage_advanced capability' => array( array( '__caps' => array( 'onpage_general' ) ) ),
			'Rank Math not in Advanced Mode' => array( array( '__advanced_mode' => false ) ),
		);
	}

	/**
	 * Stored Advanced values a restricted save must not change.
	 *
	 * @return array<string, mixed>
	 */
	private function protected_values(): array {
		return array(
			'rank_math_robots'           => array( 'noindex', 'nofollow' ),
			'rank_math_advanced_robots'  => array( 'max-snippet' => '50' ),
			'rank_math_canonical_url'    => 'https://example.com/original',
			'rank_math_breadcrumb_title' => 'Protected crumb',
		);
	}

	/**
	 * A full set of submitted Advanced values, as a tampered request would post them.
	 *
	 * @return array
	 */
	private function injected_advanced_fields(): array {
		return array(
			'robots'           => array(
				'mode'  => 'custom',
				'index' => 'index',
			),
			'advanced_robots'  => array( 'mode' => 'default' ),
			'canonical_url'    => 'https://attacker.example/',
			'breadcrumb_title' => '',
		);
	}

	/**
	 * @dataProvider provide_restricted_editors
	 *
	 * @param array $options Integration options.
	 */
	public function test_a_restricted_save_preserves_protected_advanced_values_even_when_they_are_submitted( array $options ) {
		foreach ( $this->protected_values() as $key => $value ) {
			update_post_meta( $this->product_id, $key, $value );
		}
		$this->post_card( array_merge( $this->injected_advanced_fields(), array( 'title' => 'Allowed title' ) ) );

		$this->make_integration( array_merge( array( '__breadcrumbs' => true ), $options ) )->save( $this->product_id );

		foreach ( $this->protected_values() as $key => $value ) {
			$this->assertSame( $value, get_post_meta( $this->product_id, $key, true ), $key );
		}
		$this->assertSame( 'Allowed title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
	}

	public function test_advanced_fields_missing_from_the_submission_are_preserved() {
		foreach ( $this->protected_values() as $key => $value ) {
			update_post_meta( $this->product_id, $key, $value );
		}
		$this->post_card( array( 'title' => 'Only the title' ) );

		$this->make_integration( array( '__breadcrumbs' => true ) )->save( $this->product_id );

		foreach ( $this->protected_values() as $key => $value ) {
			$this->assertSame( $value, get_post_meta( $this->product_id, $key, true ), $key );
		}
	}

	/**
	 * Render the card and return its HTML.
	 *
	 * @param RankMathSeoIntegration $integration Integration.
	 * @param bool                   $edit        Whether to render the edit form for the fixture product.
	 *
	 * @return string
	 */
	private function render( RankMathSeoIntegration $integration, bool $edit ): string {
		ob_start();
		$integration->render_card( $edit ? wc_get_product( $this->product_id ) : null, $edit );
		return (string) ob_get_clean();
	}

	/**
	 * The HTML of the card's Advanced panel, '' when there is none.
	 *
	 * @param string $html Card HTML.
	 *
	 * @return string
	 */
	private function advanced_panel( string $html ): string {
		return preg_match( '/<div[^>]+data-seo-panel="advanced".*/s', $html, $match ) ? $match[0] : '';
	}

	public function test_the_add_form_offers_an_advanced_tab_that_inherits_rank_maths_robots_for_products() {
		$html = $this->render(
			$this->make_integration(
				array(
					'titles.pt_product_custom_robots'   => true,
					'titles.pt_product_robots'          => array( 'noindex', 'noarchive' ),
					'titles.pt_product_advanced_robots' => array( 'max-snippet' => '40' ),
				)
			),
			false
		);

		$this->assertStringContainsString( 'data-seo-tab="advanced"', $html );
		$panel = $this->advanced_panel( $html );
		$this->assertMatchesRegularExpression( '/<option value="default" selected=\'selected\'>Default \(noindex, follow, noarchive\)<\/option>/', $panel );
		$this->assertMatchesRegularExpression( '/<option value="default" selected=\'selected\'>Default \(max-snippet:40\)<\/option>/', $panel );
		// The custom choices start from the inherited robots, as in Rank Math's own panel.
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_robots\[index\]" value="noindex"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_robots\[noarchive\]" value="1"\s+checked/', $panel );
		$this->assertDoesNotMatchRegularExpression( '/name="storesuite_rank_math_robots\[nofollow\]" value="1"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_advanced_robots\[max-snippet\]\[value\]" value="40"/', $panel );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_canonical_url"[^>]+value=""/', $panel );
		$this->assertStringNotContainsString( 'storesuite_rank_math_breadcrumb_title', $panel );
	}

	public function test_without_per_type_robots_the_defaults_are_rank_maths_global_robots() {
		$panel = $this->advanced_panel(
			$this->render(
				$this->make_integration( array( 'titles.robots_global' => array( 'nofollow' ) ) ),
				false
			)
		);

		$this->assertStringContainsString( 'Default (index, nofollow)</option>', $panel );
		$this->assertStringContainsString( 'Default (max-snippet:-1, max-video-preview:-1, max-image-preview:large)</option>', $panel );
	}

	public function test_the_edit_form_shows_the_products_explicit_advanced_values() {
		update_post_meta( $this->product_id, 'rank_math_robots', array( 'index', 'nofollow', 'nosnippet' ) );
		update_post_meta( $this->product_id, 'rank_math_advanced_robots', array( 'max-image-preview' => 'none' ) );
		update_post_meta( $this->product_id, 'rank_math_canonical_url', 'https://example.com/a?b=1&c=2' );
		update_post_meta( $this->product_id, 'rank_math_breadcrumb_title', 'Short "crumb"' );

		$panel = $this->advanced_panel( $this->render( $this->make_integration( array( '__breadcrumbs' => true ) ), true ) );

		$this->assertMatchesRegularExpression( '/<option value="custom" selected=\'selected\'>Custom<\/option>/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_robots\[index\]" value="index"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_robots\[nofollow\]" value="1"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_robots\[nosnippet\]" value="1"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/name="storesuite_rank_math_advanced_robots\[max-image-preview\]\[enabled\]" value="1"\s+checked/', $panel );
		$this->assertDoesNotMatchRegularExpression( '/name="storesuite_rank_math_advanced_robots\[max-snippet\]\[enabled\]" value="1"\s+checked/', $panel );
		$this->assertMatchesRegularExpression( '/<option value="none"\s+selected=\'selected\'>/', $panel );
		$this->assertStringContainsString( 'value="https://example.com/a?b=1&amp;c=2"', $panel );
		$this->assertStringContainsString( 'value="Short &quot;crumb&quot;"', $panel );
		// The permalink and title the overrides replace are shown as placeholders.
		$this->assertStringContainsString( 'placeholder="' . esc_attr( get_permalink( $this->product_id ) ) . '"', $panel );
		$this->assertStringContainsString( 'placeholder="Blue Hoodie"', $panel );
	}

	public function test_no_advanced_tab_is_offered_to_a_restricted_editor() {
		foreach ( $this->provide_restricted_editors() as $label => $options ) {
			$html = $this->render( $this->make_integration( $options[0] ), true );

			$this->assertStringContainsString( 'id="storesuite-rank-math-seo"', $html, $label );
			$this->assertStringNotContainsString( 'data-seo-panel="advanced"', $html, $label );
			$this->assertStringNotContainsString( 'storesuite_rank_math_robots', $html, $label );
		}
	}

	public function test_an_editor_with_only_advanced_rights_gets_a_card_with_just_the_advanced_tab() {
		$html = $this->render( $this->make_integration( array( '__caps' => array( 'onpage_advanced' ) ) ), true );

		$this->assertStringContainsString( 'data-seo-panel="advanced"', $html );
		$this->assertStringNotContainsString( 'data-seo-panel="general"', $html );
		$this->assertStringNotContainsString( 'storesuite-seo-tabs', $html );
	}
}
