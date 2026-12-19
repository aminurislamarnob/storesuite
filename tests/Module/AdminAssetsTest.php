<?php
/**
 * Tests for loading module admin scripts through WordPress.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Module;

use PluginizeLab\StoreSuite\Abstracts\Module;
use WP_UnitTestCase;

class AdminAssetsTest extends WP_UnitTestCase {

	private function make_module( $directory ) {
		$file = dirname( __DIR__ ) . '/fixtures/module-assets/' . $directory . '/module.php';

		return new class( $file ) extends Module {
			public function get_slug() {
				return basename( $this->get_path() );
			}

			public function get_name() {
				return 'Asset fixture';
			}

			public function boot() {}
		};
	}

	public function test_enqueues_an_admin_script_from_the_module_directory() {
		$module = $this->make_module( 'admin-fixture' );
		$handle = 'storesuite-module-admin-fixture';

		$module->enqueue_admin_assets();

		$this->assertTrue( wp_script_is( $handle, 'enqueued' ) );
		$script = wp_scripts()->registered[ $handle ];
		$this->assertSame( $module->get_url() . '/assets/build/admin.js', $script->src );
		$this->assertSame( array( 'storesuite-admin-page', 'wp-hooks', 'wp-element' ), $script->deps );
		$this->assertSame( '1.2.3', $script->ver );
	}

	public function test_does_not_enqueue_a_frontend_only_module_script_in_admin() {
		$this->make_module( 'frontend-fixture' )->enqueue_admin_assets();

		$this->assertFalse( wp_script_is( 'storesuite-module-frontend-fixture', 'enqueued' ) );
	}
}
