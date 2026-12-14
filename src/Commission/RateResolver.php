<?php
namespace WCPP\Commission;

use WCPP\Domain\Partner;
use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Commission rate (%) for a partner: per-partner override, else the global setting.
 */
final class RateResolver {

	public function direct( Partner $partner, ?\WC_Order $order = null ): float {
		$rate = $partner->rate_direct ?? Settings::float( 'rate_direct' );
		return (float) apply_filters( 'wcpp_rate_direct', $rate, $partner, $order );
	}

	/** Rate the upline earns on a downline's sale or own purchase. */
	public function override( Partner $upline, ?\WC_Order $order = null ): float {
		$rate = $upline->rate_override ?? Settings::float( 'rate_override' );
		return (float) apply_filters( 'wcpp_rate_override', $rate, $upline, $order );
	}

	public static function amount( float $base, float $rate ): float {
		return round( $base * $rate / 100, 4 );
	}
}
