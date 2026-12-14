<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class PartnerRepository {

	/** @var array<int,Partner|null> request cache */
	private static array $cache = array();

	private function table(): string {
		return Schema::table( 'partners' );
	}

	public function find( ?int $id ): ?Partner {
		if ( ! $id ) {
			return null;
		}
		if ( array_key_exists( $id, self::$cache ) ) {
			return self::$cache[ $id ];
		}
		global $wpdb;
		$row               = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::$cache[ $id ] = $row ? Partner::from_row( $row ) : null;
		return self::$cache[ $id ];
	}

	public function find_by_user( int $user_id ): ?Partner {
		if ( ! $user_id ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? Partner::from_row( $row ) : null;
	}

	public function find_by_code( string $code ): ?Partner {
		$code = sanitize_title( $code );
		if ( '' === $code ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? Partner::from_row( $row ) : null;
	}

	public function code_exists( string $code ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$this->table()} WHERE code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function insert( array $data ): int {
		global $wpdb;
		$data = wp_parse_args(
			$data,
			array(
				'status'      => Partner::PENDING,
				'join_method' => 'application',
				'created_at'  => Time::now(),
			)
		);
		$wpdb->insert( $this->table(), $data );
		return (int) $wpdb->insert_id;
	}

	public function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->table(), $data, array( 'id' => $id ) );
		unset( self::$cache[ $id ] );
	}

	/** @return Partner[] direct downline */
	public function children( int $parent_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE parent_id = %d ORDER BY created_at DESC", $parent_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( array( Partner::class, 'from_row' ), $rows );
	}

	public function count_children( int $parent_id, ?string $status = null ): int {
		global $wpdb;
		$sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE parent_id = %d", $parent_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $status ) {
			$sql .= $wpdb->prepare( ' AND status = %s', $status );
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function count_by_status(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$this->table()} GROUP BY status" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array_fill_keys( array_keys( Partner::statuses() ), 0 );
		foreach ( $rows as $r ) {
			$out[ $r->status ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Admin list query.
	 *
	 * @return array{items: Partner[], total: int}
	 */
	public function search( array $args ): array {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'parent'   => 0,
				'per_page' => 20,
				'page'     => 1,
				'orderby'  => 'created_at',
				'order'    => 'DESC',
			)
		);
		$where = array( '1=1' );
		if ( $args['status'] ) {
			$where[] = $wpdb->prepare( 'p.status = %s', $args['status'] );
		}
		if ( $args['parent'] ) {
			$where[] = $wpdb->prepare( 'p.parent_id = %d', $args['parent'] );
		}
		if ( $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = $wpdb->prepare( '(p.code LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s)', $like, $like, $like, $like );
		}
		$orderby = in_array( $args['orderby'], array( 'created_at', 'code', 'status' ), true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
		$w       = implode( ' AND ', $where );
		$from    = "{$this->table()} p LEFT JOIN {$wpdb->users} u ON u.ID = p.user_id";
		$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $w" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$offset  = max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] );
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT p.* FROM $from WHERE $w ORDER BY p.$orderby $order LIMIT %d OFFSET %d", (int) $args['per_page'], $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array(
			'items' => array_map( array( Partner::class, 'from_row' ), $rows ),
			'total' => $total,
		);
	}

	/** For admin dropdowns. */
	public function all_active_for_select(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT p.id, p.code, u.display_name, u.user_email FROM {$this->table()} p LEFT JOIN {$wpdb->users} u ON u.ID = p.user_id WHERE p.status = 'active' ORDER BY u.display_name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r->id ] = sprintf( '%s (%s) — %s', $r->display_name, $r->code, $r->user_email );
		}
		return $out;
	}

	public static function flush_cache(): void {
		self::$cache = array();
	}
}
