<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Shared base of the Rank Math SEO editors on the StoreSuite dashboard forms.
 *
 * Holds what the product and taxonomy editors have in common: every touch
 * point with Rank Math (active check, settings, capabilities, Advanced Mode,
 * variable resolution) as a small protected method so PHPUnit can run
 * without Rank Math, the permission-filtered field registry, and the save
 * loop that writes Rank Math's native `rank_math_*` meta.
 *
 * Rank Math has no server-side per-field capability check of its own (its
 * metabox gates fields in JavaScript only), so the registry is the gate: a
 * field the current user may not edit is not listed, and `save_fields()`
 * never writes a field that is not listed or not posted.
 *
 * Subclasses define the form field prefix, the form marker, the object meta
 * reads and writes, and the fields they offer. Each tab of the card renders
 * the template `common/rank-math/panel-{tab}`.
 */
abstract class RankMathSeoBase {

	/**
	 * Meta key prefix Rank Math stores its per-object values under (post and term meta alike).
	 */
	const META_PREFIX = 'rank_math_';

	/**
	 * Rank Math's cap on focus keywords per object (`rank_math/focus_keyword/maxtags`).
	 */
	const MAX_FOCUS_KEYWORDS = 5;

	/**
	 * Prefix of the form field names this editor owns.
	 *
	 * @return string
	 */
	abstract protected function get_field_prefix(): string;

	/**
	 * Name of the hidden marker posted by the card. Without it a save did not
	 * come from a form showing the card, so nothing is touched.
	 *
	 * @return string
	 */
	abstract protected function get_form_marker(): string;

	/**
	 * Read a stored Rank Math value.
	 *
	 * @param string $key       Meta key without the `rank_math_` prefix.
	 * @param int    $object_id Object ID.
	 *
	 * @return mixed
	 */
	abstract protected function get_meta( string $key, int $object_id );

	/**
	 * Store a Rank Math value, or remove it when empty so Rank Math's
	 * templates and defaults apply again (as Rank Math's own editor does).
	 *
	 * @param string $key       Meta key without the `rank_math_` prefix.
	 * @param mixed  $value     Sanitized value.
	 * @param int    $object_id Object ID.
	 *
	 * @return void
	 */
	abstract protected function set_meta( string $key, $value, int $object_id ): void;

	/**
	 * Whether Rank Math is the selected dashboard SEO editor.
	 *
	 * @return bool
	 */
	protected function is_rank_math_active(): bool {
		return SeoProvider::RANK_MATH === SeoProvider::selected();
	}

	/**
	 * Read one of Rank Math's settings.
	 *
	 * @param string $key      Dotted key, e.g. `titles.pt_product_title` or `general.setup_mode`.
	 * @param mixed  $fallback Value when the setting is missing or Rank Math is unavailable.
	 *
	 * @return mixed Rank Math normalizes `on`/`off` to booleans.
	 */
	protected function get_rank_math_setting( string $key, $fallback = false ) {
		if ( ! class_exists( '\RankMath\Helper' ) ) {
			return $fallback;
		}

		return \RankMath\Helper::get_settings( $key, $fallback );
	}

