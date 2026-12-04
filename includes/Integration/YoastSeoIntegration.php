<?php

namespace PluginizeLab\StoreSuite\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WC_Product;

/**
 * Lets shop managers edit a product's Yoast SEO settings from the StoreSuite
 * product add/edit form.
 *
 * The class is fully self-contained: the product form only exposes the generic
 * `storesuite_product_form_after_main_cards` hook, and this integration renders
 * its card there and persists the values once the product has been saved.
 *
 * Every touch point with Yoast (active check, options, meta writes) is a small
 * protected method so the integration can be tested without Yoast installed.
 */
class YoastSeoIntegration {

	use YoastSeoValueRules;
	use ProductTermFields;

	/**
	 * Post meta prefix Yoast SEO stores its per-post values under.
	 */
	const META_PREFIX = '_yoast_wpseo_';

	/**
	 * Prefix of the form field names this integration owns.
	 */
	const FIELD_PREFIX = 'storesuite_yoast_';

	/**
	 * Hidden marker posted by the SEO card. Without it a product save did not
	 * come from a form showing the card, so nothing is touched.
	 */
	const FORM_MARKER = 'storesuite_yoast_seo';

	/**
	 * Constructor. Bails unless Yoast SEO is active.
	 */
	public function __construct() {
		if ( ! $this->is_yoast_active() ) {
			return;
		}

		add_action( 'storesuite_product_form_after_main_cards', array( $this, 'render_card' ), 10, 2 );
		add_action( 'storesuite_new_product_added', array( $this, 'save' ) );
		add_action( 'storesuite_product_updated', array( $this, 'save' ) );
		add_filter( 'storesuite_product_pre_save_validation', array( $this, 'validate' ), 10, 2 );
		// Priority 20: after Assets has enqueued the product form script this one depends on.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_filter( 'storesuite_ai_text_fields', array( $this, 'register_ai_fields' ) );
		add_filter( 'storesuite_ai_settings_group_labels', array( $this, 'register_ai_settings_group_label' ) );
	}

	/**
	 * Whether Yoast SEO is active.
	 *
	 * @return bool
	 */
	protected function is_yoast_active(): bool {
		return SeoProvider::YOAST === SeoProvider::selected();
	}

	/**
	 * Read one of Yoast's site-wide options.
	 *
	 * @param string $key      Option name, e.g. `enable_cornerstone_content`.
	 * @param mixed  $fallback Value when Yoast's options API is unavailable.
	 *
	 * @return mixed
	 */
	protected function get_yoast_option( string $key, $fallback = null ) {
		if ( ! class_exists( 'WPSEO_Options' ) ) {
			return $fallback;
		}

		return \WPSEO_Options::get( $key, $fallback );
	}

