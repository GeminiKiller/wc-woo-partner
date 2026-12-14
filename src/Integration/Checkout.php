<?php
namespace WCPP\Integration;

use WCPP\Tracking\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes orders at checkout. Works for the block (Store API) checkout and the classic checkout.
 */
final class Checkout {

	public function register(): void {
		// Block checkout.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_block_checkout' ) );
		// Classic checkout fallback.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_classic_checkout' ), 10, 3 );
	}

	public function on_block_checkout( $order ): void {
		if ( $order instanceof \WC_Order ) {
			( new Attribution() )->attribute( $order, true );
		}
	}

	public function on_classic_checkout( $order_id, $posted = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			( new Attribution() )->attribute( $order, true );
		}
	}
}
