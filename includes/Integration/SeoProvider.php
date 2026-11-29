<?php

namespace PluginizeLab\StoreSuite\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses which SEO plugin's editor the dashboard forms show.
 *
 * The choice only affects StoreSuite's editor. Both plugins keep their own
 * stored values, so switching editors never moves or removes data.
 */
class SeoProvider {

	/**
	 * Provider key for Yoast SEO.
	 */
	const YOAST = 'yoast';

	/**
	 * Provider key for Rank Math SEO.
	 */
	const RANK_MATH = 'rank_math';

	/**
	 * StoreSuite setting holding the administrator's choice when both plugins are active.
	 */
	const SETTING = 'storesuite_seo_provider';

	/**
	 * The editor to use on this site.
	 *
	 * @return string Provider key, or an empty string when neither plugin is active.
	 */
	public static function selected(): string {
		return self::resolve(
			self::is_yoast_available(),
			self::is_rank_math_available(),
			(string) storesuite_get_option_by_key( self::SETTING )
		);
	}

	/**
	 * Pick the editor from the active plugins and the saved preference.
	 *
	 * The sole active plugin always wins. With both active, Yoast stays the
	 * editor (so existing installations keep their workflow) until an
	 * administrator explicitly chooses Rank Math.
	 *
	 * @param bool   $yoast      Whether Yoast SEO is active.
	 * @param bool   $rank_math  Whether Rank Math SEO is active.
	 * @param string $preference Saved preference, may be empty.
	 *
	 * @return string Provider key, or an empty string when neither is active.
	 */
	public static function resolve( bool $yoast, bool $rank_math, string $preference ): string {
		if ( $yoast && $rank_math ) {
			return self::RANK_MATH === $preference ? self::RANK_MATH : self::YOAST;
		}

		if ( $yoast ) {
			return self::YOAST;
		}

		return $rank_math ? self::RANK_MATH : '';
	}

	/**
	 * The editors an administrator can choose between, as provider key => plugin name.
	 * Yoast comes first: it stays the editor until Rank Math is chosen.
	 *
	 * @return array<string, string>
	 */
	public static function get_choices(): array {
		return array(
			self::YOAST     => 'Yoast SEO',
			self::RANK_MATH => 'Rank Math SEO',
		);
	}

	/**
	 * Whether both supported plugins are active, so the administrator can choose.
	 *
	 * @return bool
	 */
	public static function has_choice(): bool {
		return self::is_yoast_available() && self::is_rank_math_available();
	}

	/**
	 * Whether Yoast SEO is active.
	 *
	 * @return bool
	 */
	public static function is_yoast_available(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	/**
	 * Whether Rank Math SEO is active and booted.
	 *
	 * Rank Math stays dormant (no modules, no head output) while its
	 * registration is invalid, so the version constant alone is not enough.
	 *
	 * @return bool
	 */
	public static function is_rank_math_available(): bool {
		return defined( 'RANK_MATH_VERSION' )
			&& class_exists( '\RankMath\Helper' )
			&& \RankMath\Helper::is_plugin_ready();
	}
}
