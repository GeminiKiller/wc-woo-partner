<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class PayoutRepository {

	private function table(): string {
		return Schema::table( 'payouts' );
	}

	public function insert( array $data ): int {
		global $wpdb;
		$data['created_at'] = $data['created_at'] ?? Time::now();
		$wpdb->insert( $this->table(), $data );
		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->table(), $data, array( 'id' => $id ) );
	}

	/** @return object[] */
	public function for_partner( int $partner_id, int $limit = 100 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE partner_id = %d ORDER BY id DESC LIMIT %d", $partner_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return object[] */
	public function recent( int $limit = 100 ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} ORDER BY id DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
