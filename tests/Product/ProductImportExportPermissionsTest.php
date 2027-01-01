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
		// WooCommerce refuses to create an attribute whose taxonomy is still registered.
		foreach ( array( 'pa_shade', 'pa_weave', 'pa_tint', 'pa_knit', 'pa_fit', 'pa_hue', 'pa_grain', 'pa_finish', 'pa_tone', 'pa_dye' ) as $taxonomy ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				unregister_taxonomy( $taxonomy );
			}
			unset( $GLOBALS['wc_product_attributes'][ $taxonomy ] );
		}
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
	 * Import one CSV file as the current user, through the staff import.
	 *
	 * @param string $csv             CSV contents.
	 * @param bool   $update_existing Whether rows update existing products.
	 * @return array Import results.
	 */
	private function staff_import( $csv, $update_existing = false ) {
		$temporary = wp_tempnam( 'staff-import' );
		$file      = $temporary . '.csv';
		$this->assertTrue( rename( $temporary, $file ) );
		// Staff hold WooCommerce's capabilities only during the import request.
		$_REQUEST['action'] = 'woocommerce_do_ajax_product_import';
		try {
			file_put_contents( $file, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			StaffProductImport::track_upload( $file );
			$import = new StaffProductImport( $file );
			$header = str_getcsv( strtok( $csv, "\n" ) );
			$map    = array(
				'ID'                  => 'id',
				'Type'                => 'type',
				'SKU'                 => 'sku',
				'Name'                => 'name',
				'Short description'   => 'short_description',
				'Description'         => 'description',
				'Parent'              => 'parent_id',
				'Regular price'       => 'regular_price',
				'Categories'          => 'category_ids',
				'Tags'                => 'tag_ids',
				'Brands'              => 'brand_ids',
				'Shipping class'      => 'shipping_class_id',
				'Attribute 1 name'    => 'attributes:name1',
				'Attribute 1 value(s)' => 'attributes:value1',
				'Attribute 1 global'  => 'attributes:taxonomy1',
				'Attribute 1 default' => 'attributes:default1',
				'Attribute 2 name'    => 'attributes:name2',
				'Attribute 2 value(s)' => 'attributes:value2',
				'Attribute 2 global'  => 'attributes:taxonomy2',
			);
			$params = array(
				'parse'           => true,
				'update_existing' => $update_existing,
				'mapping'         => array(
					'from' => $header,
					'to'   => array_map(
						static function ( $column ) use ( $map ) {
							return $map[ $column ];
						},
						$header
					),
				),
			);
			list( , $results ) = $import->run( $file, $params );
			$import->finish();
			return $results;
		} finally {
			unset( $_REQUEST['action'] );
			wp_delete_file( $file );
		}
	}

	public function test_staff_import_cleans_names_and_descriptions_and_keeps_formatting() {
		$this->sign_in_as_staff( 'products.create' );

		$results = $this->staff_import(
			"Type,SKU,Name,Short description,Description,Parent,Regular price\n"
			. "variable,clean-tote,Canvas %3Cb%3ETote,<em>Short</em><script>1</script>,<strong>Long</strong><script>1</script>,,\n"
			. 'variation,clean-tote-red,Red Tote,,"<strong>Red</strong> <a href=""https://example.test/"">cloth</a><img src=""x"" onerror=""1""><script>1</script>",clean-tote,12' . "\n"
		);
		$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
		$this->assertCount( 1, $results['imported_variations'], wp_json_encode( $results ) );

		$product = wc_get_product( $results['imported'][0] );
		$this->assertSame( 'Canvas bTote', $product->get_name(), 'Encoded characters are dropped, as on the product form.' );
		$this->assertStringContainsString( '<em>Short</em>', $product->get_short_description() );
		$this->assertStringNotContainsString( '<script', $product->get_short_description() );
		$this->assertStringContainsString( '<strong>Long</strong>', $product->get_description() );
		$this->assertStringNotContainsString( '<script', $product->get_description() );

		$description = wc_get_product( $results['imported_variations'][0] )->get_description();
		$this->assertStringContainsString( '<strong>Red</strong> <a href="https://example.test/">cloth</a>', $description );
		$this->assertStringNotContainsString( 'onerror', $description );
		$this->assertStringNotContainsString( '<script', $description );
	}

	/**
	 * Create a global attribute and register it as WooCommerce does on `init`.
	 *
	 * @param string $name Attribute name.
	 * @return string Attribute taxonomy.
	 */
	private function create_global_attribute( $name ) {
		$id       = wc_create_attribute( array( 'name' => $name ) );
		$taxonomy = wc_attribute_taxonomy_name( $name );
		register_taxonomy( $taxonomy, 'product' );
		$GLOBALS['wc_product_attributes'][ $taxonomy ] = wc_get_attribute( $id );

		return $taxonomy;
	}

	/**
	 * Messages of the left-out notes, by row.
	 *
	 * @param array $results Import results.
	 * @return array<string,string>
	 */
	private function left_out_messages( array $results ) {
		$messages = array();
		foreach ( $results['left_out'] ?? array() as $error ) {
			$this->assertInstanceOf( \WP_Error::class, $error );
			$messages[ $error->get_error_data()['row'] ] = $error->get_error_message();
		}
		return $messages;
	}

	public function test_staff_import_leaves_out_new_attributes_values_and_tags_they_cannot_create() {
		$this->create_global_attribute( 'Shade' );
		$red = wp_insert_term( 'Red', 'pa_shade' );
		$tag = wp_insert_term( 'Summer', 'product_tag' );

		$this->sign_in_as_staff( 'products.create' );
		$results = $this->staff_import(
			"Type,SKU,Name,Regular price,Tags,Attribute 1 name,Attribute 1 value(s),Attribute 1 global,Attribute 2 name,Attribute 2 value(s),Attribute 2 global\n" .
			"simple,suite-scarf,Scarf,9,\"Summer, Clearance\",Shade,\"Red, Neon Pink\",1,Weave,Twill,1\n"
		);

		$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
		$this->assertSame( array(), $results['failed'] );
		$this->assertSame( array(), $results['skipped'], 'The product itself is imported.' );

		$product_id = $results['imported'][0];
		$this->assertSame( array( $red['term_id'] ), wp_get_object_terms( $product_id, 'pa_shade', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $tag['term_id'] ), wp_get_object_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) ) );
		$this->assertNull( term_exists( 'Neon Pink', 'pa_shade' ) );
		$this->assertNull( term_exists( 'Clearance', 'product_tag' ) );
		$this->assertSame( 0, wc_attribute_taxonomy_id_by_name( 'weave' ) );

		$messages = $this->left_out_messages( $results );
		$this->assertSame( array( 'Scarf, SKU suite-scarf' ), array_keys( $messages ) );
		foreach ( array( 'Tag: Clearance', 'Shade: Neon Pink', 'Attribute: Weave' ) as $item ) {
			$this->assertStringContainsString( $item, $messages['Scarf, SKU suite-scarf'] );
		}
	}

	public function test_staff_import_creates_attributes_values_and_tags_with_create_permissions() {
		$this->create_global_attribute( 'Tint' );

		$this->sign_in_as_staff( 'products.create', 'attributes.create', 'tags.create' );
		$results = $this->staff_import(
			"Type,SKU,Name,Regular price,Tags,Attribute 1 name,Attribute 1 value(s),Attribute 1 global,Attribute 2 name,Attribute 2 value(s),Attribute 2 global\n" .
			"simple,suite-cap,Cap,9,Clearance,Tint,Neon Pink,1,Knit,Rib,1\n"
		);

		$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
		$this->assertSame( array(), $this->left_out_messages( $results ) );
		$this->assertNotNull( term_exists( 'Neon Pink', 'pa_tint' ) );
		$this->assertNotNull( term_exists( 'Clearance', 'product_tag' ) );
		$this->assertGreaterThan( 0, wc_attribute_taxonomy_id_by_name( 'knit' ) );
	}

	public function test_staff_import_reports_a_left_out_attribute_once_for_a_variable_product() {
		$this->sign_in_as_staff( 'products.create' );
		$results = $this->staff_import(
			"Type,SKU,Name,Parent,Regular price,Attribute 1 name,Attribute 1 value(s),Attribute 1 global\n" .
			"variable,suite-tee,Tee,,,Fit,\"Slim, Loose\",1\n" .
			"variation,suite-tee-slim,Tee Slim,suite-tee,12,Fit,Slim,1\n"
		);

		$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
		$this->assertCount( 1, $results['imported_variations'], wp_json_encode( $results ) );
		$this->assertSame( 0, wc_attribute_taxonomy_id_by_name( 'fit' ) );
		$this->assertSame( array( 'Tee, SKU suite-tee' ), array_keys( $this->left_out_messages( $results ) ) );
	}

	/**
	 * Term names of a product, as stored now.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   Taxonomy.
	 * @return string[]
	 */
	private function term_names( $product_id, $taxonomy ) {
		clean_object_term_cache( $product_id, 'product' );
		return wp_get_object_terms( $product_id, $taxonomy, array( 'fields' => 'names' ) );
	}

	/**
	 * Build a product's global attribute from existing values.
	 *
	 * @param string   $taxonomy            Attribute taxonomy.
	 * @param string[] $values              Attribute values.
	 * @param bool     $used_for_variations Whether variations use it.
	 * @return \WC_Product_Attribute
	 */
	private function product_attribute( $taxonomy, array $values, $used_for_variations = false ) {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
		$attribute->set_name( $taxonomy );
		$attribute->set_options(
			array_map(
				static function ( $value ) use ( $taxonomy ) {
					return (int) get_term_by( 'name', $value, $taxonomy )->term_id;
				},
				$values
			)
		);
		$attribute->set_visible( true );
		$attribute->set_variation( $used_for_variations );

		return $attribute;
	}

	public function test_staff_update_keeps_current_tags_and_values_when_every_new_one_is_left_out() {
		$hue = $this->create_global_attribute( 'Hue' );
		wp_insert_term( 'Red', $hue );
		$tag     = wp_insert_term( 'Summer', 'product_tag' );
		$product = wc_get_product( self::factory()->product->create( array( 'name' => 'Scarf', 'sku' => 'suite-keep' ) ) );
		$product->set_tag_ids( array( $tag['term_id'] ) );
		$product->set_attributes( array( $this->product_attribute( $hue, array( 'Red' ) ) ) );
		$product->save();

		$this->sign_in_as_staff( 'products.create', 'products.edit' );
		$results = $this->staff_import(
			"Type,SKU,Name,Regular price,Tags,Attribute 1 name,Attribute 1 value(s),Attribute 1 global\n" .
			"simple,suite-keep,Scarf,12,Clearance,Hue,Neon Pink,1\n",
			true
		);

		$this->assertSame( array( $product->get_id() ), $results['updated'], wp_json_encode( $results ) );
		$this->assertSame( '12', wc_get_product( $product->get_id() )->get_regular_price() );
		$this->assertSame( array( 'Summer' ), $this->term_names( $product->get_id(), 'product_tag' ) );
		$this->assertSame( array( 'Red' ), $this->term_names( $product->get_id(), $hue ) );
		$this->assertSame( 'Red', wc_get_product( $product->get_id() )->get_attribute( $hue ) );

		$message = implode( ' ', $this->left_out_messages( $results ) );
		$this->assertStringContainsString( 'Tag: Clearance', $message );
		$this->assertStringContainsString( 'Hue: Neon Pink', $message );
	}

	public function test_staff_update_replaces_current_tags_and_values_with_the_existing_ones_in_the_row() {
		$grain = $this->create_global_attribute( 'Grain' );
		wp_insert_term( 'Oak', $grain );
		wp_insert_term( 'Pine', $grain );
		$tag = wp_insert_term( 'Summer', 'product_tag' );
		wp_insert_term( 'Winter', 'product_tag' );
		$product = wc_get_product( self::factory()->product->create( array( 'name' => 'Bowl', 'sku' => 'suite-replace' ) ) );
		$product->set_tag_ids( array( $tag['term_id'] ) );
		$product->set_attributes( array( $this->product_attribute( $grain, array( 'Oak' ) ) ) );
		$product->save();
		$columns = 'Type,SKU,Name,Tags,Attribute 1 name,Attribute 1 value(s),Attribute 1 global';

		$this->sign_in_as_staff( 'products.create', 'products.edit' );
		$results = $this->staff_import( "$columns\nsimple,suite-replace,Bowl,\"Winter, Clearance\",Grain,\"Pine, Neon\",1\n", true );

		$this->assertSame( array( $product->get_id() ), $results['updated'], wp_json_encode( $results ) );
		$this->assertSame( array( 'Winter' ), $this->term_names( $product->get_id(), 'product_tag' ) );
		$this->assertSame( array( 'Pine' ), $this->term_names( $product->get_id(), $grain ) );

		$results = $this->staff_import( "$columns\nsimple,suite-replace,Bowl,,Grain,,1\n", true );

		$this->assertSame( array(), $this->term_names( $product->get_id(), 'product_tag' ), 'An empty cell still clears the tags.' );
		$this->assertSame( array(), $this->term_names( $product->get_id(), $grain ), 'An empty cell still clears the values.' );
		$this->assertSame( array(), $results['left_out'] );
	}

	public function test_staff_update_keeps_current_attributes_when_the_row_names_only_new_ones() {
		$finish = $this->create_global_attribute( 'Finish' );
		wp_insert_term( 'Matte', $finish );
		$product = wc_get_product( self::factory()->product->create( array( 'name' => 'Plate', 'sku' => 'suite-only-new' ) ) );
		$product->set_attributes( array( $this->product_attribute( $finish, array( 'Matte' ) ) ) );
		$product->save();

		$this->sign_in_as_staff( 'products.create', 'products.edit' );
		$results = $this->staff_import(
			"Type,SKU,Name,Attribute 1 name,Attribute 1 value(s),Attribute 1 global\n" .
			"simple,suite-only-new,Plate,Weave,Twill,1\n",
			true
		);

		$this->assertSame( array( $product->get_id() ), $results['updated'], wp_json_encode( $results ) );
		$this->assertSame( array( $finish ), array_keys( wc_get_product( $product->get_id() )->get_attributes() ) );
		$this->assertSame( array( 'Matte' ), $this->term_names( $product->get_id(), $finish ) );
	}

	public function test_staff_update_keeps_the_default_and_variation_value_when_the_new_one_is_left_out() {
		$tone = $this->create_global_attribute( 'Tone' );
		wp_insert_term( 'Warm', $tone );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Lamp' );
		$parent->set_sku( 'suite-lamp' );
		$parent->set_attributes( array( $this->product_attribute( $tone, array( 'Warm' ), true ) ) );
		$parent->set_default_attributes( array( $tone => 'warm' ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_sku( 'suite-lamp-warm' );
		$variation->set_attributes( array( $tone => 'warm' ) );
		$variation->set_regular_price( '20' );
		$variation->save();

		$this->sign_in_as_staff( 'products.create', 'products.edit' );
		$results = $this->staff_import(
			"Type,SKU,Name,Parent,Regular price,Attribute 1 name,Attribute 1 value(s),Attribute 1 global,Attribute 1 default\n" .
			"variable,suite-lamp,Lamp,,,Tone,Neon,1,Neon\n" .
			"variation,suite-lamp-warm,Lamp Warm,suite-lamp,25,Tone,Neon,1,\n",
			true
		);

		$this->assertCount( 2, $results['updated'], wp_json_encode( $results ) );
		$saved = wc_get_product( $parent->get_id() );
		$this->assertSame( array( 'Warm' ), $this->term_names( $parent->get_id(), $tone ) );
		$this->assertTrue( $saved->get_attributes()[ $tone ]->get_variation() );
		$this->assertSame( array( $tone => 'warm' ), $saved->get_default_attributes() );

		$saved = wc_get_product( $variation->get_id() );
		$this->assertSame( '25', $saved->get_regular_price() );
		$this->assertSame( array( $tone => 'warm' ), $saved->get_attributes() );
		$this->assertCount( 2, $this->left_out_messages( $results ), 'The product and the variation are both named.' );

		$this->staff_import(
			"Type,SKU,Name,Attribute 1 name,Attribute 1 value(s),Attribute 1 global,Attribute 1 default\n" .
			"variable,suite-lamp,Lamp,Tone,\"Warm, Neon\",1,Neon\n",
			true
		);
		$this->assertSame( array( $tone => 'warm' ), wc_get_product( $parent->get_id() )->get_default_attributes(), 'A new default is left out too.' );
	}

	public function test_staff_import_reports_left_out_values_only_for_rows_it_saved() {
		self::factory()->product->create( array( 'name' => 'Mug', 'sku' => 'suite-taken' ) );

		$this->sign_in_as_staff( 'products.create' );
		$results = $this->staff_import(
			"Type,SKU,Name,Tags\n" .
			"simple,suite-taken,Mug,Clearance\n" .
			"simple,suite-free,Cup,Clearance\n"
		);

		$this->assertCount( 1, $results['skipped'], wp_json_encode( $results ) );
		$this->assertCount( 1, $results['imported'], wp_json_encode( $results ) );
		$this->assertSame( array( 'Cup, SKU suite-free' ), array_keys( $this->left_out_messages( $results ) ) );
	}

	/**
	 * Load WooCommerce's brand import, as admin-ajax.php requests have it.
	 */
	private function load_brand_import() {
		if ( class_exists( 'WC_Brands_Admin', false ) ) {
			new \WC_Brands_Admin();
		} else {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-brands.php';
		}
	}

	/**
	 * Names of every term of a taxonomy, in order.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	private function all_terms( $taxonomy ) {
		return get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'names',
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			)
		);
	}

	/**
	 * Staff without Categories or Brands create, with and without the
	 * permission of another term area, which shares WooCommerce's capability.
	 *
	 * @return array<string,array{string[]}>
	 */
	public function staff_without_category_and_brand_create() {
		return array(
			'products only'     => array( array( 'products.create', 'products.edit' ) ),
			'with tags create'  => array( array( 'products.create', 'products.edit', 'tags.create' ) ),
			'with edit instead' => array( array( 'products.create', 'products.edit', 'categories.edit', 'brands.edit' ) ),
		);
	}

	/**
	 * @dataProvider staff_without_category_and_brand_create
	 *
	 * @param string[] $permissions Staff permissions.
	 */
	public function test_staff_import_assigns_existing_categories_and_brands_and_leaves_out_new_ones( array $permissions ) {
		$this->load_brand_import();
		$home = wp_insert_term( 'Home & Garden', 'product_cat' );
		wp_insert_term( "Men's", 'product_cat', array( 'parent' => $home['term_id'] ) );
		wp_insert_term( 'Bags, Cases', 'product_cat' );
		wp_insert_term( 'T-Shirts', 'product_cat' );
		wp_insert_term( 'Acme', 'product_brand' );
		$categories = $this->all_terms( 'product_cat' );

		$this->sign_in_as_staff( ...$permissions );
		$results = $this->staff_import(
			"Type,SKU,Name,Categories,Brands\n" .
			"simple,suite-known,Known,\"Home & Garden > Men's, Bags\\, Cases\",Acme\n" .
			"simple,suite-mixed,Mixed,\"home & garden, Home & Garden > Hoodies, T Shirts, Men's\",\"Acme, Newcomer\"\n"
		);

		$this->assertCount( 2, $results['imported'], wp_json_encode( $results ) );
		list( $known, $mixed ) = $results['imported'];
		$this->assertEqualsCanonicalizing( array( 'Men&#039;s', 'Bags, Cases' ), array_map( 'esc_html', $this->term_names( $known, 'product_cat' ) ) );
		$this->assertSame( array( 'Acme' ), $this->term_names( $known, 'product_brand' ) );
		$this->assertSame( array( 'Home &amp; Garden' ), $this->term_names( $mixed, 'product_cat' ) );
		$this->assertSame( array( 'Acme' ), $this->term_names( $mixed, 'product_brand' ) );

		$this->assertSame( $categories, $this->all_terms( 'product_cat' ), 'No category is added.' );
		$this->assertSame( array( 'Acme' ), $this->all_terms( 'product_brand' ), 'No brand is added.' );

		$messages = $this->left_out_messages( $results );
		$this->assertSame( array( 'Mixed, SKU suite-mixed' ), array_keys( $messages ) );
		foreach ( array( 'Category: Home & Garden > Hoodies', 'Category: T Shirts', "Category: Men's", 'Brand: Newcomer' ) as $item ) {
			$this->assertStringContainsString( $item, $messages['Mixed, SKU suite-mixed'] );
		}
	}

	public function test_staff_update_keeps_current_categories_and_brands_when_every_new_one_is_left_out() {
		$this->load_brand_import();
		$category = wp_insert_term( 'Clothing', 'product_cat' );
		$brand    = wp_insert_term( 'Acme', 'product_brand' );
		$product  = wc_get_product( self::factory()->product->create( array( 'name' => 'Shirt', 'sku' => 'suite-shirt' ) ) );
		$product->set_category_ids( array( $category['term_id'] ) );
		$product->save();
		wp_set_object_terms( $product->get_id(), array( $brand['term_id'] ), 'product_brand' );

		$this->sign_in_as_staff( 'products.create', 'products.edit' );
		foreach ( array( 'Clothing,Acme' => 0, 'Gadgets,Newcomer' => 1 ) as $cells => $notes ) {
			$results = $this->staff_import( "Type,SKU,Name,Categories,Brands\nsimple,suite-shirt,Shirt,$cells\n", true );

			$this->assertSame( array( $product->get_id() ), $results['updated'], wp_json_encode( $results ) );
			$this->assertSame( array( 'Clothing' ), $this->term_names( $product->get_id(), 'product_cat' ), $cells );
			$this->assertSame( array( 'Acme' ), $this->term_names( $product->get_id(), 'product_brand' ), $cells );
			$this->assertCount( $notes, $this->left_out_messages( $results ), $cells );
		}

		$this->staff_import( "Type,SKU,Name,Categories\nsimple,suite-shirt,Shirt,\n", true );
		$this->assertNotContains( 'Clothing', $this->term_names( $product->get_id(), 'product_cat' ), 'An empty cell still clears the categories.' );
	}

	public function test_staff_import_creates_only_the_categories_or_brands_they_have_create_for() {
		$this->load_brand_import();
		$csv = "Type,SKU,Name,Categories,Brands\nsimple,%s,New,Outdoor > Tents,Newcomer\n";

		$this->sign_in_as_staff( 'products.create', 'brands.create' );
		$results = $this->staff_import( sprintf( $csv, 'suite-brands' ) );
		$this->assertSame( array(), $this->all_terms( 'product_cat' ) );
		$this->assertSame( array( 'Newcomer' ), $this->term_names( $results['imported'][0], 'product_brand' ) );
		$this->assertStringNotContainsString( 'Brand:', implode( $this->left_out_messages( $results ) ) );

		$this->sign_in_as_staff( 'products.create', 'categories.create' );
		$results = $this->staff_import( sprintf( $csv, 'suite-categories' ) );
		$this->assertSame( array( 'Tents' ), $this->term_names( $results['imported'][0], 'product_cat' ) );
		$this->assertNotNull( term_exists( 'Outdoor', 'product_cat' ) );
		$this->assertSame( array(), $this->left_out_messages( $results ) );
	}

	public function test_staff_import_assigns_existing_shipping_classes_and_never_adds_one() {
		$heavy   = wp_insert_term( 'Heavy', 'product_shipping_class' );
		$product = wc_get_product( self::factory()->product->create( array( 'name' => 'Anvil', 'sku' => 'suite-anvil' ) ) );
		$product->set_shipping_class_id( $heavy['term_id'] );
		$product->save();

		// Shipping classes are store settings, so no staff permission adds one.
		$this->sign_in_as_staff( 'products.create', 'products.edit', 'categories.create', 'tags.create', 'brands.create', 'attributes.create' );
		$results = $this->staff_import(
			"Type,SKU,Name,Shipping class\n" .
			"simple,suite-anvil,Anvil,Oversized\n",
			true
		);

		$this->assertSame( array( $product->get_id() ), $results['updated'], wp_json_encode( $results ) );
		$this->assertNull( term_exists( 'Oversized', 'product_shipping_class' ) );
		$this->assertSame( array( 'Heavy' ), $this->term_names( $product->get_id(), 'product_shipping_class' ), 'The product keeps its class.' );
		$this->assertStringContainsString( 'Shipping class: Oversized', implode( $this->left_out_messages( $results ) ) );

		$results = $this->staff_import(
			"Type,SKU,Name,Shipping class\n" .
			"simple,suite-hammer,Hammer,Heavy\n" .
			"simple,suite-crate,Crate,Oversized\n"
		);

		$this->assertCount( 2, $results['imported'], wp_json_encode( $results ) );
		$this->assertSame( array( 'Heavy' ), $this->term_names( $results['imported'][0], 'product_shipping_class' ) );
		$this->assertSame( array(), $this->term_names( $results['imported'][1], 'product_shipping_class' ) );

		$this->staff_import( "Type,SKU,Name,Shipping class\nsimple,suite-anvil,Anvil,\n", true );
		$this->assertSame( array(), $this->term_names( $product->get_id(), 'product_shipping_class' ), 'An empty cell still clears the class.' );
	}

	public function test_store_owner_import_still_adds_every_kind_of_term() {
		$this->load_brand_import();
		wp_set_current_user( $this->shop_manager_id );
		$file = trailingslashit( wp_upload_dir()['basedir'] ) . 'owner-import.csv';
		try {
			file_put_contents( $file, "Type,SKU,Name,Categories,Tags,Brands,Shipping class\nsimple,suite-owner,Tent,Outdoor > Tents,Clearance,Newcomer,Oversized\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$response = $this->do_ajax(
				'woocommerce_do_ajax_product_import',
				array(
					'file'    => $file,
					'mapping' => array(
						'from' => array( 'Type', 'SKU', 'Name', 'Categories', 'Tags', 'Brands', 'Shipping class' ),
						'to'   => array( 'type', 'sku', 'name', 'category_ids', 'tag_ids', 'brand_ids', 'shipping_class_id' ),
					),
				),
				'wc-product-import',
				'security'
			);
		} finally {
			wp_delete_file( $file );
		}

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$product_id = wc_get_product_id_by_sku( 'suite-owner' );
		foreach ( array( 'product_cat' => 'Tents', 'product_tag' => 'Clearance', 'product_brand' => 'Newcomer', 'product_shipping_class' => 'Oversized' ) as $taxonomy => $name ) {
			$this->assertSame( array( $name ), $this->term_names( $product_id, $taxonomy ) );
		}
	}

	/**
	 * Frontend CSV mapping registers WooCommerce Brands so the Brands column
	 * auto-maps to brand_ids even when is_admin() is false.
	 *
	 * @return void
	 */
	public function test_frontend_import_wizard_maps_brands_column() {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			$this->markTestSkipped( 'WooCommerce Brands taxonomy is not registered.' );
		}

		$wizard = new \PluginizeLab\StoreSuite\Product\ProductImportWizard();

		$auto_map = new \ReflectionMethod( $wizard, 'auto_map_columns' );
		$auto_map->setAccessible( true );
		$mapped = $auto_map->invoke( $wizard, array( 'Name', 'Brands' ) );

		$this->assertSame( 'brand_ids', $mapped[1] );

		$get_options = new \ReflectionMethod( $wizard, 'get_mapping_options' );
		$get_options->setAccessible( true );
		$options = $get_options->invoke( $wizard, 'brand_ids' );

		$this->assertArrayHasKey( 'brand_ids', $options );

		$exporter = new \PluginizeLab\StoreSuite\Product\ProductExporter();
		$this->assertArrayHasKey( 'brand_ids', $exporter->get_default_column_names() );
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
