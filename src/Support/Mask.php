<?php
namespace WCPP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Masks personal data shown to partners ("Ah*** T***", "a***@gmail.com").
 */
final class Mask {

	public static function name( string $name ): string {
		$parts = preg_split( '/\s+/u', trim( $name ) ) ?: array();
		$out   = array();
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$keep  = mb_strlen( $part ) > 3 ? 2 : 1;
			$out[] = mb_substr( $part, 0, $keep ) . '***';
		}
		return $out ? implode( ' ', $out ) : '—';
	}

	public static function email( string $email ): string {
		if ( false === strpos( $email, '@' ) ) {
			return '—';
		}
		[ $local, $domain ] = explode( '@', $email, 2 );
		return mb_substr( $local, 0, 1 ) . '***@' . $domain;
	}

	/** Shows only the last 4 characters, e.g. account numbers. */
	public static function tail( string $value, int $keep = 4 ): string {
		$value = preg_replace( '/\s+/', '', $value );
		if ( strlen( $value ) <= $keep ) {
			return $value;
		}
		return str_repeat( '•', 4 ) . substr( $value, -$keep );
	}
}
