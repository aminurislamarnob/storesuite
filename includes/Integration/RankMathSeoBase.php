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
	 * Rank Math's advanced robots directives, in its order, with the values
	 * it prints when nothing else is set.
	 */
	const ADVANCED_ROBOTS_DEFAULTS = array(
		'max-snippet'       => '-1',
		'max-video-preview' => '-1',
		'max-image-preview' => 'large',
	);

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
	 * The stored object Rank Math resolves variables against.
	 *
	 * @param int $object_id Object ID.
	 *
	 * @return \WP_Post|\WP_Term|null Null when it does not exist.
	 */
	abstract protected function get_variable_object( int $object_id );

	/**
	 * Rank Math's value for one snippet variable on an existing object, for
	 * variables the form cannot resolve while the merchant types.
	 *
	 * Rank Math only sets up its variable replacer on the front end at `wp`
	 * and in wp-admin, so it is set up here if needed.
	 *
	 * @param string $name      Variable name without the percent signs.
	 * @param int    $object_id Object ID.
	 *
	 * @return string|null Null when Rank Math cannot resolve it here.
	 */
	protected function resolve_variable( string $name, int $object_id ) {
		$object = $this->get_variable_object( $object_id );

		if ( ! $object || ! class_exists( '\RankMath\Helper' ) || ! function_exists( 'rank_math' ) ) {
			return null;
		}

		$rank_math = rank_math();

		if ( empty( $rank_math->variables ) ) {
			return null;
		}

		$rank_math->variables->setup();

		return (string) \RankMath\Helper::replace_vars( '%' . $name . '%', $object );
	}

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
	 * Whether the current user may edit the Social tab (Facebook and X overrides).
	 *
	 * Social sharing is not a Rank Math module: its Open Graph and X tags are
	 * always printed, and its editor only checks this capability.
	 *
	 * @return bool
	 */
	public function can_edit_social(): bool {
		return $this->current_user_has_rank_math_capability( 'onpage_social' );
	}

	/**
	 * The Social tab fields, when the current user may edit them.
	 *
	 * @return array<string, array> Meta key (without prefix) => definition.
	 */
	protected function get_social_fields(): array {
		if ( ! $this->can_edit_social() ) {
			return array();
		}

		return array(
			'facebook_title'       => array(
				'type' => 'text',
				'tab'  => 'social',
			),
			'facebook_description' => array(
				'type' => 'text',
				'tab'  => 'social',
			),
			// Rank Math's output reads the attachment ID; its editor previews the URL.
			'facebook_image'       => array(
				'type'   => 'image',
				'tab'    => 'social',
				'id_key' => 'facebook_image_id',
			),
			// Absent means X reuses the Facebook values, as Rank Math reads it.
			'twitter_use_facebook' => array(
				'type'    => 'switch',
				'tab'     => 'social',
				'default' => 'on',
			),
			'twitter_title'        => array(
				'type' => 'text',
				'tab'  => 'social',
			),
			'twitter_description'  => array(
				'type' => 'text',
				'tab'  => 'social',
			),
			'twitter_image'        => array(
				'type'   => 'image',
				'tab'    => 'social',
				'id_key' => 'twitter_image_id',
			),
		);
	}

	/**
	 * Whether the current user may edit the Advanced tab (robots, canonical
	 * URL, breadcrumb title). Like Rank Math's own panel this needs both its
	 * `onpage_advanced` capability and Advanced Mode.
	 *
	 * @return bool
	 */
	public function can_edit_advanced(): bool {
		return $this->current_user_has_rank_math_capability( 'onpage_advanced' ) && $this->is_advanced_mode();
	}

	/**
	 * The Advanced tab fields, when the current user may edit them.
	 *
	 * @return array<string, array> Meta key (without prefix) => definition.
	 */
	protected function get_advanced_fields(): array {
		if ( ! $this->can_edit_advanced() ) {
			return array();
		}

		$fields = array(
			'robots'          => array(
				'type' => 'robots',
				'tab'  => 'advanced',
			),
			'advanced_robots' => array(
				'type' => 'advanced_robots',
				'tab'  => 'advanced',
			),
			'canonical_url'   => array(
				'type' => 'url',
				'tab'  => 'advanced',
			),
		);

		// Rank Math offers the breadcrumb title only while its breadcrumbs are on.
		if ( $this->are_breadcrumbs_enabled() ) {
			$fields['breadcrumb_title'] = array(
				'type' => 'plain',
				'tab'  => 'advanced',
			);
		}

		return $fields;
	}

	/**
	 * Whether Rank Math's breadcrumbs are enabled (its setting or theme support).
	 *
	 * @return bool
	 */
	protected function are_breadcrumbs_enabled(): bool {
		if ( class_exists( '\RankMath\Helper' ) ) {
			return (bool) \RankMath\Helper::is_breadcrumbs_enabled();
		}

		return current_theme_supports( 'rank-math-breadcrumbs' ) || (bool) $this->get_rank_math_setting( 'general.breadcrumbs', false );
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
		return array_merge( $this->get_general_fields(), $this->get_social_fields(), $this->get_advanced_fields() );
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

		foreach ( $this->get_fields() as $key => $field ) {
			$values[ $key ] = $object_id ? $this->get_meta( $key, $object_id ) : '';

			if ( 'text' === $field['type'] ) {
				$values[ $key ] = $this->decode_rank_math_text( $values[ $key ] );
			}

			if ( isset( $field['id_key'] ) ) {
				$values[ $field['id_key'] ] = $object_id ? $this->get_meta( $field['id_key'], $object_id ) : '';
			}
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
			if ( 'image' === $field['type'] ) {
				$this->save_image_field( $key, $field['id_key'], $object_id );
				continue;
			}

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
	 * Write a posted social image: the attachment ID Rank Math outputs and the
	 * URL its editor previews, looked up here rather than taken from the browser.
	 *
	 * The form posts `<prefix><id_key>` (the attachment ID, empty for none) and
	 * `<prefix><url_key>_marker`. An empty ID removes the image, except that an
	 * image stored as a URL only (no attachment) is kept unless the marker says
	 * `remove`. An ID that is not an image attachment changes nothing.
	 *
	 * @param string $url_key   Meta key of the image URL (without prefix).
	 * @param string $id_key    Meta key of the attachment ID (without prefix).
	 * @param int    $object_id Object ID.
	 *
	 * @return void
	 */
	protected function save_image_field( string $url_key, string $id_key, int $object_id ): void {
		$prefix = $this->get_field_prefix();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by the form controller (and the caller) before saving.
		if ( ! isset( $_POST[ $prefix . $id_key ] ) || ! is_string( $_POST[ $prefix . $id_key ] ) ) {
			return;
		}

		$posted = trim( sanitize_text_field( wp_unslash( $_POST[ $prefix . $id_key ] ) ) );
		$marker = isset( $_POST[ $prefix . $url_key . '_marker' ] ) && is_string( $_POST[ $prefix . $url_key . '_marker' ] )
			? sanitize_key( wp_unslash( $_POST[ $prefix . $url_key . '_marker' ] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $posted || '0' === $posted ) {
			$stored_id = (string) $this->get_meta( $id_key, $object_id );

			if ( ( '' === $stored_id || '0' === $stored_id ) && 'remove' !== $marker ) {
				return;
			}

			$this->set_meta( $id_key, '', $object_id );
			$this->set_meta( $url_key, '', $object_id );
			return;
		}

		$image_id = ctype_digit( $posted ) ? absint( $posted ) : 0;
		$url      = $image_id && wp_attachment_is_image( $image_id ) ? wp_get_attachment_url( $image_id ) : false;

		if ( ! $url ) {
			return;
		}

		$this->set_meta( $id_key, (string) $image_id, $object_id );
		$this->set_meta( $url_key, $url, $object_id );
	}

	/**
	 * Sanitize one posted value by its field type, following Rank Math's own rules.
	 *
	 * Every type except `image` is handled here; an image posts an attachment
	 * ID and a marker for two meta keys, see save_image_field().
	 *
	 * @param array $field  Field definition.
	 * @param mixed $posted Unslashed posted value.
	 *
	 * @return mixed|null Value to store (empty removes it), or null to leave the field untouched.
	 */
	protected function sanitize_field_value( array $field, $posted ) {
		switch ( $field['type'] ) {
			case 'robots':
				return $this->sanitize_robots( $posted );
			case 'advanced_robots':
				return $this->sanitize_advanced_robots( $posted );
			case 'primary_term':
				// "None" (0 or empty) removes it; whether the term is assigned is checked after saving.
				return is_scalar( $posted ) && absint( $posted ) ? absint( $posted ) : '';
		}

		if ( ! is_string( $posted ) ) {
			return null;
		}

		switch ( $field['type'] ) {
			case 'toggle':
				// Rank Math reads only `on`; an unticked toggle is removed.
				return 'on' === $posted ? 'on' : '';
			case 'text':
				return $this->sanitize_rank_math_text( $posted );
			case 'keywords':
				return $this->sanitize_focus_keywords( $posted );
			case 'switch':
				return $this->sanitize_switch( $field, $posted );
			case 'plain':
				return sanitize_text_field( $posted );
			case 'url':
				return $this->sanitize_canonical_url( $posted );
		}

		return null;
	}

	/**
	 * An on/off switch stored as Rank Math's `on`/`off` whose default is
	 * removed rather than stored, so Rank Math's own default applies (unlike
	 * a `toggle`, which Rank Math reads as off when absent).
	 *
	 * @param array  $field  Field definition with its `default` (`on` or `off`).
	 * @param string $posted Unslashed posted value.
	 *
	 * @return string|null Null when the value is not `on` or `off`.
	 */
	protected function sanitize_switch( array $field, string $posted ) {
		if ( 'on' !== $posted && 'off' !== $posted ) {
			return null;
		}

		return $field['default'] === $posted ? '' : $posted;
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
		// Rank Math runs `wp_filter_nohtml_kses()` on unslashed input, so its
		// `stripslashes()` drops a typed backslash; match what it stores.
		return trim( wp_kses( stripslashes( $value ), 'strip' ) );
	}

	/**
	 * A stored title or description as typed. Rank Math's text rule stores
	 * `&` as `&amp;`, and its editor and pages show it as `&` again.
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return string
	 */
	protected function decode_rank_math_text( $value ): string {
		return wp_specialchars_decode( (string) $value, ENT_QUOTES );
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
	 * Advanced tab
	 * -------------------------------------------------------------------- */

	/**
	 * Robots directives Rank Math lets an object set besides index/noindex,
	 * in its order, with their labels.
	 *
	 * @return array<string, string>
	 */
	protected function get_robots_directive_labels(): array {
		return array(
			'nofollow'     => __( 'No Follow: do not follow the links on this page', 'storesuite' ),
			'noarchive'    => __( 'No Archive: do not show a cached copy', 'storesuite' ),
			'noimageindex' => __( 'No Image Index: do not index the images on this page', 'storesuite' ),
			'nosnippet'    => __( 'No Snippet: do not show a text or video snippet', 'storesuite' ),
		);
	}

	/**
	 * Robots directives Rank Math lets an object set besides index/noindex, in its order.
	 *
	 * @return string[]
	 */
	protected function get_robots_directives(): array {
		return array_keys( $this->get_robots_directive_labels() );
	}

	/**
	 * Rank Math's advanced robots directives with their label and help text, in its order.
	 *
	 * @return array<string, array{label: string, help: string}>
	 */
	protected function get_advanced_robots_directive_labels(): array {
		return array(
			'max-snippet'       => array(
				'label' => __( 'Max Snippet', 'storesuite' ),
				'help'  => __( 'Longest text snippet in characters; -1 for no limit.', 'storesuite' ),
			),
			'max-video-preview' => array(
				'label' => __( 'Max Video Preview', 'storesuite' ),
				'help'  => __( 'Longest video preview in seconds; -1 for no limit.', 'storesuite' ),
			),
			'max-image-preview' => array(
				'label' => __( 'Max Image Preview', 'storesuite' ),
				'help'  => __( 'Largest image preview size.', 'storesuite' ),
			),
		);
	}

	/**
	 * Rank Math's image preview sizes for `max-image-preview`, with their labels.
	 *
	 * @return array<string, string>
	 */
	protected function get_image_preview_size_labels(): array {
		return array(
			'large'    => __( 'Large', 'storesuite' ),
			'standard' => __( 'Standard', 'storesuite' ),
			'none'     => __( 'None', 'storesuite' ),
		);
	}

	/**
	 * The posted robots group as Rank Math stores it.
	 *
	 * The group posts a `mode`: `default` clears the override so Rank Math's
	 * robots for this object type apply again (stored as no meta, as Rank
	 * Math reads it), `custom` stores the chosen directives explicitly. An
	 * explicit list always holds `index` or `noindex`, so it never reads as
	 * "inherit".
	 *
	 * @param mixed $posted Unslashed posted group.
	 *
	 * @return string[]|string|null Directive list, '' to inherit, null to leave the value untouched.
	 */
	protected function sanitize_robots( $posted ) {
		if ( ! is_array( $posted ) || ! isset( $posted['mode'] ) ) {
			return null;
		}

		if ( 'custom' !== $posted['mode'] ) {
			return 'default' === $posted['mode'] ? '' : null;
		}

		$robots = array( isset( $posted['index'] ) && 'noindex' === $posted['index'] ? 'noindex' : 'index' );

		foreach ( $this->get_robots_directives() as $directive ) {
			if ( ! empty( $posted[ $directive ] ) ) {
				$robots[] = $directive;
			}
		}

		return $robots;
	}

	/**
	 * The robots directives an object of this type gets when it sets none,
	 * as Rank Math's front end resolves them: the object type's own robots
	 * when its "Custom robots meta" setting is on, otherwise the global robots.
	 *
	 * @param string $scope Rank Math's settings prefix of the object type, e.g. `pt_product` or `tax_product_cat`.
	 *
	 * @return string[] `index` or `noindex` first, then the other directives in Rank Math's order.
	 */
	protected function get_inherited_robots( string $scope ): array {
		$robots = $this->get_rank_math_setting( 'titles.' . $scope . '_custom_robots', false )
			? $this->get_rank_math_setting( 'titles.' . $scope . '_robots', array() )
			: $this->get_rank_math_setting( 'titles.robots_global', array() );
		$robots = is_array( $robots ) ? $robots : array();

		$inherited = array( in_array( 'noindex', $robots, true ) ? 'noindex' : 'index' );

		foreach ( $this->get_robots_directives() as $directive ) {
			if ( in_array( $directive, $robots, true ) ) {
				$inherited[] = $directive;
			}
		}

		return $inherited;
	}

	/**
	 * The advanced robots an object of this type gets when it sets none, as
	 * Rank Math's front end resolves them: the object type's own advanced
	 * robots when its "Custom robots meta" setting is on and they are set,
	 * otherwise the global ones over Rank Math's built-in defaults.
	 *
	 * @param string $scope Rank Math's settings prefix of the object type.
	 *
	 * @return array<string, string> Directive => value; directives Rank Math would not print are left out.
	 */
	protected function get_inherited_advanced_robots( string $scope ): array {
		$robots = $this->get_rank_math_setting( 'titles.' . $scope . '_custom_robots', false )
			? $this->get_rank_math_setting( 'titles.' . $scope . '_advanced_robots', array() )
			: array();

		if ( empty( $robots ) || ! is_array( $robots ) ) {
			$global = $this->get_rank_math_setting( 'titles.advanced_robots_global', array() );
			$robots = wp_parse_args( is_array( $global ) ? $global : array(), self::ADVANCED_ROBOTS_DEFAULTS );
		}

		$inherited = array();

		foreach ( array_keys( self::ADVANCED_ROBOTS_DEFAULTS ) as $directive ) {
			// Rank Math drops directives with an empty value from its output.
			if ( ! empty( $robots[ $directive ] ) ) {
				$inherited[ $directive ] = (string) $robots[ $directive ];
			}
		}

		return $inherited;
	}

	/**
	 * The robots directives as Rank Math prints them, e.g. "noindex, follow, noarchive".
	 *
	 * @param string[] $robots Directive list.
	 *
	 * @return string
	 */
	protected function describe_robots( array $robots ): string {
		$parts = array(
			in_array( 'noindex', $robots, true ) ? 'noindex' : 'index',
			in_array( 'nofollow', $robots, true ) ? 'nofollow' : 'follow',
		);

		foreach ( array_diff( $this->get_robots_directives(), array( 'nofollow' ) ) as $directive ) {
			if ( in_array( $directive, $robots, true ) ) {
				$parts[] = $directive;
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * The advanced robots as Rank Math prints them, e.g. "max-snippet:-1, max-image-preview:large".
	 *
	 * @param array<string, string> $robots Directive map.
	 *
	 * @return string
	 */
	protected function describe_advanced_robots( array $robots ): string {
		$parts = array();

		foreach ( $robots as $directive => $value ) {
			$parts[] = $directive . ':' . $value;
		}

		return $parts ? implode( ', ', $parts ) : __( 'none', 'storesuite' );
	}

	/**
	 * Arguments the Advanced panel template needs, or none when the current
	 * user may not edit the Advanced tab.
	 *
	 * @param string $scope             Rank Math's settings prefix of the object type.
	 * @param string $canonical_default The object's own URL the canonical URL replaces, '' on an add form.
	 * @param string $crumb_default     The object's name the breadcrumb title replaces, '' on an add form.
	 *
	 * @return array
	 */
	protected function get_advanced_card_args( string $scope, string $canonical_default, string $crumb_default ): array {
		if ( ! $this->can_edit_advanced() ) {
			return array();
		}

		$robots          = $this->get_inherited_robots( $scope );
		$advanced_robots = $this->get_inherited_advanced_robots( $scope );

		return array(
			'robots_defaults'          => $robots,
			'robots_default_label'     => $this->describe_robots( $robots ),
			'advanced_robots_defaults' => $advanced_robots,
			'advanced_default_label'   => $this->describe_advanced_robots( $advanced_robots ),
			'robots_directives'        => $this->get_robots_directive_labels(),
			'advanced_directives'      => $this->get_advanced_robots_directive_labels(),
			'image_preview_sizes'      => $this->get_image_preview_size_labels(),
			'canonical_placeholder'    => '' !== $canonical_default ? $canonical_default : 'https://',
			'crumb_placeholder'        => $crumb_default,
		);
	}

	/**
	 * A canonical URL as Rank Math stores it (`esc_url_raw`), limited to
	 * absolute http(s) addresses since search engines ignore anything else.
	 *
	 * @param string $value Unslashed posted value.
	 *
	 * @return string|null The URL, '' to fall back to the permalink, or null
	 *                     to keep the stored value when the address is not usable.
	 */
	protected function sanitize_canonical_url( string $value ) {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! preg_match( '#^https?://#i', $value ) ) {
			return null;
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );

		return '' !== $url ? $url : null;
	}

	/**
	 * Problems with the posted card that must stop the form from saving, the
	 * way Rank Math's own editor refuses them: a canonical URL that is not a
	 * full web address. Only fields the current user may edit are checked,
	 * since nothing else is saved.
	 *
	 * @return array<string, string> Error code => message.
	 */
	protected function get_posted_field_errors(): array {
		$fields = $this->get_fields();
		$name   = $this->get_field_prefix() . 'canonical_url';
		$errors = array();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Validation runs after the form controller's nonce check; nothing is written here.
		if ( isset( $fields['canonical_url'], $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) {
			$posted = trim( wp_unslash( $_POST[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only checked, never stored or printed.

			if ( '' !== $posted && null === $this->sanitize_canonical_url( $posted ) ) {
				$errors['storesuite_rank_math_canonical_url'] = __( 'The canonical URL must be a full web address starting with https:// or http://.', 'storesuite' );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $errors;
	}

	/**
	 * Add validation errors to the result of earlier validation.
	 *
	 * @param \WP_Error|null       $error  Result of earlier validation.
	 * @param array<string, string> $errors Error code => message.
	 *
	 * @return \WP_Error|null Unchanged when there is nothing to add.
	 */
	protected function add_validation_errors( $error, array $errors ) {
		if ( ! $errors ) {
			return $error;
		}

		if ( ! is_wp_error( $error ) ) {
			$error = new \WP_Error();
		}

		foreach ( $errors as $code => $message ) {
			$error->add( $code, $message );
		}

		return $error;
	}

	/**
	 * The posted advanced robots group as Rank Math stores it: a map of the
	 * ticked directives to their values, in Rank Math's order.
	 *
	 * `default` clears the override so Rank Math's advanced robots for this
	 * object type apply again. `custom` stores the ticked directives;
	 * `max-snippet` and `max-video-preview` take a whole number from -1
	 * (no limit) up, `max-image-preview` one of Rank Math's sizes, and an
	 * invalid value falls back to Rank Math's default for that directive.
	 * As in Rank Math's own panel, ticking none of them clears the override.
	 *
	 * @param mixed $posted Unslashed posted group.
	 *
	 * @return array<string, string>|string|null Directive map, '' to inherit, null to leave the value untouched.
	 */
	protected function sanitize_advanced_robots( $posted ) {
		if ( ! is_array( $posted ) || ! isset( $posted['mode'] ) ) {
			return null;
		}

		if ( 'custom' !== $posted['mode'] ) {
			return 'default' === $posted['mode'] ? '' : null;
		}

		$robots = array();

		foreach ( self::ADVANCED_ROBOTS_DEFAULTS as $directive => $default ) {
			$group = isset( $posted[ $directive ] ) && is_array( $posted[ $directive ] ) ? $posted[ $directive ] : array();

			if ( empty( $group['enabled'] ) ) {
				continue;
			}

			$value = isset( $group['value'] ) && is_string( $group['value'] ) ? trim( $group['value'] ) : '';

			if ( 'max-image-preview' === $directive ) {
				$robots[ $directive ] = isset( $this->get_image_preview_size_labels()[ $value ] ) ? $value : $default;
				continue;
			}

			$robots[ $directive ] = preg_match( '/^(-1|\d+)$/', $value ) ? (string) (int) $value : $default;
		}

		return $robots ? $robots : '';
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
		$extra     = array();

		if ( $this->can_edit_social() ) {
			$extra['social'] = $this->get_social_preview_config( $object_id );
		}

		return $extra + array(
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
	 * The attachment ID of the object's own image (a product's image, a
	 * term's thumbnail), 0 when it has none.
	 *
	 * @param int $object_id Object ID.
	 *
	 * @return int
	 */
	abstract protected function get_object_image_id( int $object_id ): int;

	/**
	 * What the Facebook and X previews fall back to beyond the live form,
	 * as Rank Math's own output does.
	 *
	 * @param int $object_id Object ID, 0 on an add form.
	 *
	 * @return array{defaultImage: string, twitterCardType: string, domain: string, seoTitle: string, seoDescription: string, i18n: array}
	 */
	protected function get_social_preview_config( int $object_id ): array {
		// Rank Math outputs its default share image by attachment ID; the URL setting is its editor's copy.
		$image_id = absint( $this->get_rank_math_setting( 'titles.open_graph_image_id', 0 ) );
		$image    = $image_id ? wp_get_attachment_url( $image_id ) : false;

		if ( ! $image ) {
			$image = (string) $this->get_rank_math_setting( 'titles.open_graph_image', '' );
		}

		$card_type = (string) $this->get_rank_math_setting( 'titles.twitter_card_type', 'summary_large_image' );

		$object_image = $object_id ? $this->get_object_image_id( $object_id ) : 0;
		$object_url   = $object_image ? wp_get_attachment_image_url( $object_image, 'large' ) : false;

		return array(
			'defaultImage'    => $image ? $image : '',
			// The object's own image at a size fit for a share card, by
			// attachment ID: the form's image field holds a 150px thumbnail.
			'shareImages'     => $object_url ? array( $object_image => $object_url ) : array(),
			'twitterCardType' => '' !== $card_type ? $card_type : 'summary_large_image',
			'domain'          => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			// Used when the General tab is not shown, so its fields are not on the form.
			'seoTitle'        => $object_id ? $this->decode_rank_math_text( $this->get_meta( 'title', $object_id ) ) : '',
			'seoDescription'  => $object_id ? $this->decode_rank_math_text( $this->get_meta( 'description', $object_id ) ) : '',
			'i18n'            => array(
				'noImage' => __( 'No image to share yet', 'storesuite' ),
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
		$scripts = array(
			'storesuite_seo_preview_script' => array( 'seo-preview.js', array( 'jquery' ) ),
			$handle                         => array( $file, array_merge( array( 'jquery', 'storesuite_seo_preview_script' ), $deps ) ),
		);

		if ( $this->can_edit_advanced() ) {
			$scripts['storesuite_rank_math_advanced_script'] = array( 'seo-rank-math-advanced.js', array() );
		}

		foreach ( $scripts as $script_handle => $script ) {
			list( $script_file, $script_deps ) = $script;

			wp_enqueue_script(
				$script_handle,
				STORESUITE_PLUGIN_ASSET . '/frontend/' . $script_file,
				$script_deps,
				\PluginizeLab\StoreSuite\Assets::asset_version( STORESUITE_DIR . '/assets/frontend/' . $script_file ),
				true
			);
		}

		wp_localize_script( $handle, $js_name, $data );
	}
}
