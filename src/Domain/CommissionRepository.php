<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class CommissionRepository {

	private function table(): string {
		return Schema::table( 'commissions' );
	}

	public function insert( array $data ): int {
		global $wpdb;
		$now  = Time::now();
		$data = wp_parse_args(
			$data,
			array(
				'status'     => Commission::PENDING,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$wpdb->insert( $this->table(), $data );
		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): void {
		global $wpdb;
		$data['updated_at'] = Time::now();
		$wpdb->update( $this->table(), $data, array( 'id' => $id ) );
	}

	public function find( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return object[] */
	public function for_order( int $order_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE order_id = %d ORDER BY id", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return object[] pending rows due for approval */
	public function due_for_approval( int $limit = 500, bool $skip_flagged = false ): array {
		global $wpdb;
		$flag = $skip_flagged ? " AND (flags IS NULL OR flags = '')" : '';
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE status = %s AND approve_after IS NOT NULL AND approve_after <= %s{$flag} ORDER BY id LIMIT %d", Commission::PENDING, Time::now(), $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Pending or approved rows still flagged for review. */
	public function count_flagged(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE flags IS NOT NULL AND flags <> '' AND status = %s", Commission::PENDING ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Totals per status for a partner. */
	public function totals_for_partner( int $partner_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, SUM(amount) AS total FROM {$this->table()} WHERE partner_id = %d GROUP BY status", $partner_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array_fill_keys( array_keys( Commission::statuses() ), 0.0 );
		foreach ( $rows as $r ) {
			$out[ $r->status ] = (float) $r->total;
		}
		return $out;
	}

	/**
	 * @return array{items: object[], total: int}
	 */
	public function search( array $args ): array {
		global $wpdb;
		$args   = wp_parse_args(
			$args,
			array(
				'partner_id' => 0,
				'status'     => '',
				'type'       => '',
				'order_id'   => 0,
				'flagged'    => false,
				'from'       => '',
				'to'         => '',
				'per_page'   => 20,
				'page'       => 1,
			)
		);
		$where  = array( '1=1' );
		if ( $args['partner_id'] ) {
			$where[] = $wpdb->prepare( 'partner_id = %d', $args['partner_id'] );
		}
		if ( $args['status'] ) {
			$where[] = $wpdb->prepare( 'status = %s', $args['status'] );
		}
		if ( $args['type'] ) {
			$where[] = $wpdb->prepare( 'type = %s', $args['type'] );
		}
		if ( $args['order_id'] ) {
			$where[] = $wpdb->prepare( 'order_id = %d', $args['order_id'] );
		}
		if ( $args['flagged'] ) {
			$where[] = $wpdb->prepare( "flags IS NOT NULL AND flags <> '' AND status = %s", Commission::PENDING );
		}
		if ( $args['from'] ) {
			$where[] = $wpdb->prepare( 'created_at >= %s', $args['from'] . ' 00:00:00' );
		}
		if ( $args['to'] ) {
			$where[] = $wpdb->prepare( 'created_at <= %s', $args['to'] . ' 23:59:59' );
		}
		$w      = implode( ' AND ', $where );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table()} WHERE $w" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$limit  = (int) $args['per_page'];
		$offset = max( 0, ( (int) $args['page'] - 1 ) * $limit );
		$sql    = "SELECT * FROM {$this->table()} WHERE $w ORDER BY id DESC";
		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset );
		}
		return array(
			'items' => $wpdb->get_results( $sql ), // phpcs:ignore WordPress.DB.PreparedSQL
			'total' => $total,
		);
	}

	/**
	 * Approved, unpaid balance per partner (used for payouts).
	 *
	 * @return object[] {partner_id, total, n}
	 */
	public function approved_balances(): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT partner_id, SUM(amount) AS total, COUNT(*) AS n FROM {$this->table()} WHERE status = %s AND payout_id IS NULL GROUP BY partner_id ORDER BY total DESC", Commission::APPROVED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function mark_paid_for_partner( int $partner_id, int $payout_id ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table()} SET status = %s, payout_id = %d, updated_at = %s WHERE partner_id = %d AND status = %s AND payout_id IS NULL", Commission::PAID, $payout_id, Time::now(), $partner_id, Commission::APPROVED ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
