<?php
/**
 * Notification tests: the built notification passes through a filter.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\Notification;

use PluginizeLab\StoreSuite\Cache;
use PluginizeLab\StoreSuite\Notification\NotificationManager;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Tests for the `storesuite_notification` filter in NotificationManager::format().
 */
class NotificationFilterTest extends StoreSuiteTestCase {

	/**
	 * A notification row as the table stores it.
	 *
	 * @param string $type      Event type.
	 * @param int    $object_id Related object ID.
	 * @return object
	 */
	private function row( $type, $object_id ) {
		return (object) array(
			'id'         => 7,
			'user_id'    => $this->shop_manager_id,
			'type'       => $type,
			'object_id'  => $object_id,
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
			'seen_at'    => null,
		);
	}

	public function test_a_filter_can_change_the_built_notification() {
		$seen = array();
		add_filter(
			'storesuite_notification',
			static function ( $notification, $row ) use ( &$seen ) {
				$seen[]              = $row;
				$notification['url'] = 'https://example.com/elsewhere';
				return $notification;
			},
			10,
			2
		);

		$row          = $this->row( 'new_customer', $this->customer_id );
		$notification = ( new NotificationManager() )->format( $row );

		$this->assertSame( 'https://example.com/elsewhere', $notification['url'] );
		$this->assertSame( 'New customer', $notification['title'], 'The rest of the notification is built as before.' );
		$this->assertSame( array( $row ), $seen, 'The filter receives the stored row.' );
	}

	public function test_the_bell_reads_notifications_through_the_filter() {
		add_filter(
			'storesuite_notification',
			static function ( $notification ) {
				$notification['title'] = 'Filtered';
				return $notification;
			}
		);
		wp_set_current_user( $this->shop_manager_id );
		Cache::delete( NotificationManager::RECIPIENTS_CACHE_KEY );
		$manager = new NotificationManager();
		$manager->insert( 'new_customer', $this->customer_id );

		$this->assertSame( array( 'Filtered' ), wp_list_pluck( $manager->get_recent( $this->shop_manager_id ), 'title' ) );
		$this->assertSame( array( 'Filtered' ), wp_list_pluck( $manager->get_for_user( $this->shop_manager_id ), 'title' ) );
	}
}
