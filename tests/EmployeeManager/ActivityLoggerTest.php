<?php
/**
 * The activity log records product, order, team and role changes made from
 * the dashboard, by whoever made them, and filters by employee.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EmployeeManager;

use PluginizeLab\StoreSuite\Modules\EmployeeManager\ActivityLogger;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\EmployeeManager;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Installer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\PermissionsEnforcer;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\RestController;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Roles;
use PluginizeLab\StoreSuite\Modules\EmployeeManager\Settings;
use PluginizeLab\StoreSuite\Test\StoreSuiteAjaxTestCase;
use WP_REST_Request;

/**
 * Drives each event through the dashboard code that makes the change.
 */
class ActivityLoggerTest extends StoreSuiteAjaxTestCase {

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Record events, serve the Team routes and start from an empty log.
	 */
	public function set_up() {
		parent::set_up();

		wp_roles()->for_site();
		Roles::install();
		( new ActivityLogger() )->register();
		( new PermissionsEnforcer() )->register();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				( new RestController() )->register_routes();
			}
		);
		$module = require STORESUITE_DIR . '/modules/employee-manager/module.php';
		add_filter( 'storesuite_capability_registry', array( $module, 'register_areas' ) );

		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Installer::activity_log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Forget the REST server, the request and the roles this test added.
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_POST                     = array();
		parent::tear_down();
		wp_roles()->for_site();
	}

	/**
	 * Log entries, oldest first, as [ action, user, summary ].
	 *
	 * @return array<int,array{0:string,1:int,2:string}>
	 */
	private function entries() {
		$items = array_reverse( ActivityLogger::query( array( 'per_page' => 100 ) )['items'] );

		return array_map(
			static function ( $row ) {
				return array( $row['action'], (int) $row['user_id'], $row['summary'] );
			},
			$items
		);
	}

	/**
	 * The actions logged, oldest first.
	 *
	 * @return string[]
	 */
	private function actions() {
		return array_column( $this->entries(), 0 );
	}

	/**
	 * A REST request to the Team routes.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route under storesuite/v1.
	 * @param array  $params Parameters.
	 * @return \WP_REST_Response
	 */
	private function dispatch( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/storesuite/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	public function test_product_deletes_are_recorded_by_whoever_made_them() {
		$single = self::factory()->product->create( array( 'name' => 'Blue Mug' ) )->get_id();
		$bulk   = self::factory()->product->create( array( 'name' => 'Red Mug' ) )->get_id();
		$staff  = $this->sign_in_as_staff( 'products.view', 'products.delete' );

		$this->do_ajax(
			'storesuite_delete_product',
			array(
				'id'                              => $single,
				'storesuite_delete_product_nonce' => wp_create_nonce( '_storesuite_delete_nonce_' ),
			)
		);
		$this->do_ajax( 'storesuite_bulk_trash_products', array( 'product_ids' => array( $bulk ) ) );

		$this->assertSame(
			array(
				array( 'product.delete', $staff, sprintf( 'deleted product "Blue Mug" (#%d)', $single ) ),
				array( 'product.delete', $staff, sprintf( 'deleted product "Red Mug" (#%d)', $bulk ) ),
			),
			$this->entries()
		);
	}

	public function test_order_creates_updates_deletes_and_refunds_are_recorded() {
		$this->create_dashboard_page();
		$staff = $this->sign_in_as_staff( 'orders.view', 'orders.create', 'orders.edit', 'orders.delete', 'orders.refund' );
		$order = new \WC_Order();
		$order->set_status( 'auto-draft' );
		$order->save();
		$id   = $order->get_id();
		$save = function ( $context ) use ( $id ) {
			$this->do_ajax(
				'storesuite_create_order',
				array(
					'order_id'     => $id,
					'order_status' => 'wc-processing',
					'context'      => $context,
				),
				'order-item'
			);
		};

		$save( 'add' );
		$save( 'edit' );

		$item = new \WC_Order_Item_Fee();
		$item->set_total( 20 );
		$order = wc_get_order( $id );
		$order->add_item( $item );
		$order->calculate_totals();
		wc_create_refund(
			array(
				'order_id' => $id,
				'amount'   => 5,
			)
		);

		$_POST = array(
			'storesuite_bulk_action_nonce' => wp_create_nonce( 'storesuite_order_bulk_action' ),
			'action'                       => 'trash',
			'bulk_order_ids'               => array( $id ),
		);
		$this->capture_redirect(
			static function () {
				pluginizelab_storesuite()->storesuite_order_controller->handle_order_bulk_actions();
			}
		);

		$logged = array_values(
			array_filter(
				$this->entries(),
				static function ( $entry ) {
					return 'order.status_change' !== $entry[0];
				}
			)
		);
		$this->assertSame(
			array(
				array( 'order.create', $staff, sprintf( 'created order #%d', $id ) ),
				array( 'order.update', $staff, sprintf( 'updated order #%d', $id ) ),
				array( 'order.refund', $staff, html_entity_decode( wp_strip_all_tags( sprintf( 'refunded %s on order #%d', wc_price( 5 ), $id ) ), ENT_QUOTES, 'UTF-8' ) ),
				array( 'order.delete', $staff, sprintf( 'deleted order #%d', $id ) ),
			),
			$logged
		);
	}

	public function test_team_and_role_changes_are_recorded() {
		$lead = $this->sign_in_as_staff( 'team.view', 'team.create', 'team.edit', 'team.delete', 'roles.view', 'roles.create', 'roles.edit', 'roles.delete' );

		$created = $this->dispatch(
			'POST',
			'/employees/roles',
			array(
				'label'       => 'Packers',
				'permissions' => array(),
			)
		);
		$this->assertSame( 201, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$slug = $created->get_data()['slug'];
		$this->dispatch( 'PUT', '/employees/roles/' . $slug, array( 'label' => 'Box Packers' ) );

		$rina = EmployeeManager::create(
			array(
				'email'      => 'rina@example.test',
				'first_name' => 'Rina',
				'last_name'  => 'Tester',
				'role'       => $slug,
			)
		);
		$this->dispatch( 'PUT', '/employees/' . $rina, array( 'first_name' => 'Rina' ) );
		$this->dispatch( 'PUT', '/employees/' . $rina, array( 'last_name' => 'Islam' ) );
		$this->dispatch( 'POST', '/employees/' . $rina . '/invite' );
		$this->dispatch( 'DELETE', '/employees/' . $rina );
		$this->dispatch( 'DELETE', '/employees/roles/' . $slug );

		$this->assertSame(
			array(
				array( 'role.create', $lead, 'added role Packers' ),
				array( 'role.update', $lead, 'updated role Box Packers' ),
				array( 'employee.create', $lead, 'added a team member' ),
				array( 'employee.update', $lead, 'updated team member Rina Islam' ),
				array( 'employee.invite', $lead, 'sent the setup email to Rina Islam again' ),
				array( 'employee.delete', $lead, 'removed team member Rina Islam' ),
				array( 'role.delete', $lead, 'deleted role Box Packers' ),
			),
			$this->entries(),
			'Saving an unchanged name records nothing.'
		);

		$labels = ActivityLogger::action_labels();
		foreach (
			array(
				'product.delete'  => 'Product deleted',
				'order.create'    => 'Order created',
				'order.update'    => 'Order updated',
				'order.delete'    => 'Order deleted',
				'order.refund'    => 'Order refunded',
				'employee.update' => 'Team member updated',
				'employee.delete' => 'Team member removed',
				'employee.invite' => 'Invite sent',
				'role.create'     => 'Role added',
				'role.update'     => 'Role updated',
				'role.delete'     => 'Role deleted',
			) as $action => $label
		) {
			$this->assertSame( $label, $labels[ $action ] ?? null, $action );
		}
	}

	public function test_a_role_change_is_a_team_member_update() {
		$this->sign_in_as_staff( 'team.view', 'team.edit' );
		$rina = EmployeeManager::create(
			array(
				'email' => 'rina@example.test',
				'role'  => 'storesuite_order_fulfiller',
			)
		);

		EmployeeManager::update( $rina, array( 'role' => 'storesuite_order_fulfiller' ) );
		EmployeeManager::update( $rina, array( 'role' => 'storesuite_product_editor' ) );

		$this->assertSame( array( 'employee.create', 'employee.update' ), $this->actions() );
		$this->assertSame( array( 'role' => 'storesuite_product_editor' ), json_decode( ActivityLogger::query()['items'][0]['meta'], true ) );
	}

	public function test_the_feed_filters_by_employee() {
		$rina  = $this->sign_in_as_staff( 'team.view' );
		$tomas = self::factory()->user->create();
		foreach ( array( $rina, $tomas, $rina ) as $user_id ) {
			wp_set_current_user( $user_id );
			do_action( 'storesuite_log_activity', 'login', 'employee', $user_id, 'signed in' );
		}
		wp_set_current_user( $rina );

		$all    = $this->dispatch( 'GET', '/employees/activity' )->get_data();
		$hers   = $this->dispatch( 'GET', '/employees/activity', array( 'employee' => $rina ) )->get_data();
		$refuse = $this->dispatch( 'GET', '/employees/activity', array( 'employee' => 'nobody' ) );

		$this->assertSame( 3, $all['total'] );
		$this->assertSame( 2, $hers['total'] );
		$this->assertSame( array( $rina, $rina ), array_column( $hers['items'], 'user_id' ) );
		$this->assertSame( 400, $refuse->get_status() );
	}

	public function test_sign_ins_are_recorded_for_employees_while_the_log_is_on() {
		$employee = EmployeeManager::create(
			array(
				'email' => 'rina@example.test',
				'role'  => 'storesuite_read_only',
			)
		);
		$customer = self::factory()->user->create();
		$wpdb     = $GLOBALS['wpdb'];
		$wpdb->query( 'DELETE FROM ' . Installer::activity_log_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Nobody is signed in yet when WordPress announces a sign-in.
		wp_set_current_user( 0 );
		do_action( 'wp_login', 'rina', get_userdata( $employee ) );
		do_action( 'wp_login', 'someone', get_userdata( $customer ) );
		$this->assertSame( array( array( 'login', $employee, 'signed in' ) ), $this->entries(), 'Only employees, logged against themselves.' );

		Settings::update( array( 'enable_activity_log' => false ) );
		do_action( 'wp_login', 'rina', get_userdata( $employee ) );
		$this->assertCount( 1, $this->entries(), 'Nothing is recorded while the log is off.' );
	}
}
