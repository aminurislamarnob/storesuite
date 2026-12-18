<?php
/**
 * Loopback server for the contributor component reference.
 *
 * @package StoreSuite
 */

if ( 'cli-server' !== PHP_SAPI ) {
	exit;
}

$storesuite_reference_checkout = dirname( __DIR__, 2 );
$storesuite_reference_wp       = getenv( 'STORESUITE_COMPONENT_REFERENCE_WP_PATH' );
$storesuite_reference_path     = parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url, WordPress.Security.ValidatedSanitizedInput -- Route paths are matched against an allowlist before WordPress loads.

if ( ! $storesuite_reference_wp ) {
	$storesuite_reference_wp  = dirname( __DIR__, 5 );
	$storesuite_reference_git = $storesuite_reference_checkout . '/.git';
	if ( ! is_file( $storesuite_reference_wp . '/wp-load.php' ) && is_file( $storesuite_reference_git ) ) {
		$storesuite_reference_gitdir = trim( (string) file_get_contents( $storesuite_reference_git ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local git worktree metadata file.
		if ( 0 === strpos( $storesuite_reference_gitdir, 'gitdir:' ) ) {
			$storesuite_reference_gitdir = trim( substr( $storesuite_reference_gitdir, 7 ) );
			if ( 0 !== strpos( $storesuite_reference_gitdir, '/' ) && ! preg_match( '~^[a-zA-Z]:[\\\\/]~', $storesuite_reference_gitdir ) ) {
				$storesuite_reference_gitdir = $storesuite_reference_checkout . '/' . $storesuite_reference_gitdir;
			}
			$storesuite_reference_wp = dirname( $storesuite_reference_gitdir, 6 );
		}
	}
}

if ( ! is_string( $storesuite_reference_path ) ) {
	http_response_code( 404 );
	return;
}

if ( '/' !== $storesuite_reference_path ) {
	$storesuite_reference_types = array(
		'css'   => 'text/css; charset=utf-8',
		'js'    => 'text/javascript; charset=utf-8',
		'woff2' => 'font/woff2',
		'woff'  => 'font/woff',
		'ttf'   => 'font/ttf',
	);
	$storesuite_reference_file  = '';
	if ( '/jquery.min.js' === $storesuite_reference_path ) {
		$storesuite_reference_file = $storesuite_reference_wp . '/wp-includes/js/jquery/jquery.min.js';
	} elseif ( in_array( $storesuite_reference_path, array( '/reference.css', '/reference.js' ), true ) ) {
		$storesuite_reference_file = __DIR__ . $storesuite_reference_path;
	} elseif ( preg_match( '~^/assets/frontend/(?:[a-z0-9_-]+/)*[a-z0-9._-]+\.(?:css|js|woff2?|ttf)$~iD', $storesuite_reference_path ) ) {
		$storesuite_reference_file = $storesuite_reference_checkout . $storesuite_reference_path;
	}

	if ( is_file( $storesuite_reference_file ) ) {
		$storesuite_reference_extension = strtolower( pathinfo( $storesuite_reference_file, PATHINFO_EXTENSION ) );
		header( 'Content-Type: ' . $storesuite_reference_types[ $storesuite_reference_extension ] );
		readfile( $storesuite_reference_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- CLI server streams only allowlisted static assets.
		return;
	}

	http_response_code( 404 );
	return;
}

if ( ! is_file( $storesuite_reference_wp . '/wp-load.php' ) ) {
	http_response_code( 500 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo 'Set STORESUITE_COMPONENT_REFERENCE_WP_PATH to a local WordPress install.';
	return;
}

require $storesuite_reference_wp . '/wp-load.php';

if ( ! function_exists( 'storesuite_get_template_part' ) ) {
	http_response_code( 500 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo 'Activate StoreSuite and WooCommerce on the local WordPress install.';
	return;
}

// Shared templates render only the controls the user holds, so render them as a store owner.
$storesuite_reference_owner = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
if ( $storesuite_reference_owner ) {
	wp_set_current_user( (int) $storesuite_reference_owner[0] );
}

// Always render the templates and assets from this checkout, including in a worktree.
add_filter(
	'storesuite_get_template_part',
	static function ( $template, $slug, $name ) use ( $storesuite_reference_checkout ) {
		$filename = $name ? "{$slug}-{$name}.php" : "{$slug}.php";
		return $storesuite_reference_checkout . '/templates/' . $filename;
	},
	PHP_INT_MAX,
	3
);

require __DIR__ . '/page.php';