	/**
	 * Store a Yoast meta value, or remove it when the value is empty so
	 * Yoast's site-wide defaults keep applying.
	 *
	 * @param string $key     Yoast meta key without the prefix.
	 * @param string $value   Sanitized value.
	 * @param int    $post_id Product ID.
	 *
	 * @return void
	 */
	protected function set_meta( string $key, string $value, int $post_id ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, self::META_PREFIX . $key );
			return;
		}

		if ( class_exists( 'WPSEO_Meta' ) ) {
			\WPSEO_Meta::set_value( $key, $value, $post_id );
			return;
		}

		update_post_meta( $post_id, self::META_PREFIX . $key, wp_slash( $value ) );
	}

	/**
	 * Read a stored Yoast meta value.
	 *
	 * @param string $key     Yoast meta key without the prefix.
	 * @param int    $post_id Product ID.
	 *
	 * @return string
	 */
	protected function get_meta( string $key, int $post_id ): string {
		return (string) get_post_meta( $post_id, self::META_PREFIX . $key, true );
	}

	/**
	 * The product's primary term in a taxonomy as stored, 0 when none.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $post_id  Product ID.
	 *
	 * @return int
	 */
	protected function get_primary_term( string $taxonomy, int $post_id ): int {
		return absint( get_post_meta( $post_id, self::META_PREFIX . 'primary_' . $taxonomy, true ) );
	}

	/**
	 * Store the product's primary term in a taxonomy through Yoast's own API,
	 * so Yoast's breadcrumbs pick it up. None is stored as an empty value, as
	 * Yoast's product editor does.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $term_id  Term ID, 0 for none.
	 * @param int    $post_id  Product ID.
	 *
	 * @return void
	 */
	protected function set_primary_term( string $taxonomy, int $term_id, int $post_id ): void {
		$value = $term_id ? (string) $term_id : '';

		if ( class_exists( 'WPSEO_Primary_Term' ) ) {
			( new \WPSEO_Primary_Term( $taxonomy, $post_id ) )->set_primary_term( $value );
			return;
		}

		update_post_meta( $post_id, self::META_PREFIX . 'primary_' . $taxonomy, $value );
	}

	/**
	 * The title separator configured in Yoast, e.g. "-" or "|".
	 *
	 * @return string
	 */
	protected function get_title_separator(): string {
		if ( function_exists( 'YoastSEO' ) ) {
			return (string) YoastSEO()->helpers->options->get_title_separator();
		}

		return '-';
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
	 * Whether the current user holds Yoast's capability for advanced metadata.
	 *
	 * @return bool
	 */
	protected function current_user_has_yoast_advanced_capability(): bool {
		if ( class_exists( 'WPSEO_Capability_Utils' ) ) {
			return \WPSEO_Capability_Utils::current_user_can( 'wpseo_edit_advanced_metadata' );
		}

		return current_user_can( 'wpseo_edit_advanced_metadata' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by Yoast SEO.
	}

	/**
	 * Whether the current user may edit a product's advanced SEO settings
	 * (robots, breadcrumb title, canonical URL).
	 *
	 * Mirrors the Yoast metabox: allowed with Yoast's advanced-metadata
	 * capability, or for everyone once the site owner switches off Yoast's
	 * "security: advanced settings for authors" option. A wrong noindex or
	 * canonical can remove a product from search results, so StoreSuite does
	 * not grant more than wp-admin does unless the filter says so.
	 *
	 * @return bool
	 */
	public function can_edit_advanced(): bool {
		$allowed = $this->current_user_has_yoast_advanced_capability()
			|| false === $this->get_yoast_option( 'disableadvanced_meta', true );

		/**
		 * Filters whether the current user may edit advanced Yoast SEO settings on the product form.
		 *
		 * @param bool $allowed Whether Yoast's own rules allow it.
		 */
		return (bool) apply_filters( 'storesuite_yoast_can_edit_advanced', $allowed );
	}

	/**
	 * Whether Yoast's cornerstone content feature is switched on.
	 *
	 * @return bool
	 */
	protected function is_cornerstone_enabled(): bool {
		return (bool) $this->get_yoast_option( 'enable_cornerstone_content', false );
	}

	/**
	 * Whether Yoast's breadcrumbs are in use: switched on in Yoast, or
	 * declared by the theme. Yoast hides the breadcrumbs title otherwise.
	 *
	 * @return bool
	 */
	protected function are_breadcrumbs_enabled(): bool {
		return true === $this->get_yoast_option( 'breadcrumbs-enable', false )
			|| current_theme_supports( 'yoast-seo-breadcrumbs' );
	}

	/**
	 * Yoast's "Meta robots advanced" directives, in the order Yoast stores them.
	 *
	 * @return array<string, string> Directive => label.
	 */
	protected function get_robots_advanced_choices(): array {
		return array(
			'noimageindex' => __( 'No Image Index', 'storesuite' ),
			'noarchive'    => __( 'No Archive', 'storesuite' ),
			'nosnippet'    => __( 'No Snippet', 'storesuite' ),
		);
	}

	/**
	 * Social networks whose Yoast feature is switched on, keyed by Yoast's meta key prefix.
	 *
	 * @return array<string, string> Prefix => label.
	 */
	protected function get_social_networks(): array {
		$networks = array();

		if ( $this->get_yoast_option( 'opengraph', false ) ) {
			// Yoast's name for the Open Graph block: it feeds Facebook, WhatsApp, LinkedIn and others.
			$networks['opengraph'] = __( 'Social media appearance', 'storesuite' );
		}

		if ( $this->get_yoast_option( 'twitter', false ) ) {
			$networks['twitter'] = __( 'X appearance', 'storesuite' );
		}

		return $networks;
	}

	/**
	 * The Yoast meta keys this integration may write, mapped to their definition.
	 *
	 * This is the whitelist: a posted field that is not listed here — including
	 * one the current user is not allowed to edit — is never saved.
	 *
	 * Types: `text`, `checkbox` (stored as "1"), `url`, `choice` (only accepts its
	 * `choices` and removes the meta for its `default`), `multi` (any of its
	 * `choices`, stored comma separated in that order) and `image` (an attachment
	 * ID; the image URL is derived server-side and stored under `url_key`).
	 *
	 * @return array<string, array>
	 */
	protected function get_fields(): array {
		$fields = array(
			'focuskw'  => array( 'type' => 'text' ),
			'title'    => array( 'type' => 'text' ),
			'metadesc' => array( 'type' => 'text' ),
		);

		if ( $this->is_cornerstone_enabled() ) {
			$fields['is_cornerstone'] = array( 'type' => 'checkbox' );
		}

		foreach ( array_keys( $this->get_social_networks() ) as $network ) {
			$fields[ $network . '-title' ]       = array( 'type' => 'text' );
			$fields[ $network . '-description' ] = array( 'type' => 'text' );
			$fields[ $network . '-image-id' ]    = array(
				'type'    => 'image',
				'url_key' => $network . '-image',
			);
		}

		if ( $this->can_edit_advanced() ) {
			$fields['meta-robots-noindex']  = array(
				'type'    => 'choice',
				'choices' => array( '0', '2', '1' ),
				'default' => '0',
			);
			$fields['meta-robots-nofollow'] = array(
				'type'    => 'choice',
				'choices' => array( '0', '1' ),
				'default' => '0',
			);
			$fields['meta-robots-adv']      = array(
				'type'    => 'multi',
				'choices' => array_keys( $this->get_robots_advanced_choices() ),
			);
			$fields['canonical']            = array( 'type' => 'url' );

			if ( $this->are_breadcrumbs_enabled() ) {
				$fields['bctitle'] = array( 'type' => 'text' );
			}
		}

		return $fields;
	}

	/**
	 * Tabs shown on the card, keyed by slug. The tab strip only appears with more than one.
	 *
	 * @return array<string, string>
	 */
	protected function get_tabs(): array {
		$tabs = array(
			'seo' => __( 'SEO', 'storesuite' ),
		);

		if ( $this->get_social_networks() ) {
			$tabs['social'] = __( 'Social', 'storesuite' );
		}

		if ( $this->can_edit_advanced() ) {
			$tabs['advanced'] = __( 'Advanced', 'storesuite' );
		}

		return $tabs;
	}

	/**
	 * Taxonomies whose primary term the card sets: the product form's term
	 * fields among the taxonomies Yoast offers a primary term for. Yoast
	 * offers one for every hierarchical taxonomy of the post type
	 * (categories and brands on products), filtered by its own
	 * `wpseo_primary_term_taxonomies`.
	 *
	 * @return string[]
	 */
	protected function get_primary_term_taxonomies(): array {
		$all = array_filter(
			get_object_taxonomies( 'product', 'objects' ),
			static function ( $taxonomy ) {
				return ! empty( $taxonomy->hierarchical );
			}
		);

		/** This filter is documented in Yoast's `Primary_Term_Helper::get_primary_term_taxonomies()`. */
		$taxonomies = (array) apply_filters( 'wpseo_primary_term_taxonomies', $all, 'product', $all ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Yoast's own filter.
		$names      = array();

		foreach ( $taxonomies as $taxonomy ) {
			$names[] = is_object( $taxonomy ) && isset( $taxonomy->name ) ? (string) $taxonomy->name : (string) $taxonomy;
		}

		return array_values( array_intersect( array_keys( $this->get_term_form_fields() ), $names ) );
	}

	/**
	 * The primary term selects of the card, one per primary-term taxonomy:
	 * `name` (field name), `label`, `help`, `source` (selector of the form's
	 * term field), `terms` (term ID => name, the terms the product has) and
	 * `selected`. The product form script keeps the choices in step with the
	 * term field while the merchant edits it.
	 *
	 * @param int $post_id Product ID, 0 on the add form.
	 *
	 * @return array[]
	 */
	protected function get_primary_term_choices( int $post_id ): array {
		$choices = array();

		foreach ( $this->get_primary_term_taxonomies() as $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			$terms  = $this->get_product_term_choices( $post_id, $taxonomy );
			$stored = $post_id ? $this->get_primary_term( $taxonomy, $post_id ) : 0;

			$choices[] = array(
				'name'     => self::FIELD_PREFIX . 'primary_' . $taxonomy,
				'label'    => sprintf(
					/* translators: %s: singular taxonomy name, e.g. "category". */
					__( 'Primary %s', 'storesuite' ),
					$this->get_taxonomy_singular_label( $taxonomy )
				),
				'help'     => sprintf(
					/* translators: %s: plural taxonomy name, e.g. "product categories". */
					__( 'Yoast uses it in the product’s breadcrumbs. Choose from the %s selected for this product; with None, Yoast picks one of them.', 'storesuite' ),
					$object ? mb_strtolower( $object->labels->name ) : $taxonomy
				),
				'source'   => $this->get_term_form_fields()[ $taxonomy ]['selector'],
				'terms'    => $terms,
				'selected' => isset( $terms[ $stored ] ) ? $stored : 0,
			);
		}

		return $choices;
	}

	/**
	 * Render the "SEO (Yoast)" card on the product add/edit form.
	 *
	 * @param WC_Product|null $product      Product being edited, null on the add form.
	 * @param bool            $is_edit_mode Whether this is the edit form.
	 *
	 * @return void
	 */
	public function render_card( $product, $is_edit_mode ) {
		$post_id = $product instanceof WC_Product ? $product->get_id() : 0;
		$values  = array();

		foreach ( array_keys( $this->get_fields() ) as $key ) {
			$values[ $key ] = $post_id ? $this->get_meta( $key, $post_id ) : '';
		}

		$image_previews = array();

		foreach ( array_keys( $this->get_social_networks() ) as $network ) {
			$image_id = absint( $values[ $network . '-image-id' ] ?? 0 );
			$preview  = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'medium' ) : '';

			if ( '' === $preview ) {
				$stored_url = $post_id ? $this->get_meta( $network . '-image', $post_id ) : '';
				$preview    = $this->is_displayable_image_url( $stored_url ) ? $stored_url : '';
			}

			$image_previews[ $network ] = $preview;
		}

		storesuite_get_template_part(
			'products/product-seo-yoast',
			'',
			array(
				'product'             => $product,
				'is_edit_mode'        => (bool) $is_edit_mode,
				'form_marker'         => self::FORM_MARKER,
				'field_prefix'        => self::FIELD_PREFIX,
				'seo_tabs'            => $this->get_tabs(),
				'seo_values'          => $values,
				'title_template'      => (string) $this->get_yoast_option( 'title-product', '' ),
				'desc_template'       => (string) $this->get_yoast_option( 'metadesc-product', '' ),
				'cornerstone_enabled' => $this->is_cornerstone_enabled(),
				'social_networks'     => $this->get_social_networks(),
				'image_previews'      => $image_previews,
				'can_edit_advanced'   => $this->can_edit_advanced(),
				'robots_adv_choices'  => $this->get_robots_advanced_choices(),
				'noindex_by_default'  => (bool) $this->get_yoast_option( 'noindex-product', false ),
				'breadcrumbs_enabled' => $this->are_breadcrumbs_enabled(),
				'primary_terms'       => $this->get_primary_term_choices( $post_id ),
			)
		);
	}

	/**
	 * Persist the posted SEO fields once the product has been created or updated.
	 *
	 * The product controller has already verified the form nonce and the
	 * `manage_woocommerce` capability before these actions fire.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	public function save( $product_id ) {
		$product_id = absint( $product_id );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by ProductController before the save actions fire.
		if ( ! $product_id || empty( $_POST[ self::FORM_MARKER ] ) ) {
			return;
		}

		foreach ( $this->get_fields() as $key => $field ) {
			$name = self::FIELD_PREFIX . $key;

			if ( 'checkbox' === $field['type'] ) {
				// Unchecked checkboxes are not posted; the form marker proves the card was shown.
				$this->set_meta( $key, empty( $_POST[ $name ] ) ? '' : '1', $product_id );
				continue;
			}

			if ( 'multi' === $field['type'] ) {
				// A multi-select with nothing selected is not posted; the form marker proves the card was shown.
				$posted = isset( $_POST[ $name ] ) && is_array( $_POST[ $name ] ) ? array_map( 'sanitize_key', wp_unslash( $_POST[ $name ] ) ) : array();
				$this->set_meta( $key, implode( ',', array_intersect( $field['choices'], $posted ) ), $product_id );
				continue;
			}

			if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
				continue;
			}

			// Choice, URL and image values are not plain text. The text rule would
			// eat an encoded octet in a canonical and is not how those types are checked.
			$raw = wp_unslash( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field type below.

			if ( 'image' === $field['type'] ) {
				$this->save_image( $key, $field['url_key'], $raw, $product_id, $this->posted_yoast_image_marker( self::FIELD_PREFIX, $key ) );
				continue;
			}

			if ( 'choice' === $field['type'] ) {
				if ( ! in_array( $raw, $field['choices'], true ) ) {
					continue;
				}
				$value = $raw === $field['default'] ? '' : $raw;
			} elseif ( 'url' === $field['type'] ) {
				$value = $this->sanitize_yoast_url( $raw );
			} else {
				$value = $this->sanitize_yoast_text_field( $raw );
			}

			$this->set_meta( $key, $value, $product_id );

			// Yoast's score belongs to the keyphrase; without one, Yoast's editor drops it.
			if ( 'focuskw' === $key && '' === $value ) {
				$this->set_meta( 'linkdex', '', $product_id );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$this->save_primary_terms( $product_id );
	}

	/**
	 * The primary term posted for a taxonomy: a term ID, 0 for None, or
	 * null when the form did not post it.
	 *
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int|null
	 */
	protected function get_posted_primary_term( string $taxonomy ) {
		$name = self::FIELD_PREFIX . 'primary_' . $taxonomy;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before validation and the save actions.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by ProductController; sanitized as a term ID.
		return absint( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Store the posted primary terms. A term the saved product does not have
	 * in that taxonomy is stored as None. A taxonomy the form did not post is
	 * left alone.
	 *
	 * @param int $product_id Product ID.
	 *
	 * @return void
	 */
	protected function save_primary_terms( int $product_id ): void {
		foreach ( $this->get_primary_term_taxonomies() as $taxonomy ) {
			$term_id = $this->get_posted_primary_term( $taxonomy );

			if ( null === $term_id ) {
				continue;
			}

			if ( $term_id && ! $this->product_has_term( $product_id, $taxonomy, $term_id ) ) {
				$term_id = 0;
			}

			$this->set_primary_term( $taxonomy, $term_id, $product_id );
		}
	}

	/**
	 * Refuse a product form save whose primary term is not one of the terms
	 * selected on the form in its taxonomy.
	 *
	 * Runs on `storesuite_product_pre_save_validation`, after the product
	 * controller's nonce and capability checks and before anything is written.
	 *
	 * @param \WP_Error|null $error Result of earlier validation.
	 * @param array          $data  Sanitized product data.
	 *
	 * @return \WP_Error|null
	 */
	public function validate( $error, $data ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductController before validation runs.
		if ( empty( $_POST[ self::FORM_MARKER ] ) ) {
			return $error;
		}

		foreach ( $this->get_primary_term_taxonomies() as $taxonomy ) {
			$message = $this->get_unselected_primary_term_error(
				$taxonomy,
				(int) $this->get_posted_primary_term( $taxonomy ),
				is_array( $data ) ? $data : array()
			);

			if ( null === $message ) {
				continue;
			}

			if ( ! is_wp_error( $error ) ) {
				$error = new \WP_Error();
			}

			$error->add( 'storesuite_yoast_primary_' . $taxonomy, $message );
		}

		return $error;
	}

	/**
	 * Store a social image from its attachment ID.
	 *
	 * Only the ID comes from the browser. It must be a real image attachment, and
	 * the URL Yoast outputs is looked up here, so an arbitrary external URL can
	 * never be injected into the share image. An empty ID removes an image that
	 * was stored as an attachment. A URL with no attachment is left unwritten,
	 * because writing an empty value would delete it, unless the form's
	 * keep-or-remove marker says `remove`. The marker is never stored.
	 *
	 * @param string $id_key     Yoast meta key (without prefix) holding the attachment ID.
	 * @param string $url_key    Yoast meta key (without prefix) holding the image URL.
	 * @param string $value      Posted attachment ID.
	 * @param int    $product_id Product ID.
	 * @param string $marker     `remove` when the manager pressed Remove on a URL-only image.
	 *
	 * @return void
	 */
	protected function save_image( string $id_key, string $url_key, string $value, int $product_id, string $marker = '' ): void {
		if ( '' === $value || '0' === $value ) {
			$stored_id = $this->get_meta( $id_key, $product_id );
			if ( ( '' === $stored_id || '0' === $stored_id ) && 'remove' !== $marker ) {
				return;
			}

			$this->set_meta( $id_key, '', $product_id );
			$this->set_meta( $url_key, '', $product_id );
			return;
		}

		$image_id = absint( $value );
		$url      = $image_id && wp_attachment_is_image( $image_id ) ? wp_get_attachment_url( $image_id ) : false;

		if ( ! $url ) {
			return;
		}

		$this->set_meta( $id_key, (string) $image_id, $product_id );
		$this->set_meta( $url_key, $url, $product_id );
	}

	/**
	 * Snippet variables offered by the "Insert variable" menu, recommended ones first.
	 *
	 * Only variables the preview can resolve from the product form are listed;
	 * any other Yoast variable can still be typed by hand.
	 *
	 * @return array<int, array{name: string, label: string, recommended: bool}>
	 */
	protected function get_variables(): array {
		$recommended = array(
			'sitename' => __( 'Site title', 'storesuite' ),
			'title'    => __( 'Title', 'storesuite' ),
			'sep'      => __( 'Separator', 'storesuite' ),
		);

		$others = array(
			'excerpt'          => __( 'Excerpt', 'storesuite' ),
			'excerpt_only'     => __( 'Excerpt only', 'storesuite' ),
			'cf__sku'          => __( 'SKU', 'storesuite' ),
			'primary_category' => __( 'Primary category', 'storesuite' ),
			'category'         => __( 'Category', 'storesuite' ),
			'tag'              => __( 'Tag', 'storesuite' ),
			'focuskw'          => __( 'Focus keyphrase', 'storesuite' ),
			'sitedesc'         => __( 'Tagline', 'storesuite' ),
			'pt_single'        => __( 'Post type (singular)', 'storesuite' ),
			'pt_plural'        => __( 'Post type (plural)', 'storesuite' ),
			'currentdate'      => __( 'Current date', 'storesuite' ),
			'currentday'       => __( 'Current day', 'storesuite' ),
			'currentmonth'     => __( 'Current month', 'storesuite' ),
			'currentyear'      => __( 'Current year', 'storesuite' ),
		);

		$variables = array();

		foreach ( $recommended as $name => $label ) {
			$variables[] = array(
				'name'        => $name,
				'label'       => $label,
				'recommended' => true,
			);
		}

		foreach ( $others as $name => $label ) {
			$variables[] = array(
				'name'        => $name,
				'label'       => $label,
				'recommended' => false,
			);
		}

		return $variables;
	}

	/**
	 * Preview values for the term variables, resolved from the same taxonomies
	 * Yoast's frontend reads.
	 *
	 * Yoast's `%%category%%`, `%%primary_category%%` and `%%tag%%` read the
	 * blog taxonomies (`category`, `post_tag`) — not the product's own
	 * categories and tags — so on most products they render as nothing. The
	 * preview must not pretend otherwise, and since the product form never
	 * edits those taxonomies the values cannot change while it is open, so
	 * they are resolved here once.
	 *
	 * @param int $post_id Product ID, 0 on the add form.
	 *
	 * @return array<string, string>
	 */
	protected function get_term_replacements( int $post_id ): array {
		return array(
			'category'         => $post_id ? $this->get_term_names( $post_id, 'category' ) : '',
			'primary_category' => $post_id ? $this->get_primary_category_name( $post_id ) : '',
			'tag'              => $post_id ? $this->get_term_names( $post_id, 'post_tag' ) : '',
		);
	}

	/**
	 * Preview values for `%%date%%`, `%%modified%%` and `%%name%%`, as Yoast
	 * resolves them from the product: its dates in the site's date format and
	 * its author's display name. The add form previews the product as it will
	 * be published: today, by the current user.
	 *
	 * @param int $post_id Product ID, 0 on the add form.
	 *
	 * @return array<string, string>
	 */
	protected function get_post_replacements( int $post_id ): array {
		$format = (string) get_option( 'date_format' );
		$post   = $post_id ? get_post( $post_id ) : null;

		if ( ! $post instanceof \WP_Post ) {
			$user = wp_get_current_user();

			return array(
				'date'     => date_i18n( $format ),
				'modified' => date_i18n( $format ),
				'name'     => $user->exists() ? $user->display_name : '',
			);
		}

		return array(
			'date'     => date_i18n( $format, (int) strtotime( $post->post_date ) ),
			'modified' => date_i18n( $format, (int) strtotime( $post->post_modified ) ),
			'name'     => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
		);
	}

	/**
	 * Comma-separated names of a post's terms, as Yoast renders list variables.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return string
	 */
	private function get_term_names( int $post_id, string $taxonomy ): string {
		$terms = get_the_terms( $post_id, $taxonomy );

		if ( ! is_array( $terms ) ) {
			return '';
		}

		return implode( ', ', wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * Like Yoast's `%%primary_category%%`: the name of the primary `category`
	 * term, empty when none is set.
	 *
	 * @param int $post_id Product ID.
	 *
	 * @return string
	 */
	protected function get_primary_category_name( int $post_id ): string {
		if ( ! class_exists( 'WPSEO_Primary_Term' ) ) {
			return '';
		}

		$term = get_term( ( new \WPSEO_Primary_Term( 'category', $post_id ) )->get_primary_term() );

		return $term instanceof \WP_Term ? $term->name : '';
	}

	/**
	 * Data localized for the snippet preview script.
	 *
	 * @return array
	 */
	public function get_script_data(): array {
		$post_type = get_post_type_object( 'product' );
		$site_icon = get_site_icon_url( 32 );

		return array(
			'titleTemplate' => (string) $this->get_yoast_option( 'title-product', '%%title%% %%page%% %%sep%% %%sitename%%' ),
			'descTemplate'  => (string) $this->get_yoast_option( 'metadesc-product', '' ),
			// Yoast's page-title width assessment: 400-600px renders green.
			'titleMinWidth' => 400,
			'titleMaxWidth' => 600,
			'descMinLength' => 120,
			'descMaxLength' => 156,
			'homeUrl'       => home_url( '/' ),
			'siteIcon'      => $site_icon ? $site_icon : '',
			'variables'     => $this->get_variables(),
			// Values the form cannot supply; the script resolves the rest from the live fields.
			'replacements'  => array_merge(
				array(
					'sep'          => $this->get_title_separator(),
					'sitename'     => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
					'sitedesc'     => wp_strip_all_tags( get_bloginfo( 'description' ), true ),
					'pt_single'    => $post_type ? $post_type->labels->singular_name : '',
					'pt_plural'    => $post_type ? $post_type->labels->name : '',
					'currentdate'  => date_i18n( get_option( 'date_format' ) ),
					'currentday'   => date_i18n( 'j' ),
					'currentmonth' => date_i18n( 'F' ),
					'currentyear'  => date_i18n( 'Y' ),
					'page'         => '',
					// Yoast resolves it on term archives only.
					'term_title'   => '',
				),
				$this->get_post_replacements( $this->get_editing_product_id() ),
				$this->get_term_replacements( $this->get_editing_product_id() )
			),
			'i18n'          => array(
				'noMatches'        => __( 'No matching variables', 'storesuite' ),
				'titleFallback'    => __( 'Please provide an SEO title by editing the snippet below.', 'storesuite' ),
				'descFallback'     => __( 'Please provide a meta description by editing the snippet below. If you don’t, Google will try to find a relevant part of your product to show in the search results.', 'storesuite' ),
				'switchToDesktop'  => __( 'Switch to desktop preview', 'storesuite' ),
				'switchToMobile'   => __( 'Switch to mobile preview', 'storesuite' ),
				'recommendedGroup' => __( 'Recommended', 'storesuite' ),
			),
		);
	}

	/**
	 * Load the snippet preview script on the product add/edit form only.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_product_form_page() ) {
			return;
		}

		// Like the core assets: file mtime under SCRIPT_DEBUG so edits show up without a version bump.
		$debug   = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;
		$engine  = STORESUITE_DIR . '/assets/frontend/seo-preview.js';
		$script  = STORESUITE_DIR . '/assets/frontend/product-seo.js';
		$version = $debug && file_exists( $script ) ? (string) filemtime( $script ) : STORESUITE_PLUGIN_VERSION;

		// The shared snippet-preview engine the product adapter builds on.
		wp_enqueue_script(
			'storesuite_seo_preview_script',
			STORESUITE_PLUGIN_ASSET . '/frontend/seo-preview.js',
			array( 'jquery' ),
			$debug && file_exists( $engine ) ? (string) filemtime( $engine ) : STORESUITE_PLUGIN_VERSION,
			true
		);
		wp_enqueue_script(
			'storesuite_product_seo_script',
			STORESUITE_PLUGIN_ASSET . '/frontend/product-seo.js',
			array( 'jquery', 'storesuite_product_script', 'storesuite_seo_preview_script' ),
			$version,
			true
		);
		wp_localize_script( 'storesuite_product_seo_script', 'StoreSuite_ProductSeo', $this->get_script_data() );
	}

	/* ----------------------------------------------------------------------
	 * AI Generate for the SEO fields
	 * -------------------------------------------------------------------- */

	/**
	 * Settings key of the toggle that switches every SEO Generate button on or off.
	 */
	const AI_ENABLED_SETTING = 'storesuite_ai_field_yoast_seo';

	/**
	 * Settings keys of the two editable system instructions.
	 */
	const AI_TITLE_INSTRUCTION_SETTING       = 'storesuite_ai_instruction_yoast_title';
	const AI_DESCRIPTION_INSTRUCTION_SETTING = 'storesuite_ai_instruction_yoast_description';

	/**
	 * How much of the long description is sent as context, in characters.
	 */
	const AI_DESCRIPTION_CONTEXT_LENGTH = 2000;

	/**
	 * Default system instructions for the two kinds of SEO generation.
	 *
	 * Exposed so the AI settings page can prefill its textareas.
	 *
	 * @return array{title: string, description: string}
	 */
	public static function default_ai_instructions() {
		return array(
			'title'       => __( 'You are an expert e-commerce SEO copywriter. Write ONE title for the given platform that makes people click while staying accurate to the product. Use the focus keyphrase naturally and early when one is given. Never include the store name or any placeholders. Return only the title as plain text with no quotation marks, labels, or commentary.', 'storesuite' ),
			'description' => __( 'You are an expert e-commerce SEO copywriter. Write ONE description for the given platform that summarises the product\'s main benefit, uses the focus keyphrase naturally when one is given, and ends with a short call to action. Never include the store name or any placeholders. Return only the description as plain text with no quotation marks, labels, or commentary.', 'storesuite' ),
		);
	}

	/**
	 * The six SEO fields AI can generate: key => [ kind, platform, meta key, target length ].
	 *
	 * Social fields are only offered for networks Yoast has switched on.
	 *
	 * @return array<string, array{kind: string, platform: string, meta: string, length: int}>
	 */
	protected function get_ai_field_specs(): array {
		$specs = array(
			'yoast_title'    => array(
				'kind'     => 'title',
				'platform' => 'google',
				'meta'     => 'title',
				'length'   => 60,
			),
			'yoast_metadesc' => array(
				'kind'     => 'description',
				'platform' => 'google',
				'meta'     => 'metadesc',
				'length'   => 156,
			),
		);

		$platforms = array(
			'opengraph' => 'social',
			'twitter'   => 'x',
		);

		foreach ( array_keys( $this->get_social_networks() ) as $network ) {
			$specs[ 'yoast_' . $network . '-title' ]       = array(
				'kind'     => 'title',
				'platform' => $platforms[ $network ],
				'meta'     => $network . '-title',
				'length'   => 70,
			);
			$specs[ 'yoast_' . $network . '-description' ] = array(
				'kind'     => 'description',
				'platform' => $platforms[ $network ],
				'meta'     => $network . '-description',
				'length'   => 200,
			);
		}

		return $specs;
	}

	/**
	 * Register the SEO fields with the AI field registry.
	 *
	 * @param array $fields Registered AI text fields.
	 * @return array
	 */
	public function register_ai_fields( $fields ) {
		$instructions = self::default_ai_instructions();
		$labels       = array(
			'yoast_title'                 => __( 'SEO title suggestion', 'storesuite' ),
			'yoast_metadesc'              => __( 'Meta description suggestion', 'storesuite' ),
			'yoast_opengraph-title'       => __( 'Social title suggestion', 'storesuite' ),
			'yoast_opengraph-description' => __( 'Social description suggestion', 'storesuite' ),
			'yoast_twitter-title'         => __( 'X title suggestion', 'storesuite' ),
			'yoast_twitter-description'   => __( 'X description suggestion', 'storesuite' ),
		);

		foreach ( $this->get_ai_field_specs() as $key => $spec ) {
			$is_title = 'title' === $spec['kind'];

			$fields[ $key ] = array(
				'label'               => $labels[ $key ],
				'group'               => 'yoast_seo',
				'instruction_label'   => $is_title
					? __( 'SEO title system instruction', 'storesuite' )
					: __( 'SEO description system instruction', 'storesuite' ),
				'output'              => 'seo',
				'instruction'         => $instructions[ $spec['kind'] ],
				'instruction_setting' => $is_title ? self::AI_TITLE_INSTRUCTION_SETTING : self::AI_DESCRIPTION_INSTRUCTION_SETTING,
				'enabled_setting'     => self::AI_ENABLED_SETTING,
				'intro'               => $is_title
					? 'Write a title for the following product.'
					: 'Write a description for the following product.',
				'needs_context'       => true,
				'target'              => '#' . self::FIELD_PREFIX . $spec['meta'],
				'rows'                => $is_title ? 2 : 4,
				'length'              => $spec['length'],
				'prompt_lines'        => function ( array $context, array $request ) use ( $spec ) {
					return $this->get_ai_prompt_lines( $spec, $context, $request );
				},
			);
		}

		return $fields;
	}

	/**
	 * Name the "Yoast SEO" block on the AI settings page.
	 *
	 * @param array $labels Group labels keyed by group.
	 * @return array
	 */
	public function register_ai_settings_group_label( $labels ) {
		$labels['yoast_seo'] = __( 'Yoast SEO', 'storesuite' );
		return $labels;
	}

	/**
	 * Prompt lines specific to an SEO field: keyphrase, language, platform, length and details.
	 *
	 * @param array $spec    Field spec from get_ai_field_specs().
	 * @param array $context Sanitized form context from ProductAI.
	 * @param array $request Raw request data (the SEO card posts its keyphrase alongside).
	 * @return string[]
	 */
	protected function get_ai_prompt_lines( array $spec, array $context, array $request ): array {
		$lines = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by ProductAI::handle_generate() before this runs.
		$keyphrase = isset( $request[ self::FIELD_PREFIX . 'focuskw' ] ) ? sanitize_text_field( wp_unslash( $request[ self::FIELD_PREFIX . 'focuskw' ] ) ) : '';
		if ( '' !== $keyphrase ) {
			$lines[] = 'Focus keyphrase: ' . $keyphrase;
		}

		// The long description is context only, so markup is never sent.
		if ( '' !== $context['description'] ) {
			$details = trim( wp_strip_all_tags( $context['description'], true ) );
			if ( mb_strlen( $details ) > self::AI_DESCRIPTION_CONTEXT_LENGTH ) {
				$details = rtrim( mb_substr( $details, 0, self::AI_DESCRIPTION_CONTEXT_LENGTH ) ) . '…';
			}
			$lines[] = 'Product details: ' . $details;
		}

		return array_merge( $lines, self::get_ai_platform_lines( $spec, $this->get_site_language_name() ) );
	}

	/**
	 * The language, platform and length prompt lines shared by every SEO field.
	 *
	 * Also used by the term SEO integration, whose specs have the same shape.
	 *
	 * @param array  $spec     Field spec: kind, platform and length.
	 * @param string $language Site language as an English name.
	 * @return string[]
	 */
	public static function get_ai_platform_lines( array $spec, string $language ): array {
		$lines = array();

		$lines[] = 'Language: ' . $language;

		$platforms = array(
			'google' => 'Google search result',
			'social' => 'social media share (Facebook, LinkedIn, WhatsApp)',
			'x'      => 'X (Twitter) post',
		);
		$lines[]   = 'Platform: ' . $platforms[ $spec['platform'] ];

		if ( 'description' === $spec['kind'] && 'google' === $spec['platform'] ) {
			$lines[] = 'Length: between 120 and 156 characters.';
		} else {
			$lines[] = 'Length: at most ' . $spec['length'] . ' characters.';
		}

		return $lines;
	}

	/**
	 * The site language as an English name, e.g. "German", for the prompt.
	 *
	 * @return string
	 */
	protected function get_site_language_name(): string {
		return self::site_language_name();
	}

	/**
	 * The site language as an English name, for any integration building prompts.
	 *
	 * @return string
	 */
	public static function site_language_name(): string {
		$locale = get_locale();

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$translations = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();

		if ( isset( $translations[ $locale ]['english_name'] ) ) {
			return $translations[ $locale ]['english_name'];
		}

		$fallbacks = array(
			'de' => 'German',
			'fr' => 'French',
			'es' => 'Spanish',
			'it' => 'Italian',
			'nl' => 'Dutch',
			'pt' => 'Portuguese',
			'bn' => 'Bengali',
			'hi' => 'Hindi',
			'ar' => 'Arabic',
			'ja' => 'Japanese',
			'zh' => 'Chinese',
		);
		$prefix    = strtolower( substr( $locale, 0, 2 ) );

		return isset( $fallbacks[ $prefix ] ) ? $fallbacks[ $prefix ] : 'English';
	}
}
