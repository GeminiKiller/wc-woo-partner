<?php
namespace WCPP\Reports;

use WCPP\Domain\Commission;
use WCPP\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Aggregate queries for admin and partner reports. Dates are 'Y-m-d' in site time; converted to UTC.
 */
final class ReportQuery {

	private function range( string $from, string $to ): array {
		return array(
			get_gmt_from_date( $from . ' 00:00:00' ),
			get_gmt_from_date( $to . ' 23:59:59' ),
		);
	}

	/** Store-wide KPIs for a period. */
	public function overview( string $from, string $to ): array {
		global $wpdb;
		[ $f, $t ] = $this->range( $from, $to );
		$ref       = Schema::table( 'referrals' );
		$com       = Schema::table( 'commissions' );
		$clk       = Schema::table( 'clicks' );
		$par       = Schema::table( 'partners' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$orders = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(order_total),0) AS revenue FROM $ref WHERE created_at BETWEEN %s AND %s", $f, $t ) );
		$status = $wpdb->get_results( $wpdb->prepare( "SELECT status, COALESCE(SUM(amount),0) AS total FROM $com WHERE created_at BETWEEN %s AND %s GROUP BY status", $f, $t ) );
		$clicks = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $clk WHERE kind = 'ref' AND created_at BETWEEN %s AND %s", $f, $t ) );
		$conv   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $clk WHERE kind = 'ref' AND converted_order_id IS NOT NULL AND created_at BETWEEN %s AND %s", $f, $t ) );
		$new    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $par WHERE created_at BETWEEN %s AND %s", $f, $t ) );
		// phpcs:enable

		$by_status = array_fill_keys( array_keys( Commission::statuses() ), 0.0 );
		foreach ( $status as $s ) {
			$by_status[ $s->status ] = (float) $s->total;
		}
		return array(
			'orders'       => (int) $orders->n,
			'revenue'      => (float) $orders->revenue,
			'clicks'       => $clicks,
			'conversion'   => $clicks ? round( $conv / $clicks * 100, 1 ) : 0.0,
			'commissions'  => $by_status,
			'new_partners' => $new,
		);
	}

	/** Daily referred revenue and commission (excluding rejected), keyed by Y-m-d (site time). */
	public function daily( string $from, string $to ): array {
		global $wpdb;
		[ $f, $t ] = $this->range( $from, $to );
		$offset    = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$ref       = Schema::table( 'referrals' );
		$com       = Schema::table( 'commissions' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rev = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, SUM(order_total) AS v FROM $ref WHERE created_at BETWEEN %s AND %s GROUP BY d", $offset, $f, $t ), OBJECT_K );
		$cm  = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, SUM(amount) AS v FROM $com WHERE status <> 'rejected' AND created_at BETWEEN %s AND %s GROUP BY d", $offset, $f, $t ), OBJECT_K );
		// phpcs:enable
		$out = array();
		for ( $day = strtotime( $from ); $day <= strtotime( $to ); $day += DAY_IN_SECONDS ) {
			$d         = gmdate( 'Y-m-d', $day );
			$out[ $d ] = array(
				'revenue'    => isset( $rev[ $d ] ) ? (float) $rev[ $d ]->v : 0.0,
				'commission' => isset( $cm[ $d ] ) ? (float) $cm[ $d ]->v : 0.0,
			);
		}
		return $out;
	}

	/** Top partners by referred revenue in a period. */
	public function top_partners( string $from, string $to, int $limit = 10 ): array {
		global $wpdb;
		[ $f, $t ] = $this->range( $from, $to );
		$ref       = Schema::table( 'referrals' );
		$com       = Schema::table( 'commissions' );
		$par       = Schema::table( 'partners' );
		$sql       = "SELECT p.id, p.code, p.user_id,
				(SELECT COUNT(*) FROM $ref r WHERE r.partner_id = p.id AND r.created_at BETWEEN %s AND %s) AS orders,
				(SELECT COALESCE(SUM(r.order_total),0) FROM $ref r WHERE r.partner_id = p.id AND r.created_at BETWEEN %s AND %s) AS revenue,
				(SELECT COALESCE(SUM(c.amount),0) FROM $com c WHERE c.partner_id = p.id AND c.status <> 'rejected' AND c.created_at BETWEEN %s AND %s) AS earned,
				(SELECT COUNT(*) FROM $par d WHERE d.parent_id = p.id) AS downline
			FROM $par p
			HAVING orders > 0 OR earned > 0
			ORDER BY revenue DESC, earned DESC LIMIT %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $f, $t, $f, $t, $f, $t, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Partner dashboard numbers. */
	public function partner_stats( int $partner_id, string $from, string $to ): array {
		global $wpdb;
		[ $f, $t ] = $this->range( $from, $to );
		$ref       = Schema::table( 'referrals' );
		$com       = Schema::table( 'commissions' );
		$clk       = Schema::table( 'clicks' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$clicks = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $clk WHERE partner_id = %d AND kind = 'ref' AND created_at BETWEEN %s AND %s", $partner_id, $f, $t ) );
		$conv   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $clk WHERE partner_id = %d AND kind = 'ref' AND converted_order_id IS NOT NULL AND created_at BETWEEN %s AND %s", $partner_id, $f, $t ) );
		$orders = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(order_total),0) AS revenue FROM $ref WHERE partner_id = %d AND created_at BETWEEN %s AND %s", $partner_id, $f, $t ) );
		$earned = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $com WHERE partner_id = %d AND status <> 'rejected' AND created_at BETWEEN %s AND %s", $partner_id, $f, $t ) );
		$team   = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $com WHERE partner_id = %d AND level = 1 AND status <> 'rejected' AND created_at BETWEEN %s AND %s", $partner_id, $f, $t ) );
		// phpcs:enable
		return array(
			'clicks'     => $clicks,
			'orders'     => (int) $orders->n,
			'revenue'    => (float) $orders->revenue,
			'conversion' => $clicks ? round( $conv / $clicks * 100, 1 ) : 0.0,
			'earned'     => $earned,
			'team'       => $team,
		);
	}

	/**
	 * Downline performance for one upline: each recruit's referred sales and what the upline earned from them.
	 */
	public function downline( int $parent_id ): array {
		global $wpdb;
		$ref = Schema::table( 'referrals' );
		$com = Schema::table( 'commissions' );
		$par = Schema::table( 'partners' );
		$sql = "SELECT d.*,
				(SELECT COALESCE(SUM(r.order_total),0) FROM $ref r WHERE r.partner_id = d.id) AS sales,
				(SELECT COALESCE(SUM(r.order_total),0) FROM $ref r WHERE r.buyer_partner_id = d.id) AS purchases,
				(SELECT COALESCE(SUM(c.amount),0) FROM $com c INNER JOIN $ref r ON r.id = c.referral_id
					WHERE c.partner_id = %d AND c.level = 1 AND c.status <> 'rejected' AND (r.partner_id = d.id OR r.buyer_partner_id = d.id)) AS earned
			FROM $par d WHERE d.parent_id = %d ORDER BY d.created_at DESC";
		return $wpdb->get_results( $wpdb->prepare( $sql, $parent_id, $parent_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
