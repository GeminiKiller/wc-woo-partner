<?php
namespace WCPP\Integration;

use WCPP\Commission\CommissionCreator;
use WCPP\Commission\Lifecycle;
use WCPP\Domain\ReferralRepository;
use WCPP\Settings;
use WCPP\Tracking\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Reacts to order status changes and refunds.
 */
final class OrderStatus {

	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refund' ), 20, 2 );
		add_action( 'woocommerce_refund_deleted', array( $this, 'on_refund_deleted' ), 20, 2 );
	}

	public function on_status_changed( $order_id, $from, $to, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() ) {
			return;
		}

		if ( in_array( $to, Settings::paid_statuses(), true ) ) {
			self::on_paid( $order );
			return;
		}

		if ( in_array( $to, array( 'cancelled', 'failed' ), true ) ) {
			( new Lifecycle() )->on_unpaid( $order );
		}
		// "refunded" is handled by woocommerce_order_refunded.
	}

	public static function on_paid( \WC_Order $order ): void {
		$has_referral = (bool) ( new ReferralRepository() )->find_by_order( $order->get_id() );
		if ( $has_referral ) {
			( new Lifecycle() )->on_repaid( $order );
			return;
		}
		// Orders not placed through checkout (admin, REST, imports): attribute without the cookie.
		if ( ! $order->get_meta( Attribution::META_DONE ) ) {
			( new Attribution() )->attribute( $order, false );
		}
		( new CommissionCreator() )->create_for_order( $order );
	}

	public function on_refund( $order_id, $refund_id = 0 ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			( new Lifecycle() )->recalculate_for_refunds( $order );
		}
	}

	public function on_refund_deleted( $refund_id, $order_id ): void {
		$this->on_refund( $order_id );
	}
}
