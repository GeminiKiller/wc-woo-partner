<?php
namespace WCPP\Tracking;

use WCPP\Domain\CustomerLinkRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which partner (if any) an order is credited to.
 *
 * Priority: own purchase by a partner → partner coupon → referral cookie → lifetime customer link.
 */
final class Attribution {

	public const META_DONE   = '_wcpp_attributed';
	public const META_METHOD = '_wcpp_method';
	public const META_DIRECT = '_wcpp_partner_id';
	public const META_BUYER  = '_wcpp_buyer_partner_id';
	public const META_CLICK  = '_wcpp_click_id';

	public const METHOD_OWN      = 'own_purchase';
	public const METHOD_COUPON   = 'coupon';
	public const METHOD_COOKIE   = 'cookie';
	public const METHOD_LIFETIME = 'lifetime';
	public const METHOD_MANUAL   = 'manual';

	private PartnerRepository $partners;

	public function __construct( ?PartnerRepository $partners = null ) {
		$this->partners = $partners ?? new PartnerRepository();
	}

	/**
	 * @return array{method: string, partner_id: ?int, buyer_partner_id: ?int, click_id: int}|null
	 */
	public function resolve( \WC_Order $order, bool $use_cookie = true ): ?array {
		$customer_id = (int) $order->get_customer_id();
		$email       = strtolower( (string) $order->get_billing_email() );

		// 1. The buyer is an active partner → own purchase (upline earns, buyer does not).
		$buyer = $this->buyer_partner( $customer_id, $email );
		if ( $buyer && $buyer->is_active() ) {
			if ( ! Settings::bool( 'own_purchase_override' ) || ! $buyer->parent_id ) {
				return null;
			}
			$parent = $this->partners->find( $buyer->parent_id );
			if ( ! $parent || ! $parent->is_active() ) {
				return null;
			}
			return $this->result( self::METHOD_OWN, null, $buyer->id );
		}

		// 2. Partner coupon.
		foreach ( $order->get_coupon_codes() as $code ) {
			$coupon_id  = wc_get_coupon_id_by_code( $code );
			$partner_id = $coupon_id ? (int) ( new \WC_Coupon( $coupon_id ) )->get_meta( '_wcpp_partner_id' ) : 0;
			$partner    = $partner_id ? $this->partners->find( $partner_id ) : null;
			if ( $this->eligible( $partner, $customer_id, $email ) ) {
				return $this->result( self::METHOD_COUPON, $partner->id );
			}
		}

		// 3. Referral cookie.
		if ( $use_cookie ) {
			$cookie  = Cookie::referral();
			$partner = $cookie ? $this->partners->find_by_code( $cookie['code'] ) : null;
			if ( $this->eligible( $partner, $customer_id, $email ) ) {
				return $this->result( self::METHOD_COOKIE, $partner->id, null, $cookie['click_id'] );
			}
		}

		// 4. Lifetime link.
		if ( Settings::bool( 'lifetime_links' ) ) {
			$link    = ( new CustomerLinkRepository() )->find_for_customer( $customer_id, $email );
			$partner = $link ? $this->partners->find( (int) $link->partner_id ) : null;
			if ( $this->eligible( $partner, $customer_id, $email ) ) {
				return $this->result( self::METHOD_LIFETIME, $partner->id );
			}
		}

		return null;
	}

	/** Runs resolve() and stores the result on the order (once). */
	public function attribute( \WC_Order $order, bool $use_cookie = true ): ?array {
		if ( $order->get_meta( self::META_DONE ) ) {
			return null;
		}
		$result = apply_filters( 'wcpp_attribution_result', $this->resolve( $order, $use_cookie ), $order );
		$order->update_meta_data( self::META_DONE, 1 );
		if ( $result ) {
			$order->update_meta_data( self::META_METHOD, $result['method'] );
			$order->update_meta_data( self::META_DIRECT, (int) $result['partner_id'] );
			$order->update_meta_data( self::META_BUYER, (int) $result['buyer_partner_id'] );
			$order->update_meta_data( self::META_CLICK, (int) $result['click_id'] );
		}
		$order->save();
		return $result;
	}

	/** Reads a stored attribution from the order. */
	public static function stored( \WC_Order $order ): ?array {
		$method = (string) $order->get_meta( self::META_METHOD );
		if ( '' === $method ) {
			return null;
		}
		return array(
			'method'           => $method,
			'partner_id'       => (int) $order->get_meta( self::META_DIRECT ) ?: null,
			'buyer_partner_id' => (int) $order->get_meta( self::META_BUYER ) ?: null,
			'click_id'         => (int) $order->get_meta( self::META_CLICK ),
		);
	}

	private function buyer_partner( int $customer_id, string $email ): ?Partner {
		if ( $customer_id ) {
			$p = $this->partners->find_by_user( $customer_id );
			if ( $p ) {
				return $p;
			}
		}
		if ( '' !== $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return $this->partners->find_by_user( $user->ID );
			}
		}
		return null;
	}

	/** Active, and not the customer themselves. */
	private function eligible( ?Partner $partner, int $customer_id, string $email ): bool {
		if ( ! $partner || ! $partner->is_active() ) {
			return false;
		}
		if ( $customer_id && $partner->user_id === $customer_id ) {
			return false;
		}
		if ( '' !== $email && strtolower( $partner->email() ) === $email ) {
			return false;
		}
		return true;
	}

	private function result( string $method, ?int $partner_id, ?int $buyer_partner_id = null, int $click_id = 0 ): array {
		return array(
			'method'           => $method,
			'partner_id'       => $partner_id,
			'buyer_partner_id' => $buyer_partner_id,
			'click_id'         => $click_id,
		);
	}
}
