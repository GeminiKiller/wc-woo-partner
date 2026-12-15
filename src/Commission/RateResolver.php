<?php
namespace WCPP\Commission;

use WCPP\Domain\Partner;
use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Commission rates (%).
 *
 * For each order line the rate is, in order of priority:
 *   1. the rate set on the product (a variation's own rate first, then its parent product),
 *   2. the rate set on one of the product's categories (the lowest one if several are set),
 *   3. the partner's own rate,
 *   4. the store default.
 * Shipping and fees, when they count, always use 3 or 4.
 */
final class RateResolver {

	public const DIRECT   = 'direct';
	public const OVERRIDE = 'override';

	/** Product meta keys, also used as term meta keys on product categories. */
	public const META = array(
		self::DIRECT   => '_wcpp_rate_direct',
		self::OVERRIDE => '_wcpp_rate_override',
	);

	/** @var array<string, ?float> */
	private array $cache = array();

	public function direct( Partner $partner, ?\WC_Order $order = null ): float {
		$rate = $partner->rate_direct ?? Settings::float( 'rate_direct' );
		return (float) apply_filters( 'wcpp_rate_direct', $rate, $partner, $order );
	}

	/** Rate the upline earns on a downline's sale or own purchase. */
	public function override( Partner $upline, ?\WC_Order $order = null ): float {
		$rate = $upline->rate_override ?? Settings::float( 'rate_override' );
		return (float) apply_filters( 'wcpp_rate_override', $rate, $upline, $order );
	}

	/** Partner/store rate for a kind (direct or override). */
	public function fallback( Partner $partner, string $kind, ?\WC_Order $order = null ): float {
		return self::OVERRIDE === $kind ? $this->override( $partner, $order ) : $this->direct( $partner, $order );
	}

	/**
	 * Rate set on the product or its categories, or null when neither has one.
	 */
	public function product_rate( int $product_id, int $variation_id, string $kind ): ?float {
		$key = $kind . ':' . $product_id . ':' . $variation_id;
		if ( array_key_exists( $key, $this->cache ) ) {
			return $this->cache[ $key ];
		}
		$meta = self::META[ $kind ] ?? self::META[ self::DIRECT ];
		$rate = null;

		foreach ( array_filter( array( $variation_id, $product_id ) ) as $id ) {
			$rate = self::parse( get_post_meta( $id, $meta, true ) );
			if ( null !== $rate ) {
				break;
			}
		}
		if ( null === $rate && $product_id ) {
			$terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
			foreach ( is_wp_error( $terms ) ? array() : $terms as $term_id ) {
				$r = self::parse( get_term_meta( (int) $term_id, $meta, true ) );
				if ( null !== $r && ( null === $rate || $r < $rate ) ) {
					$rate = $r;
				}
			}
		}
		$rate                = apply_filters( 'wcpp_product_rate', $rate, $product_id, $variation_id, $kind );
		$this->cache[ $key ] = null === $rate ? null : (float) $rate;
		return $this->cache[ $key ];
	}

	/** Rate for one order line for this partner. */
	public function item_rate( \WC_Order_Item_Product $item, Partner $partner, string $kind, ?\WC_Order $order = null ): float {
		return $this->product_rate( (int) $item->get_product_id(), (int) $item->get_variation_id(), $kind ) ?? $this->fallback( $partner, $kind, $order );
	}

	/**
	 * Commission for a partner on an order, line by line.
	 *
	 * @return array{amount: float, rate: float} rate is the effective (blended) rate on the base.
	 */
	public function for_order( \WC_Order $order, Partner $partner, string $kind, BaseCalculator $base ): array {
		$parts    = $base->lines( $order );
		$fallback = $this->fallback( $partner, $kind, $order );
		$amount   = $parts['extra'] * $fallback / 100;
		foreach ( $parts['lines'] as $line ) {
			$amount += $line['base'] * $this->item_rate( $line['item'], $partner, $kind, $order ) / 100;
		}
		$total = $parts['extra'] + array_sum( array_column( $parts['lines'], 'base' ) );
		// Respect a filtered base (wcpp_commission_base) by scaling to it.
		$filtered = $base->for_order( $order );
		if ( $total > 0 && abs( $filtered - $total ) > 0.0001 ) {
			$amount *= $filtered / $total;
		}
		$amount = round( max( 0.0, $amount ), 4 );
		return array(
			'amount' => $amount,
			'rate'   => $filtered > 0 ? round( $amount / $filtered * 100, 4 ) : $fallback,
		);
	}

	/** "" and non-numbers mean "not set"; otherwise a percentage between 0 and 100. */
	public static function parse( $value ): ?float {
		if ( '' === $value || null === $value || false === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return max( 0.0, min( 100.0, (float) $value ) );
	}

	public static function amount( float $base, float $rate ): float {
		return round( $base * $rate / 100, 4 );
	}
}
