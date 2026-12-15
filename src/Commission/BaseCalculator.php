<?php
namespace WCPP\Commission;

use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Commissionable amount of an order: line totals after discounts,
 * optionally including tax, shipping and fees.
 */
final class BaseCalculator {

	public function for_order( \WC_Order $order ): float {
		$parts = $this->lines( $order );
		$base  = $parts['extra'] + array_sum( array_column( $parts['lines'], 'base' ) );
		return (float) apply_filters( 'wcpp_commission_base', max( 0.0, $base ), $order );
	}

	/**
	 * Commissionable amount per product line, plus shipping and fees ("extra") when they count.
	 *
	 * @return array{lines: array<int, array{item: \WC_Order_Item_Product, base: float}>, extra: float}
	 */
	public function lines( \WC_Order $order ): array {
		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var \WC_Order_Item_Product $item */
			if ( ! apply_filters( 'wcpp_item_is_commissionable', true, $item, $order ) ) {
				continue;
			}
			$base = (float) $item->get_total();
			if ( ! Settings::bool( 'exclude_tax' ) ) {
				$base += (float) $item->get_total_tax();
			}
			$lines[] = array(
				'item' => $item,
				'base' => $base,
			);
		}
		$extra = 0.0;
		if ( ! Settings::bool( 'exclude_shipping' ) ) {
			$extra += (float) $order->get_shipping_total();
			if ( ! Settings::bool( 'exclude_tax' ) ) {
				$extra += (float) $order->get_shipping_tax();
			}
		}
		if ( ! Settings::bool( 'exclude_fees' ) ) {
			foreach ( $order->get_fees() as $fee ) {
				$extra += (float) $fee->get_total();
			}
		}
		return array(
			'lines' => $lines,
			'extra' => $extra,
		);
	}

	/**
	 * Share of the order still kept after refunds (1.0 = no refund, 0.0 = fully refunded).
	 */
	public function kept_ratio( \WC_Order $order ): float {
		$total = (float) $order->get_total();
		if ( $total <= 0 ) {
			return 1.0;
		}
		$refunded = (float) $order->get_total_refunded();
		return max( 0.0, min( 1.0, ( $total - $refunded ) / $total ) );
	}
}
