<?php
/**
 * Fake Rank Math environment for the Rank Math integration test doubles.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

/**
 * Overrides every Rank Math touch point of a Rank Math integration so tests
 * run without Rank Math. Use it in an anonymous subclass of the integration;
 * `$options` holds Rank Math settings keyed by dotted key (`titles.pt_product_robots`;
 * a missing key stands for a setting that was never saved) plus:
 *
 * - `__active`          whether Rank Math is the selected editor (default true);
 * - `__caps`            granted `rank_math_*` capabilities without the prefix;
 * - `__advanced_mode`   whether Rank Math runs in Advanced Mode (default true);
 * - `__breadcrumbs`     whether Rank Math breadcrumbs are enabled (default false);
 * - `__variables`       server-resolved variable values by name;
 * - `__form_taxonomy`   the dashboard term form being viewed.
 */
trait RankMathFakeEnvironment {

	/**
	 * Fake Rank Math settings and environment.
	 *
	 * @var array
	 */
	public static $options = array();

	/**
	 * Constructor.
	 *
	 * @param array $options Fake settings and environment.
	 */
	public function __construct( array $options ) {
		self::$options = $options;
		parent::__construct();
	}

	/**
	 * Fake active check.
	 *
	 * @return bool
	 */
	protected function is_rank_math_active(): bool {
		return self::$options['__active'] ?? true;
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
		return in_array( $capability, self::$options['__caps'] ?? array(), true );
	}

	/**
	 * Fake Advanced Mode.
	 *
	 * @return bool
	 */
	protected function is_advanced_mode(): bool {
		return self::$options['__advanced_mode'] ?? true;
	}

	/**
	 * Fake breadcrumbs setting.
	 *
	 * @return bool
	 */
	protected function are_breadcrumbs_enabled(): bool {
		return self::$options['__breadcrumbs'] ?? false;
	}

	/**
	 * Fake dashboard term form being viewed.
	 *
	 * @return string
	 */
	protected function get_form_taxonomy(): string {
		return self::$options['__form_taxonomy'] ?? '';
	}

	/**
	 * Fake variable resolution.
	 *
	 * @param string $name      Variable name.
	 * @param int    $object_id Object ID.
	 *
	 * @return string|null
	 */
	protected function resolve_variable( string $name, int $object_id ) {
		return self::$options['__variables'][ $name ] ?? null;
	}
}
