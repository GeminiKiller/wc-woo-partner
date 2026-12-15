<?php
namespace WCPP\Admin;

use WCPP\Domain\AuditLog;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\ReferralRepository;
use WCPP\Integration\OrderStatus;
use WCPP\Settings;
use WCPP\Tracking\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * "Partner Program" box on the order screen (HPOS and legacy). Shows attribution and commissions,
 * and lets an admin assign a partner to an order that has no commissions yet.
 */
final class OrderMetaBox {

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save' ), 50, 2 );
	}

	public function add(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'wcpp-order', __( 'Partner Program', 'wc-partner-program' ), array( $this, 'render' ), $screen, 'side', 'default' );
	}

	public function render( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
		if ( ! $order ) {
			return;
		}
		$repo     = new PartnerRepository();
		$attr     = Attribution::stored( $order );
		$referral = ( new ReferralRepository() )->find_by_order( $order->get_id() );
		$rows     = ( new CommissionRepository() )->for_order( $order->get_id() );

		if ( $attr ) {
			$direct = $attr['partner_id'] ? $repo->find( $attr['partner_id'] ) : null;
			$buyer  = $attr['buyer_partner_id'] ? $repo->find( $attr['buyer_partner_id'] ) : null;
			echo '<p><strong>' . esc_html__( 'Credited via:', 'wc-partner-program' ) . '</strong> ' . esc_html( $attr['method'] ) . '<br>';
			if ( $direct ) {
				echo esc_html__( 'Partner:', 'wc-partner-program' ) . ' <a href="' . esc_url( Menu::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $direct->id ) ) ) . '">' . esc_html( $direct->display_name() ) . '</a> <code>' . esc_html( $direct->code ) . '</code>';
			}
			if ( $buyer ) {
				echo esc_html__( 'Bought by partner:', 'wc-partner-program' ) . ' <a href="' . esc_url( Menu::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $buyer->id ) ) ) . '">' . esc_html( $buyer->display_name() ) . '</a>';
			}
			echo '</p>';
		} else {
			echo '<p>' . esc_html__( 'Not credited to any partner.', 'wc-partner-program' ) . '</p>';
		}

		foreach ( $rows as $r ) {
			$p = $repo->find( (int) $r->partner_id );
			printf(
				'<p class="wcpp-order-row">%s · %s<br><strong>%s</strong> <span class="wcpp-badge wcpp-badge--%s">%s</span></p>',
				esc_html( $p ? $p->display_name() : '#' . $r->partner_id ),
				esc_html( \WCPP\Domain\Commission::type_label( $r->type ) ),
				wp_kses_post( wc_price( (float) $r->amount, array( 'currency' => $r->currency ) ) ),
				esc_attr( $r->status ),
				esc_html( \WCPP\Domain\Commission::status_label( $r->status ) )
			);
		}
		$flags = array_values( array_filter( array_map( static fn( $r ) => (string) $r->flags, $rows ) ) );
		if ( $flags ) {
			echo '<div class="wcpp-order-flags"><strong>' . esc_html__( 'Flagged for review:', 'wc-partner-program' ) . '</strong>' . wp_kses_post( CommissionsTable::flag_badge( $flags[0] ) ) . '</div>';
		}
		if ( $rows ) {
			echo '<p><a href="' . esc_url( Menu::url( array( 'tab' => 'commissions', 'order_id' => $order->get_id() ) ) ) . '">' . esc_html__( 'Manage commissions', 'wc-partner-program' ) . '</a></p>';
		}

		if ( ! $referral ) {
			wp_nonce_field( 'wcpp_order_assign', '_wcpp_order_nonce' );
			echo '<p><label for="wcpp_assign_partner">' . esc_html__( 'Credit this order to:', 'wc-partner-program' ) . '</label><br>';
			echo '<select name="wcpp_assign_partner" id="wcpp_assign_partner" class="wc-enhanced-select" style="width:100%"><option value="0">' . esc_html__( '— No change —', 'wc-partner-program' ) . '</option>';
			foreach ( $repo->all_active_for_select() as $id => $label ) {
				echo '<option value="' . esc_attr( (string) $id ) . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select></p><p class="description">' . esc_html__( 'Commissions are created when the order is (or becomes) paid. Save the order to apply.', 'wc-partner-program' ) . '</p>';
		}
	}

	public function save( $order_id, $post_or_order = null ): void {
		if ( empty( $_POST['wcpp_assign_partner'] ) || ! isset( $_POST['_wcpp_order_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wcpp_order_nonce'] ) ), 'wcpp_order_assign' ) || ! current_user_can( Menu::CAP ) ) {
			return;
		}
		$order   = wc_get_order( $order_id );
		$partner = ( new PartnerRepository() )->find( absint( $_POST['wcpp_assign_partner'] ) );
		if ( ! $order || ! $partner || ( new ReferralRepository() )->find_by_order( $order->get_id() ) ) {
			return;
		}
		$order->update_meta_data( Attribution::META_DONE, 1 );
		$order->update_meta_data( Attribution::META_METHOD, Attribution::METHOD_MANUAL );
		$order->update_meta_data( Attribution::META_DIRECT, $partner->id );
		$order->update_meta_data( Attribution::META_BUYER, 0 );
		$order->update_meta_data( Attribution::META_CLICK, 0 );
		$order->save();
		AuditLog::record( 'order', $order->get_id(), 'manual_attribution', null, array( 'partner_id' => $partner->id ) );

		if ( in_array( $order->get_status(), Settings::paid_statuses(), true ) ) {
			OrderStatus::on_paid( $order );
		}
	}
}
