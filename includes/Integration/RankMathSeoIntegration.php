<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

use WC_Product;

/**
 * Lets shop managers edit a product's Rank Math SEO settings from the
 * StoreSuite product add/edit form.
 *
 * Renders a tabbed "SEO (Rank Math)" card on the generic
 * `storesuite_product_form_after_main_cards` hook and writes Rank Math's
 * native `rank_math_*` post meta once the product has been saved, so values
 * round-trip with Rank Math's own editor in wp-admin.
 */
class RankMathSeoIntegration extends RankMathSeoBase {

	/**
	 * Prefix of the form field names this integration owns.
	 */
	const FIELD_PREFIX = 'storesuite_rank_math_';

	/**
	 * Hidden marker posted by the SEO card.
	 */
	const FORM_MARKER = 'storesuite_rank_math_seo';

	/**
	 * Constructor. Bails unless Rank Math is the selected dashboard SEO editor.
	 */
	public function __construct() {
		if ( ! $this->is_rank_math_active() ) {
			return;
		}

		add_action( 'storesuite_product_form_after_main_cards', array( $this, 'render_card' ), 10, 2 );
		add_action( 'storesuite_new_product_added', array( $this, 'save' ) );
		add_action( 'storesuite_product_updated', array( $this, 'save' ) );
		// Priority 20: after Assets has enqueued the product form script this one depends on.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_field_prefix(): string {
		return self::FIELD_PREFIX;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_form_marker(): string {
		return self::FORM_MARKER;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key       Meta key without the prefix.
	 * @param int    $object_id Product ID.
	 *
	 * @return mixed
	 */
	protected function get_meta( string $key, int $object_id ) {
		return get_post_meta( $object_id, self::META_PREFIX . $key, true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key       Meta key without the prefix.
	 * @param mixed  $value     Sanitized value.
	 * @param int    $object_id Product ID.
	 *
	 * @return void
	 */
	protected function set_meta( string $key, $value, int $object_id ): void {
		if ( '' === $value || array() === $value || null === $value ) {
			delete_post_meta( $object_id, self::META_PREFIX . $key );
			return;
		}

		update_post_meta( $object_id, self::META_PREFIX . $key, wp_slash( $value ) );
	}

	/**
	 * Rank Math's SEO title template for products, used when the override is empty.
	 *
	 * @return string
	 */
	protected function get_title_template(): string {
		return (string) $this->get_rank_math_setting( 'titles.pt_product_title', '%title% %sep% %sitename%' );
	}

	/**
	 * Rank Math's meta description template for products. Rank Math uses the
	 * product's short description before this template.
	 *
	 * @return string
	 */
	protected function get_description_template(): string {
		return (string) $this->get_rank_math_setting( 'titles.pt_product_description', '' );
	}

	/**
	 * Render the "SEO (Rank Math)" card on the product add/edit form.
	 *
	 * Nothing is rendered when Rank Math hides its panel on products or the
	 * current user may not edit any of the card's tabs.
	 *
	 * @param WC_Product|null $product      Product being edited, null on the add form.
	 * @param bool            $is_edit_mode Whether this is the edit form.
	 *
	 * @return void
	 */
	public function render_card( $product, $is_edit_mode ) {
		if ( ! $this->is_panel_enabled() ) {
			return;
		}

		$tabs = $this->get_tabs();

		if ( ! $tabs ) {
			return;
		}

		$post_id = $product instanceof WC_Product ? $product->get_id() : 0;

		storesuite_get_template_part(
			'common/seo-rank-math',
			'',
			array(
				'product'        => $product,
				'is_edit_mode'   => (bool) $is_edit_mode,
				'card_id'        => 'storesuite-rank-math-seo',
				'form_marker'    => self::FORM_MARKER,
				'field_prefix'   => self::FIELD_PREFIX,
				'seo_tabs'       => $tabs,
				'seo_fields'     => $this->get_fields(),
				'seo_values'     => $this->get_values( $post_id ),
				'advanced_panel' => $this->get_advanced_card_args(
					'pt_product',
					$post_id ? (string) get_permalink( $post_id ) : '',
					$post_id ? get_the_title( $post_id ) : ''
				),
				'object_label'   => __( 'product', 'storesuite' ),
				'title_template' => $this->get_title_template(),
				'desc_template'  => $this->get_description_template(),
				'desc_help'      => __( 'Leave blank to use the product’s short description, or Rank Math’s description template for products when there is none.', 'storesuite' ),
			)
		);
	}

	/**
	 * Persist the posted SEO fields once the product has been created or updated.
	 *
	 * The product controller has already verified the form nonce and the
	 * `manage_woocommerce` capability before these actions fire. This also
	 * requires the card marker, Rank Math's product panel to be enabled and
	 * permission to edit this product; each field is then gated by its
	 * Rank Math capability through the field registry.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	public function save( $product_id ) {
		$product_id = absint( $product_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before the save actions fire.
		if ( ! $product_id || empty( $_POST[ self::FORM_MARKER ] ) ) {
			return;
		}

		if ( ! $this->is_panel_enabled() || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$this->save_fields( $product_id );
	}

	/**
	 * Whether Rank Math shows its SEO panel on products, as its own metabox decides.
	 *
	 * @return bool
	 */
	protected function is_panel_enabled(): bool {
		/** This filter is documented in Rank Math's `Helper::get_allowed_post_types()`. */
		return false !== apply_filters( 'rank_math/metabox/add_seo_metabox', $this->get_rank_math_setting( 'titles.pt_product_add_meta_box', true ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's own filter.
	}

	/**
	 * Whether the current request is the dashboard's product add/edit form.
	 *
	 * @return bool
	 */
	protected function is_product_form_page(): bool {
		return storesuite_is_dashboard_page()
			&& ( storesuite_is_endpoint_url( 'add-new-product' ) || storesuite_is_endpoint_url( 'edit-product' ) );
	}

	/**
	 * ID of the product being edited, 0 on the add form.
	 *
	 * @return int
	 */
	protected function get_editing_product_id(): int {
		return absint( get_query_var( 'edit-product' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The product adapter reads these from the title, short and long
	 * description, SKU and focus keyword fields.
	 *
	 * @return string[]
	 */
	protected function get_live_variable_names(): array {
		return array( 'title', 'seo_title', 'excerpt', 'seo_description', 'focuskw', 'keywords', 'wc_sku', 'wc_shortdesc', 'id' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{recommended: array<string, string>, others: array<string, string>}
	 */
	protected function get_variable_menu(): array {
		return array(
			'recommended' => array(
				'title'    => __( 'Title', 'storesuite' ),
				'sep'      => __( 'Separator', 'storesuite' ),
				'sitename' => __( 'Site title', 'storesuite' ),
			),
			'others'      => array(
				'excerpt'      => __( 'Excerpt', 'storesuite' ),
				'focuskw'      => __( 'Focus keyword', 'storesuite' ),
				'wc_shortdesc' => __( 'Product short description', 'storesuite' ),
				'wc_sku'       => __( 'Product SKU', 'storesuite' ),
				'wc_price'     => __( 'Product price', 'storesuite' ),
				'wc_brand'     => __( 'Product brand', 'storesuite' ),
				'sitedesc'     => __( 'Tagline', 'storesuite' ),
				'currentdate'  => __( 'Current date', 'storesuite' ),
				'currentday'   => __( 'Current day', 'storesuite' ),
				'currentmonth' => __( 'Current month', 'storesuite' ),
				'currentyear'  => __( 'Current year', 'storesuite' ),
			),
		);
	}

	/**
	 * Rank Math's value of one variable for a stored product.
	 *
	 * Rank Math only sets up its variable replacer on the front end at `wp`
	 * and in wp-admin, so it is set up here if needed.
	 *
	 * @param string $name      Variable name without the percent signs.
	 * @param int    $object_id Product ID.
	 *
	 * @return string|null
	 */
	protected function resolve_variable( string $name, int $object_id ) {
		$post = get_post( $object_id );

		if ( ! $post || ! class_exists( '\RankMath\Helper' ) || ! function_exists( 'rank_math' ) ) {
			return null;
		}

		$rank_math = rank_math();

		if ( empty( $rank_math->variables ) ) {
			return null;
		}

		$rank_math->variables->setup();

		return (string) \RankMath\Helper::replace_vars( '%' . $name . '%', $post );
	}

	/**
	 * Data localized for the snippet preview script.
	 *
	 * @return array
	 */
	public function get_script_data(): array {
		return $this->get_preview_config(
			$this->get_title_template(),
			$this->get_description_template(),
			$this->get_editing_product_id()
		);
	}

	/**
	 * Load the snippet preview script on the product add/edit form only.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_product_form_page() || ! $this->is_panel_enabled() || ! $this->get_tabs() ) {
			return;
		}

		$this->enqueue_preview_script(
			'storesuite_product_rank_math_seo_script',
			'product-seo-rank-math.js',
			array( 'storesuite_product_script' ),
			'StoreSuite_ProductRankMathSeo',
			$this->get_script_data()
		);
	}
}
