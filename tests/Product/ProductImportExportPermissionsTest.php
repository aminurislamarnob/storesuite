<?php
/**
 * Product import and export permission tests.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Permission\Registry;
use PluginizeLab\StoreSuite\Product\ProductExportController;
use PluginizeLab\StoreSuite\Product\StaffProductImport;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Export needs Products export and binds generated files to the requesting user;
 * import needs Products create, plus edit when it updates existing products.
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
		$this->create_storesuite_users();
	}

	/**
	 * Clear the request.
	 */
	public function tear_down() {
		unset( $_REQUEST['update_existing'], $_GET['update_existing'], $_GET['nonce'], $_GET['filename'], $_GET['export_id'] );
		parent::tear_down();
	}

	/**
	 * Dispatch the GET CSV download action and return either streamed output or wp_die message.
	 *
	 * @param array $query_args GET parameters.
	 * @return array{died:bool,message:string,output:string}
	 */
	private function dispatch_download( array $query_args ) {
		$_POST                = array();
		$_GET                 = $query_args;
		$_REQUEST             = $query_args;
		$this->_last_response = '';

		try {
			$this->_handleAjax( 'storesuite_download_product_csv' );
		} catch ( \WPAjaxDieContinueException $e ) {
			return array(
				'died'    => false,
				'message' => '',
				'output'  => $this->_last_response,
			);
		} catch ( \WPAjaxDieStopException $e ) {
			return array(
				'died'    => '' !== $e->getMessage(),
				'message' => $e->getMessage(),
				'output'  => $this->_last_response,
			);
		}

		return array(
			'died'    => false,
			'message' => '',
			'output'  => $this->_last_response,
		);
	}

	public function test_products_area_offers_export_and_full_product_roles_receive_it() {
		$this->assertTrue( Registry::offers( 'products', 'export' ) );
		$this->assertSame(
			array( 'view', 'create', 'edit', 'delete', 'export' ),
			Registry::areas()['products']['actions']
		);

		wp_roles()->for_site();
		Roles::install();

		$this->assertTrue( get_role( 'storesuite_shop_manager' )->has_cap( 'storesuite_products_export' ) );
		$this->assertTrue( get_role( 'storesuite_product_editor' )->has_cap( 'storesuite_products_export' ) );
		$this->assertFalse( get_role( 'storesuite_read_only' )->has_cap( 'storesuite_products_export' ) );
		$this->assertFalse( get_role( 'storesuite_order_fulfiller' )->has_cap( 'storesuite_products_export' ) );

		// Existing sites upgrading from role version 4 receive products.export automatically.
		get_role( 'storesuite_shop_manager' )->remove_cap( 'storesuite_products_export' );
		get_role( 'storesuite_product_editor' )->remove_cap( 'storesuite_products_export' );
		update_option( Roles::VERSION_OPTION, '4' );
		Roles::maybe_upgrade();

		$this->assertTrue( get_role( 'storesuite_shop_manager' )->has_cap( 'storesuite_products_export' ) );
		$this->assertTrue( get_role( 'storesuite_product_editor' )->has_cap( 'storesuite_products_export' ) );
	}

	public function test_both_export_requests_refuse_staff_without_products_export() {
		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit', 'products.delete' );

		$batch = $this->do_ajax( 'storesuite_product_export', array(), ProductExportController::EXPORT_NONCE );
		$this->assertSame( 'storesuite_forbidden', $batch['data']['code'] ?? '' );

		$download = $this->dispatch_download(
			array(
				'nonce' => wp_create_nonce( ProductExportController::DOWNLOAD_NONCE ),
			)
		);
		$decoded = json_decode( $download['output'], true );
		$this->assertSame( 'storesuite_forbidden', $decoded['data']['code'] ?? '' );
	}

	public function test_export_binds_server_chosen_file_to_requesting_user_and_prevents_cross_user_access() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Blue Mug' );
		$product->save();

		$uploads_dir = trailingslashit( wp_upload_dir()['basedir'] );
		$decoy_path  = $uploads_dir . 'existing-upload.csv';
		file_put_contents( $decoy_path, 'KEEP-INTACT' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		try {
			$staff_a = $this->sign_in_as_staff( 'products.view', 'products.export' );
			$held    = null;
			add_action(
				'woocommerce_product_export_rows',
				function ( $rows ) use ( &$held ) {
					$held = current_user_can( 'manage_woocommerce' );
					return $rows;
				}
			);

			$response = $this->do_ajax(
				'storesuite_product_export',
				array( 'filename' => 'existing-upload.csv' ),
				ProductExportController::EXPORT_NONCE
			);

			$this->assertTrue( $response['success'], wp_json_encode( $response ) );
			$this->assertSame( 'done', $response['data']['step'] );
			$this->assertStringNotContainsString( 'filename=', $response['data']['url'], 'Download URL carries no filename.' );
			$this->assertFalse( $held, 'Export is not lent manage_woocommerce.' );
			$this->assertSame( 'KEEP-INTACT', file_get_contents( $decoy_path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			$download_args = array();
			wp_parse_str( wp_parse_url( $response['data']['url'], PHP_URL_QUERY ), $download_args );

			$this->sign_in_as_staff( 'products.view', 'products.export' );
			$other_attempt = $this->dispatch_download(
				array(
					'nonce'     => wp_create_nonce( ProductExportController::DOWNLOAD_NONCE ),
					'export_id' => $download_args['export_id'],
				)
			);
			$this->assertTrue( $other_attempt['died'], 'Another user cannot use this export ID.' );
			$this->assertStringNotContainsString( 'Blue Mug', $other_attempt['output'] );
			$this->assertFileExists( $decoy_path );

			wp_set_current_user( 0 );
			wp_set_current_user( $staff_a );
			$next_export = $this->do_ajax( 'storesuite_product_export', array(), ProductExportController::EXPORT_NONCE );
			$this->assertTrue( $next_export['success'] );
			$next_args = array();
			wp_parse_str( wp_parse_url( $next_export['data']['url'], PHP_URL_QUERY ), $next_args );
			$this->assertNotSame( $download_args['export_id'], $next_args['export_id'] );
			$this->assertTrue( $this->dispatch_download( $download_args )['died'], 'An older export link cannot consume the current export.' );

			$own_download = $this->dispatch_download( $next_args );
			$this->assertFalse( $own_download['died'], 'Valid owner download should stream CSV: ' . $own_download['message'] );
			$this->assertStringContainsString( 'Blue Mug', $own_download['output'] );
			$this->assertTrue( $this->dispatch_download( $next_args )['died'], 'An export can only be downloaded once.' );

			wp_set_current_user( $this->shop_manager_id );
			$owner_batch = $this->do_ajax( 'storesuite_product_export', array(), ProductExportController::EXPORT_NONCE );
			$this->assertTrue( $owner_batch['success'] );
			$owner_args = array();
			wp_parse_str( wp_parse_url( $owner_batch['data']['url'], PHP_URL_QUERY ), $owner_args );
			$owner_dl = $this->dispatch_download( $owner_args );
			$this->assertFalse( $owner_dl['died'] );
			$this->assertStringContainsString( 'Blue Mug', $owner_dl['output'] );
		} finally {
			if ( file_exists( $decoy_path ) ) {
				wp_delete_file( $decoy_path );
			}
		}
	}

	public function test_the_import_page_follows_add_and_edit() {
		$this->sign_in_as_staff( 'products.view' );
		$this->assertStringContainsString( 'Permission denied', $this->render_import_page() );

		$this->sign_in_as_staff( 'products.view', 'products.create' );
		$page = $this->render_import_page();
		$this->assertStringNotContainsString( 'Permission denied', $page );
		$this->assertStringContainsString( 'name="import"', $page, 'The upload form shows.' );
		$this->assertStringNotContainsString( 'name="file_url"', $page );
		$this->assertStringNotContainsString( 'woocommerce-importer-update-existing', $page, 'Updating existing products needs edit.' );

		$_GET['update_existing']     = '1';
		$_REQUEST['update_existing'] = '1';
		$this->assertStringContainsString( 'Permission denied', $this->render_import_page(), 'A step that updates products needs edit.' );

		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit' );
		$this->assertStringNotContainsString( 'Permission denied', $this->render_import_page() );
		unset( $_GET['update_existing'], $_REQUEST['update_existing'] );
		$this->assertStringContainsString( 'woocommerce-importer-update-existing', $this->render_import_page() );

		wp_set_current_user( $this->shop_manager_id );
		$this->assertStringContainsString( 'name="file_url"', $this->render_import_page() );
	}

	public function test_staff_import_variations_for_products_created_in_the_same_upload() {
		$this->sign_in_as_staff( 'products.create' );
		$temporary = wp_tempnam( 'new-products' );
		$file      = $temporary . '.csv';
		$this->assertTrue( rename( $temporary, $file ) );
		try {
			file_put_contents(
				$file,
				"Type,SKU,Name,Parent,Regular price\nvariable,suite-tote,New Tote,,\nvariation,suite-tote-red,Red Tote,suite-tote,12\n"
			);
			StaffProductImport::track_upload( $file );
			$import = new StaffProductImport( $file );
			$params = array( 'parse' => true, 'mapping' => array( 'from' => array( 'Type', 'SKU', 'Name', 'Parent', 'Regular price' ), 'to' => array( 'type', 'sku', 'name', 'parent_id', 'regular_price' ) ) );
			list( , $results ) = $import->run( $file, $params );
			$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
			$this->assertCount( 1, $results['imported_variations'], wp_json_encode( $results ) );
			$this->assertSame( $results['imported'][0], wc_get_product( $results['imported_variations'][0] )->get_parent_id() );
			$import->finish();
		} finally {
			wp_delete_file( $file );
		}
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
