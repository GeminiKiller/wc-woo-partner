<?php
namespace WCPP\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Referral cookie ("wcpp_ref" = code|click_id) and invite cookie ("wcpp_join" = code).
 */
final class Cookie {

	public const REF  = 'wcpp_ref';
	public const JOIN = 'wcpp_join';

	public static function set( string $name, string $value, int $days ): void {
		$expires = time() + max( 1, $days ) * DAY_IN_SECONDS;
		$_COOKIE[ $name ] = $value;
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ?: '/',
				'domain'   => COOKIE_DOMAIN ?: '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	public static function clear( string $name ): void {
		unset( $_COOKIE[ $name ] );
		if ( ! headers_sent() ) {
			setcookie( $name, '', time() - YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '' );
		}
	}

	/** @return array{code: string, click_id: int}|null */
	public static function referral(): ?array {
		$raw = isset( $_COOKIE[ self::REF ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::REF ] ) ) : '';
		if ( '' === $raw ) {
			return null;
		}
		$parts = explode( '|', $raw );
		return array(
			'code'     => sanitize_title( $parts[0] ),
			'click_id' => (int) ( $parts[1] ?? 0 ),
		);
	}

	public static function invite_code(): string {
		return isset( $_COOKIE[ self::JOIN ] ) ? sanitize_title( wp_unslash( $_COOKIE[ self::JOIN ] ) ) : '';
	}
}
