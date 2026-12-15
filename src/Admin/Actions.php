<?php
namespace WCPP\Admin;

use WCPP\Commission\Lifecycle;
use WCPP\Domain\AuditLog;
use WCPP\Domain\Commission;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\PayoutRepository;
use WCPP\Emails\Mailer;
use WCPP\Partners\PartnerService;
use WCPP\Settings;
use WCPP\Support\Banks;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Admin form handlers (admin-post.php and same-page bulk actions).
 */
final class Actions {

	public function register(): void {
		add_action( 'admin_init', array( $this, 'bulk' ) );
		foreach ( array( 'partner_status', 'partner_save', 'partner_create', 'commission_manual', 'approve_due', 'commissions_csv', 'payout_csv', 'payout_mark_one', 'payout_year_csv', 'materials_save' ) as $a ) {
			add_action( 'admin_post_wcpp_' . $a, array( $this, $a ) );
		}
	}

	private function guard( string $nonce_action, string $field = '_wpnonce' ): void {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wc-partner-program' ), 403 );
		}
		check_admin_referer( $nonce_action, $field );
	}

	private function back( string $msg, bool $error = false, array $args = array() ): void {
		$url = $args ? Menu::url( $args ) : ( wp_get_referer() ?: Menu::url() );
		$url = remove_query_arg( array( 'wcpp_msg', 'wcpp_err' ), $url );
		$url = add_query_arg( array_filter( array( 'wcpp_msg' => rawurlencode( $msg ), 'wcpp_err' => $error ? 1 : null ) ), $url );
		wp_safe_redirect( $url );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification -- every handler calls guard() first.

	/** Bulk actions posted back to the list screens. */
	public function bulk(): void {
		if ( empty( $_POST['wcpp_bulk'] ) || empty( $_GET['page'] ) || Menu::SLUG !== $_GET['page'] ) {
			return;
		}
		$which = sanitize_key( wp_unslash( $_POST['wcpp_bulk'] ) );
		$this->guard( 'wcpp_bulk_' . $which, '_wcpp_bulk_nonce' ); // the list table prints its own _wpnonce in the same form.
		$action = sanitize_key( wp_unslash( $_POST['action'] ?? '-1' ) );
		if ( '-1' === $action || '' === $action ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ?? '' ) );
		}
		$ids = array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) );
		if ( ! $ids || ! $action || '-1' === $action ) {
			return;
		}

		$n = 0;
		if ( 'partners' === $which ) {
			$map     = array(
				'approve' => Partner::ACTIVE,
				'reject'  => Partner::REJECTED,
				'suspend' => Partner::SUSPENDED,
			);
			$repo    = new PartnerRepository();
			$service = new PartnerService();
			foreach ( $ids as $id ) {
				$p = $repo->find( $id );
				if ( $p && isset( $map[ $action ] ) ) {
					$service->set_status( $p, $map[ $action ] );
					++$n;
				}
			}
		} elseif ( 'commissions' === $which ) {
			$map  = array(
				'approve' => Commission::APPROVED,
				'pending' => Commission::PENDING,
				'reject'  => Commission::REJECTED,
			);
			$repo = new CommissionRepository();
			foreach ( $ids as $id ) {
				$row = $repo->find( $id );
				if ( $row && 'reviewed' === $action && ! empty( $row->flags ) ) {
					$repo->update( $id, array( 'flags' => null ) );
					AuditLog::record( 'commission', $id, 'reviewed', $row->flags, null );
					++$n;
					continue;
				}
				if ( ! $row || ! isset( $map[ $action ] ) || Commission::PAID === $row->status ) {
					continue; // paid rows are never changed by bulk actions.
				}
				$data = array(
					'status' => $map[ $action ],
					'note'   => 'manual',
				);
				if ( Commission::PENDING === $map[ $action ] ) {
					$data['approve_after'] = Time::plus_days( Settings::int( 'hold_days' ) );
				}
				if ( Commission::APPROVED === $map[ $action ] && ! empty( $row->flags ) ) {
					$data['flags'] = null; // approving by hand counts as reviewing it.
				}
				$repo->update( $id, $data );
				AuditLog::record( 'commission', $id, 'status', $row->status, $map[ $action ] );
				++$n;
			}
		}
		// Return to the same list with its filters (wp_get_referer() is empty when posting to the same URL).
		$keep = array();
		foreach ( array( 'tab', 'status', 'type', 'partner_id', 'order_id', 'from', 'to', 'flagged', 'paged', 's' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && '' !== $_GET[ $k ] ) {
				$keep[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) );
			}
		}
		/* translators: %d: count */
		$this->back( sprintf( _n( '%d item updated.', '%d items updated.', $n, 'wc-partner-program' ), $n ), false, $keep ?: array( 'tab' => $which ) );
	}

	public function materials_save(): void {
		$this->guard( 'wcpp_materials_save' );
		$messages = array();
		foreach ( (array) ( $_POST['messages'] ?? array() ) as $m ) {
			if ( is_array( $m ) ) {
				$messages[] = array(
					'title' => wp_unslash( (string) ( $m['title'] ?? '' ) ),
					'text'  => wp_unslash( (string) ( $m['text'] ?? '' ) ),
				);
			}
		}
		$banners = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['banners'] ?? '' ) ) ) ) );
		\WCPP\Support\Materials::save( $messages, $banners );
		$this->back( __( 'Share kit saved.', 'wc-partner-program' ), false, array( 'tab' => 'materials' ) );
	}

	public function partner_status(): void {
		$id = absint( $_GET['id'] ?? 0 );
		$this->guard( 'wcpp_partner_status_' . $id );
		$p = ( new PartnerRepository() )->find( $id );
		if ( $p ) {
			( new PartnerService() )->set_status( $p, sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ) );
		}
		$this->back( __( 'Partner updated.', 'wc-partner-program' ) );
	}

	public function partner_save(): void {
		$id = absint( $_POST['id'] ?? 0 );
		$this->guard( 'wcpp_partner_save_' . $id );
		$repo    = new PartnerRepository();
		$partner = $repo->find( $id );
		if ( ! $partner ) {
			$this->back( __( 'Partner not found.', 'wc-partner-program' ), true );
		}
		$service = new PartnerService();
		$errors  = array();

		$code = sanitize_text_field( wp_unslash( $_POST['code'] ?? '' ) );
		if ( $code && $code !== $partner->code ) {
			$r = $service->set_code( $partner, $code );
			if ( is_wp_error( $r ) ) {
				$errors[] = $r->get_error_message();
			}
		}
		$r = $service->set_upline( $repo->find( $id ), absint( $_POST['parent_id'] ?? 0 ) ?: null );
		if ( is_wp_error( $r ) ) {
			$errors[] = $r->get_error_message();
		}
		$rate = static function ( string $key ): ?float {
			$v = isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : '';
			return '' === $v ? null : max( 0.0, min( 100.0, (float) $v ) );
		};
		$partner = $repo->find( $id );
		$direct  = $rate( 'rate_direct' );
		$over    = $rate( 'rate_override' );
		if ( $direct !== $partner->rate_direct || $over !== $partner->rate_override ) {
			$service->set_rates( $partner, $direct, $over );
		}
		$repo->update( $id, array( 'note' => sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) ) );

		$status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		if ( $status && $status !== $partner->status ) {
			$service->set_status( $repo->find( $id ), $status );
		}
		if ( $errors ) {
			$this->back( implode( ' ', $errors ), true );
		}
		$this->back( __( 'Partner saved.', 'wc-partner-program' ) );
	}

	public function partner_create(): void {
		$this->guard( 'wcpp_partner_create' );
		$login = sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) );
		$user  = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		if ( ! $user ) {
			$this->back( __( 'No user found with that email or username. The person needs an account first.', 'wc-partner-program' ), true );
		}
		$result = ( new PartnerService() )->create(
			$user->ID,
			array(
				'parent_id'   => absint( $_POST['parent_id'] ?? 0 ),
				'join_method' => 'admin',
				'status'      => Partner::ACTIVE,
			)
		);
		if ( is_wp_error( $result ) ) {
			$this->back( $result->get_error_message(), true );
		}
		$this->back(
			__( 'Partner created.', 'wc-partner-program' ),
			false,
			array(
				'tab'    => 'partners',
				'action' => 'edit',
				'id'     => $result->id,
			)
		);
	}

	public function commission_manual(): void {
		$this->guard( 'wcpp_commission_manual' );
		$partner = ( new PartnerRepository() )->find( absint( $_POST['partner_id'] ?? 0 ) );
		$amount  = round( (float) ( $_POST['amount'] ?? 0 ), 2 );
		$note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
		if ( ! $partner || 0.0 === $amount || '' === $note ) {
			$this->back( __( 'Choose a partner and enter an amount and a reason.', 'wc-partner-program' ), true );
		}
		$id = ( new CommissionRepository() )->insert(
			array(
				'referral_id'     => 0,
				'order_id'        => 0,
				'partner_id'      => $partner->id,
				'level'           => 0,
				'type'            => Commission::TYPE_ADJUSTMENT,
				'original_amount' => $amount,
				'amount'          => $amount,
				'currency'        => get_woocommerce_currency(),
				'status'          => Commission::APPROVED,
				'note'            => mb_substr( $note, 0, 255 ),
			)
		);
		AuditLog::record( 'commission', $id, 'manual_adjustment', null, array( 'amount' => $amount, 'note' => $note ) );
		$this->back( __( 'Adjustment added.', 'wc-partner-program' ) );
	}

	public function approve_due(): void {
		$this->guard( 'wcpp_approve_due' );
		$n = ( new Lifecycle() )->approve_due();
		/* translators: %d: count */
		$this->back( sprintf( _n( '%d commission approved.', '%d commissions approved.', $n, 'wc-partner-program' ), $n ) );
	}

	public function commissions_csv(): void {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'wcpp_commissions_csv' );
		$args  = CommissionsTable::filter_args();
		$rows  = ( new CommissionRepository() )->search( $args + array( 'per_page' => 0 ) )['items'];
		$repo  = new PartnerRepository();
		$out   = array();
		$out[] = array( 'ID', 'Date', 'Partner', 'Code', 'Email', 'Order', 'Type', 'Level', 'Base', 'Rate %', 'Amount', 'Currency', 'Status', 'Approve after', 'Payout ID', 'Note' );
		foreach ( $rows as $r ) {
			$p     = $repo->find( (int) $r->partner_id );
			$out[] = array( $r->id, Time::local( $r->created_at, 'Y-m-d H:i' ), $p ? $p->display_name() : '', $p ? $p->code : '', $p ? $p->email() : '', $r->order_id ?: '', $r->type, $r->level, $r->base_amount, $r->rate, number_format( (float) $r->amount, 2, '.', '' ), $r->currency, $r->status, $r->approve_after ? Time::local( $r->approve_after, 'Y-m-d' ) : '', $r->payout_id ?: '', $r->note );
		}
		$this->csv( 'commissions-' . current_time( 'Ymd-His' ) . '.csv', $out );
	}

	/** CSV of everyone currently ready to be paid (manual transfer list / bulk template source). */
	public function payout_csv(): void {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'wcpp_payout_csv' );
		$out = array( array( 'Beneficiary Name', 'Bank', 'Bank Code', 'Account Number', 'Amount (MYR)', 'Recipient Reference', 'Beneficiary Email', 'ID Number', 'Partner Code' ) );
		foreach ( $this->ready_balances() as $b ) {
			$bank  = $b['partner']->payout();
			$out[] = array(
				$bank['acct_name'] ?? $b['partner']->display_name(),
				Banks::label( $bank['bank'] ?? '' ),
				$bank['bank'] ?? '',
				$bank['acct_no'] ?? '',
				number_format( $b['total'], 2, '.', '' ),
				Menu::suggested_reference( $b['partner']->code ),
				$b['partner']->email(),
				$bank['ic'] ?? '',
				$b['partner']->code,
			);
		}
		$this->csv( 'partner-payouts-' . current_time( 'Ymd' ) . '.csv', $out );
	}

	/** Records one manual transfer: clears the partner's approved balance. */
	public function payout_mark_one(): void {
		$partner_id = absint( $_POST['partner_id'] ?? 0 );
		$this->guard( 'wcpp_payout_mark_one_' . $partner_id );
		$partner  = ( new PartnerRepository() )->find( $partner_id );
		$bank_ref = substr( sanitize_text_field( wp_unslash( $_POST['bank_reference'] ?? '' ) ), 0, 64 );
		$expected = round( (float) ( $_POST['expected'] ?? 0 ), 2 );
		if ( ! $partner || '' === $bank_ref ) {
			$this->back( __( 'Enter the bank transaction reference.', 'wc-partner-program' ), true );
		}
		$current = 0.0;
		foreach ( ( new CommissionRepository() )->approved_balances() as $b ) {
			if ( (int) $b->partner_id === $partner->id ) {
				$current = round( (float) $b->total, 2 );
			}
		}
		if ( abs( $current - $expected ) > 0.004 ) {
			/* translators: 1: expected amount, 2: current balance */
			$this->back( sprintf( __( 'Not recorded: the balance changed from RM %1$s to RM %2$s since the page loaded. Check the amount and try again.', 'wc-partner-program' ), number_format( $expected, 2 ), number_format( $current, 2 ) ), true );
		}
		if ( $current <= 0 ) {
			$this->back( __( 'Nothing to pay for this partner.', 'wc-partner-program' ), true );
		}
		$payout_id = ( new PayoutRepository() )->insert(
			array(
				'partner_id'  => $partner->id,
				'amount'      => $current,
				'currency'    => get_woocommerce_currency(),
				'method'      => 'bank',
				'reference'   => $bank_ref,
				'status'      => 'paid',
				'recorded_by' => get_current_user_id(),
				'paid_at'     => Time::now(),
			)
		);
		( new CommissionRepository() )->mark_paid_for_partner( $partner->id, $payout_id );
		AuditLog::record( 'partner', $partner->id, 'payout', null, array( 'payout_id' => $payout_id, 'amount' => $current, 'reference' => $bank_ref ) );
		Mailer::send( 'payout_sent', $partner, $current, $bank_ref );
		/* translators: 1: amount, 2: name */
		$this->back( sprintf( __( 'Recorded RM %1$s paid to %2$s.', 'wc-partner-program' ), number_format( $current, 2 ), $partner->display_name() ) );
	}

	/** Per-partner totals paid in a calendar year, with IC/TIN, as a starting point for CP58. */
	public function payout_year_csv(): void {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( '', 403 );
		}
		check_admin_referer( 'wcpp_payout_year_csv' );
		global $wpdb;
		$year = max( 2000, min( 2100, absint( $_GET['year'] ?? current_time( 'Y' ) ) ) );
		$t    = \WCPP\Install\Schema::table( 'payouts' );
		$from = get_gmt_from_date( "$year-01-01 00:00:00" );
		$to   = get_gmt_from_date( "$year-12-31 23:59:59" );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT partner_id, SUM(amount) AS total, COUNT(*) AS n FROM $t WHERE status = 'paid' AND paid_at BETWEEN %s AND %s GROUP BY partner_id ORDER BY total DESC", $from, $to ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$repo = new PartnerRepository();
		$out  = array( array( 'Year', 'Partner Name', 'Account Holder Name', 'IC / Passport', 'Income Tax No (TIN)', 'Email', 'Partner Code', 'Payouts', 'Total Paid (MYR)' ) );
		foreach ( $rows as $r ) {
			$p     = $repo->find( (int) $r->partner_id );
			$bank  = $p ? $p->payout() : array();
			$out[] = array( $year, $p ? $p->display_name() : '#' . $r->partner_id, $bank['acct_name'] ?? '', $bank['ic'] ?? '', $bank['tin'] ?? '', $p ? $p->email() : '', $p ? $p->code : '', (int) $r->n, number_format( (float) $r->total, 2, '.', '' ) );
		}
		$this->csv( "partner-commission-totals-$year.csv", $out );
	}

	// phpcs:enable

	/** @return array<int, array{partner: \WCPP\Domain\Partner, total: float}> active partners at/above the minimum with bank details */
	private function ready_balances(): array {
		$repo = new PartnerRepository();
		$min  = Settings::float( 'payout_min' );
		$out  = array();
		foreach ( ( new CommissionRepository() )->approved_balances() as $b ) {
			$p     = $repo->find( (int) $b->partner_id );
			$total = round( (float) $b->total, 2 );
			if ( $p && $p->is_active() && $total >= $min && $total > 0 && ! empty( $p->payout()['acct_no'] ) ) {
				$out[] = array(
					'partner' => $p,
					'total'   => $total,
				);
			}
		}
		return $out;
	}

	private function csv( string $filename, array $rows ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.
		foreach ( $rows as $row ) {
			// Neutralise spreadsheet formula injection.
			$row = array_map(
				static function ( $v ) {
					$v = (string) $v;
					return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $v ) ) ? "'" . $v : $v;
				},
				$row
			);
			fputcsv( $fh, $row, ',', '"', '\\' );
		}
		fclose( $fh );
		exit;
	}
}
