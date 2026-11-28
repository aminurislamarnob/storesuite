<?php

namespace PluginizeLab\StoreSuite\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text and URL cleaning shared by the product and term Yoast saves.
 *
 * Ports Yoast SEO Free 28.9 (`WPSEO_Utils::sanitize_text_field` and
 * `sanitize_url`) so CI can match that behavior without Yoast installed.
 * Callers reach these only through a form save. They are not a public seam.
 */
trait YoastSeoValueRules {

	/**
	 * Clean a plain-text SEO value the way Yoast's metabox does.
	 *
	 * Strips tags and collapses whitespace. A `%` plus two hex digits is removed
	 * only when the character before the `%` is not another `%`, which is what
	 * keeps snippet variables such as `%%category%%` intact. WordPress's own
	 * `sanitize_text_field()` is not used: it deletes every such octet and turns
	 * `%%category%%` into `%tegory%%`.
	 *
	 * @param string $value Posted text.
	 *
	 * @return string
	 */
	protected function sanitize_yoast_text_field( string $value ): string {
		$filtered = wp_check_invalid_utf8( $value );

		if ( false !== strpos( $filtered, '<' ) ) {
			$filtered = wp_pre_kses_less_than( $filtered );
			// This will strip extra whitespace for us.
			$filtered = wp_strip_all_tags( $filtered, true );
		} else {
			$collapsed = preg_replace( '`[\r\n\t ]+`', ' ', $filtered );
			$filtered  = trim( is_string( $collapsed ) ? $collapsed : $filtered );
		}

		$found = false;
		while ( preg_match( '`[^%](%[a-f0-9]{2})`i', $filtered, $match ) ) {
			$filtered = str_replace( $match[1], '', $filtered );
			$found    = true;
		}

		if ( $found ) {
			// Strip out the whitespace that may now exist after removing the octets.
			$collapsed = preg_replace( '` +`', ' ', $filtered );
			$filtered  = trim( is_string( $collapsed ) ? $collapsed : $filtered );
		}

		/**
		 * Filters a sanitized text field string.
		 *
		 * Yoast runs WordPress's own filter so a callback on `sanitize_text_field`
		 * still sees SEO text. The name is WordPress core's, not StoreSuite's.
		 *
		 * @param string $filtered The sanitized string.
		 * @param string $value    The string prior to being sanitized.
		 */
		return (string) apply_filters( 'sanitize_text_field', $filtered, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Matching Yoast, which runs the WordPress core filter.
	}
}
