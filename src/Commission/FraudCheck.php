<?php
namespace WCPP\Commission;

use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Support\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Flags referred orders that look like the partner (or their upline) bought through their own link:
 * same email, phone, address or internet connection (IP). Flagged commissions wait for a review.
 *
 * IPs are never stored in plain text: the partner's recent IPs are kept as keyed hashes in user meta.
 */
final class FraudCheck {

	public const META_IPS = '_wcpp_ip_hashes';
	private const MAX_IPS = 10;

	public function register(): void {
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
		add_action( 'woocommerce_account_partner_endpoint', array( $this, 'on_dashboard' ), 1 );
	}

	public function on_login( $login, $user ): void {
		if ( $user instanceof \WP_User && ( new PartnerRepository() )->find_by_user( $user->ID ) ) {
			self::remember_ip( $user->ID );
		}
	}

	public function on_dashboard(): void {
		if ( is_user_logged_in() && ( new PartnerRepository() )->find_by_user( get_current_user_id() ) ) {
			self::remember_ip( get_current_user_id() );
		}
	}

	public static function current_ip(): string {
		return class_exists( \WC_Geolocation::class ) ? (string) \WC_Geolocation::get_ip_address() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public static function remember_ip( int $user_id, string $ip = '' ): void {
		$ip = $ip ?: self::current_ip();
		if ( '' === $ip ) {
			return;
		}
		$hash = Crypto::hash( $ip );
		$list = (array) get_user_meta( $user_id, self::META_IPS, true );
		if ( isset( $list[0] ) && $list[0] === $hash ) {
			return;
		}
		$list = array_values( array_diff( $list, array( $hash ) ) );
		array_unshift( $list, $hash );
		update_user_meta( $user_id, self::META_IPS, array_slice( $list, 0, self::MAX_IPS ) );
	}

	public static function labels(): array {
		return array(
			'email'          => __( 'Same email as the partner', 'wc-partner-program' ),
			'phone'          => __( 'Same phone number as the partner', 'wc-partner-program' ),
			'address'        => __( 'Same address as the partner', 'wc-partner-program' ),
			'ip'             => __( 'Same internet connection (IP) as the partner', 'wc-partner-program' ),
			'upline_email'   => __( 'Same email as the partner\'s upline', 'wc-partner-program' ),
			'upline_phone'   => __( 'Same phone number as the partner\'s upline', 'wc-partner-program' ),
			'upline_address' => __( 'Same address as the partner\'s upline', 'wc-partner-program' ),
			'upline_ip'      => __( 'Same internet connection (IP) as the partner\'s upline', 'wc-partner-program' ),
		);
	}

	/** @return string[] human-readable reasons for a comma-separated flags value. */
	public static function describe( ?string $flags ): array {
		$labels = self::labels();
		$out    = array();
		foreach ( array_filter( explode( ',', (string) $flags ) ) as $code ) {
			$out[] = $labels[ $code ] ?? $code;
		}
		return $out;
	}

	/**
	 * Checks a referred order against the partner who referred it and that partner's upline.
	 * Own purchases (the buyer is the partner) and orders an admin assigned are not checked.
	 *
	 * @return string[] flag codes
	 */
	public function check( \WC_Order $order, ?Partner $direct, ?Partner $upline, string $method ): array {
		if ( ! $direct || in_array( $method, array( \WCPP\Tracking\Attribution::METHOD_OWN, \WCPP\Tracking\Attribution::METHOD_MANUAL ), true ) ) {
			return array();
		}
		$flags = $this->matches( $order, $direct );
		if ( $upline ) {
			foreach ( $this->matches( $order, $upline ) as $code ) {
				$flags[] = 'upline_' . $code;
			}
		}
		return array_values( array_unique( (array) apply_filters( 'wcpp_fraud_flags', $flags, $order, $direct, $upline ) ) );
	}

	/** @return string[] */
	private function matches( \WC_Order $order, Partner $partner ): array {
		$user = $partner->user();
		if ( ! $user ) {
			return array();
		}
		$get = static fn( string $key ): string => (string) get_user_meta( $user->ID, $key, true );
		$out = array();

		$email  = strtolower( trim( (string) $order->get_billing_email() ) );
		$emails = array_filter( array_map( static fn( $e ) => strtolower( trim( $e ) ), array( $user->user_email, $get( 'billing_email' ) ) ) );
		if ( '' !== $email && in_array( $email, $emails, true ) ) {
			$out[] = 'email';
		}

		$phone  = self::phone( (string) $order->get_billing_phone() );
		$phones = array_filter( array( self::phone( $get( 'billing_phone' ) ), self::phone( $get( 'shipping_phone' ) ) ) );
		if ( '' !== $phone && in_array( $phone, $phones, true ) ) {
			$out[] = 'phone';
		}

		$order_addr   = array_filter(
			array(
				self::address( $order->get_billing_address_1(), $order->get_billing_postcode() ),
				self::address( $order->get_shipping_address_1(), $order->get_shipping_postcode() ),
			)
		);
		$partner_addr = array_filter(
			array(
				self::address( $get( 'billing_address_1' ), $get( 'billing_postcode' ) ),
				self::address( $get( 'shipping_address_1' ), $get( 'shipping_postcode' ) ),
			)
		);
		if ( array_intersect( $order_addr, $partner_addr ) ) {
			$out[] = 'address';
		}

		$ip = (string) $order->get_customer_ip_address();
		if ( '' !== $ip && in_array( Crypto::hash( $ip ), (array) get_user_meta( $user->ID, self::META_IPS, true ), true ) ) {
			$out[] = 'ip';
		}
		return $out;
	}

	/** Last 9 digits, so 012-345 6789, +60123456789 and 60123456789 all match. */
	public static function phone( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		return strlen( (string) $digits ) >= 7 ? substr( (string) $digits, -9 ) : '';
	}

	public static function address( string $line1, string $postcode ): string {
		$line1 = preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( $line1 ) ) );
		$post  = preg_replace( '/[^a-z0-9]+/', '', strtolower( $postcode ) );
		return '' === $line1 ? '' : $line1 . '|' . $post;
	}
}
