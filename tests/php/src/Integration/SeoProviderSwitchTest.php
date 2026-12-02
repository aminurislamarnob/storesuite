<?php
/**
 * Tests that switching the dashboard SEO editor keeps both plugins' values.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\RankMathSeoIntegration;
use PluginizeLab\StoreSuite\Integration\RankMathSeoTermIntegration;
use PluginizeLab\StoreSuite\Integration\SeoProvider;
use PluginizeLab\StoreSuite\Integration\YoastSeoIntegration;
use PluginizeLab\StoreSuite\Integration\YoastSeoTermIntegration;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * With Yoast SEO and Rank Math SEO both active, an administrator picks
 * whose editor the dashboard forms show. Neither plugin is loaded on CI,
 * so both integrations are built as test doubles whose active check is
 * SeoProvider::resolve() for "both active" and the saved preference. Saves
 * then go through the real dashboard save actions and core term hooks, as
 * the forms trigger them, with every SEO field of both cards posted.
 */
class SeoProviderSwitchTest extends StoreSuiteTestCase {

	/**
	 * Yoast's stored term values, as Yoast keeps them in its
	 * `wpseo_taxonomy_meta` option: taxonomy => term ID => values.
	 *
	 * @var array
	 */
	public static $yoast_term_store = array();

	/**
	 * Editors built for the current "request", unhooked before the next one.
	 *
	 * @var object[]
	 */
	private $editors = array();

	/**
	 * Set up the test fixture.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		self::$yoast_term_store = array();
		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Tear down the test fixture.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->unhook_editors();
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * The editor the saved preference selects while both plugins are active.
	 *
	 * @param string $preference Saved `storesuite_seo_provider` value.
	 *
	 * @return string
	 */
	private function selected( string $preference ): string {
		return SeoProvider::resolve( true, true, $preference );
	}

	/**
	 * Unhook the editors of the previous "request", as each request builds its own.
	 *
	 * @return void
	 */
	private function unhook_editors(): void {
		foreach ( $this->editors as $editor ) {
			foreach ( array( 'storesuite_new_product_added', 'storesuite_product_updated' ) as $hook ) {
				remove_action( $hook, array( $editor, 'save' ) );
			}
			foreach ( array( 'created_term', 'edit_term' ) as $hook ) {
				remove_action( $hook, array( $editor, 'save' ), 10 );
			}
		}

		$this->editors = array();
	}

	/**
	 * Build both product editors for a saved preference.
	 *
	 * @param string $preference Saved preference.
	 *
	 * @return void
	 */
	private function make_product_editors( string $preference ): void {
		$this->unhook_editors();
		$selected = $this->selected( $preference );

		$this->editors[] = new class( SeoProvider::YOAST === $selected ) extends YoastSeoIntegration {

			/**
			 * Whether Yoast is the selected editor.
			 *
			 * @var bool
			 */
			public static $selected;

			/**
			 * Constructor.
			 *
			 * @param bool $selected Whether Yoast is the selected editor.
			 */
			public function __construct( bool $selected ) {
				self::$selected = $selected;
				parent::__construct();
			}

			/**
			 * Fake active check.
			 *
			 * @return bool
			 */
			protected function is_yoast_active(): bool {
				return self::$selected;
			}

			/**
			 * Yoast's defaults for every option.
			 *
			 * @param string $key      Option key.
			 * @param mixed  $fallback Default.
			 *
			 * @return mixed
			 */
			protected function get_yoast_option( string $key, $fallback = null ) {
				return $fallback;
			}
		};

		$this->editors[] = new class( array(
			'__active'                       => SeoProvider::RANK_MATH === $selected,
			'__caps'                         => array( 'onpage_general' ),
			'titles.pt_product_add_meta_box' => true,
		) ) extends RankMathSeoIntegration {
			use RankMathFakeEnvironment;
		};
	}

	/**
	 * Build both term editors for a saved preference.
	 *
	 * @param string $preference Saved preference.
	 *
	 * @return void
	 */
	private function make_term_editors( string $preference ): void {
		$this->unhook_editors();
		$selected = $this->selected( $preference );

		$this->editors[] = new class( SeoProvider::YOAST === $selected ) extends YoastSeoTermIntegration {

			/**
			 * Whether Yoast is the selected editor.
			 *
			 * @var bool
			 */
			public static $selected;

			/**
			 * Constructor.
			 *
			 * @param bool $selected Whether Yoast is the selected editor.
			 */
			public function __construct( bool $selected ) {
				self::$selected = $selected;
				parent::__construct();
			}

			/**
			 * Fake active check.
			 *
			 * @return bool
			 */
			protected function is_yoast_active(): bool {
				return self::$selected;
			}

			/**
			 * Yoast shows its term panel on every product taxonomy; other options are Yoast's defaults.
			 *
			 * @param string $key      Option key.
			 * @param mixed  $fallback Default.
			 *
			 * @return mixed
			 */
			protected function get_yoast_option( string $key, $fallback = null ) {
				return 0 === strpos( $key, 'display-metabox-tax-' ) ? true : $fallback;
			}

			/**
			 * Fake of Yoast's term value store.
			 *
			 * @param int    $term_id  Term ID.
			 * @param string $taxonomy Taxonomy.
			 * @param array  $values   Values.
			 *
			 * @return void
			 */
			protected function set_term_values( int $term_id, string $taxonomy, array $values ): void {
				SeoProviderSwitchTest::$yoast_term_store[ $taxonomy ][ $term_id ] = $values;
			}

			/**
			 * Fake of Yoast's term value store.
			 *
			 * @param int    $term_id  Term ID.
			 * @param string $taxonomy Taxonomy.
			 *
			 * @return array
			 */
			protected function get_term_values( int $term_id, string $taxonomy ): array {
				return SeoProviderSwitchTest::$yoast_term_store[ $taxonomy ][ $term_id ] ?? array();
			}
		};

		$this->editors[] = new class( array(
			'__active'                            => SeoProvider::RANK_MATH === $selected,
			'__caps'                              => array( 'onpage_general' ),
			'titles.tax_product_cat_add_meta_box' => true,
		) ) extends RankMathSeoTermIntegration {
			use RankMathFakeEnvironment;
		};
	}

