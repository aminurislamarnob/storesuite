<?php
/**
 * Product bulk edit and status rule tests (#339).
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Product;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Product\ProductManager;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;

/**
 * Verifies that product bulk edit only accepts fields offered by the popup and
 * that bulk edit, the product form and quick edit share one allowed status list.
 */
class ProductBulkEditAndStatusTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the Employee Manager tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Register Employee Manager capability grants as on a live site.
	 */
	public function set_up() {
		parent::set_up();
		( new PermissionsEnforcer() )->register();
		// PHPUnit restores hooks between requests while WooCommerce's class remains loaded.
		if ( class_exists( 'WC_Admin_Post_Types', false ) && ! has_action( 'woocommerce_product_bulk_and_quick_edit' ) ) {
			new \WC_Admin_Post_Types();
		}
	}

	/**
	 * Create a simple published product owned by the shop manager.
	 *
	 * @param array $props Optional product setters.
	 * @return \WC_Product_Simple
	 */
	private function create_product_fixture( array $props = array() ) {
		$this->create_storesuite_users();

		$product = new \WC_Product_Simple();
		$product->set_name( $props['name'] ?? 'Canvas Tote' );
		$product->set_slug( $props['slug'] ?? 'canvas-tote' );
		$product->set_status( $props['status'] ?? 'publish' );
		$product->set_regular_price( $props['regular_price'] ?? '25' );
		$product->set_sku( $props['sku'] ?? 'TOTE-001' );
		$product->set_description( 'Original description' );
		$product->save();

		wp_update_post(
			array(
				'ID'          => $product->get_id(),
				'post_author' => $this->shop_manager_id,
			)
		);

		return wc_get_product( $product->get_id() );
	}

	public function test_staff_with_products_edit_can_update_every_popup_field_in_bulk_edit() {
		update_option( 'woocommerce_manage_stock', 'yes' );
		update_option( 'woocommerce_calc_taxes', 'yes' );

		$shipping_term = wp_insert_term( 'Express Box', 'product_shipping_class', array( 'slug' => 'express-box' ) );
		$this->assertNotWPError( $shipping_term );

		$product = $this->create_product_fixture();
		$this->sign_in_as_staff( 'products.view', 'products.edit' );

		$response = $this->do_ajax(
			'storesuite_bulk_edit_products',
			array(
				'post_type'                    => 'product',
				'post'                         => array( $product->get_id() ),
				'_status'                      => 'private',
				'comment_status'               => 'closed',
				'ping_status'                  => 'closed',
				'woocommerce_bulk_edit'        => '1',
				'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
				'change_regular_price'         => '1',
				'_regular_price'               => '40',
				'change_sale_price'            => '1',
				'_sale_price'                  => '32',
				'_tax_status'                  => 'shipping',
				'_tax_class'                   => 'reduced-rate',
				'change_weight'                => '1',
				'_weight'                      => '2.5',
				'change_dimensions'            => '1',
				'_length'                      => '30',
				'_width'                       => '20',
				'_height'                      => '10',
				'_shipping_class'              => 'express-box',
				'_visibility'                  => 'catalog',
				'_featured'                    => 'yes',
				'_manage_stock'                => 'yes',
				'change_stock'                 => '1',
				'_stock'                       => '14',
				'_backorders'                  => 'notify',
				'_stock_status'                => 'onbackorder',
				'_sold_individually'           => 'yes',
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 1, $response['data']['updated'] );

		$updated = wc_get_product( $product->get_id() );
		$post    = get_post( $product->get_id() );

		$this->assertSame( 'private', $updated->get_status() );
		$this->assertSame( 'closed', $post->comment_status );
		$this->assertSame( 'closed', $post->ping_status );
		$this->assertSame( '40', $updated->get_regular_price() );
		$this->assertSame( '32', $updated->get_sale_price() );
		$this->assertSame( 'shipping', $updated->get_tax_status() );
		$this->assertSame( 'reduced-rate', $updated->get_tax_class() );
		$this->assertSame( '2.5', $updated->get_weight() );
		$this->assertSame( '30', $updated->get_length() );
		$this->assertSame( '20', $updated->get_width() );
		$this->assertSame( '10', $updated->get_height() );
		$this->assertSame( (int) $shipping_term['term_id'], $updated->get_shipping_class_id() );
		$this->assertSame( 'catalog', $updated->get_catalog_visibility() );
		$this->assertTrue( $updated->get_featured() );
		$this->assertTrue( $updated->get_manage_stock() );
		$this->assertSame( 14, $updated->get_stock_quantity() );
		$this->assertSame( 'notify', $updated->get_backorders() );
		$this->assertTrue( $updated->get_sold_individually() );
	}

	public function test_bulk_edit_keeps_hidden_fields_and_passes_rendered_extension_controls_to_woocommerce() {
		$product = $this->create_product_fixture();
		$this->sign_in_as_staff( 'products.view', 'products.edit' );
		update_option( 'woocommerce_calc_taxes', 'no' );
		$supports_pings = post_type_supports( 'product', 'trackbacks' );
		remove_post_type_support( 'product', 'trackbacks' );
		wp_update_post( array( 'ID' => $product->get_id(), 'ping_status' => 'open' ) );
		add_action( 'woocommerce_product_bulk_edit_end', static function () {
			echo '<input name="fixture_label"><input name="fixture_conditional" disabled>';
		} );
		add_action( 'woocommerce_product_bulk_edit_save', static function ( $updated ) {
			if ( isset( $_POST['fixture_label'] ) ) {
				$updated->update_meta_data( 'fixture_label', sanitize_text_field( wp_unslash( $_POST['fixture_label'] ) ) );
			}
			if ( isset( $_POST['fixture_conditional'] ) ) {
				$updated->update_meta_data( 'fixture_conditional', sanitize_text_field( wp_unslash( $_POST['fixture_conditional'] ) ) );
			}
			$updated->save();
		} );
		ob_start();
		\PluginizeLab\StoreSuite\Product\ProductBulkEdit::render_extension_fields( 'end' );
		$fields  = new \WP_HTML_Tag_Processor( ob_get_clean() );
		$request = array(
			'post'                         => array( $product->get_id() ),
			'woocommerce_bulk_edit'        => '1',
			'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
			'fixture_label'                => 'Summer',
			'fixture_conditional'          => 'EnabledByJs',
			'_tax_status'                  => 'none',
			'ping_status'                  => 'closed',
		);
		while ( $fields->next_tag( 'input' ) ) {
			$name = $fields->get_attribute( 'name' );
			if ( preg_match( '/^(storesuite_bulk_fields|storesuite_bulk_signature)\[end\]$/', $name, $match ) ) {
				$request[ $match[1] ]['end'] = $fields->get_attribute( 'value' );
			}
		}
		$this->assertSame( 'fixture_label,fixture_conditional', $request['storesuite_bulk_fields']['end'] ?? '' );
		try {
			$response = $this->do_ajax( 'storesuite_bulk_edit_products', $request );
			$this->assertSame( 1, $response['data']['updated'] ?? -1, wp_json_encode( $response ) );
			$this->assertTrue( $response['success'] );
			$updated = wc_get_product( $product->get_id() );
			$this->assertSame( 'Summer', $updated->get_meta( 'fixture_label' ) );
			$this->assertSame( 'EnabledByJs', $updated->get_meta( 'fixture_conditional' ) );
			$this->assertSame( $product->get_tax_status(), $updated->get_tax_status() );
			$this->assertSame( 'open', get_post( $product->get_id() )->ping_status );
		} finally {
			if ( $supports_pings ) {
				add_post_type_support( 'product', 'trackbacks' );
			}
		}
	}

	public function test_bulk_edit_ignores_fields_not_offered_by_the_popup() {
		$product       = $this->create_product_fixture();
		$original_post = get_post( $product->get_id() );
		$cat_id        = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$page_id       = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Storefront Page',
			)
		);

		$staff_id = $this->sign_in_as_staff( 'products.view', 'products.edit' );

		$response = $this->do_ajax(
			'storesuite_bulk_edit_products',
			array(
				'post_type'                    => 'product',
				'post'                         => array( $product->get_id(), $page_id ),
				'_status'                      => 'draft',
				'woocommerce_bulk_edit'        => '1',
				'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
				'woocommerce_quick_edit'       => '1',
				'_sku'                         => 'OVERWRITTEN-SKU',
				'post_author'                  => $staff_id,
				'post_password'                => 'locked-out',
				'post_name'                    => 'hijacked-slug',
				'post_title'                   => 'Hijacked Title',
				'post_content'                 => 'Hijacked Content',
				'post_date'                    => '2020-01-01 00:00:00',
				'meta_input'                   => array( '_unlisted_meta' => 'stored' ),
				'tax_input'                    => array( 'product_cat' => array( $cat_id ) ),
			)
		);

		$this->assertTrue( $response['success'], wp_json_encode( $response ) );
		$this->assertSame( 1, $response['data']['updated'] );

		$after_post    = get_post( $product->get_id() );
		$after_product = wc_get_product( $product->get_id() );

		$this->assertSame( 'draft', $after_post->post_status );
		$this->assertSame( (int) $this->shop_manager_id, (int) $after_post->post_author );
		$this->assertSame( '', $after_post->post_password );
		$this->assertSame( 'canvas-tote', $after_post->post_name );
		$this->assertSame( 'Canvas Tote', $after_post->post_title );
		$this->assertSame( 'Original description', $after_post->post_content );
		$this->assertSame( $original_post->post_date, $after_post->post_date );
		$this->assertSame( '', get_post_meta( $product->get_id(), '_unlisted_meta', true ) );
		$this->assertNotContains( $cat_id, $after_product->get_category_ids() );
		$this->assertSame( 'TOTE-001', $after_product->get_sku() );
		$this->assertSame( 'publish', get_post_status( $page_id ) );
	}

	public function test_allowed_statuses_work_across_bulk_edit_product_form_and_quick_edit() {
		$cat_id = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit' );

		foreach ( array( 'publish', 'pending', 'draft', 'private' ) as $status ) {
			$added = $this->do_ajax(
				'storesuite_add_product_action',
				array(
					'product_title' => 'Form Add ' . $status,
					'post_status'   => $status,
				),
				'_storesuite_add_product_',
				'storesuite_add_product_nonce'
			);
			$this->assertTrue( $added['success'], 'Add failed for ' . $status . ': ' . wp_json_encode( $added ) );

			$created = wc_get_products(
				array(
					'name'   => 'Form Add ' . $status,
					'status' => array( $status ),
					'limit'  => 1,
				)
			);
			$this->assertCount( 1, $created, 'Created product missing for status ' . $status );
			$product_id = $created[0]->get_id();

			// Reset to publish if already $status so edit actually transitions to $status.
			wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'publish' === $status ? 'draft' : 'publish',
				)
			);

			$edited = $this->do_ajax(
				'storesuite_edit_product_action',
				array(
					'product_id'    => $product_id,
					'product_title' => 'Form Edit ' . $status,
					'post_status'   => $status,
				),
				'_storesuite_edit_product_',
				'storesuite_edit_product_nonce'
			);
			$this->assertTrue( $edited['success'], 'Edit failed for ' . $status );
			$this->assertSame( $status, get_post_status( $product_id ) );

			wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'publish' === $status ? 'draft' : 'publish',
				)
			);

			$product = wc_get_product( $product_id );
			$product->set_total_sales( 14 );
			$product->save();

			$quick = $this->do_ajax(
				'storesuite_product_quick_edit',
				array(
					'data' => array(
						'ID'                           => $product_id,
						'post_title'                   => 'Quick Edit ' . $status,
						'post_status'                  => $status,
						'chosen_product_cat'           => array( $cat_id ),
						'woocommerce_quick_edit'       => '1',
						'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
					),
				)
			);
			$this->assertTrue( $quick['success'], 'Quick edit failed for ' . $status . ': ' . wp_json_encode( $quick ) );
			$this->assertSame( $status, get_post_status( $product_id ) );
			$this->assertSame( 14, wc_get_product( $product_id )->get_total_sales() );

			wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'publish' === $status ? 'draft' : 'publish',
				)
			);

			$bulk = $this->do_ajax(
				'storesuite_bulk_edit_products',
				array(
					'post'    => array( $product_id ),
					'_status' => $status,
				)
			);
			$this->assertTrue( $bulk['success'], 'Bulk edit failed for ' . $status );
			$this->assertSame( $status, get_post_status( $product_id ) );
		}
	}

	public function test_disallowed_statuses_including_trash_are_refused_everywhere() {
		$cat_id  = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$product = $this->create_product_fixture();

		$actors = array(
			'staff' => function () {
				$this->sign_in_as_staff( 'products.view', 'products.create', 'products.edit' );
			},
			'owner' => function () {
				wp_set_current_user( $this->shop_manager_id );
			},
		);

		foreach ( $actors as $actor_label => $sign_in ) {
			$sign_in();

			foreach ( array( 'trash', 'future', 'auto-draft', 'inherit', 'not-a-status' ) as $bad_status ) {
				$bulk = $this->do_ajax(
					'storesuite_bulk_edit_products',
					array(
						'post'    => array( $product->get_id() ),
						'_status' => $bad_status,
					)
				);
				$this->assertFalse( $bulk['success'], "Bulk edit accepted {$bad_status} for {$actor_label}" );
				$this->assertSame( 'publish', get_post_status( $product->get_id() ) );

				$add_title = "Disallowed {$actor_label} {$bad_status}";
				$added     = $this->do_ajax(
					'storesuite_add_product_action',
					array(
						'product_title' => $add_title,
						'post_status'   => $bad_status,
					),
					'_storesuite_add_product_',
					'storesuite_add_product_nonce'
				);
				$this->assertFalse( $added['success'], "Add product accepted {$bad_status} for {$actor_label}" );
				$this->assertSame(
					array(),
					get_posts(
						array(
							'post_type'   => 'product',
							'title'       => $add_title,
							'post_status' => 'any',
							'fields'      => 'ids',
						)
					)
				);

				$edited = $this->do_ajax(
					'storesuite_edit_product_action',
					array(
						'product_id'    => $product->get_id(),
						'product_title' => 'Canvas Tote',
						'post_status'   => $bad_status,
					),
					'_storesuite_edit_product_',
					'storesuite_edit_product_nonce'
				);
				$this->assertFalse( $edited['success'], "Edit product accepted {$bad_status} for {$actor_label}" );
				$this->assertSame( 'publish', get_post_status( $product->get_id() ) );

				$quick = $this->do_ajax(
					'storesuite_product_quick_edit',
					array(
						'data' => array(
							'ID'                           => $product->get_id(),
							'post_title'                   => 'Canvas Tote',
							'post_status'                  => $bad_status,
							'chosen_product_cat'           => array( $cat_id ),
							'woocommerce_quick_edit'       => '1',
							'woocommerce_quick_edit_nonce' => wp_create_nonce( 'woocommerce_quick_edit_nonce' ),
						),
					)
				);
				$this->assertFalse( $quick['success'], "Quick edit accepted {$bad_status} for {$actor_label}" );
				$this->assertSame( 'publish', get_post_status( $product->get_id() ) );
			}
		}

		$this->assertSame( array( 'publish', 'pending', 'draft', 'private' ), ProductManager::ALLOWED_STATUSES );
	}

	public function test_the_edit_events_name_only_the_products_bulk_edit_writes() {
		$tote = $this->create_product_fixture()->get_id();
		$mug  = $this->create_product_fixture(
			array(
				'name' => 'Mug',
				'slug' => 'mug',
				'sku'  => 'MUG-001',
			)
		)->get_id();
		$hat  = $this->create_product_fixture(
			array(
				'name' => 'Hat',
				'slug' => 'hat',
				'sku'  => 'HAT-001',
			)
		)->get_id();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		update_post_meta( $mug, '_edit_lock', time() . ':' . self::factory()->user->create() );
		wp_set_current_user( $this->shop_manager_id );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $hat ) {
				return 'edit_post' === $cap && $hat === (int) $args[0] ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);

		$events = array();
		foreach ( array( 'storesuite_before_dashboard_edit', 'storesuite_after_dashboard_edit' ) as $event ) {
			add_action(
				$event,
				static function ( ...$args ) use ( &$events, $event, $tote ) {
					$events[] = array( $event, $args, get_post_status( $tote ) );
				},
				10,
				3
			);
		}

		$response = $this->do_ajax(
			'storesuite_bulk_edit_products',
			array(
				'post'    => array( $tote, $mug, $hat, $page ),
				'_status' => 'draft',
			)
		);

		$named = array( 'bulk_edit', 'product', array( $tote ) );
		$this->assertSame(
			array(
				array( 'storesuite_before_dashboard_edit', $named, 'publish' ),
				array( 'storesuite_after_dashboard_edit', $named, 'draft' ),
			),
			$events
		);
		// Nothing but what the request has always answered, as no module adds to it here.
		$this->assertSame( array( 'message', 'updated', 'skipped', 'locked' ), array_keys( $response['data'] ) );
		$this->assertSame( array( 1, 2, 1 ), array( $response['data']['updated'], $response['data']['skipped'], $response['data']['locked'] ) );

		$events = array();
		$this->do_ajax(
			'storesuite_bulk_edit_products',
			array(
				'post'    => array( $mug ),
				'_status' => 'draft',
			)
		);
		$this->assertSame( array(), $events, 'No event without a product to write.' );
	}
}
