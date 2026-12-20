<?php
/**
 * Edit History settings: how many days entries are kept, in the module's own
 * section of the admin Settings screen.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\Settings;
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

		$module = require STORESUITE_DIR . '/modules/edit-history/module.php';
		add_filter(
			'storesuite_register_modules',
			static function ( $registered ) use ( $module ) {
				$registered['edit-history'] = $module;
				return $registered;
			}
		);
		add_filter(
			'option_active_plugins',
			static function ( $plugins ) {
				return array_unique( array_merge( (array) $plugins, array( 'woocommerce/woocommerce.php' ) ) );
			}
		);
		$this->install_fixtures( array(), array( 'edit-history' ) );
		delete_option( Settings::OPTION_KEY );
	}

	/**
	 * Save a retention on the Settings screen.
	 *
	 * @param mixed $days Value typed by the administrator.
	 * @return mixed The value the screen shows after the save.
	 */
	private function save_retention( $days ) {
		$response = $this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'edit-history' => array( 'retention_days' => $days ) ) ) );
		$this->assertSame( 200, $response->get_status() );

		return $this->dispatch( 'GET', '/settings/sections' )->get_data()['module_values']['edit-history']['retention_days'];
	}

	public function test_the_section_has_one_setting_the_retention_in_days() {
		$data = $this->dispatch( 'GET', '/settings/sections' )->get_data();

		$sections = wp_list_filter( $data['module_sections'], array( 'slug' => 'edit-history' ) );
		$this->assertCount( 1, $sections );
		$section = reset( $sections );
		$this->assertSame( 'Edit History', $section['label'] );
		$this->assertSame( '/settings/edit-history', $section['route'] );

		$this->assertSame( array( 'retention_days' ), array_column( $section['fields'], 'key' ) );
		$field = $section['fields'][0]['field'];
		$this->assertSame( 'number', $field['type'] );
		$this->assertSame( 90, $field['default'] );
		$this->assertSame( 1, $field['min'] );
		$this->assertSame( 3650, $field['max'] );

		$this->assertSame( array( 'retention_days' => 90 ), $data['module_values']['edit-history'] );
	}

	public function test_the_retention_is_saved_between_1_and_3650_days() {
		$this->assertSame( 30, $this->save_retention( 30 ) );
		$this->assertSame( 1, $this->save_retention( '1' ) );
		$this->assertSame( 3650, $this->save_retention( 3650 ) );

		$this->assertSame( 3650, $this->save_retention( 3651 ) );
		$this->assertSame( 1, $this->save_retention( 0 ) );
		$this->assertSame( 1, $this->save_retention( -5 ) );
		$this->assertSame( 90, $this->save_retention( '' ), 'An emptied field goes back to the default.' );
		$this->assertSame( 90, $this->save_retention( 'forever' ) );
	}

	public function test_the_retention_is_kept_in_the_module_option() {
		$this->save_retention( 30 );

		$this->assertSame( array( 'retention_days' => 30 ), get_option( Settings::OPTION_KEY ) );
		$this->assertArrayNotHasKey( 'retention_days', (array) get_option( 'storesuite_settings', array() ) );
	}
}
