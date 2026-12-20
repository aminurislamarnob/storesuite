<?php
/**
 * Run a test under both of WooCommerce's order storages.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;

/**
 * Switches the order storage for one test.
 *
 * The test site uses legacy storage and has no order tables, so a test class
 * creates them in wpSetUpBeforeClass() and drops them in
 * wpTearDownAfterClass(). Created there, before a test's transaction starts,
 * they are real tables rather than the temporary ones WP_UnitTestCase makes,
 * which MySQL cannot read twice in one query.
 */
trait OrderStorageFixtures {

	/**
	 * Data provider: both order storages.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function order_storages() {
		return array(
			'high-performance order storage' => array( 'hpos' ),
			'legacy order storage'           => array( 'legacy' ),
		);
	}

	/**
	 * Create WooCommerce's order tables.
	 *
	 * @return void
	 */
	protected static function create_order_tables() {
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
	}

	/**
	 * Drop WooCommerce's order tables.
	 *
	 * @return void
	 */
	protected static function drop_order_tables() {
		wc_get_container()->get( DataSynchronizer::class )->delete_database_tables();
	}

	/**
	 * Store and read orders in the given storage until the test ends.
	 *
	 * @param string $storage 'hpos' or 'legacy'.
	 * @return void
	 */
	protected function use_order_storage( $storage ) {
		$enabled = 'hpos' === $storage ? 'yes' : 'no';

		add_filter(
			'pre_option_woocommerce_custom_orders_table_enabled',
			static function () use ( $enabled ) {
				return $enabled;
			}
		);

		$expected = 'hpos' === $storage ? 'OrdersTableDataStore' : 'WC_Order_Data_Store_CPT';
		$this->assertStringEndsWith( $expected, \WC_Data_Store::load( 'order' )->get_current_class_name(), 'The order storage was switched.' );
	}
}
