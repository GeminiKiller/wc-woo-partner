<?php
namespace WCPP\Domain;

use WCPP\Install\Schema;
use WCPP\Support\Crypto;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Lifetime customer → partner links.
 */
final class CustomerLinkRepository {

	private function table(): string {
		return Schema::table( 'customer_links' );
	}

	public function find_for_customer( int $user_id, string $email ): ?object {
		global $wpdb;
		if ( $user_id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE customer_user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $row ) {
				return $row;
			}
		}
		if ( '' !== $email ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE customer_email_hash = %s", Crypto::hash( $email ) ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return null;
	}

	/** Creates a link only if the customer isn't linked yet. */
	public function link( int $partner_id, int $user_id, string $email, int $order_id ): bool {
		if ( '' === $email || $this->find_for_customer( $user_id, $email ) ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->insert(
			$this->table(),
			array(
				'partner_id'          => $partner_id,
				'customer_user_id'    => $user_id ?: null,
				'customer_email_hash' => Crypto::hash( $email ),
				'first_order_id'      => $order_id ?: null,
				'created_at'          => Time::now(),
			)
		);
	}

	/** @return object[] */
	public function for_partner( int $partner_id, int $limit = 200 ): array {
		global $wpdb;
		$ref  = Schema::table( 'referrals' );
		$com  = Schema::table( 'commissions' );
		$sql  = "SELECT l.*,
				(SELECT COUNT(*) FROM $ref r WHERE r.partner_id = l.partner_id AND r.customer_email_hash = l.customer_email_hash) AS orders,
				(SELECT COALESCE(SUM(c.amount),0) FROM $com c INNER JOIN $ref r2 ON r2.id = c.referral_id
					WHERE c.partner_id = l.partner_id AND r2.customer_email_hash = l.customer_email_hash AND c.status <> 'rejected') AS earned
			FROM {$this->table()} l WHERE l.partner_id = %d ORDER BY l.created_at DESC LIMIT %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $partner_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function count_for_partner( int $partner_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE partner_id = %d", $partner_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function reassign( int $id, int $partner_id ): void {
		global $wpdb;
		$wpdb->update( $this->table(), array( 'partner_id' => $partner_id ), array( 'id' => $id ) );
	}
}
