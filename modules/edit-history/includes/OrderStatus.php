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
		if ( ! storesuite_current_user_can( $this->area(), 'edit' ) ) {
			return false;
		}

		foreach ( array_unique( wp_list_pluck( $changes, 'old_value' ) ) as $status ) {
			if ( ! OrderPermissions::current_user_can_set_status( $status ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo_question( array $changes ) {
		$question = __( 'Each order goes back to its old status, unless it was changed again since. This is a normal status change: any WooCommerce emails and stock changes for that status run again.', 'storesuite' );

		foreach ( $changes as $change ) {
			$order = 'refunded' === $change->new_value ? self::order( (int) $change->object_id ) : null;
			if ( $order && $order->get_refunds() ) {
				return $question . ' ' . __( 'Refund records that WooCommerce added when these orders were marked as refunded stay on them.', 'storesuite' );
			}
		}

		return $question;
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore( $id, array $values ) {
		// WooCommerce would store Pending payment for a status that is no longer registered.
		$status = OrderPermissions::normalize_order_status( $values['status'] ?? '' );
		$order  = self::order( $id );
		if ( ! $order || ! storesuite_current_user_can( $this->area(), 'edit', $id ) || ! OrderPermissions::current_user_can_set_status( $status, $order ) ) {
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
