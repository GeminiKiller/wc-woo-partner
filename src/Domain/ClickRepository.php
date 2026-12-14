<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ClickRepository {

	private function table(): string {
		return Schema::table( 'clicks' );
	}

	/** Logs a click unless the same visitor clicked the same partner's link in the last hour. */
	public function log( int $partner_id, string $kind, string $ip_hash, string $landing, string $referrer ): int {
		global $wpdb;
		$recent = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$this->table()} WHERE partner_id = %d AND ip_hash = %s AND kind = %s AND created_at > %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$partner_id,
				$ip_hash,
				$kind,
				gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS )
			)
		);
		if ( $recent ) {
			return (int) $recent;
		}
		$wpdb->insert(
			$this->table(),
			array(
				'partner_id'  => $partner_id,
				'kind'        => $kind,
				'ip_hash'     => $ip_hash,
				'landing_url' => mb_substr( $landing, 0, 255 ),
				'referrer'    => mb_substr( $referrer, 0, 255 ),
				'created_at'  => Time::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function mark_converted( int $click_id, int $order_id ): void {
		global $wpdb;
		$wpdb->update( $this->table(), array( 'converted_order_id' => $order_id ), array( 'id' => $click_id ) );
	}

	public function count( int $partner_id, string $from_utc, string $kind = 'ref' ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE partner_id = %d AND kind = %s AND created_at >= %s", $partner_id, $kind, $from_utc ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
