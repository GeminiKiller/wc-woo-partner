<?php
namespace WCPP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * All DB datetimes are stored in UTC.
 */
final class Time {

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function plus_days( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS );
	}

	/** UTC DB datetime → site-local formatted date. */
	public static function local( ?string $utc, string $format = '' ): string {
		if ( ! $utc ) {
			return '—';
		}
		return get_date_from_gmt( $utc, $format ?: get_option( 'date_format' ) );
	}
}
