<?php
/**
 * Settings registry: what the admin Settings screen shows besides the
 * built-in settings.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Module;

use PluginizeLab\StoreSuite\Abstracts\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects the settings that runnable modules (and filter-based integrations)
 * add to the admin Settings screen (`#/settings/*`).
 *
 * Two kinds of placement:
 *  - a section of their own in the Settings sidebar (`#/settings/{slug}`),
 *    holding every schema field without a built-in `section`;
 *  - fields injected into a built-in section (`general`, `pagination`, `ai`,
 *    `notifications`), named by the field's `section` key.
 *
 * Every field entry names the owner that stores its value (`module_slug`). A
 * module owns its values (read with `get_settings()`, written with
 * `update_settings()`), so nothing is flattened into `storesuite_settings`. An
 * integration outside the module system has no module to store values, so
 * its section names an `option` instead: the section slug then owns values
 * stored in that option.
 *
 * Extension filters:
 *  - `storesuite_settings_sections` — list of section definitions:
 *    `array( 'slug', 'label', 'title', 'description', 'icon', 'priority', 'option'? )`.
 *  - `storesuite_settings_fields` — map of section slug (built-in or peer) to
 *    field entries: `array( 'module_slug' => owner, 'key' => setting key, 'field' => schema )`.
 */
class SettingsRegistry {

	/**
	 * Built-in Settings sections, in sidebar order.
	 */
	const CORE_SECTIONS = array( 'general', 'appearance', 'pagination', 'ai', 'notifications' );

	/**
	 * Built-in sections that render injected module fields.
	 */
	const INJECTABLE_SECTIONS = array( 'general', 'pagination', 'ai', 'notifications' );

	/**
	 * Field types the admin app renders.
	 */
	const FIELD_TYPES = array( 'toggle', 'select', 'number', 'text', 'textarea' );

	/**
	 * Schema keys the admin app reads; anything else stays on the server.
	 */
	const FIELD_KEYS = array( 'type', 'label', 'description', 'default', 'options', 'min', 'max', 'placeholder', 'link' );

	const DEFAULT_ICON     = 'puzzle';
	const DEFAULT_PRIORITY = 50;

	/**
	 * Module manager.
	 *
	 * @var Manager
	 */
	private $manager;

