<?php
/**
 * User-bound download links for staff CSV exports.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Analytics;

use Automattic\WooCommerce\Admin\ReportExporter;

defined( 'ABSPATH' ) || exit;

class StaffReportDownloads {

	/**
	 * Generate a WooCommerce-compatible export ID bound to the requesting user.
	 *
	 * WooCommerce keeps its emailed links valid for a week, so their IDs are
	 * bound to the user with a signature instead of a shorter-lived nonce.
	 *
	 * @return string
	 */
	public static function sign_export_id() {
		$id = str_replace( '-', '', wp_generate_uuid4() );
		return $id . self::signature( $id );
	}

	/**
	 * Match a Customers report filename created for the signed-in user.
	 *
	 * @param string $filename Name from WooCommerce's download link.
	 * @return bool
	 */
	public static function owns_export_file( $filename ) {
		if ( ! get_current_user_id() || ! preg_match( '/^wc-customers-report-export-([a-f0-9]{32})([a-f0-9]{64})$/D', $filename, $parts ) ) {
			return false;
		}

		return hash_equals( self::signature( $parts[1] ), $parts[2] );
	}

	/**
	 * Sign an export ID with the site's key and current user's identity.
	 *
	 * @param string $id Random portion of the export ID.
	 * @return string
	 */
	private static function signature( $id ) {
		return hash_hmac( 'sha256', get_current_user_id() . '|' . $id, wp_salt( 'auth' ) );
	}

	/**
	 * Serve an authorized CSV before the staff wp-admin redirect.
	 *
	 * @return void
	 */
	public static function maybe_download() {
		if ( current_user_can( 'manage_woocommerce' ) || ! in_array( 'customers', StaffReports::exports(), true ) || ! class_exists( ReportExporter::class ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only, signed user-bound link.
		$action   = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$filename = isset( $_GET['filename'] ) && is_string( $_GET['filename'] ) ? sanitize_file_name( wp_unslash( $_GET['filename'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ReportExporter::DOWNLOAD_EXPORT_ACTION !== $action || ! self::owns_export_file( $filename ) ) {
			return;
		}

		$grant = static function ( $caps, $required ) {
			if ( in_array( 'view_woocommerce_reports', $required, true ) ) {
				$caps['view_woocommerce_reports'] = true;
			}

			return $caps;
		};
		add_filter( 'user_has_cap', $grant, 10, 2 );
		try {
			ReportExporter::download_export_file();
		} finally {
			remove_filter( 'user_has_cap', $grant );
		}
	}
}
