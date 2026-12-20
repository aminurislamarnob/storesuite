<?php
/**
 * Edit History — the tracked order field: its status.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Modules\EditHistory;

use PluginizeLab\StoreSuite\Order\OrderPermissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, writes back and names the status of an order, the one field a bulk
 * action on the Orders list changes.
 */
class OrderStatus implements TrackedObject {

	/**
	 * {@inheritDoc}
	 */
	public function area() {
		return 'orders';
	}

	/**
	 * An order by ID.
	 *
	 * @param int $id Order ID.
	 * @return \WC_Order|null Null when the ID is not an order's, such as a refund's.
	 */
	private static function order( $id ) {
		$order = wc_get_order( $id );

		return $order instanceof \WC_Order && 'shop_order' === $order->get_type() ? $order : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function snapshot( $id ) {
		$order = self::order( $id );

		return $order ? array( 'status' => $order->get_status( 'edit' ) ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_change( $field, $old_value, $new_value ) {
		return $old_value !== $new_value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_restore( array $changes ) {
		return $this->may_set( wp_list_pluck( $changes, 'old_value' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo_note( array $changes ) {
		foreach ( $changes as $change ) {
			$order = 'refunded' === $change->new_value ? self::order( (int) $change->object_id ) : null;
			if ( $order && $order->get_refunds() ) {
				return __( 'Refund records that WooCommerce added when these orders were marked as refunded stay on them.', 'storesuite' );
			}
		}

		return '';
	}

	/**
	 * Whether the current user may set an order to some statuses: that takes
	 * Orders edit, and for Refunded also Orders refund.
	 *
	 * @param string[] $statuses Statuses.
	 * @param int      $id       Order ID, 0 for orders in general.
	 * @return bool
	 */
	private function may_set( array $statuses, $id = 0 ) {
		return storesuite_current_user_can( $this->area(), 'edit', $id )
			&& ( ! in_array( 'refunded', $statuses, true ) || storesuite_current_user_can( $this->area(), 'refund', $id ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore( $id, array $values ) {
		// WooCommerce would store Pending payment for a status that is no longer registered.
		$status = OrderPermissions::normalize_order_status( $values['status'] ?? '' );
		$order  = self::order( $id );
		if ( ! $order || '' === $status || ! $this->may_set( array( $status ), $id ) ) {
			return;
		}

		$order->update_status( $status, __( 'Status restored from edit history.', 'storesuite' ), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_row( $id ) {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function preload( array $ids ) {
		wc_get_orders(
			array(
				'post__in' => $ids,
				'limit'    => -1,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function name( $id ) {
		$order = self::order( $id );

		/* translators: %s: order number */
		return sprintf( __( 'Order #%s', 'storesuite' ), $order ? $order->get_order_number() : $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function url( $id ) {
		$order = self::order( $id );
		if ( ! $order || 'trash' === $order->get_status() || ! storesuite_current_user_can( $this->area(), 'view', $id ) ) {
			return '';
		}

		return storesuite_get_navigation_url( 'order-details' ) . $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function field_label( $field ) {
		return 'status' === $field ? __( 'Status', 'storesuite' ) : $field;
	}

	/**
	 * {@inheritDoc}
	 */
	public function format_value( $field, $value ) {
		return wc_get_order_status_name( $value );
	}
}