	/**
	 * Constructor.
	 *
	 * @param Manager $manager Module manager.
	 */
	public function __construct( Manager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Where a module's settings live in the admin app, or null when the
	 * module has none or its required plugins are missing.
	 *
	 * Inactive modules still get a route so the app can explain that the
	 * module has to be activated first.
	 *
	 * @param Module   $module  Module.
	 * @param string[] $missing Required plugins that are not active.
	 * @return string|null `/settings/{slug}` or `/settings/{built-in section}`.
	 */
	public static function get_module_settings_route( Module $module, array $missing = array() ) {
		if ( $missing || ! $module->has_settings() ) {
			return null;
		}

		$slug   = $module->get_slug();
		$schema = $module->get_settings_schema();
		$first  = null;

		foreach ( is_array( $schema ) ? $schema : array() as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$section = self::get_field_section( $field, $slug );
			if ( $section === $slug ) {
				return '/settings/' . $slug;
			}

			if ( null === $first ) {
				$first = $section;
			}
		}

		return null === $first ? null : '/settings/' . $first;
	}

	/**
	 * The section a module schema field belongs to.
	 *
	 * @param array  $field Schema entry.
	 * @param string $slug  Module slug.
	 * @return string
	 */
	private static function get_field_section( array $field, $slug ) {
		$section = isset( $field['section'] ) && is_string( $field['section'] ) ? $field['section'] : '';

		return in_array( $section, self::INJECTABLE_SECTIONS, true ) ? $section : $slug;
	}

	/**
	 * The payload the admin app renders from.
	 *
	 * @return array {
	 *     @type array $module_sections Peer sections, sorted, each with its `fields`.
	 *     @type array $injected_fields Built-in section slug => field entries.
	 *     @type array $module_values   Owner => current values.
	 * }
	 */
	public function get_payload() {
		$registry = $this->build();
		$sections = array();

		foreach ( $registry['sections'] as $slug => $section ) {
			$section['fields'] = $registry['fields'][ $slug ];
			$sections[]        = $section;
		}

		$injected = array();
		foreach ( self::INJECTABLE_SECTIONS as $core ) {
			if ( ! empty( $registry['fields'][ $core ] ) ) {
				$injected[ $core ] = $registry['fields'][ $core ];
			}
		}

		// Empty maps encode as JSON `[]`; the admin app reads both shapes.
		return array(
			'module_sections' => $sections,
			'injected_fields' => $injected,
			'module_values'   => $this->read_values( $registry['owners'], $registry['fields'] ),
		);
	}

	/**
	 * Current values of every owner, keyed by owner.
	 *
	 * @return array
	 */
	public function get_values() {
		$registry = $this->build();

		return $this->read_values( $registry['owners'], $registry['fields'] );
	}

	/**
	 * Save posted values. Each owner's slice goes to the module's
	 * `update_settings()` (or the integration's option); slices for unknown,
	 * inactive or blocked owners are ignored.
	 *
	 * @param mixed $module_values Owner => values.
	 * @return void
	 */
	public function save( $module_values ) {
		if ( ! is_array( $module_values ) ) {
			return;
		}

		$registry = $this->build();

		foreach ( $module_values as $owner_id => $values ) {
			$owner_id = (string) $owner_id;

			if ( ! isset( $registry['owners'][ $owner_id ] ) || ! is_array( $values ) ) {
				continue;
			}

			$owner = $registry['owners'][ $owner_id ];
			call_user_func( $owner['save'], $values, $this->get_owner_fields( $owner_id, $registry['fields'] ) );
		}
	}

	/**
	 * Assemble owners, peer sections and field entries.
	 *
	 * @return array { owners, sections (slug => section), fields (section slug => entries) }
	 */
	private function build() {
		$owners   = array();
		$sections = array();
		$fields   = array();

		foreach ( $this->manager->get_runnable() as $module ) {
			if ( ! $module->has_settings() ) {
				continue;
			}

			$schema = $module->get_settings_schema();
			if ( ! is_array( $schema ) || ! $schema ) {
				continue;
			}

			$slug            = $module->get_slug();
			$owners[ $slug ] = $this->get_module_owner( $module );
			$sections[]      = $this->get_module_section( $module );

			foreach ( $schema as $key => $field ) {
				if ( is_array( $field ) ) {
					$fields[ self::get_field_section( $field, $slug ) ][] = array(
						'module_slug' => $slug,
						'key'         => (string) $key,
						'field'       => $field,
					);
				}
			}
		}

		/**
		 * Filters the peer sections of the admin Settings screen.
		 *
		 * Each section: `slug`, `label`, `title`, `description`, `icon`,
		 * `priority`, and, for a section not backed by a module, `option`:
		 * the option that stores the values of fields owned by this slug
		 * (an integration has no module to store them).
		 *
		 * @param array $sections Section definitions.
		 */
		$sections = apply_filters( 'storesuite_settings_sections', $sections );

		$sections = $this->normalize_sections( is_array( $sections ) ? $sections : array(), $owners );

		/**
		 * Filters the module and integration fields of the admin Settings screen.
		 *
		 * Keys are built-in section slugs (`general`, `pagination`, `ai`,
		 * `notifications`) or peer section slugs; values are lists of
		 * `array( 'module_slug' => owner slug, 'key' => setting key, 'field' => schema )`.
		 *
		 * @param array $fields   Field entries by section.
		 * @param array $sections Peer sections, keyed by slug.
		 */
		$fields = apply_filters( 'storesuite_settings_fields', $fields, $sections );

		$fields = $this->normalize_fields( is_array( $fields ) ? $fields : array(), $sections, $owners );

		// A section with nothing to edit is not shown.
		foreach ( array_keys( $sections ) as $slug ) {
			if ( empty( $fields[ $slug ] ) ) {
				unset( $sections[ $slug ] );
			}
		}

		uasort(
			$sections,
			function ( $a, $b ) {
				if ( $a['priority'] !== $b['priority'] ) {
					return $a['priority'] < $b['priority'] ? -1 : 1;
				}
				return strnatcasecmp( $a['label'], $b['label'] );
			}
		);

		return array(
			'owners'   => $owners,
			'sections' => $sections,
			'fields'   => $fields,
		);
	}

	/**
	 * Section definition for a module, from its metadata and defaults.
	 *
	 * @param Module $module Module.
	 * @return array
	 */
	private function get_module_section( Module $module ) {
		$meta = $module->get_settings_section();
		$meta = is_array( $meta ) ? $meta : array();
		$name = (string) $module->get_name();

		return array_merge(
			array(
				'label'       => $name,
				'title'       => self::get_default_title( $name ),
				'description' => (string) $module->get_description(),
				'icon'        => $module->get_icon(),
			),
			$meta,
			array(
				'slug'        => $module->get_slug(),
				'module_slug' => $module->get_slug(),
			)
		);
	}

	/**
	 * Validate section definitions, fill defaults, and register the option
	 * owners of integration sections.
	 *
	 * @param array $raw    Section definitions.
	 * @param array $owners Owners, by reference.
	 * @return array Sections keyed by slug.
	 */
	private function normalize_sections( array $raw, array &$owners ) {
		$sections = array();

		foreach ( $raw as $section ) {
			if ( ! is_array( $section ) || ! isset( $section['slug'] ) || ! is_string( $section['slug'] ) ) {
				continue;
			}

			$slug = $section['slug'];

			// Slugs become URL segments; built-in sections cannot be shadowed.
			if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $slug ) || in_array( $slug, self::CORE_SECTIONS, true ) || isset( $sections[ $slug ] ) ) {
				continue;
			}

			$label       = isset( $section['label'] ) && '' !== (string) $section['label'] ? (string) $section['label'] : $slug;
			$description = isset( $section['description'] ) ? (string) $section['description'] : '';

			$sections[ $slug ] = array(
				'slug'        => $slug,
				'label'       => $label,
				'title'       => isset( $section['title'] ) && '' !== (string) $section['title'] ? (string) $section['title'] : self::get_default_title( $label ),
				'description' => '' !== $description ? $description : __( 'Configure how this feature behaves on your store.', 'storesuite' ),
				'icon'        => self::sanitize_icon( isset( $section['icon'] ) ? $section['icon'] : '' ),
				'priority'    => isset( $section['priority'] ) && is_numeric( $section['priority'] ) ? (int) $section['priority'] : self::DEFAULT_PRIORITY,
				'route'       => '/settings/' . $slug,
			);

			if ( isset( $section['module_slug'] ) && isset( $owners[ $section['module_slug'] ] ) ) {
				$sections[ $slug ]['module_slug'] = (string) $section['module_slug'];
			}

			$option = isset( $section['option'] ) && is_string( $section['option'] ) ? $section['option'] : '';
			if ( '' !== $option && 'storesuite_settings' !== $option && ! isset( $owners[ $slug ] ) ) {
				$owners[ $slug ] = $this->get_option_owner( $option );
			}
		}

