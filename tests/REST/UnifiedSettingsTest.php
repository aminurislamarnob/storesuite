<?php
/**
 * Unified Settings REST contract: module settings sections and core-section
 * field injection exposed through /storesuite/v1/settings, and the
 * settings_route the Modules screen links to.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\REST;

use PluginizeLab\StoreSuite\Tests\Fixtures\FixtureModule;
use PluginizeLab\StoreSuite\Tests\Fixtures\ModuleRestTestCase;

/**
 * Dispatches real REST requests against the routes StoreSuite registers, with
 * FixtureModule instances injected into the singleton module manager.
 */
class UnifiedSettingsTest extends ModuleRestTestCase {

	/**
	 * Core settings start empty too.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( 'storesuite_settings' );
	}

	/**
	 * A module with one own-section field and one field injected into Pagination.
	 *
	 * @param string   $slug     Module slug.
	 * @param string[] $requires Required plugins.
	 * @return FixtureModule
	 */
	private function make_mixed_module( $slug = 'crm', array $requires = array() ) {
		$module                  = new FixtureModule( $slug, $requires );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'default_sort' => array(
				'type'    => 'select',
				'label'   => 'Default sort',
				'default' => 'recent',
				'options' => array(
					'recent' => 'Recent',
					'spend'  => 'Spend',
				),
			),
			'per_page'     => array(
				'type'    => 'number',
				'label'   => 'Rows per page',
				'default' => 25,
				'section' => 'pagination',
			),
		);
		$module->settings_values = array(
			'default_sort' => 'recent',
			'per_page'     => 25,
		);

