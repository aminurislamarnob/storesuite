<?php
/**
 * Edit history tests: the pair of events around a dashboard edit.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Fires `storesuite_before_dashboard_edit` and `storesuite_after_dashboard_edit`
 * around edits of one or more records, as any list action may, and reads the
 * result from the History page.
 */
class DashboardEditEventsTest extends StoreSuiteTestCase {

	use EditHistoryPage;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Switch the module on, and sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->switch_module_on();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Three published products.
	 *
	 * @return int[] Product IDs: Beanie, Candle, Kettle.
	 */
	private function products() {
		$ids = array();
		foreach ( array( 'Beanie', 'Candle', 'Kettle' ) as $name ) {
			$ids[] = self::factory()->product->create( array( 'name' => $name ) )->get_id();
		}
		return $ids;
	}

	/**
	 * Make one edit between the two events.
	 *
	 * @param string   $object_type Type of the records.
	 * @param int[]    $object_ids  Record IDs.
	 * @param callable $edit        Makes the edit.
	 */
	private function dashboard_edit( $object_type, array $object_ids, $edit ) {
		do_action( 'storesuite_before_dashboard_edit', 'inline_edit', $object_type, $object_ids );
		$edit();
		do_action( 'storesuite_after_dashboard_edit', 'inline_edit', $object_type, $object_ids );
	}

	/**
	 * Set a product's status.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $status     Status.
	 */
	private function set_status( $product_id, $status ) {
		$product = wc_get_product( $product_id );
		$product->set_status( $status );
		$product->save();
	}

	public function test_an_edit_of_several_products_is_one_entry_naming_only_those_changed() {
		list( $beanie, $candle, $kettle ) = $this->products();
		$this->set_status( $candle, 'draft' );

		$this->dashboard_edit(
			'product',
			array( $beanie, $candle, $kettle ),
			function () use ( $beanie, $candle, $kettle ) {
				$this->set_status( $beanie, 'draft' );
				$this->set_status( $candle, 'draft' );
				$this->set_status( $kettle, 'draft' );
			}
		);

		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'Beanie and 1 more', $entries[0]['summary'] );
		$this->assertSame(
			array(
				array( 'Beanie', 'Status', 'Online', 'Draft' ),
				array( 'Kettle', 'Status', 'Online', 'Draft' ),
			),
			$entries[0]['changes']
		);
	}

	public function test_a_product_deleted_during_the_edit_is_left_out() {
		list( $beanie, $candle ) = $this->products();

		$this->dashboard_edit(
			'product',
			array( $beanie, $candle ),
			function () use ( $beanie, $candle ) {
				$this->set_status( $beanie, 'private' );
				wp_delete_post( $candle, true );
			}
		);

		$this->assertSame(
			array( array( 'Beanie', 'Status', 'Online', 'Private' ) ),
			$this->history_entries()[0]['changes']
		);
	}

	public function test_an_edit_of_a_product_with_a_very_long_name_is_listed() {
		$product_id = self::factory()->product->create( array( 'name' => str_repeat( 'Très long ', 60 ) ) )->get_id();

		$this->dashboard_edit(
			'product',
			array( $product_id ),
			function () use ( $product_id ) {
				$this->set_status( $product_id, 'draft' );
			}
		);

		$entries = $this->history_entries();
		$this->assertCount( 1, $entries );
		$this->assertStringStartsWith( 'Très long Très long', $entries[0]['summary'] );
	}

	public function test_a_recorded_edit_is_announced_with_its_entry() {
		list( $beanie ) = $this->products();
		$announced      = array();
		add_action(
			'storesuite_edit_history_recorded',
			static function ( ...$args ) use ( &$announced ) {
				$announced[] = $args;
			},
			10,
			4
		);

		$this->dashboard_edit( 'product', array( $beanie ), static function () {} );
		$this->assertSame( array(), $announced, 'An edit that changes nothing is not recorded.' );

		$this->dashboard_edit(
			'product',
			array( $beanie ),
			function () use ( $beanie ) {
				$this->set_status( $beanie, 'draft' );
			}
		);

		$this->assertCount( 1, $announced );
		list( $entry_id, $action, $object_type, $changes ) = $announced[0];
		$this->assertGreaterThan( 0, $entry_id );
		$this->assertSame( 'inline_edit', $action );
		$this->assertSame( 'product', $object_type );
		$this->assertSame(
			array(
				array(
					'object_id' => $beanie,
					'field'     => 'status',
					'old_value' => 'publish',
					'new_value' => 'draft',
				),
			),
			$changes
		);
	}

	public function test_edits_of_records_that_are_not_tracked_are_not_listed() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->dashboard_edit(
			'page',
			array( $page_id ),
			static function () use ( $page_id ) {
				wp_update_post(
					array(
						'ID'          => $page_id,
						'post_status' => 'draft',
					)
				);
			}
		);

		$this->assertSame( array(), $this->history_entries() );
	}
}