		return $sections;
	}

	/**
	 * Keep field entries for a known section and owner, once per owner key.
	 *
	 * @param array $raw      Field entries by section.
	 * @param array $sections Peer sections keyed by slug.
	 * @param array $owners   Owners.
	 * @return array Field entries by section slug.
	 */
	private function normalize_fields( array $raw, array $sections, array $owners ) {
		$fields = array_fill_keys( array_merge( self::INJECTABLE_SECTIONS, array_keys( $sections ) ), array() );
		$seen   = array();

		foreach ( $raw as $section => $entries ) {
			if ( ! isset( $fields[ $section ] ) || ! is_array( $entries ) ) {
				continue;
			}

			foreach ( $entries as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['module_slug'], $entry['key'], $entry['field'] ) || ! is_array( $entry['field'] ) ) {
					continue;
				}

				$owner = (string) $entry['module_slug'];
				$key   = (string) $entry['key'];

				if ( '' === $key || ! isset( $owners[ $owner ] ) || isset( $seen[ $owner ][ $key ] ) ) {
					continue;
				}

				$seen[ $owner ][ $key ] = true;
				$fields[ $section ][]   = array(
					'module_slug' => $owner,
					'key'         => $key,
					'field'       => $this->normalize_field( $entry['field'] ),
				);
			}
		}

		return $fields;
	}

	/**
	 * Make a schema entry safe to hand to the admin app: only the keys it
	 * reads, a known type, and a boolean default for toggles.
	 *
	 * @param array $field Schema entry.
	 * @return array
	 */
	private function normalize_field( array $field ) {
		$field         = array_intersect_key( $field, array_flip( self::FIELD_KEYS ) );
		$field['type'] = isset( $field['type'] ) && in_array( $field['type'], self::FIELD_TYPES, true ) ? $field['type'] : 'text';

		if ( 'toggle' === $field['type'] && array_key_exists( 'default', $field ) ) {
			$field['default'] = self::sanitize_value( $field['default'], $field );
		}

		if ( isset( $field['options'] ) ) {
			$field['options'] = (array) $field['options'];
		}

		if ( isset( $field['link'] ) ) {
			$url = is_array( $field['link'] ) && isset( $field['link']['url'] ) ? esc_url_raw( (string) $field['link']['url'] ) : '';

			if ( '' === $url ) {
				unset( $field['link'] );
			} else {
				$field['link'] = array(
					'url'   => $url,
					'label' => isset( $field['link']['label'] ) ? (string) $field['link']['label'] : '',
				);
			}
		}

		return $field;
	}

	/**
	 * Current values of every owner.
	 *
	 * @param array $owners Owners.
	 * @param array $fields Field entries by section.
	 * @return array
	 */
	private function read_values( array $owners, array $fields ) {
		$values = array();

		foreach ( $owners as $owner_id => $owner ) {
			$owner_fields = $this->get_owner_fields( $owner_id, $fields );
			if ( ! $owner_fields ) {
				continue;
			}

			$current = call_user_func( $owner['read'], $owner_fields );
			$current = is_array( $current ) ? $current : array();

			// The app reads toggles as booleans; this is the one place that
			// decides which stored values mean "off".
			foreach ( $owner_fields as $key => $field ) {
				if ( 'toggle' === $field['type'] && array_key_exists( $key, $current ) ) {
					$current[ $key ] = self::sanitize_value( $current[ $key ], $field );
				}
			}

			$values[ $owner_id ] = $current;
		}

		return $values;
	}

	/**
	 * Schema entries owned by one owner, keyed by setting key.
	 *
	 * @param string $owner_id Owner.
	 * @param array  $fields   Field entries by section.
	 * @return array
	 */
	private function get_owner_fields( $owner_id, array $fields ) {
		$owned = array();

		foreach ( $fields as $entries ) {
			foreach ( $entries as $entry ) {
				if ( $entry['module_slug'] === $owner_id ) {
					$owned[ $entry['key'] ] = $entry['field'];
				}
			}
		}

		return $owned;
	}

	/**
	 * A module as a value owner: its own `get_settings()` and
	 * `update_settings()` read and store the values.
	 *
	 * @param Module $module Module.
	 * @return array { read: callable( array $fields ), save: callable( array $values, array $fields ) }
	 */
	private function get_module_owner( Module $module ) {
		return array(
			'read' => array( $module, 'get_settings' ),
			'save' => function ( array $values ) use ( $module ) {
				$module->update_settings( $values );
			},
		);
	}

	/**
	 * An integration section's option as a value owner. Only the keys of
	 * fields it owns are read or written, sanitized against their schema.
	 *
	 * @param string $option Option name.
	 * @return array { read: callable( array $fields ), save: callable( array $values, array $fields ) }
	 */
	private function get_option_owner( $option ) {
		$stored = function () use ( $option ) {
			$value = get_option( $option, array() );
			return is_array( $value ) ? $value : array();
		};

		return array(
			'read' => function ( array $fields ) use ( $stored ) {
				$current = $stored();
				$values  = array();

				foreach ( $fields as $key => $field ) {
					$values[ $key ] = array_key_exists( $key, $current ) ? $current[ $key ] : ( $field['default'] ?? '' );
				}

				return $values;
			},
			'save' => function ( array $values, array $fields ) use ( $option, $stored ) {
				$current = $stored();

				foreach ( $fields as $key => $field ) {
					if ( array_key_exists( $key, $values ) ) {
						$current[ $key ] = self::sanitize_value( $values[ $key ], $field );
					}
				}

				update_option( $option, $current );
			},
		);
	}

	/**
	 * Form heading for a section that names none.
	 *
	 * @param string $label Section label or module name.
	 * @return string
	 */
	private static function get_default_title( $label ) {
		/* translators: %s: settings section label or module name */
		return sprintf( __( '%s Settings', 'storesuite' ), $label );
	}

	/**
	 * Clean an admin icon key; an empty key becomes the puzzle icon.
	 *
	 * @param mixed $icon Icon key from a module or section.
	 * @return string
	 */
	public static function sanitize_icon( $icon ) {
		$icon = is_string( $icon ) ? sanitize_key( $icon ) : '';

		return '' !== $icon ? $icon : self::DEFAULT_ICON;
	}

	/**
	 * Sanitize one value against its schema entry. Modules that store their
	 * own settings use it too, so every schema field is cleaned the same way.
	 *
	 * @param mixed $value Raw value.
	 * @param array $field Schema entry.
	 * @return mixed
	 */
	public static function sanitize_value( $value, array $field ) {
		switch ( $field['type'] ?? 'text' ) {
			case 'toggle':
				return in_array( $value, array( false, 0, '0', 'no', 'false', '' ), true ) ? false : (bool) $value;

			case 'number':
				$value = is_numeric( $value ) ? (int) $value : (int) ( $field['default'] ?? 0 );
				if ( isset( $field['min'] ) ) {
					$value = max( (int) $field['min'], $value );
				}
				if ( isset( $field['max'] ) ) {
					$value = min( (int) $field['max'], $value );
				}
				return $value;

			case 'select':
				$value = is_scalar( $value ) ? (string) $value : '';
				return array_key_exists( $value, (array) ( $field['options'] ?? array() ) ) ? $value : ( $field['default'] ?? '' );

			case 'textarea':
				return sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' );

			default:
				return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}
}