		return $module;
	}

	/**
	 * A module whose only field is injected into Pagination.
	 *
	 * @return FixtureModule
	 */
	private function make_injected_only_module() {
		$module                  = new FixtureModule( 'paged' );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'items_per_page' => array(
				'type'    => 'number',
				'label'   => 'Items per page',
				'default' => 10,
				'section' => 'pagination',
			),
		);
		$module->settings_values = array( 'items_per_page' => 10 );

		return $module;
	}

	/**
	 * The suite loads WooCommerce directly instead of activating it; list it
	 * as active so the bundled modules' requirement is met.
	 */
	private function pretend_woocommerce_is_active() {
		add_filter(
			'option_active_plugins',
			function ( $plugins ) {
				$plugins   = is_array( $plugins ) ? $plugins : array();
				$plugins[] = 'woocommerce/woocommerce.php';
				return array_unique( $plugins );
			}
		);
	}

	/**
	 * The icon key GET /modules reports for a module.
	 *
	 * @param string $slug Module slug.
	 * @return string
	 */
	private function module_icon( $slug ) {
		$entry = wp_list_filter( $this->dispatch( 'GET', '/modules' )->get_data(), array( 'slug' => $slug ) );

		return reset( $entry )['icon'];
	}

	/**
	 * Index a list of sections by slug.
	 *
	 * @param array $sections Section list.
	 * @return array
	 */
	private function sections_by_slug( array $sections ) {
		return array_column( $sections, null, 'slug' );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /settings/sections
	|-----------------------------------------------------------------------
	*/

	public function test_runnable_module_contributes_a_section_injected_fields_and_values() {
		$this->install_fixtures( array( $this->make_mixed_module() ), array( 'crm' ) );

		$response = $this->dispatch( 'GET', '/settings/sections' );
		$this->assertSame( 200, $response->get_status() );

		$data     = $response->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );

		$this->assertArrayHasKey( 'crm', $sections );
		$this->assertSame( '/settings/crm', $sections['crm']['route'] );
		$this->assertSame(
			array( 'default_sort' ),
			array_column( $sections['crm']['fields'], 'key' ),
			'Only fields without a built-in section belong to the module section.'
		);
		$this->assertSame( 'crm', $sections['crm']['fields'][0]['module_slug'] );

		$this->assertSame(
			array(
				array(
					'module_slug' => 'crm',
					'key'         => 'per_page',
				),
			),
			array_map(
				function ( $entry ) {
					return array(
						'module_slug' => $entry['module_slug'],
						'key'         => $entry['key'],
					);
				},
				$data['injected_fields']['pagination']
			)
		);
		$this->assertSame( 'Rows per page', $data['injected_fields']['pagination'][0]['field']['label'] );

		$this->assertSame(
			array(
				'default_sort' => 'recent',
				'per_page'     => 25,
			),
			$data['module_values']['crm']
		);
	}

	public function test_inactive_and_blocked_modules_are_left_out() {
		$inactive = $this->make_mixed_module( 'sleeping' );
		$blocked  = $this->make_mixed_module( 'blocked', array( self::FAKE_DEP ) );
		$this->install_fixtures( array( $inactive, $blocked ), array( 'blocked' ) );

		$data = $this->dispatch( 'GET', '/settings/sections' )->get_data();

		$this->assertSame( array(), $data['module_sections'] );
		$this->assertEmpty( $data['injected_fields'] );
		$this->assertEmpty( $data['module_values'] );
	}

	public function test_section_metadata_defaults_and_overrides_are_sorted_by_priority_then_label() {
		$defaults = $this->make_mixed_module( 'zeta' );

		$custom                   = $this->make_mixed_module( 'alpha' );
		$custom->settings_section = array(
			'label'       => 'Customers',
			'title'       => 'Customer Settings',
			'description' => 'Customer list defaults.',
			'icon'        => 'users',
			'priority'    => 10,
		);

		$same_priority                   = $this->make_mixed_module( 'beta' );
		$same_priority->settings_section = array(
			'label'    => 'Inventory',
			'priority' => 50,
		);

		$this->install_fixtures( array( $defaults, $custom, $same_priority ), array( 'zeta', 'alpha', 'beta' ) );

		$sections = $this->dispatch( 'GET', '/settings/sections' )->get_data()['module_sections'];

		$this->assertSame( array( 'alpha', 'zeta', 'beta' ), array_column( $sections, 'slug' ) );

		$by_slug = $this->sections_by_slug( $sections );
		$this->assertSame( 'Fixture: zeta', $by_slug['zeta']['label'] );
		$this->assertSame( 'Fixture: zeta Settings', $by_slug['zeta']['title'] );
		$this->assertNotSame( '', $by_slug['zeta']['description'] );
		$this->assertSame( 'puzzle', $by_slug['zeta']['icon'] );
		$this->assertSame( 50, $by_slug['zeta']['priority'] );

		$this->assertSame( 'Customers', $by_slug['alpha']['label'] );
		$this->assertSame( 'Customer Settings', $by_slug['alpha']['title'] );
		$this->assertSame( 'Customer list defaults.', $by_slug['alpha']['description'] );
		$this->assertSame( 'users', $by_slug['alpha']['icon'] );
	}

	public function test_a_section_uses_the_module_icon_unless_it_names_its_own() {
		$inherits       = $this->make_mixed_module( 'crm' );
		$inherits->icon = 'users';

		$overrides                   = $this->make_mixed_module( 'stock' );
		$overrides->icon             = 'inventory';
		$overrides->settings_section = array( 'icon' => 'archive' );

		$this->install_fixtures( array( $inherits, $overrides ), array( 'crm', 'stock' ) );

		$sections = $this->sections_by_slug( $this->dispatch( 'GET', '/settings/sections' )->get_data()['module_sections'] );

		$this->assertSame( 'users', $sections['crm']['icon'] );
		$this->assertSame( 'archive', $sections['stock']['icon'] );
	}

	public function test_a_module_whose_fields_all_target_a_built_in_section_gets_no_section_of_its_own() {
		$this->install_fixtures( array( $this->make_injected_only_module() ), array( 'paged' ) );

		$data = $this->dispatch( 'GET', '/settings/sections' )->get_data();

		$this->assertSame( array(), $data['module_sections'] );
		$this->assertSame( 'items_per_page', $data['injected_fields']['pagination'][0]['key'] );
		$this->assertSame( array( 'items_per_page' => 10 ), $data['module_values']['paged'] );
	}

	public function test_an_unknown_or_non_injectable_section_keeps_the_field_in_the_module_section() {
		$module                  = new FixtureModule( 'odd' );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'palette' => array(
				'type'    => 'text',
				'label'   => 'Palette',
				'section' => 'appearance',
			),
			'mystery' => array(
				'type'    => 'text',
				'label'   => 'Mystery',
				'section' => 'no-such-section',
			),
		);
		$this->install_fixtures( array( $module ), array( 'odd' ) );

		$data     = $this->dispatch( 'GET', '/settings/sections' )->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );

		$this->assertSame( array( 'palette', 'mystery' ), array_column( $sections['odd']['fields'], 'key' ) );
		$this->assertEmpty( $data['injected_fields'] );
	}

	public function test_get_settings_keeps_returning_only_the_flat_core_settings() {
		$this->install_fixtures( array( $this->make_mixed_module() ), array( 'crm' ) );
		update_option( 'storesuite_settings', array( 'storesuite_product_per_page' => '12' ) );

		$data = $this->dispatch( 'GET', '/settings' )->get_data();

		$this->assertSame( array( 'storesuite_product_per_page' => '12' ), $data );
	}

	public function test_sections_endpoint_requires_manage_options() {
		$this->install_fixtures( array( $this->make_mixed_module() ), array( 'crm' ) );

		wp_set_current_user( self::$shop_manager_id );
		$this->assertSame( 403, $this->dispatch( 'GET', '/settings/sections' )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'GET', '/settings/sections' )->get_status() );
	}

	/*
	|-----------------------------------------------------------------------
	| POST /settings with module_values
	|-----------------------------------------------------------------------
	*/

	public function test_saving_module_values_delegates_to_runnable_modules_and_keeps_core_writes() {
		$runnable = $this->make_mixed_module();
		$inactive = $this->make_mixed_module( 'sleeping' );
		$this->install_fixtures( array( $runnable, $inactive ), array( 'crm' ) );

		$response = $this->dispatch(
			'POST',
			'/settings',
			array(
				'storesuite_product_per_page' => '18',
				'module_values'               => array(
					'crm'      => array(
						'per_page'     => 40,
						'default_sort' => 'spend',
					),
					'sleeping' => array( 'per_page' => 99 ),
					'ghost'    => array( 'per_page' => 1 ),
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '18', storesuite_get_option_by_key( 'storesuite_product_per_page' ) );

		$this->assertSame( 1, $runnable->update_settings_calls );
		$this->assertSame(
			array(
				'per_page'     => 40,
				'default_sort' => 'spend',
			),
			$runnable->settings_values
		);
		$this->assertSame( 0, $inactive->update_settings_calls, 'Inactive modules must not be written.' );
		$this->assertSame( 25, $inactive->settings_values['per_page'] );

		$data = $response->get_data();
		$this->assertSame( '18', $data['storesuite_product_per_page'] );
		$this->assertSame( 40, $data['module_values']['crm']['per_page'], 'The response carries the refreshed module values.' );
		$this->assertArrayNotHasKey( 'sleeping', $data['module_values'] );
		$this->assertArrayNotHasKey( 'module_values', get_option( 'storesuite_settings' ), 'Module values never land in storesuite_settings.' );
	}

	public function test_saving_without_module_values_keeps_the_flat_response() {
		$this->install_fixtures( array( $this->make_mixed_module() ), array( 'crm' ) );

		$data = $this->dispatch( 'POST', '/settings', array( 'storesuite_order_per_page' => '7' ) )->get_data();

		$this->assertSame( array( 'storesuite_order_per_page' => '7' ), $data );
	}

	public function test_blocked_modules_ignore_posted_values() {
		$blocked = $this->make_mixed_module( 'blocked', array( self::FAKE_DEP ) );
		$this->install_fixtures( array( $blocked ), array( 'blocked' ) );

		$response = $this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'blocked' => array( 'per_page' => 50 ) ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 0, $blocked->update_settings_calls );
	}

	public function test_saving_module_values_requires_manage_options() {
		$module = $this->make_mixed_module();
		$this->install_fixtures( array( $module ), array( 'crm' ) );
		$body = array( 'module_values' => array( 'crm' => array( 'per_page' => 50 ) ) );

		wp_set_current_user( self::$shop_manager_id );
		$this->assertSame( 403, $this->dispatch( 'POST', '/settings', $body )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'POST', '/settings', $body )->get_status() );

		$this->assertSame( 0, $module->update_settings_calls );
	}

	/*
	|-----------------------------------------------------------------------
	| Extension filters
	|-----------------------------------------------------------------------
	*/

	public function test_filters_can_register_option_backed_sections_and_fields() {
		$this->install_fixtures( array( $this->make_mixed_module() ), array( 'crm' ) );
		delete_option( 'storesuite_test_integration_settings' );

		add_filter(
			'storesuite_settings_sections',
			function ( $sections ) {
				$sections[] = array(
					'slug'     => 'shipping-labels',
					'label'    => 'Shipping labels',
					'icon'     => 'document',
					'priority' => 5,
					'option'   => 'storesuite_test_integration_settings',
				);
				$sections[] = array(
					'slug'  => 'general',
					'label' => 'Shadowing a built-in section',
				);
				return $sections;
			}
		);
		add_filter(
			'storesuite_settings_fields',
			function ( $fields ) {
				$fields['shipping-labels'][] = array(
					'module_slug' => 'shipping-labels',
					'key'         => 'label_size',
					'field'       => array(
						'type'    => 'number',
						'label'   => 'Label size',
						'default' => 4,
						'min'     => 1,
						'max'     => 10,
					),
				);
				$fields['notifications'][]   = array(
					'module_slug' => 'shipping-labels',
					'key'         => 'notify_printed',
					'field'       => array(
						'type'    => 'toggle',
						'label'   => 'Notify when printed',
						'default' => false,
					),
				);
				$fields['notifications'][]   = array(
					'module_slug' => 'nobody',
					'key'         => 'orphan',
					'field'       => array( 'type' => 'text' ),
				);
				return $fields;
			}
		);

		$data     = $this->dispatch( 'GET', '/settings/sections' )->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );

		$this->assertSame( array( 'shipping-labels', 'crm' ), array_column( $data['module_sections'], 'slug' ) );
		$this->assertSame( 'document', $sections['shipping-labels']['icon'] );
		$this->assertSame( array( 'label_size' ), array_column( $sections['shipping-labels']['fields'], 'key' ) );
		$this->assertSame(
			array( 'notify_printed' ),
			array_column( $data['injected_fields']['notifications'], 'key' ),
			'Fields whose owner is unknown are dropped.'
		);
		$values = $data['module_values']['shipping-labels'];
		ksort( $values );
		$this->assertSame(
			array(
				'label_size'     => 4,
				'notify_printed' => false,
			),
			$values
		);

		$saved = $this->dispatch(
			'POST',
			'/settings',
			array(
				'module_values' => array(
					'shipping-labels' => array(
						'label_size'     => 50,
						'notify_printed' => true,
						'not_registered' => 'dropped',
					),
				),
			)
		)->get_data();

		$expected = array(
			'label_size'     => 10,
			'notify_printed' => true,
		);
		$stored   = get_option( 'storesuite_test_integration_settings' );
		$returned = $saved['module_values']['shipping-labels'];
		ksort( $stored );
		ksort( $returned );
		$this->assertSame( $expected, $stored, 'Values are clamped and unregistered keys dropped.' );
		$this->assertSame( $expected, $returned );
	}

	/*
	|-----------------------------------------------------------------------
	| GET /modules settings_route
	|-----------------------------------------------------------------------
	*/

	public function test_modules_list_reports_where_each_module_is_configured() {
		$mixed    = $this->make_mixed_module();
		$injected = $this->make_injected_only_module();
		$plain    = new FixtureModule( 'plain' );
		$sleeping = $this->make_mixed_module( 'sleeping' );
		$blocked  = $this->make_mixed_module( 'blocked', array( self::FAKE_DEP ) );
		$this->install_fixtures( array( $mixed, $injected, $plain, $sleeping, $blocked ), array( 'crm', 'paged', 'plain', 'blocked' ) );

		$items = array_column( $this->dispatch( 'GET', '/modules' )->get_data(), null, 'slug' );

		$this->assertSame( '/settings/crm', $items['crm']['settings_route'] );
		$this->assertSame( '/settings/pagination', $items['paged']['settings_route'] );
		$this->assertNull( $items['plain']['settings_route'] );
		$this->assertSame( '/settings/sleeping', $items['sleeping']['settings_route'], 'An inactive module still knows where its settings live.' );
		$this->assertNull( $items['blocked']['settings_route'] );
	}

	public function test_legacy_module_settings_endpoint_still_works() {
		$module = $this->make_mixed_module();
		$this->install_fixtures( array( $module ), array( 'crm' ) );

		$response = $this->dispatch( 'POST', '/modules/crm/settings', array( 'values' => array( 'per_page' => 30 ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'per_page' => 30 ), $module->settings_values );
	}

	/*
	|-----------------------------------------------------------------------
	| Bundled modules
	|-----------------------------------------------------------------------
	*/

	public function test_customer_crm_places_customers_per_page_in_pagination() {
		$module = new \PluginizeLab\StoreSuite\Modules\Customers\Module( STORESUITE_DIR . '/modules/customers/module.php' );
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $module ) {
				$registered['customers'] = $module;
				return $registered;
			}
		);
		$this->pretend_woocommerce_is_active();
		$this->install_fixtures( array(), array( 'customers' ) );
		delete_option( 'storesuite_customers_settings' );

		$data     = $this->dispatch( 'GET', '/settings/sections' )->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );

		$this->assertSame( 'Customers', $sections['customers']['label'] );
		$this->assertSame( 'users', $sections['customers']['icon'] );
		$this->assertSame( 'users', $this->module_icon( 'customers' ), 'The Modules card uses the same icon.' );
		$this->assertSame( array( 'default_sort', 'show_guest_customers' ), array_column( $sections['customers']['fields'], 'key' ) );
		$this->assertSame( array( 'per_page' ), array_column( $data['injected_fields']['pagination'], 'key' ) );

		$this->dispatch( 'POST', '/settings', array( 'module_values' => array( 'customers' => array( 'per_page' => 500 ) ) ) );

		$this->assertSame( 100, get_option( 'storesuite_customers_settings' )['per_page'], 'The module clamps the value and keeps it in its own option.' );
	}

	public function test_bundled_modules_sanitize_with_the_shared_schema_rules() {
		$module = new \PluginizeLab\StoreSuite\Modules\Customers\Module( STORESUITE_DIR . '/modules/customers/module.php' );
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $module ) {
				$registered['customers'] = $module;
				return $registered;
			}
		);
		$this->pretend_woocommerce_is_active();
		$this->install_fixtures( array(), array( 'customers' ) );
		delete_option( 'storesuite_customers_settings' );

		$this->dispatch(
			'POST',
			'/settings',
			array(
				'module_values' => array(
					'customers' => array(
						'per_page'             => 'lots',
						'show_guest_customers' => 'false',
					),
				),
			)
		);

		$stored = get_option( 'storesuite_customers_settings' );
		$this->assertSame( 25, $stored['per_page'], 'A non-numeric number falls back to its default.' );
		$this->assertFalse( $stored['show_guest_customers'], 'The string "false" turns a toggle off.' );
	}

	/*
	|-----------------------------------------------------------------------
	| What the admin app receives
	|-----------------------------------------------------------------------
	*/

	public function test_only_the_schema_keys_the_app_reads_are_sent() {
		$module                  = new FixtureModule( 'crm' );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'label_size' => array(
				'type'              => 'number',
				'label'             => 'Label size',
				'description'       => 'Help text',
				'default'           => 4,
				'min'               => 1,
				'max'               => 10,
				'placeholder'       => '4',
				'link'              => array(
					'url'   => 'https://example.com/labels',
					'label' => 'Docs',
				),
				'section'           => 'pagination',
				'sanitize_callback' => 'intval',
				'api_secret'        => 'server-only',
			),
		);
		$this->install_fixtures( array( $module ), array( 'crm' ) );

		$field = $this->dispatch( 'GET', '/settings/sections' )->get_data()['injected_fields']['pagination'][0]['field'];
		$keys  = array_keys( $field );
		sort( $keys );

		$this->assertSame( array( 'default', 'description', 'label', 'link', 'max', 'min', 'placeholder', 'type' ), $keys );
	}

	public function test_toggle_values_and_defaults_reach_the_app_as_booleans() {
		$module                  = new FixtureModule( 'crm' );
		$module->has_settings    = true;
		$module->settings_schema = array(
			'alerts'  => array(
				'type'    => 'toggle',
				'label'   => 'Alerts',
				'default' => 'yes',
			),
			'digest'  => array(
				'type'    => 'toggle',
				'label'   => 'Digest',
				'default' => 'no',
			),
			'summary' => array(
				'type'  => 'text',
				'label' => 'Summary',
			),
		);
		$module->settings_values = array(
			'alerts'  => 'no',
			'digest'  => '1',
			'summary' => 'no',
		);
		$this->install_fixtures( array( $module ), array( 'crm' ) );

		$data     = $this->dispatch( 'GET', '/settings/sections' )->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );
		$defaults = array_column( array_column( $sections['crm']['fields'], 'field', 'key' ), 'default', 'label' );

		$this->assertSame(
			array(
				'Alerts' => true,
				'Digest' => false,
			),
			$defaults
		);
		$this->assertSame(
			array(
				'alerts'  => false,
				'digest'  => true,
				'summary' => 'no',
			),
			$data['module_values']['crm'],
			'Only toggle values are turned into booleans.'
		);
	}

	public function test_inventory_manager_has_its_own_inventory_section() {
		$module = new \PluginizeLab\StoreSuite\Modules\InventoryManager\Module( STORESUITE_DIR . '/modules/inventory-manager/module.php' );
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $module ) {
				$registered['inventory-manager'] = $module;
				return $registered;
			}
		);
		$this->pretend_woocommerce_is_active();
		$this->install_fixtures( array(), array( 'inventory-manager' ) );

		$sections = $this->sections_by_slug( $this->dispatch( 'GET', '/settings/sections' )->get_data()['module_sections'] );

		$this->assertSame( 'Inventory', $sections['inventory-manager']['label'] );
		$this->assertSame( 'inventory', $sections['inventory-manager']['icon'] );
		$this->assertSame( 'inventory', $this->module_icon( 'inventory-manager' ), 'The Modules card uses the same icon.' );
		$this->assertCount( 4, $sections['inventory-manager']['fields'] );
	}

	public function test_inventory_settings_leave_the_low_stock_threshold_to_woocommerce() {
		$module = new \PluginizeLab\StoreSuite\Modules\InventoryManager\Module( STORESUITE_DIR . '/modules/inventory-manager/module.php' );
		add_filter(
			'storesuite_register_modules',
			function ( $registered ) use ( $module ) {
				$registered['inventory-manager'] = $module;
				return $registered;
			}
		);
		$this->pretend_woocommerce_is_active();
		$this->install_fixtures( array(), array( 'inventory-manager' ) );
		// A store that saved the former "Default low-stock threshold".
		update_option( 'storesuite_inventory_manager_settings', array( 'low_stock_default_threshold' => 7 ) );

		$data     = $this->dispatch( 'GET', '/settings/sections' )->get_data();
		$sections = $this->sections_by_slug( $data['module_sections'] );

		$this->assertSame(
			array( 'enable_low_stock_alert_email', 'enable_daily_stock_digest_email', 'enable_stock_log', 'log_retention_days' ),
			array_column( $sections['inventory-manager']['fields'], 'key' )
		);
		$this->assertArrayNotHasKey( 'low_stock_default_threshold', $data['module_values']['inventory-manager'], 'The saved value is ignored.' );

		$saved = $this->dispatch(
			'POST',
			'/settings',
			array(
				'module_values' => array(
					'inventory-manager' => array(
						'log_retention_days'          => 90,
						'low_stock_default_threshold' => 9,
					),
				),
			)
		)->get_data();

		$this->assertSame( 90, $saved['module_values']['inventory-manager']['log_retention_days'], 'The other settings still save.' );
		$this->assertArrayNotHasKey( 'low_stock_default_threshold', $saved['module_values']['inventory-manager'] );
		$this->assertSame(
			7,
			get_option( 'storesuite_inventory_manager_settings' )['low_stock_default_threshold'],
			'A posted value is not saved, and the stored one is left as it was.'
		);
	}

	/**
	 * The StoreSuite Pro companion's Store Note module (docs/storesuite-pro)
	 * is the reference for extension modules: its note lives in its own
	 * Settings section, declared in PHP, with no custom tab or admin script.
	 */
	public function test_store_note_companion_settings_live_in_a_settings_section() {
		$module = require STORESUITE_DIR . '/docs/storesuite-pro/modules/storesuite-pro-store-note/module.php';
		$slug   = 'storesuite-pro-store-note';

		$this->assertSame( $slug, $module->get_slug() );
		$this->install_fixtures( array( $module ), array( $slug ) );

		$entry = wp_list_filter( $this->dispatch( 'GET', '/modules' )->get_data(), array( 'slug' => $slug ) );
		$entry = reset( $entry );
		$this->assertSame( '/settings/' . $slug, $entry['settings_route'] );
		$this->assertSame( array(), $entry['admin_tabs'], 'Store Note needs no custom admin screen.' );
		$this->assertSame( 'document', $entry['icon'] );
		$this->assertFalse( is_file( $module->get_path() . '/assets/build/admin.js' ) );

		$section = wp_list_filter( $this->dispatch( 'GET', '/settings/sections' )->get_data()['module_sections'], array( 'slug' => $slug ) );
		$section = reset( $section );
		$this->assertSame( 'Store Note', $section['label'] );
		$this->assertSame( 'document', $section['icon'] );
		$this->assertSame( array( 'note' ), wp_list_pluck( $section['fields'], 'key' ) );
		$this->assertSame( 'textarea', $section['fields'][0]['field']['type'] );

		$saved = $this->dispatch(
			'POST',
			'/settings',
			array( 'module_values' => array( $slug => array( 'note' => "Line one <b>bold</b>\nLine two" ) ) )
		)->get_data();

		$this->assertSame( "Line one bold\nLine two", $saved['module_values'][ $slug ]['note'] );
		$this->assertSame( "Line one bold\nLine two", get_option( 'storesuite_pro_store_note' ) );

		delete_option( 'storesuite_pro_store_note' );
	}
}
