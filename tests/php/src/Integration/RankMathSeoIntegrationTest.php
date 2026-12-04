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

		return new class( array( '__active' => $active ) + $options ) extends RankMathSeoIntegration {
			use RankMathFakeEnvironment;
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

	public function test_backslashes_in_titles_and_descriptions_are_dropped_as_rank_math_drops_them() {
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_general', 'onpage_social' ) ) );
		$this->post_card(
			array(
				'title'                => 'Path \\ title',
				'description'          => 'Saved in C:\\path',
				'facebook_description' => 'FB C:\\path',
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( 'Path  title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Saved in C:path', get_post_meta( $this->product_id, 'rank_math_description', true ) );
		$this->assertSame( 'FB C:path', get_post_meta( $this->product_id, 'rank_math_facebook_description', true ) );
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

	public function test_saving_the_social_tab_writes_rank_maths_native_facebook_and_x_overrides() {
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$this->post_card(
			array(
				'facebook_title'       => 'Share <b>this</b> %title%',
				'facebook_description' => 'Warm "fleece", it\'s 100% cotton.',
				'twitter_title'        => 'X title',
				'twitter_description'  => 'X description',
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( 'Share this %title%', get_post_meta( $this->product_id, 'rank_math_facebook_title', true ) );
		$this->assertSame( 'Warm "fleece", it\'s 100% cotton.', get_post_meta( $this->product_id, 'rank_math_facebook_description', true ) );
		$this->assertSame( 'X title', get_post_meta( $this->product_id, 'rank_math_twitter_title', true ) );
		$this->assertSame( 'X description', get_post_meta( $this->product_id, 'rank_math_twitter_description', true ) );
	}

	public function test_social_values_survive_a_submission_from_an_editor_without_social_permission() {
		update_post_meta( $this->product_id, 'rank_math_facebook_title', 'Protected FB title' );
		update_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', 'off' );
		update_post_meta( $this->product_id, 'rank_math_twitter_title', 'Protected X title' );
		update_post_meta( $this->product_id, 'rank_math_facebook_image_id', '42' );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_general' ) ) );
		$this->post_card(
			array(
				'title'                 => 'Allowed title',
				'facebook_title'        => 'Injected',
				'twitter_use_facebook'  => 'on',
				'twitter_title'         => '',
				'facebook_image_id'     => '',
				'facebook_image_marker' => 'remove',
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( 'Allowed title', get_post_meta( $this->product_id, 'rank_math_title', true ) );
		$this->assertSame( 'Protected FB title', get_post_meta( $this->product_id, 'rank_math_facebook_title', true ) );
		$this->assertSame( 'off', get_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', true ) );
		$this->assertSame( 'Protected X title', get_post_meta( $this->product_id, 'rank_math_twitter_title', true ) );
		$this->assertSame( '42', get_post_meta( $this->product_id, 'rank_math_facebook_image_id', true ) );
	}

	public function test_x_uses_the_facebook_data_unless_the_editor_turns_that_off() {
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );

		// Unticked: only the hidden "off" value is posted.
		$this->post_card( array( 'twitter_use_facebook' => 'off' ) );
		$integration->save( $this->product_id );
		$this->assertSame( 'off', get_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', true ) );

		// Ticked again: Rank Math's default (absent means use Facebook) applies.
		$this->post_card( array( 'twitter_use_facebook' => 'on' ) );
		$integration->save( $this->product_id );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_twitter_use_facebook' ) );

		// Anything else is not a choice the card offers.
		update_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', 'off' );
		$this->post_card( array( 'twitter_use_facebook' => 'maybe' ) );
		$integration->save( $this->product_id );
		$this->assertSame( 'off', get_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', true ) );
	}

	public function test_clearing_a_social_override_removes_it_so_rank_maths_fallback_applies_again() {
		update_post_meta( $this->product_id, 'rank_math_facebook_title', 'Old FB title' );
		update_post_meta( $this->product_id, 'rank_math_facebook_description', 'Old FB description' );
		update_post_meta( $this->product_id, 'rank_math_twitter_title', 'Old X title' );
		update_post_meta( $this->product_id, 'rank_math_twitter_description', 'Old X description' );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$this->post_card(
			array(
				'facebook_title'       => '',
				'facebook_description' => '  ',
				'twitter_title'        => '',
				'twitter_description'  => '<b></b>',
			)
		);

		$integration->save( $this->product_id );

		foreach ( array( 'facebook_title', 'facebook_description', 'twitter_title', 'twitter_description' ) as $key ) {
			$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_' . $key ), $key );
		}
	}

	/**
	 * Create an attachment of the given mime type.
	 *
	 * @param string $mime Mime type.
	 * @param string $file File path relative to the uploads directory.
	 *
	 * @return int
	 */
	private function make_attachment( string $mime, string $file ): int {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => $mime,
				'file'           => $file,
			)
		);
	}

	public function test_a_chosen_social_image_saves_both_the_attachment_id_rank_math_outputs_and_its_url() {
		$facebook = $this->make_attachment( 'image/jpeg', '2026/11/share.jpg' );
		$x        = $this->make_attachment( 'image/png', '2026/11/x.png' );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$this->post_card(
			array(
				'facebook_image_id' => (string) $facebook,
				'twitter_image_id'  => (string) $x,
			)
		);

		$integration->save( $this->product_id );

		$this->assertSame( (string) $facebook, get_post_meta( $this->product_id, 'rank_math_facebook_image_id', true ) );
		$this->assertSame( wp_get_attachment_url( $facebook ), get_post_meta( $this->product_id, 'rank_math_facebook_image', true ) );
		$this->assertSame( (string) $x, get_post_meta( $this->product_id, 'rank_math_twitter_image_id', true ) );
		$this->assertSame( wp_get_attachment_url( $x ), get_post_meta( $this->product_id, 'rank_math_twitter_image', true ) );
	}

	public function test_an_id_that_is_not_an_image_attachment_changes_nothing() {
		$existing = $this->make_attachment( 'image/png', '2026/11/existing.png' );
		update_post_meta( $this->product_id, 'rank_math_facebook_image_id', (string) $existing );
		update_post_meta( $this->product_id, 'rank_math_facebook_image', 'https://example.com/existing.png' );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );

		foreach ( array( (string) $this->make_attachment( 'application/pdf', '2026/11/manual.pdf' ), (string) $this->product_id, '999999', 'abc' ) as $posted ) {
			$this->post_card( array( 'facebook_image_id' => $posted ) );
			$integration->save( $this->product_id );

			$this->assertSame( (string) $existing, get_post_meta( $this->product_id, 'rank_math_facebook_image_id', true ), $posted );
			$this->assertSame( 'https://example.com/existing.png', get_post_meta( $this->product_id, 'rank_math_facebook_image', true ), $posted );
		}
	}

	public function test_removing_a_social_image_clears_both_values_so_the_fallback_image_is_shared() {
		$image = $this->make_attachment( 'image/jpeg', '2026/11/share.jpg' );
		update_post_meta( $this->product_id, 'rank_math_twitter_image_id', (string) $image );
		update_post_meta( $this->product_id, 'rank_math_twitter_image', wp_get_attachment_url( $image ) );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$this->post_card(
			array(
				'twitter_image_id'     => '',
				'twitter_image_marker' => 'remove',
			)
		);

		$integration->save( $this->product_id );

		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_twitter_image_id' ) );
		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_twitter_image' ) );
	}

	public function test_a_url_only_social_image_survives_a_save_unless_it_is_removed() {
		// Imported or set by code: a URL without an attachment ID.
		update_post_meta( $this->product_id, 'rank_math_facebook_image', 'https://cdn.example.com/share.jpg' );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );
		$this->post_card(
			array(
				'facebook_image_id'     => '',
				'facebook_image_marker' => 'keep',
			)
		);
		$integration->save( $this->product_id );

		$this->assertSame( 'https://cdn.example.com/share.jpg', get_post_meta( $this->product_id, 'rank_math_facebook_image', true ) );

		$this->post_card(
			array(
				'facebook_image_id'     => '',
				'facebook_image_marker' => 'remove',
			)
		);
		$integration->save( $this->product_id );

		$this->assertFalse( metadata_exists( 'post', $this->product_id, 'rank_math_facebook_image' ) );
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

	public function test_an_ampersand_rank_math_stores_encoded_reads_back_as_typed() {
		// Rank Math's own save encodes & in its text fields.
		update_post_meta( $this->product_id, 'rank_math_title', 'Fish &amp; chips' );
		update_post_meta( $this->product_id, 'rank_math_description', 'Fish &amp; chips, &quot;fresh&quot;' );
		update_post_meta( $this->product_id, 'rank_math_facebook_description', 'FB fish &amp; chips' );
		update_post_meta( $this->product_id, 'rank_math_twitter_description', 'X fish &amp; chips' );
		set_query_var( 'edit-product', $this->product_id );

		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_general', 'onpage_social' ) ) );
		$html        = $this->render( $integration, true );
		$social      = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) )->get_script_data()['social'];
		set_query_var( 'edit-product', '' );

		$this->assertStringContainsString( 'value="Fish &amp; chips"', $html );
		$this->assertStringContainsString( '>Fish &amp; chips, &quot;fresh&quot;</textarea>', $html );
		$this->assertStringContainsString( '>FB fish &amp; chips</textarea>', $html );
		$this->assertStringContainsString( '>X fish &amp; chips</textarea>', $html );
		$this->assertStringNotContainsString( '&amp;amp;', $html );
		$this->assertSame( 'Fish & chips', $social['seoTitle'] );
		$this->assertSame( 'Fish & chips, "fresh"', $social['seoDescription'] );
	}

	public function test_no_card_is_shown_without_an_editable_tab_or_when_rank_math_hides_its_product_panel() {
		$this->assertSame( '', $this->render( $this->make_integration( true, array( '__caps' => array() ) ), true ) );
		$this->assertSame( '', $this->render( $this->make_integration( true, array( 'titles.pt_product_add_meta_box' => false ) ), true ) );
	}

	public function test_the_social_tab_shows_facebook_and_x_overrides_with_previews_for_editors_with_social_permission() {
		$image = $this->make_attachment( 'image/jpeg', '2026/11/share.jpg' );
		update_post_meta( $this->product_id, 'rank_math_facebook_title', 'Stored "FB" title' );
		update_post_meta( $this->product_id, 'rank_math_facebook_description', 'Stored FB <description>' );
		update_post_meta( $this->product_id, 'rank_math_facebook_image_id', (string) $image );
		update_post_meta( $this->product_id, 'rank_math_facebook_image', wp_get_attachment_url( $image ) );
		update_post_meta( $this->product_id, 'rank_math_twitter_title', 'Stored X title' );

		$html = $this->render( $this->make_integration( true, array( '__caps' => array( 'onpage_general', 'onpage_social' ) ) ), true );

		$this->assertStringContainsString( 'data-seo-tab="general"', $html );
		$this->assertStringContainsString( 'data-seo-tab="social"', $html );
		$this->assertStringContainsString( 'data-seo-panel="social"', $html );
		$this->assertStringContainsString( 'value="Stored &quot;FB&quot; title"', $html );
		$this->assertStringContainsString( '>Stored FB &lt;description&gt;</textarea>', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_facebook_image_id"[^>]+value="' . $image . '"/', $html );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_url( $image ) . '"', $html );
		$this->assertStringContainsString( 'value="Stored X title"', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_twitter_image_id"[^>]+value=""/', $html );
		$this->assertStringContainsString( 'data-social-preview="facebook"', $html );
		$this->assertStringContainsString( 'data-social-preview="twitter"', $html );
	}

	public function test_x_is_shown_using_the_facebook_data_until_that_is_turned_off() {
		$integration = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) );

		$html = $this->render( $integration, true );
		// The hidden "off" goes first, so an unticked box still posts a value.
		$this->assertMatchesRegularExpression( '/<input type="hidden" name="storesuite_rank_math_twitter_use_facebook" value="off">\\s*<input[^>]+type="checkbox"[^>]+name="storesuite_rank_math_twitter_use_facebook"[^>]+value="on"[^>]+checked/', $html );

		update_post_meta( $this->product_id, 'rank_math_twitter_use_facebook', 'off' );
		$html = $this->render( $integration, true );
		$this->assertDoesNotMatchRegularExpression( '/name="storesuite_rank_math_twitter_use_facebook"[^>]+value="on"[^>]+checked/', $html );
	}

	public function test_the_social_tab_follows_the_social_permission_alone() {
		$general_only = $this->render( $this->make_integration( true, array( '__caps' => array( 'onpage_general' ) ) ), true );
		$this->assertStringNotContainsString( 'data-seo-panel="social"', $general_only );
		$this->assertStringNotContainsString( 'storesuite_rank_math_facebook_title', $general_only );

		$social_only = $this->render( $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) ), false );
		$this->assertStringContainsString( 'data-seo-panel="social"', $social_only );
		$this->assertStringNotContainsString( 'data-seo-panel="general"', $social_only );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="storesuite_rank_math_facebook_title"[^>]+value=""/', $social_only );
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

	public function test_the_social_previews_fall_back_to_rank_maths_default_share_image_and_card_type() {
		$default = $this->make_attachment( 'image/jpeg', '2026/11/default-share.jpg' );
		$data    = $this->make_integration(
			true,
			array(
				'__caps'                     => array( 'onpage_general', 'onpage_social' ),
				'titles.open_graph_image_id' => $default,
				'titles.open_graph_image'    => 'https://example.com/stale-url.jpg',
			)
		)->get_script_data();

		$this->assertSame( wp_get_attachment_url( $default ), $data['social']['defaultImage'] );
		$this->assertSame( 'summary_large_image', $data['social']['twitterCardType'] );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), $data['social']['domain'] );

		$data = $this->make_integration(
			true,
			array(
				'__caps'                   => array( 'onpage_social' ),
				'titles.open_graph_image'  => 'https://example.com/default.jpg',
				'titles.twitter_card_type' => 'summary',
			)
		)->get_script_data();

		$this->assertSame( 'https://example.com/default.jpg', $data['social']['defaultImage'] );
		$this->assertSame( 'summary', $data['social']['twitterCardType'] );
	}

	public function test_without_the_general_tab_the_social_previews_fall_back_to_the_stored_seo_title_and_description() {
		update_post_meta( $this->product_id, 'rank_math_title', 'Stored SEO title' );
		update_post_meta( $this->product_id, 'rank_math_description', 'Stored SEO description' );
		set_query_var( 'edit-product', $this->product_id );

		$data = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) )->get_script_data();
		set_query_var( 'edit-product', '' );

		$this->assertSame( 'Stored SEO title', $data['social']['seoTitle'] );
		$this->assertSame( 'Stored SEO description', $data['social']['seoDescription'] );
	}

	/**
	 * An image attachment whose metadata lists a thumbnail and a large size.
	 *
	 * @param string $name File name without extension.
	 *
	 * @return int
	 */
	private function make_sized_image( string $name ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => '2026/11/' . $name . '.jpg',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'file'   => '2026/11/' . $name . '.jpg',
				'width'  => 1600,
				'height' => 900,
				'sizes'  => array(
					'thumbnail' => array(
						'file'      => $name . '-150x150.jpg',
						'width'     => 150,
						'height'    => 150,
						'mime-type' => 'image/jpeg',
					),
					'large'     => array(
						'file'      => $name . '-1024x576.jpg',
						'width'     => 1024,
						'height'    => 576,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);

		return $id;
	}

	public function test_the_social_previews_share_the_product_image_at_a_large_size() {
		$image = $this->make_sized_image( 'hoodie' );
		set_post_thumbnail( $this->product_id, $image );
		set_query_var( 'edit-product', $this->product_id );

		$data = $this->make_integration( true, array( '__caps' => array( 'onpage_social' ) ) )->get_script_data();
		set_query_var( 'edit-product', '' );

		// The form's own image field holds the 150px thumbnail; a share card needs more.
		$this->assertStringEndsWith( '/2026/11/hoodie-1024x576.jpg', $data['social']['shareImages'][ $image ] );
	}

	public function test_the_preview_has_no_social_data_without_social_permission() {
		$data = $this->make_integration( true, array( '__caps' => array( 'onpage_general' ) ) )->get_script_data();

		$this->assertArrayNotHasKey( 'social', $data );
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
