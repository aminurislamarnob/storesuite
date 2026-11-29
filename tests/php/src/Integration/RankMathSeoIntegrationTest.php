<?php
/**
 * Tests for the Rank Math SEO product form integration.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Rank Math is not installed on CI, so the integration's Rank Math touch
 * points (active check, settings, capabilities, variable resolution) are
 * overridden by a test double. Meta writes fall through to real post meta
 * under Rank Math's native keys.
 */
class RankMathSeoIntegrationTest extends StoreSuiteTestCase {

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
	 * Build the integration with Rank Math reported as active or inactive.
	 *
	 * @param bool  $active  Whether Rank Math should be the selected editor.
	 * @param array $options Rank Math settings keyed by dotted key (`titles.pt_product_title`),
	 *                       plus `__caps` (granted `rank_math_*` capabilities without the prefix),
	 *                       `__advanced_mode` and `__variables` (server-resolved values by name).
	 *
	 * @return RankMathSeoIntegration
	 */
	private function make_integration( bool $active = true, array $options = array() ): RankMathSeoIntegration {
		$options = wp_parse_args(
			$options,
			array(
				'titles.pt_product_add_meta_box' => true,
				'__caps'                         => array( 'onpage_general' ),
				'__advanced_mode'                => true,
				'__variables'                    => array(),
			)
		);

		return new class( $active, $options ) extends RankMathSeoIntegration {

			/**
			 * Whether Rank Math should look active.
			 *
			 * @var bool
			 */
			public static $active;

			/**
			 * Fake Rank Math settings and environment.
			 *
			 * @var array
			 */
			public static $options;

			/**
			 * Constructor.
			 *
			 * @param bool  $active  Whether Rank Math should look active.
			 * @param array $options Fake settings.
			 */
			public function __construct( bool $active, array $options ) {
				self::$active  = $active;
				self::$options = $options;
				parent::__construct();
			}

			/**
			 * Fake active check.
			 *
			 * @return bool
			 */
			protected function is_rank_math_active(): bool {
				return self::$active;
			}

			/**
			 * Fake Rank Math settings.
			 *
			 * @param string $key      Dotted settings key.
			 * @param mixed  $fallback Default.
			 *
			 * @return mixed
			 */
			protected function get_rank_math_setting( string $key, $fallback = false ) {
				return array_key_exists( $key, self::$options ) ? self::$options[ $key ] : $fallback;
			}

			/**
			 * Fake Rank Math capability check.
			 *
			 * @param string $capability Capability without the `rank_math_` prefix.
			 *
			 * @return bool
			 */
			protected function current_user_has_rank_math_capability( string $capability ): bool {
				return in_array( $capability, self::$options['__caps'], true );
			}

			/**
			 * Fake Advanced Mode.
			 *
			 * @return bool
			 */
			protected function is_advanced_mode(): bool {
				return (bool) self::$options['__advanced_mode'];
			}

			/**
			 * Fake variable resolution.
			 *
			 * @param string $name    Variable name.
			 * @param int    $post_id Product ID.
			 *
			 * @return string|null
			 */
			protected function resolve_variable( string $name, int $post_id ) {
				return self::$options['__variables'][ $name ] ?? null;
			}
		};
	}

