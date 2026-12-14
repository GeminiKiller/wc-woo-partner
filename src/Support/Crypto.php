<?php
namespace WCPP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Symmetric encryption (libsodium secretbox) for IC, TIN and bank details.
 * Key comes from WCPP_ENCRYPTION_KEY in wp-config.php; falls back to WP salts.
 */
final class Crypto {

	private const PREFIX = 'wcpp1:';

	public static function has_dedicated_key(): bool {
		return defined( 'WCPP_ENCRYPTION_KEY' ) && '' !== (string) WCPP_ENCRYPTION_KEY;
	}

	private static function key(): string {
		$material = self::has_dedicated_key() ? (string) WCPP_ENCRYPTION_KEY : wp_salt( 'secure_auth' );
		return sodium_crypto_generichash( $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( $plain, $nonce, self::key() );
		return self::PREFIX . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function decrypt( ?string $cipher ): ?string {
		if ( null === $cipher || '' === $cipher || 0 !== strpos( $cipher, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $cipher, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
		return false === $plain ? null : $plain;
	}

	public static function encrypt_array( array $data ): string {
		return self::encrypt( (string) wp_json_encode( $data ) );
	}

	public static function decrypt_array( ?string $cipher ): array {
		$plain = self::decrypt( $cipher );
		$data  = $plain ? json_decode( $plain, true ) : null;
		return is_array( $data ) ? $data : array();
	}

	/** Keyed hash used for emails/IPs so we can match without storing the raw value. */
	public static function hash( string $value ): string {
		return hash_hmac( 'sha256', strtolower( trim( $value ) ), wp_salt( 'auth' ) );
	}
}
