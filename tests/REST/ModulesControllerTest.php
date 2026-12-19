<?php
/**
 * REST\ModulesController tests: permissions, module listing, activate /
 * deactivate endpoints, per-module settings, and admin-tab sanitization.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\REST;

use PluginizeLab\StoreSuite\Module\Manager;
use PluginizeLab\StoreSuite\Tests\Fixtures\FixtureModule;
use PluginizeLab\StoreSuite\Tests\Fixtures\ModuleRestTestCase;

/**
 * Dispatches real REST requests against the routes StoreSuite registers on
 * `rest_api_init`, so the full stack (route args, permission callbacks,
 * handlers) is exercised.
 *
 * The controller resolves the module manager from the StoreSuite singleton
 * (`pluginizelab_storesuite()->modules`), whose discovery is memoized per
 * instance. Each test therefore resets that manager's registry via reflection
 * and re-injects fixtures through the `storesuite_register_modules` filter.
 */
class ModulesControllerTest extends ModuleRestTestCase {

	/*
	|-----------------------------------------------------------------------
	| Permissions
	|-----------------------------------------------------------------------
	*/

	public function test_logged_out_request_is_rejected_with_401() {
		$this->install_fixtures( array( new FixtureModule( 'plain' ) ) );
		wp_set_current_user( 0 );

		$response = $this->dispatch( 'GET', '/modules' );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_shop_manager_without_manage_options_is_rejected_with_403() {
		$this->install_fixtures( array( new FixtureModule( 'plain' ) ) );
		wp_set_current_user( self::$shop_manager_id );

		$response = $this->dispatch( 'GET', '/modules' );

		$this->assertSame( 403, $response->get_status() );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /modules
	|-----------------------------------------------------------------------
	*/

	public function test_get_items_returns_module_metadata_and_active_state() {
		$active   = new FixtureModule( 'active-mod' );
		$inactive = new FixtureModule( 'inactive-mod' );
		$this->install_fixtures( array( $active, $inactive ) );

		pluginizelab_storesuite()->modules->activate( 'active-mod' );

		$response = $this->dispatch( 'GET', '/modules' );
		$this->assertSame( 200, $response->get_status() );

		$items = $response->get_data();
		$this->assertCount( 2, $items );

		$by_slug = array_column( $items, null, 'slug' );
		$this->assertTrue( $by_slug['active-mod']['active'] );
		$this->assertFalse( $by_slug['inactive-mod']['active'] );
		$this->assertSame( 'Fixture: active-mod', $by_slug['active-mod']['name'] );
		$this->assertFalse( $by_slug['active-mod']['has_settings'] );
		$this->assertSame( array(), $by_slug['active-mod']['admin_tabs'] );
	}

	public function test_get_items_reports_each_module_deactivation_warning() {
		$staff                       = new FixtureModule( 'staff-mod' );
		$staff->deactivation_warning = 'Staff will lose access.';
		$this->install_fixtures( array( $staff, new FixtureModule( 'plain' ) ) );

		$by_slug = array_column( $this->dispatch( 'GET', '/modules' )->get_data(), null, 'slug' );

		$this->assertSame( 'Staff will lose access.', $by_slug['staff-mod']['deactivation_warning'] );
		$this->assertSame( '', $by_slug['plain']['deactivation_warning'] );
	}

	public function test_get_items_reports_each_module_icon() {
		$crm         = new FixtureModule( 'crm' );
		$crm->icon   = 'users';
		$plain       = new FixtureModule( 'plain' );
		$blank       = new FixtureModule( 'blank' );
		$blank->icon = '';
		$this->install_fixtures( array( $crm, $plain, $blank ) );

		$by_slug = array_column( $this->dispatch( 'GET', '/modules' )->get_data(), null, 'slug' );

		$this->assertSame( 'users', $by_slug['crm']['icon'] );
		$this->assertSame( 'puzzle', $by_slug['plain']['icon'], 'Modules without an icon get the puzzle.' );
		$this->assertSame( 'puzzle', $by_slug['blank']['icon'], 'An empty key falls back to the puzzle.' );
	}

	public function test_get_items_sanitizes_module_admin_tabs() {
		$module             = new FixtureModule( 'tabbed' );
		$module->admin_tabs = array(
			array(
				'to'    => '/good',
				'label' => 'Good',
				'extra' => 'dropped',
			),
			array(
				'to'    => 'https://evil.example/phish',
				'label' => 'Absolute URL',
			),
			array(
				'to'    => '//evil.example',
				'label' => 'Protocol-relative',
			),
			array(
				'to'    => '/has"quote',
				'label' => 'HTML chars',
			),
			array( 'to' => '/missing-label' ),
			'not-an-array',
		);
		$this->install_fixtures( array( $module ) );

		$response = $this->dispatch( 'GET', '/modules' );
		$items    = $response->get_data();

		$this->assertSame(
			array(
				array(
					'to'    => '/good',
					'label' => 'Good',
				),
			),
			$items[0]['admin_tabs'],
			'Only rooted, HTML-safe { to, label } pairs may cross the REST boundary.'
		);
	}

	public function test_get_items_reports_missing_requirements_and_hides_blocked_tabs() {
		$module             = new FixtureModule( 'needs-dep', array( self::FAKE_DEP ) );
		$module->admin_tabs = array(
			array(
				'to'    => '/needs-dep',
				'label' => 'Module screen',
			),
		);
		$this->install_fixtures( array( $module ) );
		update_option( Manager::ACTIVE_OPTION, array( 'needs-dep' ) );

		$response = $this->dispatch( 'GET', '/modules' );
		$this->assertSame( 200, $response->get_status() );

		$item = $response->get_data()[0];
		$this->assertTrue( $item['active'] );
		$this->assertSame( array( self::FAKE_DEP ), $item['missing_requirements'] );
		$this->assertSame( array(), $item['admin_tabs'] );

		$this->assertSame( 200, $this->dispatch( 'POST', '/modules/needs-dep/deactivate' )->get_status() );
		$this->assertSame( array(), get_option( Manager::ACTIVE_OPTION ) );
	}

	/*
	|-----------------------------------------------------------------------
	| POST /modules/{slug}/activate and /deactivate
	|-----------------------------------------------------------------------
	*/

	public function test_activate_unknown_module_returns_404() {
		$this->install_fixtures( array() );

		$response = $this->dispatch( 'POST', '/modules/ghost/activate' );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'storesuite_module_not_found', $response->as_error()->get_error_code() );
	}

	public function test_activate_with_unmet_requirements_returns_400_and_names_the_missing_plugins() {
		$this->install_fixtures( array( new FixtureModule( 'needs-dep', array( self::FAKE_DEP ) ) ) );

		$response = $this->dispatch( 'POST', '/modules/needs-dep/activate' );

		$this->assertSame( 400, $response->get_status() );

		$error = $response->as_error();
		$this->assertSame( 'storesuite_module_requirements_unmet', $error->get_error_code() );
		$this->assertSame( array( self::FAKE_DEP ), $error->get_error_data()['missing'] );
		$this->assertFalse( pluginizelab_storesuite()->modules->is_active( 'needs-dep' ) );
	}

	public function test_activate_returns_the_updated_module_item() {
		$this->install_fixtures( array( new FixtureModule( 'plain' ) ) );

		$response = $this->dispatch( 'POST', '/modules/plain/activate' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['active'] );
		$this->assertTrue( pluginizelab_storesuite()->modules->is_active( 'plain' ) );
	}

	public function test_deactivate_unknown_module_returns_404() {
		$this->install_fixtures( array() );

		$response = $this->dispatch( 'POST', '/modules/ghost/deactivate' );

		$this->assertSame( 404, $response->get_status() );
	}

	public function test_deactivate_returns_the_updated_module_item() {
		$this->install_fixtures( array( new FixtureModule( 'plain' ) ) );
		pluginizelab_storesuite()->modules->activate( 'plain' );

		$response = $this->dispatch( 'POST', '/modules/plain/deactivate' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['active'] );
		$this->assertFalse( pluginizelab_storesuite()->modules->is_active( 'plain' ) );
	}

	/*
	|-----------------------------------------------------------------------
	| GET/POST /modules/{slug}/settings
	|-----------------------------------------------------------------------
	*/

	/**
	 * A fixture module exposing one toggle setting.
	 *
	 * @return FixtureModule
	 */
	private function make_settings_module() {
		$module                  = new FixtureModule( 'configurable' );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'enable_widget' => array(
				'type'    => 'toggle',
				'label'   => 'Enable widget',
				'default' => false,
			),
		);
		$module->settings_values = array( 'enable_widget' => false );

		return $module;
	}

