<?php
/**
 * Remove data owned by StoreSuite Pro on WordPress plugin deletion.
 *
 * @package StoreSuitePro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$storesuite_pro_bootstraps = glob( __DIR__ . '/modules/*/module.php' );
if ( false === $storesuite_pro_bootstraps ) {
	return;
}

/**
 * Clean up this plugin's modules on the current site.
 *
 * @param string[] $bootstraps Module entry file paths.
 * @return void
 */
function storesuite_pro_uninstall_site( array $bootstraps ) {
	$slugs = array();
	foreach ( $bootstraps as $bootstrap ) {
		$module_dir = dirname( $bootstrap );
		$slugs[]    = basename( $module_dir );
		$cleanup    = $module_dir . '/uninstall.php';
		if ( is_file( $cleanup ) ) {
			require $cleanup;
		}
	}

	$selected = get_option( 'storesuite_active_modules' );
	if ( is_array( $selected ) ) {
		$remaining = array_values( array_diff( $selected, $slugs ) );
		if ( $remaining !== $selected ) {
			update_option( 'storesuite_active_modules', $remaining );
		}
	}
}

if ( ! is_multisite() ) {
	storesuite_pro_uninstall_site( $storesuite_pro_bootstraps );
	return;
}

$storesuite_pro_offset = 0;
do {
	$storesuite_pro_site_ids = get_sites(
		array(
			'fields'  => 'ids',
			'number'  => 100,
			'offset'  => $storesuite_pro_offset,
			'orderby' => 'id',
			'order'   => 'ASC',
		)
	);

	foreach ( $storesuite_pro_site_ids as $storesuite_pro_site_id ) {
		switch_to_blog( (int) $storesuite_pro_site_id );
		try {
			storesuite_pro_uninstall_site( $storesuite_pro_bootstraps );
		} finally {
			restore_current_blog();
		}
	}

	$storesuite_pro_site_count = count( $storesuite_pro_site_ids );
	$storesuite_pro_offset    += $storesuite_pro_site_count;
} while ( 100 === $storesuite_pro_site_count );
