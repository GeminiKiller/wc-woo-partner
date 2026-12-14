<?php
namespace WCPP\Frontend;

use WCPP\Domain\PartnerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * [wcpp_dashboard]       – full partner area (apply form / pending / dashboard) on any page.
 * [wcpp_apply]           – same as dashboard; kept as a separate name for landing pages.
 * [wcpp_referral_link]   – the current partner's referral link (empty for non-partners).
 */
final class Shortcodes {

	public function register(): void {
		add_shortcode( 'wcpp_dashboard', array( $this, 'dashboard' ) );
		add_shortcode( 'wcpp_apply', array( $this, 'dashboard' ) );
		add_shortcode( 'wcpp_referral_link', array( $this, 'referral_link' ) );
	}

	public function dashboard(): string {
		ob_start();
		echo '<div class="woocommerce wcpp-shortcode">';
		if ( function_exists( 'wc_print_notices' ) && WC()->session ) {
			wc_print_notices();
		}
		( new MyAccount() )->render();
		echo '</div>';
		return (string) ob_get_clean();
	}

	public function referral_link( $atts ): string {
		$atts    = shortcode_atts( array( 'url' => '' ), $atts );
		$partner = is_user_logged_in() ? ( new PartnerRepository() )->find_by_user( get_current_user_id() ) : null;
		if ( ! $partner || ! $partner->is_active() ) {
			return '';
		}
		return esc_url( $partner->referral_url( esc_url_raw( $atts['url'] ) ) );
	}
}
