<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AuditLog {

	public static function record( string $object_type, int $object_id, string $action, $before = null, $after = null ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'audit_log' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'action'      => $action,
				'before_json' => null === $before ? null : wp_json_encode( $before ),
				'after_json'  => null === $after ? null : wp_json_encode( $after ),
				'user_id'     => get_current_user_id() ?: null,
				'created_at'  => Time::now(),
			)
		);
	}

	/** @return object[] */
	public static function for_object( string $object_type, int $object_id, int $limit = 50 ): array {
		global $wpdb;
		$t = Schema::table( 'audit_log' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE object_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d", $object_type, $object_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
