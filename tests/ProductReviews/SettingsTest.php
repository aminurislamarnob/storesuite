<?php
/**
 * Product Reviews settings: "Reviews per page" under Settings → Pagination,
 * stored in the module's own option.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\ProductReviews;

use PluginizeLab\StoreSuite\Modules\ProductReviews\Module;
use PluginizeLab\StoreSuite\Modules\ProductReviews\Settings;
use PluginizeLab\StoreSuite\Tests\Fixtures\ModuleRestTestCase;

/**
 * Drives the admin Settings REST API with the module active.
 */
class SettingsTest extends ModuleRestTestCase {

	/**
	 * Register the real module, active, with WooCommerce counted as active.
	 */
	public function set_up() {
		parent::set_up();

		$module = new Module( STORESUITE_DIR . '/modules/product-reviews/module.php' );
		add_filter(
			'storesuite_register_modules',
			static function ( $registered ) use ( $module ) {
				$registered['product-reviews'] = $module;
				return $registered;
			}
		);
		add_filter(
			'option_active_plugins',
			static function ( $plugins ) {
				return array_unique( array_merge( (array) $plugins, array( 'woocommerce/woocommerce.php' ) ) );
			}
		);
		$this->install_fixtures( array(), array( 'product-reviews' ) );
		delete_option( Settings::OPTION_KEY );
	}

	public function test_reviews_per_page_sits_under_pagination_with_a_default_of_twenty() {
		$data = $this->dispatch( 'GET', '/settings/sections' )->get_data();

		$fields = wp_list_filter( $data['injected_fields']['pagination'], array( 'module_slug' => 'product-reviews' ) );
		$this->assertSame( array( 'per_page' ), array_column( $fields, 'key' ) );
		$field = reset( $fields )['field'];
		$this->assertSame( 'Reviews per page', $field['label'] );
		$this->assertSame( 20, $field['default'] );
		$this->assertNotContains( 'product-reviews', array_column( $data['module_sections'], 'slug' ), 'Its only field is in Pagination, so the module has no section of its own.' );
		$this->assertSame( 20, Settings::per_page() );
	}

	public function test_saving_keeps_the_value_in_the_module_option_within_bounds() {
		$this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'product-reviews' => array( 'per_page' => 30 ) ) ) );
		$this->assertSame( 30, get_option( Settings::OPTION_KEY )['per_page'] );
		$this->assertSame( 30, Settings::per_page() );

		$this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'product-reviews' => array( 'per_page' => 500 ) ) ) );
		$this->assertSame( 100, Settings::per_page() );

		$this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'product-reviews' => array( 'per_page' => 1 ) ) ) );
		$this->assertSame( 5, Settings::per_page() );

		$settings = get_option( 'storesuite_settings', array() );
		$this->assertArrayNotHasKey( 'per_page', is_array( $settings ) ? $settings : array() );
	}
}
