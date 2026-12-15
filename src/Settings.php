<?php
namespace WCPP;

defined( 'ABSPATH' ) || exit;

/**
 * Typed access to the single `wcpp_settings` option.
 */
final class Settings {

	public const OPTION = 'wcpp_settings';

	public static function defaults(): array {
		return array(
			'rate_direct'              => '5',
			'rate_override'            => '5',
			'exclude_tax'              => 'yes',
			'exclude_shipping'         => 'yes',
			'exclude_fees'             => 'yes',
			'paid_statuses'            => array( 'processing', 'completed' ),
			'hold_days'                => '30',
			'cookie_days'              => '30',
			'attribution_model'        => 'last_click',
			'lifetime_links'           => 'yes',
			'own_purchase_override'    => 'yes',
			'invite_auto_approve'      => 'yes',
			'open_applications'        => 'yes',
			'terms_page_id'            => '',
			'payout_min'               => '50',
			'fraud_hold'               => 'yes',
			'delete_data_on_uninstall' => 'no',
		);
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/** @return mixed */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function bool( string $key ): bool {
		return 'yes' === self::get( $key );
	}

	public static function float( string $key ): float {
		return (float) self::get( $key );
	}

	public static function int( string $key ): int {
		return (int) self::get( $key );
	}

	/** Paid order statuses without the "wc-" prefix. */
	public static function paid_statuses(): array {
		$statuses = (array) self::get( 'paid_statuses' );
		$statuses = array_map( static fn( $s ) => preg_replace( '/^wc-/', '', (string) $s ), $statuses );
		return $statuses ?: array( 'processing', 'completed' );
	}
}