	/**
	 * Whether the current user holds one of Rank Math's capabilities.
	 *
	 * @param string $capability Capability without the `rank_math_` prefix, e.g. `onpage_general`.
	 *
	 * @return bool
	 */
	protected function current_user_has_rank_math_capability( string $capability ): bool {
		return current_user_can( 'rank_math_' . $capability ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Registered by Rank Math's role manager.
	}

	/**
	 * Whether Rank Math runs in Advanced Mode, which its Advanced tab requires.
	 *
	 * @return bool
	 */
	protected function is_advanced_mode(): bool {
		if ( class_exists( '\RankMath\Helper' ) ) {
			return (bool) \RankMath\Helper::is_advanced_mode();
		}

		return 'advanced' === $this->get_rank_math_setting( 'general.setup_mode', 'advanced' );
	}

	/**
	 * Rank Math's value for one snippet variable on an existing object, for
	 * variables the form cannot resolve while the merchant types.
	 *
	 * @param string $name      Variable name without the percent signs.
	 * @param int    $object_id Object ID.
	 *
	 * @return string|null Null when Rank Math cannot resolve it here.
	 */
	abstract protected function resolve_variable( string $name, int $object_id );

	/**
	 * The title separator configured in Rank Math.
	 *
	 * @return string
	 */
	protected function get_title_separator(): string {
		$separator = $this->get_rank_math_setting( 'titles.title_separator', '-' );

		return is_string( $separator ) && '' !== $separator ? $separator : '-';
	}

	/**
	 * Whether the current user may edit the General tab (title, description, focus keywords).
	 *
	 * @return bool
	 */
	public function can_edit_general(): bool {
		return $this->current_user_has_rank_math_capability( 'onpage_general' );
	}

	/**
	 * The General tab fields, when the current user may edit them.
	 *
	 * @return array<string, array> Meta key (without prefix) => definition.
	 */
	protected function get_general_fields(): array {
		if ( ! $this->can_edit_general() ) {
			return array();
		}

		return array(
			'focus_keyword' => array(
				'type' => 'keywords',
				'tab'  => 'general',
			),
			'title'         => array(
				'type' => 'text',
				'tab'  => 'general',
			),
			'description'   => array(
				'type' => 'text',
				'tab'  => 'general',
			),
		);
	}

	/**
	 * The Rank Math meta keys this editor may write, mapped to their definition.
	 *
	 * This is the whitelist: a posted field that is not listed here,
	 * including one the current user may not edit, is never saved.
	 * Each definition has a `type` (how the posted value is sanitized) and a
	 * `tab` (which card tab shows it).
	 *
	 * @return array<string, array>
	 */
	protected function get_fields(): array {
		return $this->get_general_fields();
	}

	/**
	 * Tabs shown on the card, keyed by slug: only tabs with at least one editable field.
	 *
	 * @return array<string, string> Slug => label.
	 */
	protected function get_tabs(): array {
		$labels = $this->get_tab_labels();
		$tabs   = array();

		foreach ( $this->get_fields() as $field ) {
			$tab = $field['tab'];
			if ( isset( $labels[ $tab ] ) && ! isset( $tabs[ $tab ] ) ) {
				$tabs[ $tab ] = $labels[ $tab ];
			}
		}

		// Keep Rank Math's own tab order whatever order the fields were listed in.
		return array_intersect_key( $labels, $tabs );
	}

	/**
	 * Labels of every tab the card knows, in display order.
	 *
	 * @return array<string, string>
	 */
	protected function get_tab_labels(): array {
		return array(
			'general'  => __( 'General', 'storesuite' ),
			'social'   => __( 'Social', 'storesuite' ),
			'advanced' => __( 'Advanced', 'storesuite' ),
		);
	}

	/**
	 * Stored values of every listed field, empty strings for a new object.
	 *
	 * @param int $object_id Object ID, 0 on an add form.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_values( int $object_id ): array {
		$values = array();

		foreach ( array_keys( $this->get_fields() ) as $key ) {
			$values[ $key ] = $object_id ? $this->get_meta( $key, $object_id ) : '';
		}

		return $values;
	}

	/**
	 * Write the posted values of every listed field.
	 *
	 * A field that is not posted is left alone, so values the form did not
	 * show (or the user may not edit) are preserved. The caller has checked
	 * the form marker, nonce and object permissions.
	 *
	 * @param int $object_id Object ID.
	 *
	 * @return void
	 */
	protected function save_fields( int $object_id ): void {
		$prefix = $this->get_field_prefix();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by the form controller (and the caller) before saving.
		foreach ( $this->get_fields() as $key => $field ) {
			$name = $prefix . $key;

			if ( ! isset( $_POST[ $name ] ) ) {
				continue;
			}

			$value = $this->sanitize_field_value( $field, wp_unslash( $_POST[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per field type.

			if ( null === $value ) {
				continue;
			}

			$this->set_meta( $key, $value, $object_id );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Sanitize one posted value by its field type, following Rank Math's own rules.
	 *
	 * @param array $field  Field definition.
	 * @param mixed $posted Unslashed posted value.
	 *
	 * @return mixed|null Value to store (empty removes it), or null to leave the field untouched.
	 */
	protected function sanitize_field_value( array $field, $posted ) {
		if ( ! is_string( $posted ) ) {
			return null;
		}

		switch ( $field['type'] ) {
			case 'text':
				return $this->sanitize_rank_math_text( $posted );
			case 'keywords':
				return $this->sanitize_focus_keywords( $posted );
		}

		return null;
	}

	/**
	 * Rank Math's rule for its SEO title and description fields
	 * (`wp_filter_nohtml_kses`): tags are stripped, while `%variables%` and
	 * other text are kept as typed.
	 *
	 * @param string $value Unslashed posted value.
	 *
	 * @return string
	 */
	protected function sanitize_rank_math_text( string $value ): string {
		return trim( wp_kses( $value, 'strip' ) );
	}

	/**
	 * Focus keywords as Rank Math stores them: one comma-separated string,
	 * the primary keyword first, at most five, without duplicates.
	 *
	 * @param string $value Unslashed posted value.
	 *
	 * @return string
	 */
	protected function sanitize_focus_keywords( string $value ): string {
		$keywords = array();

		foreach ( explode( ',', $value ) as $keyword ) {
			$keyword = sanitize_text_field( $keyword );

			if ( '' === $keyword || in_array( mb_strtolower( $keyword ), array_map( 'mb_strtolower', $keywords ), true ) ) {
				continue;
			}

			$keywords[] = $keyword;
		}

		return implode( ',', array_slice( $keywords, 0, self::MAX_FOCUS_KEYWORDS ) );
	}

	/* ----------------------------------------------------------------------
	 * Search preview
	 * -------------------------------------------------------------------- */

	/**
	 * Variables the preview script resolves from the live form, by name.
	 *
	 * These are never resolved from the stored object, so the preview
	 * follows what the merchant is typing.
	 *
	 * @return string[]
	 */
	abstract protected function get_live_variable_names(): array;

	/**
	 * Variables offered by the "Insert variable" menu, as name => label, recommended first.
	 *
	 * Any other Rank Math variable can still be typed by hand.
	 *
	 * @return array{recommended: array<string, string>, others: array<string, string>}
	 */
	abstract protected function get_variable_menu(): array;

	/**
	 * Site-wide variable values the form cannot supply.
	 *
	 * @return array<string, string>
	 */
	protected function get_site_replacements(): array {
		return array(
			'sep'          => $this->get_title_separator(),
			'sitename'     => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
			'sitedesc'     => wp_strip_all_tags( get_bloginfo( 'description' ), true ),
			'currentdate'  => date_i18n( get_option( 'date_format' ) ),
			'currentday'   => date_i18n( 'jS' ),
			'currentmonth' => date_i18n( 'F' ),
			'currentyear'  => date_i18n( 'Y' ),
			'page'         => '',
		);
	}

	/**
	 * Rank Math's values for the variables in the templates and the menu that
	 * neither the live form nor the site-wide values cover, e.g. `%wc_price%`.
	 *
	 * Only possible for an existing object; on an add form those variables
	 * stay as typed in the preview and Rank Math resolves them on the page.
	 *
	 * @param int      $object_id Object ID, 0 on an add form.
	 * @param string[] $templates Templates whose variables need values.
	 * @param string[] $known     Variable names that already have a value.
	 *
	 * @return array<string, string>
	 */
	protected function get_object_replacements( int $object_id, array $templates, array $known ): array {
		if ( ! $object_id ) {
			return array();
		}

		$menu  = $this->get_variable_menu();
		$names = array_merge( array_keys( $menu['recommended'] ), array_keys( $menu['others'] ) );

		foreach ( $templates as $template ) {
			if ( preg_match_all( '/%([a-z0-9_]+)%/', $template, $matches ) ) {
				$names = array_merge( $names, $matches[1] );
			}
		}

		$skip         = array_merge( $known, $this->get_live_variable_names() );
		$replacements = array();

		foreach ( array_unique( $names ) as $name ) {
			if ( in_array( $name, $skip, true ) ) {
				continue;
			}

			$value = $this->resolve_variable( $name, $object_id );

			if ( null !== $value ) {
				$replacements[ $name ] = $value;
			}
		}

		return $replacements;
	}

	/**
	 * The "Insert variable" menu entries in the shape the preview engine expects.
	 *
	 * @return array<int, array{name: string, label: string, recommended: bool}>
	 */
	protected function get_variables(): array {
		$menu      = $this->get_variable_menu();
		$variables = array();

		foreach ( array( 'recommended', 'others' ) as $group ) {
			foreach ( $menu[ $group ] as $name => $label ) {
				$variables[] = array(
					'name'        => $name,
					'label'       => $label,
					'recommended' => 'recommended' === $group,
				);
			}
		}

		return $variables;
	}

	/**
	 * Preview settings shared by every Rank Math card: Rank Math's syntax and length limits.
	 *
	 * @param string $title_template       SEO title template used when the override is empty.
	 * @param string $description_template Meta description template used when the override is empty.
	 * @param int    $object_id            Object ID, 0 on an add form.
	 *
	 * @return array
	 */
	protected function get_preview_config( string $title_template, string $description_template, int $object_id ): array {
		$site_icon = get_site_icon_url( 32 );
		$site      = $this->get_site_replacements();

		return array(
			'titleTemplate'     => $title_template,
			'descTemplate'      => $description_template,
			// Rank Math writes variables as %name%, not Yoast's %%name%%.
			'variableDelimiter' => '%',
			// Rank Math scores the SEO title and description by characters.
			'titleMeasure'      => 'chars',
			'titleMinWidth'     => 30,
			'titleMaxWidth'     => 60,
			'descMinLength'     => 120,
			'descMaxLength'     => 160,
			'homeUrl'           => home_url( '/' ),
			'siteIcon'          => $site_icon ? $site_icon : '',
			'variables'         => $this->get_variables(),
			'replacements'      => array_merge(
				$this->get_object_replacements( $object_id, array( $title_template, $description_template ), array_keys( $site ) ),
				$site
			),
			'i18n'              => array(
				'noMatches'        => __( 'No matching variables', 'storesuite' ),
				'titleFallback'    => __( 'Please provide an SEO title by editing the snippet below.', 'storesuite' ),
				'descFallback'     => __( 'Please provide a meta description by editing the snippet below.', 'storesuite' ),
				'switchToDesktop'  => __( 'Switch to desktop preview', 'storesuite' ),
				'switchToMobile'   => __( 'Switch to mobile preview', 'storesuite' ),
				'recommendedGroup' => __( 'Recommended', 'storesuite' ),
			),
		);
	}

	/**
	 * Enqueue the shared snippet-preview engine and a card adapter script.
	 *
	 * @param string $handle Adapter script handle.
	 * @param string $file   Adapter file name under `assets/frontend/`.
	 * @param array  $deps   Extra dependencies of the adapter.
	 * @param string $js_name Name of the localized config global.
	 * @param array  $data   Localized config.
	 *
	 * @return void
	 */
	protected function enqueue_preview_script( string $handle, string $file, array $deps, string $js_name, array $data ): void {
		// Like the core assets: file mtime under SCRIPT_DEBUG so edits show up without a version bump.
		$debug  = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;
		$engine = STORESUITE_DIR . '/assets/frontend/seo-preview.js';
		$script = STORESUITE_DIR . '/assets/frontend/' . $file;

		wp_enqueue_script(
			'storesuite_seo_preview_script',
			STORESUITE_PLUGIN_ASSET . '/frontend/seo-preview.js',
			array( 'jquery' ),
			$debug && file_exists( $engine ) ? (string) filemtime( $engine ) : STORESUITE_PLUGIN_VERSION,
			true
		);
		wp_enqueue_script(
			$handle,
			STORESUITE_PLUGIN_ASSET . '/frontend/' . $file,
			array_merge( array( 'jquery', 'storesuite_seo_preview_script' ), $deps ),
			$debug && file_exists( $script ) ? (string) filemtime( $script ) : STORESUITE_PLUGIN_VERSION,
			true
		);
		wp_localize_script( $handle, $js_name, $data );
	}
}
