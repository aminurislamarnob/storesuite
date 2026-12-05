<?php
/**
 * Product import and export permission tests.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Product\ProductExportController;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Export needs Products view; import needs Products add, plus edit when it
 * updates existing products.
 */
class ProductImportExportPermissionsTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Turn on the Employee Manager's grants, as on a live site.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		$this->create_dashboard_page();
	}

	/**
	 * Clear the request.
	 */
	public function tear_down() {
		unset( $_REQUEST['update_existing'], $_GET['update_existing'] );
		parent::tear_down();
	}

	public function test_view_only_staff_export_products_without_owner_access() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->save();

		$this->sign_in_as_staff( 'products.view' );
		$held = null;
		add_action(
			'woocommerce_product_export_rows',
			function ( $rows ) use ( &$held ) {
				$held = current_user_can( 'manage_woocommerce' );
				return $rows;
			}
		);

		$response = $this->do_ajax(
			'storesuite_product_export',
			array( 'filename' => 'staff-export.csv' ),
			ProductExportController::EXPORT_NONCE
		);

		$file = trailingslashit( wp_upload_dir()['basedir'] ) . 'staff-export.csv';
		$csv  = file_exists( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $file );

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 'done', $response['data']['step'] );
		$this->assertStringContainsString( 'Blue Mug', $csv );
		$this->assertFalse( $held, 'Export is no longer lent manage_woocommerce.' );
	}

	public function test_export_needs_view() {
		$this->sign_in_as_staff( 'orders.view' );

		$response = $this->do_ajax( 'storesuite_product_export', array( 'filename' => 'no.csv' ), ProductExportController::EXPORT_NONCE );

		$this->assertSame( 'storesuite_forbidden', $response['data']['code'] );
	}

	public function test_the_import_page_follows_add_and_edit() {
		$this->sign_in_as_staff( 'products.view' );
		$this->assertStringContainsString( 'Permission denied', $this->render_import_page() );

		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$page = $this->render_import_page();
		$this->assertStringNotContainsString( 'Permission denied', $page );
		$this->assertStringContainsString( 'name="import"', $page, 'The upload form shows.' );
		$this->assertStringNotContainsString( 'woocommerce-importer-update-existing', $page, 'Updating existing products needs edit.' );

		$_GET['update_existing']     = '1';
		$_REQUEST['update_existing'] = '1';
		$this->assertStringContainsString( 'Permission denied', $this->render_import_page(), 'A step that updates products needs edit.' );

		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit' );
		$this->assertStringNotContainsString( 'Permission denied', $this->render_import_page() );
		unset( $_GET['update_existing'], $_REQUEST['update_existing'] );
		$this->assertStringContainsString( 'woocommerce-importer-update-existing', $this->render_import_page() );
	}

	/**
	 * The import page as the current user sees it.
	 *
	 * @return string
	 */
	private function render_import_page() {
		ob_start();
		do_action( 'storesuite_load_import_products_template', array() );
		return ob_get_clean();
	}
}
