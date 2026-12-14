<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class ReferralRepository {

	private function table(): string {
		return Schema::table( 'referrals' );
	}

	public function find_by_order( int $order_id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE order_id = %d", $order_id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Returns 0 if a referral for this order already exists (unique order_id). */
	public function insert( array $data ): int {
		global $wpdb;
		$data['created_at'] = $data['created_at'] ?? Time::now();
		$ok                 = $wpdb->insert( $this->table(), $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'id' => $id ) );
	}
}
