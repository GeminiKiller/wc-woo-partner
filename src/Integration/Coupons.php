<?php
namespace WCPP\Integration;

use WCPP\Domain\PartnerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Partner" field to coupons. Orders using the coupon are credited to that partner.
 */
final class Coupons {

	public function register(): void {
		add_action( 'woocommerce_coupon_options', array( $this, 'field' ), 10, 2 );
		add_action( 'woocommerce_coupon_options_save', array( $this, 'save' ), 10, 2 );
	}

	public function field( $coupon_id, $coupon ): void {
		$options = array( '' => __( '— None —', 'wc-partner-program' ) ) + ( new PartnerRepository() )->all_active_for_select();
		woocommerce_wp_select(
			array(
				'id'          => '_wcpp_partner_id',
				'label'       => __( 'Partner', 'wc-partner-program' ),
				'options'     => $options,
				'value'       => (string) $coupon->get_meta( '_wcpp_partner_id' ),
				'desc_tip'    => true,
				'description' => __( 'Orders using this coupon earn commission for this partner.', 'wc-partner-program' ),
			)
		);
	}

	public function save( $coupon_id, $coupon ): void {
		// Nonce is verified by WooCommerce before this hook runs.
		$partner_id = isset( $_POST['_wcpp_partner_id'] ) ? absint( $_POST['_wcpp_partner_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $partner_id ) {
			$coupon->update_meta_data( '_wcpp_partner_id', $partner_id );
		} else {
			$coupon->delete_meta_data( '_wcpp_partner_id' );
		}
		$coupon->save();
	}
}
