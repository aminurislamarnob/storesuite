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

	/**
	 * Clean a canonical URL the way Yoast SEO Free 28.9 does.
	 *
	 * Not passed through the text rule first, so an encoded octet such as
	 * `%C3%A9` is kept. Hex digits are lowercased before `esc_url_raw`, and only
	 * `http` and `https` survive. Anything else, including an empty value,
	 * returns an empty string so the stored canonical is cleared.
	 *
	 * Surrounding whitespace is ignored. Yoast's own function does not trim, but
	 * a field submitted with padding must not wipe a valid URL.
	 *
	 * @param string $value Posted URL.
	 *
	 * @return string
	 */
	protected function sanitize_yoast_url( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		// Percent-encode non-ASCII bytes outside the authority so wp_parse_url()
		// does not corrupt multibyte characters. The authority is left untouched.
		if ( 1 === preg_match( '/[\x80-\xff]/', $value ) ) {
			preg_match( '`^((?:[a-z][a-z0-9+.\-]*:)?//[^/?#]*)?(.*)$`is', $value, $split );
			$prefix    = isset( $split[1] ) ? $split[1] : '';
			$remainder = isset( $split[2] ) ? $split[2] : '';
			$encoded   = preg_replace_callback(
				'/[\x80-\xff]/',
				static function ( $bytes ) {
					return rawurlencode( $bytes[0] );
				},
				$remainder
			);
			$value     = $prefix . ( is_string( $encoded ) ? $encoded : $remainder );
		}

		$url   = '';
		$parts = wp_parse_url( $value );

		if ( ! is_array( $parts ) ) {
			return '';
		}

		if ( isset( $parts['scheme'], $parts['host'] ) ) {
			$url = $parts['scheme'] . '://';

			if ( isset( $parts['user'] ) ) {
				$url .= rawurlencode( $parts['user'] );
				$url .= isset( $parts['pass'] ) ? ':' . rawurlencode( $parts['pass'] ) : '';
				$url .= '@';
			}

			$host = preg_replace( '`[^a-z0-9-.:\[\]\\x80-\\xff]`', '', strtolower( $parts['host'] ) );
			$url .= ( is_string( $host ) ? $host : '' ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		}

		if ( isset( $parts['path'] ) && 0 === strpos( $parts['path'], '/' ) ) {
			$path = explode( '/', wp_strip_all_tags( $parts['path'] ) );
			$path = $this->sanitize_yoast_encoded_text_field( $path );
			$url .= str_replace( '%40', '@', implode( '/', $path ) );
		}

		if ( ! $url ) {
			return '';
		}

		if ( isset( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $parsed_query );

			$parsed_query = array_combine(
				$this->sanitize_yoast_encoded_text_field( array_keys( $parsed_query ) ),
				$this->sanitize_yoast_encoded_text_field( array_values( $parsed_query ) )
			);

			if ( is_array( $parsed_query ) ) {
				$url = add_query_arg( $parsed_query, $url );
			}
		}

		if ( isset( $parts['fragment'] ) ) {
			$url .= '#' . $this->sanitize_yoast_encoded_text_field( $parts['fragment'] );
		}

		if ( false !== strpos( $url, '%' ) ) {
			$lowered = preg_replace_callback(
				'`%[a-fA-F0-9]{2}`',
				static function ( $octets ) {
					return strtolower( $octets[0] );
				},
				$url
			);
			$url     = is_string( $lowered ) ? $lowered : $url;
		}

		return (string) esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Decode, sanitize and re-encode a string or list of strings.
	 *
	 * Uses WordPress's `sanitize_text_field()`, as Yoast's URL helper does,
	 * rather than the snippet-variable text rule.
	 *
	 * @param array|string $value Value to sanitize and encode.
	 *
	 * @return array|string
	 */
	/**
	 * Whether a stored share-image URL may be shown in the card.
	 *
	 * Only http and https are rendered. The URL is escaped again at output.
	 *
	 * @param string $url Stored image URL.
	 *
	 * @return bool
	 */
	protected function is_displayable_image_url( string $url ): bool {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}

		return in_array( strtolower( (string) $parts['scheme'] ), array( 'http', 'https' ), true );
	}

	/**
	 * The keep-or-remove marker posted beside an image field.
	 *
	 * Only `remove` is meaningful. The marker is not a URL and is never stored.
	 *
	 * @param string $field_prefix Form prefix, including its trailing underscore.
	 * @param string $id_key       Image field key, e.g. `opengraph-image-id`.
	 *
	 * @return string `remove` or an empty string.
	 */
	protected function posted_yoast_image_marker( string $field_prefix, string $id_key ): string {
		$replaced = preg_replace( '/-id$/', '-marker', $id_key );
		$name     = $field_prefix . ( is_string( $replaced ) ? $replaced : $id_key );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The product controller, or verify_term_form_nonce(), already checked the form nonce.
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The product controller, or verify_term_form_nonce(), already checked the form nonce.
		return 'remove' === sanitize_key( wp_unslash( $_POST[ $name ] ) ) ? 'remove' : '';
	}

	protected function sanitize_yoast_encoded_text_field( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( $this, 'sanitize_yoast_encoded_text_field' ), $value );
		}

		return rawurlencode( sanitize_text_field( rawurldecode( (string) $value ) ) );
	}
}