	public function test_hooks_into_the_product_form_only_when_rank_math_is_the_selected_editor() {
		$active = $this->make_integration( true );
		$this->assertSame( 10, has_action( 'storesuite_product_form_after_main_cards', array( $active, 'render_card' ) ) );
		$this->assertSame( 10, has_action( 'storesuite_new_product_added', array( $active, 'save' ) ) );
		$this->assertSame( 10, has_action( 'storesuite_product_updated', array( $active, 'save' ) ) );
		$this->assertSame( 20, has_action( 'wp_enqueue_scripts', array( $active, 'enqueue_assets' ) ) );

		$inactive = $this->make_integration( false );
		$this->assertFalse( has_action( 'storesuite_product_form_after_main_cards', array( $inactive, 'render_card' ) ) );
		$this->assertFalse( has_action( 'storesuite_new_product_added', array( $inactive, 'save' ) ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', array( $inactive, 'enqueue_assets' ) ) );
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

	public function test_saving_the_product_form_writes_rank_maths_native_general_values() {
		$integration = $this->make_integration();
		$this->post_card(
			array(
				'title'         => 'Cosy <b>hoodies</b> %sep% %sitename%',
				'description'   => 'Warm "fleece" hoodie, it\'s 100% cotton.',
				'focus_keyword' => ' blue hoodie , fleece,Blue Hoodie,,cotton ',
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( 'Cosy hoodies %sep% %sitename%', get_post_meta( $this->product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Warm "fleece" hoodie, it\'s 100% cotton.', get_post_meta( $this->product_id, 'rank_math_description', true ) );
		$this->assertSame( 'blue hoodie,fleece,cotton', get_post_meta( $this->product_id, 'rank_math_focus_keyword', true ) );
	}

	public function test_focus_keywords_are_capped_at_rank_maths_five() {
		$integration = $this->make_integration();
		$this->post_card( array( 'focus_keyword' => 'one,two,three,four,five,six' ) );

		$integration->save( $this->product_id );

		$this->assertSame( 'one,two,three,four,five', get_post_meta( $this->product_id, 'rank_math_focus_keyword', true ) );
	}

	public function test_clearing_an_override_removes_it_so_the_template_applies_again() {
		update_post_meta( $this->product_id, 'rank_math_title', 'Old title' );
		update_post_meta( $this->product_id, 'rank_math_description', 'Old description' );
		update_post_meta( $this->product_id, 'rank_math_focus_keyword', 'old' );

		$integration = $this->make_integration();
		$this->post_card(
			array(
				'title'         => '',
				'description'   => '   ',
				'focus_keyword' => ' , ',
			)
		);

		$integration->save( $this->product_id );

		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_title' ) );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_description' ) );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_focus_keyword' ) );
	}

	public function test_fields_missing_from_the_submission_are_preserved() {
		update_post_meta( $this->product_id, 'rank_math_title', 'Kept title' );
		update_post_meta( $this->product_id, 'rank_math_focus_keyword', 'kept' );

		$integration = $this->make_integration();
		$this->post_card( array( 'description' => 'New description' ) );

		$integration->save( $this->product_id );

		$this->assertSame( 'Kept title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
		$this->assertSame( 'kept', get_post_meta( $this->product_id, 'rank_math_focus_keyword', true ) );
		$this->assertSame( 'New description', get_post_meta( $this->product_id, 'rank_math_description', true ) );
	}

	public function test_a_save_without_the_card_marker_changes_nothing() {
		update_post_meta( $this->product_id, 'rank_math_title', 'Kept title' );

		$integration = $this->make_integration();
		// Quick Edit shares the save path but never shows the card.
		$_POST = array( RankMathSeoIntegration::FIELD_PREFIX . 'title' => '' );

		$integration->save( $this->product_id );

		$this->assertSame( 'Kept title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
	}

	/**
	 * Data for the save gates: integration options and the acting user.
	 *
	 * @return array
	 */
	public function provide_denied_saves(): array {
		return array(
			'no onpage_general capability'  => array( array( '__caps' => array( 'onpage_social', 'onpage_advanced' ) ), 'shop_manager' ),
			'product panel disabled'        => array( array( 'titles.pt_product_add_meta_box' => false ), 'shop_manager' ),
			'user cannot edit this product' => array( array(), 'customer' ),
		);
	}

	/**
	 * @dataProvider provide_denied_saves
	 *
	 * @param array  $options Integration options.
	 * @param string $user    Fixture user acting.
	 */
	public function test_a_save_the_editor_may_not_make_preserves_every_stored_value( array $options, string $user ) {
		update_post_meta( $this->product_id, 'rank_math_title', 'Protected title' );
		update_post_meta( $this->product_id, 'rank_math_description', 'Protected description' );
		update_post_meta( $this->product_id, 'rank_math_focus_keyword', 'protected' );
		wp_set_current_user( 'customer' === $user ? $this->customer_id : $this->shop_manager_id );

		$integration = $this->make_integration( true, $options );
		$this->post_card(
			array(
				'title'         => 'Injected',
				'description'   => '',
				'focus_keyword' => 'injected',
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( 'Protected title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Protected description', get_post_meta( $this->product_id, 'rank_math_description', true ) );
		$this->assertSame( 'protected', get_post_meta( $this->product_id, 'rank_math_focus_keyword', true ) );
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

	public function test_the_add_form_offers_empty_general_fields_that_inherit_rank_maths_templates() {
		$html = $this->render(
			$this->make_integration( true, array( 'titles.pt_product_description' => '%excerpt%' ) ),
			false
		);

		$this->assertStringContainsString( 'id="storesuite-rank-math-seo"', $html );
		$this->assertStringContainsString( 'name="storesuite_rank_math_seo" value="1"', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_title"[^>]+value=""[^>]+placeholder="%title% %sep% %sitename%"/', $html );
		$this->assertMatchesRegularExpression( '/<textarea[^>]+name="storesuite_rank_math_description"[^>]+placeholder="%excerpt%"[^>]*><\/textarea>/', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_focus_keyword"[^>]+value=""/', $html );
		$this->assertStringContainsString( 'storesuite-seo-preview', $html );
	}

	public function test_the_edit_form_shows_the_products_stored_rank_math_values() {
		update_post_meta( $this->product_id, 'rank_math_title', 'Stored "title" %sep% %sitename%' );
		update_post_meta( $this->product_id, 'rank_math_description', 'Stored <description>' );
		update_post_meta( $this->product_id, 'rank_math_focus_keyword', 'hoodie,fleece' );

		$html = $this->render( $this->make_integration(), true );

		$this->assertStringContainsString( 'value="Stored &quot;title&quot; %sep% %sitename%"', $html );
		$this->assertStringContainsString( '>Stored &lt;description&gt;</textarea>', $html );
		$this->assertStringContainsString( 'value="hoodie,fleece"', $html );
	}

	public function test_no_card_is_shown_without_an_editable_tab_or_when_rank_math_hides_its_product_panel() {
		$this->assertSame( '', $this->render( $this->make_integration( true, array( '__caps' => array() ) ), true ) );
		$this->assertSame( '', $this->render( $this->make_integration( true, array( 'titles.pt_product_add_meta_box' => false ) ), true ) );
	}

	public function test_the_preview_inherits_rank_maths_product_templates_and_separator() {
		update_option( 'blogname', 'Hoodie Shop' );
		$data = $this->make_integration(
			true,
			array(
				'titles.title_separator'        => '|',
				'titles.pt_product_description' => '%excerpt%',
			)
		)->get_script_data();

		$this->assertSame( '%title% %sep% %sitename%', $data['titleTemplate'] );
		$this->assertSame( '%excerpt%', $data['descTemplate'] );
		$this->assertSame( '%', $data['variableDelimiter'] );
		$this->assertSame( '|', $data['replacements']['sep'] );
		$this->assertSame( 'Hoodie Shop', $data['replacements']['sitename'] );
	}

	public function test_the_preview_on_the_edit_form_gets_rank_maths_values_for_variables_the_form_cannot_supply() {
		set_query_var( 'edit-product', $this->product_id );
		$integration = $this->make_integration(
			true,
			array(
				'titles.pt_product_title' => '%title% from %wc_price% %sep% %sitename%',
				'__variables'             => array(
					'wc_price' => '$25.00',
					// Live values come from the form, never from the stored product.
					'title'    => 'Stale stored title',
				),
			)
		);

		$data = $integration->get_script_data();
		set_query_var( 'edit-product', '' );

		$this->assertSame( '$25.00', $data['replacements']['wc_price'] );
		$this->assertArrayNotHasKey( 'title', $data['replacements'] );
	}

	public function test_the_preview_on_the_add_form_resolves_nothing_from_a_stored_product() {
		$data = $this->make_integration(
			true,
			array(
				'titles.pt_product_title' => '%title% from %wc_price%',
				'__variables'             => array( 'wc_price' => '$25.00' ),
			)
		)->get_script_data();

		$this->assertArrayNotHasKey( 'wc_price', $data['replacements'] );
	}
}