	public function test_get_settings_returns_schema_and_values() {
		$this->install_fixtures( array( $this->make_settings_module() ) );

		$response = $this->dispatch( 'GET', '/modules/configurable/settings' );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'Fixture: configurable', $data['name'] );
		$this->assertArrayHasKey( 'enable_widget', $data['schema'] );
		$this->assertSame( array( 'enable_widget' => false ), $data['values'] );
	}

	public function test_get_settings_for_module_without_settings_returns_400() {
		$this->install_fixtures( array( new FixtureModule( 'plain' ) ) );

		$response = $this->dispatch( 'GET', '/modules/plain/settings' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'storesuite_module_no_settings', $response->as_error()->get_error_code() );
	}

	public function test_update_settings_persists_known_keys_and_drops_unknown_ones() {
		$module = $this->make_settings_module();
		$this->install_fixtures( array( $module ) );

		$response = $this->dispatch(
			'POST',
			'/modules/configurable/settings',
			array(
				'values' => array(
					'enable_widget' => true,
					'not_in_schema' => 'ignored',
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'enable_widget' => true ), $response->get_data()['values'] );
		$this->assertSame( array( 'enable_widget' => true ), $module->settings_values );
	}

	public function test_update_settings_with_missing_values_key_saves_an_empty_set() {
		$module = $this->make_settings_module();
		$this->install_fixtures( array( $module ) );

		$response = $this->dispatch( 'POST', '/modules/configurable/settings', array( 'unrelated' => 1 ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data()['values'] );
	}

	public function test_list_sanitizes_video_and_doc_urls_and_rejects_unsafe_schemes() {
		$valid = new class( 'with-links' ) extends FixtureModule {
			public function get_video_url() {
				return 'https://www.youtube.com/watch?v=5u2DEPj_6PY&list=PLRXm-XxYUr5g';
			}

			public function get_doc_url() {
				return 'https://storesuite.dev/docs/customers/';
			}
		};
		$unsafe = new class( 'bad-links' ) extends FixtureModule {
			public function get_video_url() {
				return 'javascript:alert(1)';
			}

			public function get_doc_url() {
				return 'data:text/html,<script>alert(1)</script>';
			}
		};
		$this->install_fixtures( array( $valid, $unsafe ) );

		$response = $this->dispatch( 'GET', '/modules' );
		$this->assertSame( 200, $response->get_status() );

		$by_slug = array();
		foreach ( $response->get_data() as $item ) {
			$by_slug[ $item['slug'] ] = $item;
		}

		$this->assertSame(
			'https://www.youtube.com/watch?v=5u2DEPj_6PY&list=PLRXm-XxYUr5g',
			$by_slug['with-links']['video_url']
		);
		$this->assertSame(
			'https://storesuite.dev/docs/customers/',
			$by_slug['with-links']['doc_url']
		);
		$this->assertSame( '', $by_slug['bad-links']['video_url'] );
		$this->assertSame( '', $by_slug['bad-links']['doc_url'] );
	}
}
