<?php
namespace WCPP\Tracking;

use WCPP\Domain\ClickRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Settings;
use WCPP\Support\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Handles referral links (?ref=CODE, /ref/CODE/) and invite links (?join=CODE, /join/CODE/).
 */
final class ReferralRouter {

	public function register(): void {
		add_action( 'init', array( self::class, 'add_rewrites' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_flush' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle' ), 1 );
	}

	public static function add_rewrites(): void {
		add_rewrite_rule( '^ref/([^/]+)/?$', 'index.php?wcpp_ref=$matches[1]', 'top' );
		add_rewrite_rule( '^join/([^/]+)/?$', 'index.php?wcpp_join=$matches[1]', 'top' );
	}

	public function maybe_flush(): void {
		if ( 'yes' === get_option( 'wcpp_flush_rewrite' ) ) {
			delete_option( 'wcpp_flush_rewrite' );
			flush_rewrite_rules();
		}
	}

	public function query_vars( array $vars ): array {
		$vars[] = 'wcpp_ref';
		$vars[] = 'wcpp_join';
		return $vars;
	}

	public function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public tracking links.
		$ref  = get_query_var( 'wcpp_ref' ) ?: ( isset( $_GET['ref'] ) ? wp_unslash( $_GET['ref'] ) : '' );
		$join = get_query_var( 'wcpp_join' ) ?: ( isset( $_GET['join'] ) ? wp_unslash( $_GET['join'] ) : '' );
		// phpcs:enable

		if ( '' === $ref && '' === $join ) {
			return;
		}

		$is_pretty = (bool) ( get_query_var( 'wcpp_ref' ) || get_query_var( 'wcpp_join' ) );
		$target    = $is_pretty ? home_url( '/' ) : remove_query_arg( array( 'ref', 'join' ) );

		if ( '' !== $join ) {
			$this->track( (string) $join, 'invite' );
			$target = wc_get_account_endpoint_url( 'partner' );
		} else {
			$this->track( (string) $ref, 'ref' );
		}

		wp_safe_redirect( $target, 302 );
		exit;
	}

	private function track( string $code, string $kind ): void {
		$partner = ( new PartnerRepository() )->find_by_code( $code );
		if ( ! $partner || ! $partner->is_active() ) {
			return;
		}
		// Ignore partners clicking their own link.
		if ( is_user_logged_in() && get_current_user_id() === $partner->user_id ) {
			return;
		}

		$ip       = class_exists( \WC_Geolocation::class ) ? \WC_Geolocation::get_ip_address() : ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$landing  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$click_id = ( new ClickRepository() )->log( $partner->id, $kind, Crypto::hash( (string) $ip ), $landing, $referrer );

		if ( 'invite' === $kind ) {
			Cookie::set( Cookie::JOIN, $partner->code, Settings::int( 'cookie_days' ) );
			return;
		}

		$existing = Cookie::referral();
		if ( $existing && 'first_click' === Settings::get( 'attribution_model' ) && $existing['code'] !== $partner->code ) {
			$other = ( new PartnerRepository() )->find_by_code( $existing['code'] );
			if ( $other && $other->is_active() ) {
				return; // keep the first partner.
			}
		}
		Cookie::set( Cookie::REF, $partner->code . '|' . $click_id, Settings::int( 'cookie_days' ) );
		do_action( 'wcpp_referral_click', $partner, $click_id );
	}
}
