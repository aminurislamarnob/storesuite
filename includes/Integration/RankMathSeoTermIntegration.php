<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

use WP_Term;

/**
 * Lets shop managers edit a term's Rank Math SEO settings from the StoreSuite
 * category, tag and brand add/edit forms.
 *
 * Renders the "SEO (Rank Math)" card on the generic
 * `storesuite_term_form_after_fields` hook and writes Rank Math's native
 * `rank_math_*` term meta on the core `created_term` / `edit_term` actions,
 * so a new term gets its SEO values on its first save (Rank Math's own panel
 * only appears once a term exists) and values round-trip with Rank Math's
 * editor in wp-admin.
 */
class RankMathSeoTermIntegration extends RankMathSeoBase {

	use TermSeoForm;

	/**
	 * Prefix of the form field names this integration owns.
	 */
	const FIELD_PREFIX = 'storesuite_rank_math_term_';

	/**
	 * Hidden marker posted by the SEO card. The core term hooks fire for every
	 * term write on the site; without the marker a save did not come from a
	 * form showing the card, so nothing is touched.
	 */
	const FORM_MARKER = 'storesuite_rank_math_term_seo';

	/**
	 * Constructor. Bails unless Rank Math is the selected dashboard SEO editor.
	 */
	public function __construct() {
		if ( ! $this->is_rank_math_active() ) {
			return;
		}

		add_action( 'storesuite_term_form_after_fields', array( $this, 'render_card' ), 10, 2 );
		add_action( 'created_term', array( $this, 'save' ), 10, 3 );
		add_action( 'edit_term', array( $this, 'save' ), 10, 3 );
		add_filter( 'storesuite_term_pre_save_validation', array( $this, 'validate' ), 10, 2 );
		// Priority 20: after Assets has enqueued the dashboard scripts.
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
	 * @param int    $object_id Term ID.
	 *
	 * @return mixed
	 */
	protected function get_meta( string $key, int $object_id ) {
		return get_term_meta( $object_id, self::META_PREFIX . $key, true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key       Meta key without the prefix.
	 * @param mixed  $value     Sanitized value.
	 * @param int    $object_id Term ID.
	 *
	 * @return void
	 */
	protected function set_meta( string $key, $value, int $object_id ): void {
		if ( '' === $value || array() === $value || null === $value ) {
			delete_term_meta( $object_id, self::META_PREFIX . $key );
			return;
		}

		update_term_meta( $object_id, self::META_PREFIX . $key, wp_slash( $value ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The term adapter reads these from the name, description and focus
	 * keyword fields.
	 *
	 * @return string[]
	 */
	protected function get_live_variable_names(): array {
		return array( 'term', 'term_description', 'focuskw', 'keywords' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{recommended: array<string, string>, others: array<string, string>}
	 */
	protected function get_variable_menu(): array {
		return array(
			'recommended' => array(
				'term'     => __( 'Term title', 'storesuite' ),
				'sep'      => __( 'Separator', 'storesuite' ),
				'sitename' => __( 'Site title', 'storesuite' ),
			),
			'others'      => array(
				'term_description' => __( 'Term description', 'storesuite' ),
				'focuskw'          => __( 'Focus keyword', 'storesuite' ),
				'sitedesc'         => __( 'Tagline', 'storesuite' ),
				'currentdate'      => __( 'Current date', 'storesuite' ),
				'currentday'       => __( 'Current day', 'storesuite' ),
				'currentmonth'     => __( 'Current month', 'storesuite' ),
				'currentyear'      => __( 'Current year', 'storesuite' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $object_id Term ID.
	 *
	 * @return WP_Term|null
	 */
	protected function get_variable_object( int $object_id ) {
		$term = get_term( $object_id );

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * Render the "SEO (Rank Math)" card on a term add/edit form.
	 *
	 * @param string       $taxonomy Taxonomy of the form's term.
	 * @param WP_Term|null $term     Term being edited, null on the add form.
	 *
	 * @return void
	 */
	public function render_card( $taxonomy, $term = null ) {
		$taxonomy = (string) $taxonomy;

		if ( ! $this->is_supported_taxonomy( $taxonomy ) ) {
			return;
		}

		$tabs = $this->get_tabs();

		if ( ! $tabs ) {
			return;
		}

		$term  = $term instanceof WP_Term ? $term : null;
		$label = $this->get_term_label( $taxonomy );

		storesuite_get_template_part(
			'common/seo-rank-math',
			'',
			array(
				'taxonomy'          => $taxonomy,
				'term'              => $term,
				'card_id'           => 'storesuite-rank-math-term-seo',
				'form_marker'       => self::FORM_MARKER,
				'field_prefix'      => self::FIELD_PREFIX,
				'seo_tabs'          => $tabs,
				'seo_fields'        => $this->get_fields(),
				'seo_values'        => $this->get_values( $term ? $term->term_id : 0 ),
				'advanced_panel'    => $this->get_term_advanced_card_args( $taxonomy, $term ),
				'object_label'      => $label,
				'title_template'    => $this->get_title_template( $taxonomy ),
				'desc_template'     => $this->get_description_template( $taxonomy ),
				'desc_help'         => sprintf(
					/* translators: %s: what is being edited: "category", "tag" or "brand". */
					__( 'Leave blank to use Rank Math’s description template for this %s.', 'storesuite' ),
					$label
				),
				'social_image_help' => $this->get_social_image_help( $taxonomy ),
			)
		);
	}

	/**
	 * The form field holding the term image Rank Math adds to the archive's
	 * Facebook tags, '' when it adds none. Rank Math's WooCommerce module
	 * does this for product categories only, and never for X.
	 *
	 * @param string $taxonomy Taxonomy of the form's term.
	 *
	 * @return string CSS selector of the field.
	 */
	protected function get_shared_term_image_field( string $taxonomy ): string {
		$forms = $this->get_term_forms();

		return 'product_cat' === $taxonomy && isset( $forms[ $taxonomy ] ) ? $forms[ $taxonomy ]['image'] : '';
	}

	/**
	 * What each network shares when its image is left empty, as help text.
	 *
	 * @param string $taxonomy Taxonomy of the form's term.
	 *
	 * @return array{facebook: string, twitter: string}
	 */
	protected function get_social_image_help( string $taxonomy ): array {
		$default = __( 'Leave empty to share Rank Math’s default share image.', 'storesuite' );

		return array(
			'facebook' => '' !== $this->get_shared_term_image_field( $taxonomy )
				? sprintf(
					/* translators: %s: what is being edited, e.g. "category". */
					__( 'Leave empty to share the %s image, or Rank Math’s default share image when there is none.', 'storesuite' ),
					$this->get_term_label( $taxonomy )
				)
				: $default,
			'twitter'  => $default,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $object_id Term ID.
	 *
	 * @return int
	 */
	protected function get_object_image_id( int $object_id ): int {
		return absint( get_term_meta( $object_id, 'thumbnail_id', true ) );
	}

	/**
	 * Arguments of the Advanced panel for a term form: the taxonomy's
	 * inherited robots, the term's own URL and name as placeholders, and,
	 * when Rank Math keeps empty archives out of search results, a note and
	 * a Default label that says `noindex` for a term that is empty (or new).
	 *
	 * @param string       $taxonomy Taxonomy of the form's term.
	 * @param WP_Term|null $term     Term being edited, null on the add form.
	 *
	 * @return array
	 */
	protected function get_term_advanced_card_args( string $taxonomy, ?WP_Term $term ): array {
		$link = $term ? get_term_link( $term ) : '';
		$args = $this->get_advanced_card_args(
			'tax_' . $taxonomy,
			is_string( $link ) ? $link : '',
			$term ? $term->name : ''
		);

		if ( $args && $this->get_rank_math_setting( 'titles.noindex_empty_taxonomies', false ) ) {
			$args['robots_note'] = sprintf(
				/* translators: %s: what is being edited: "category", "tag" or "brand". */
				__( 'Rank Math also keeps a %s with no products out of search results.', 'storesuite' ),
				$this->get_term_label( $taxonomy )
			);

			// The Default option names what Rank Math prints for this term
			// today (`Taxonomy::robots()`): noindex over the taxonomy's own
			// robots when it has them; otherwise noindex alone, as the
			// global robots no longer apply.
			if ( ! $term || $this->is_empty_term( $term ) ) {
				$own = $this->get_rank_math_setting( 'titles.tax_' . $taxonomy . '_custom_robots', false ) ? $args['robots_defaults'] : array();

				$args['robots_default_label'] = $this->describe_robots(
					array_merge( array( 'noindex' ), array_diff( $own, array( 'index', 'noindex' ) ) )
				);
			}
		}

		return $args;
	}

	/**
	 * Whether Rank Math treats a term as empty and keeps its archive out of
	 * search results (`Taxonomy::noindex_term()`): it has no products and
	 * none of its child terms has any. A new term is always empty.
	 *
	 * @param WP_Term $term Term.
	 *
	 * @return bool
	 */
	protected function is_empty_term( WP_Term $term ): bool {
		if ( 0 !== (int) $term->count ) {
			return false;
		}

		$children = get_terms(
			array(
				'taxonomy' => $term->taxonomy,
				'parent'   => $term->term_id,
				'number'   => 1,
				'fields'   => 'ids',
			)
		);

		return empty( $children ) || is_wp_error( $children );
	}

	/**
	 * Rank Math's SEO title template for a taxonomy's archives, with the
	 * default its own term panel previews when the setting was never saved.
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return string
	 */
	protected function get_title_template( string $taxonomy ): string {
		return (string) $this->get_rank_math_setting( 'titles.tax_' . $taxonomy . '_title', '%term% %sep% %sitename%' );
	}

	/**
	 * Rank Math's meta description template for a taxonomy's archives, with
	 * the default its own term panel previews when the setting was never saved.
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return string
	 */
	protected function get_description_template( string $taxonomy ): string {
		return (string) $this->get_rank_math_setting( 'titles.tax_' . $taxonomy . '_description', '%term_description%' );
	}

	/**
	 * Persist the posted SEO fields once the term has been created or updated.
	 *
	 * Runs on the core `created_term` / `edit_term` actions, which fire for
	 * every term write on the site, so every gate is checked here: the card
	 * marker, the taxonomy (whitelist, public, Rank Math's per-taxonomy panel
	 * toggle), the dashboard's `manage_woocommerce` capability, permission to
	 * edit this term, and the add or edit form's own nonce. Each field is then
	 * gated by its Rank Math capability through the field registry; fields
	 * that are not posted or not editable keep their stored values.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID (unused).
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return void
	 */
	public function save( $term_id, $tt_id, $taxonomy ) {
		$term_id  = absint( $term_id );
		$taxonomy = (string) $taxonomy;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The form nonce is checked in verify_term_form_nonce(); these hooks also fire for term writes that never showed the card.
		if ( ! $term_id || empty( $_POST[ self::FORM_MARKER ] ) ) {
			return;
		}

		if ( ! $this->is_supported_taxonomy( $taxonomy ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		if ( ! $this->verify_term_form_nonce( $taxonomy ) ) {
			return;
		}

		$this->save_fields( $term_id );
	}

	/**
	 * Refuse a term form save the card cannot store as posted, e.g. a
	 * canonical URL that is not a full web address.
	 *
	 * Runs on `storesuite_term_pre_save_validation`, after the term
	 * controller's nonce and capability checks and before the term is
	 * created or updated.
	 *
	 * @param \WP_Error|null $error    Result of earlier validation.
	 * @param string         $taxonomy Taxonomy of the form's term.
	 *
	 * @return \WP_Error|null
	 */
	public function validate( $error, $taxonomy ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the term controller before validation runs.
		if ( empty( $_POST[ self::FORM_MARKER ] ) || ! $this->is_supported_taxonomy( (string) $taxonomy ) ) {
			return $error;
		}

		return $this->add_validation_errors( $error, $this->get_posted_field_errors() );
	}

	/**
	 * Whether the card may show, and the fields may save, for a taxonomy.
	 *
	 * Mirrors Rank Math's own term panel gate (`Helper::get_allowed_taxonomies()`):
	 * the taxonomy must be public and its "Add SEO Controls" setting
	 * (`titles.tax_{taxonomy}_add_meta_box`) on. Like Rank Math, a missing
	 * setting counts as off. It must also be one of the dashboard's taxonomies.
	 *
	 * @param string $taxonomy Taxonomy name.
	 *
	 * @return bool
	 */
	protected function is_supported_taxonomy( string $taxonomy ): bool {
		if ( ! in_array( $taxonomy, $this->get_supported_taxonomies(), true ) ) {
			return false;
		}

		$taxonomy_object = get_taxonomy( $taxonomy );

		if ( ! $taxonomy_object || empty( $taxonomy_object->public ) ) {
			return false;
		}

		return false !== $this->get_rank_math_setting( 'titles.tax_' . $taxonomy . '_add_meta_box', false );
	}

	/**
	 * Data localized for the term snippet preview script.
	 *
	 * @param string       $taxonomy Taxonomy of the form's term.
	 * @param WP_Term|null $term     Term being edited, null on the add form.
	 *
	 * @return array
	 */
	public function get_script_data( string $taxonomy, ?WP_Term $term = null ): array {
		return array_merge(
			$this->get_preview_config(
				$this->get_title_template( $taxonomy ),
				$this->get_description_template( $taxonomy ),
				$term ? $term->term_id : 0
			),
			array(
				'taxonomy'       => $taxonomy,
				// The live form fields the preview reads, per taxonomy.
				'fields'         => $this->get_form_field_selectors( $taxonomy ),
				// The term image the Facebook preview falls back to, if any.
				'termImageField' => $this->get_shared_term_image_field( $taxonomy ),
				// The term archive path the live slug is appended to.
				'urlBase'        => $this->get_preview_url_base( $taxonomy, $term ),
			)
		);
	}

	/**
	 * Load the snippet preview script on the term add/edit forms only,
	 * mirroring the card's own gates.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$taxonomy = $this->get_form_taxonomy();

		if ( ! $taxonomy || ! $this->is_supported_taxonomy( $taxonomy ) || ! $this->get_tabs() ) {
			return;
		}

		$this->enqueue_preview_script(
			'storesuite_term_rank_math_seo_script',
			'term-seo-rank-math.js',
			array(),
			'StoreSuite_TermRankMathSeo',
			$this->get_script_data( $taxonomy, $this->get_editing_term( $taxonomy ) )
		);

		// The tag pages do not load wp.media on their own; the social image pickers need it.
		if ( $this->can_edit_social() ) {
			wp_enqueue_media();
		}
	}
}