	/**
	 * Post both cards' title and description fields, as a form showing
	 * one card (or a crafted request) could.
	 *
	 * @param string $yoast_prefix     Yoast field prefix.
	 * @param string $rank_math_prefix Rank Math field prefix.
	 * @param string $label            Text the values are made of.
	 * @param array  $extra            Other posted fields.
	 *
	 * @return void
	 */
	private function post_both_cards( string $yoast_prefix, string $rank_math_prefix, string $label, array $extra = array() ): void {
		$_POST = array_merge(
			array(
				YoastSeoIntegration::FORM_MARKER        => '1',
				YoastSeoTermIntegration::FORM_MARKER    => '1',
				RankMathSeoIntegration::FORM_MARKER     => '1',
				RankMathSeoTermIntegration::FORM_MARKER => '1',
				$yoast_prefix . 'title'                 => 'Yoast ' . $label,
				$yoast_prefix . 'metadesc'              => 'Yoast ' . $label . ' description',
				$rank_math_prefix . 'title'             => 'Rank Math ' . $label,
				$rank_math_prefix . 'description'       => 'Rank Math ' . $label . ' description',
			),
			$extra
		);
	}

	public function test_switching_the_product_editor_keeps_each_plugins_values() {
		$product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );

		// Yoast is the editor while both are active and nothing was chosen.
		$this->make_product_editors( '' );
		$this->post_both_cards( YoastSeoIntegration::FIELD_PREFIX, RankMathSeoIntegration::FIELD_PREFIX, 'first' );
		do_action( 'storesuite_product_updated', $product_id, array() );

		$this->assertSame( 'Yoast first', get_post_meta( $product_id, '_yoast_wpseo_title', true ) );
		$this->assertFalse( metadata_exists( 'post', $product_id, 'rank_math_title' ) );

		// The administrator switches to Rank Math: only Rank Math's values change.
		$this->make_product_editors( SeoProvider::RANK_MATH );
		$this->post_both_cards( YoastSeoIntegration::FIELD_PREFIX, RankMathSeoIntegration::FIELD_PREFIX, 'second' );
		do_action( 'storesuite_product_updated', $product_id, array() );

		$this->assertSame( 'Rank Math second', get_post_meta( $product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Rank Math second description', get_post_meta( $product_id, 'rank_math_description', true ) );
		$this->assertSame( 'Yoast first', get_post_meta( $product_id, '_yoast_wpseo_title', true ) );
		$this->assertSame( 'Yoast first description', get_post_meta( $product_id, '_yoast_wpseo_metadesc', true ) );

		// And back to Yoast: Rank Math's values stay as Rank Math's editor left them.
		$this->make_product_editors( SeoProvider::YOAST );
		$this->post_both_cards( YoastSeoIntegration::FIELD_PREFIX, RankMathSeoIntegration::FIELD_PREFIX, 'third' );
		do_action( 'storesuite_product_updated', $product_id, array() );

		$this->assertSame( 'Yoast third', get_post_meta( $product_id, '_yoast_wpseo_title', true ) );
		$this->assertSame( 'Rank Math second', get_post_meta( $product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Rank Math second description', get_post_meta( $product_id, 'rank_math_description', true ) );
	}

	public function test_switching_the_term_editor_keeps_each_plugins_values() {
		$term_id = (int) self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$nonce   = array( 'storesuite_edit_product_category_nonce' => wp_create_nonce( '_storesuite_edit_product_category_' ) );

		$this->make_term_editors( '' );
		$this->post_both_cards( YoastSeoTermIntegration::FIELD_PREFIX, RankMathSeoTermIntegration::FIELD_PREFIX, 'first', $nonce );
		wp_update_term( $term_id, 'product_cat', array( 'description' => 'Saved from the form' ) );

		$this->assertSame( 'Yoast first', self::$yoast_term_store['product_cat'][ $term_id ]['wpseo_title'] );
		$this->assertFalse( metadata_exists( 'term', $term_id, 'rank_math_title' ) );

		$this->make_term_editors( SeoProvider::RANK_MATH );
		$this->post_both_cards( YoastSeoTermIntegration::FIELD_PREFIX, RankMathSeoTermIntegration::FIELD_PREFIX, 'second', $nonce );
		wp_update_term( $term_id, 'product_cat', array( 'description' => 'Saved from the form again' ) );

		$this->assertSame( 'Rank Math second', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'Yoast first', self::$yoast_term_store['product_cat'][ $term_id ]['wpseo_title'] );
		$this->assertSame( 'Yoast first description', self::$yoast_term_store['product_cat'][ $term_id ]['wpseo_desc'] );

		$this->make_term_editors( SeoProvider::YOAST );
		$this->post_both_cards( YoastSeoTermIntegration::FIELD_PREFIX, RankMathSeoTermIntegration::FIELD_PREFIX, 'third', $nonce );
		wp_update_term( $term_id, 'product_cat', array( 'description' => 'Saved once more' ) );

		$this->assertSame( 'Yoast third', self::$yoast_term_store['product_cat'][ $term_id ]['wpseo_title'] );
		$this->assertSame( 'Rank Math second', get_term_meta( $term_id, 'rank_math_title', true ) );
		$this->assertSame( 'Rank Math second description', get_term_meta( $term_id, 'rank_math_description', true ) );
	}
}
