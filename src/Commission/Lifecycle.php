<?php
namespace WCPP\Commission;

use WCPP\Domain\AuditLog;
use WCPP\Domain\Commission;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Emails\Mailer;
use WCPP\Settings;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Commission status changes: approval after the hold period, rejection on cancel/fail,
 * proportional reduction on refunds, and clawback adjustments for already-paid rows.
 */
final class Lifecycle {

	public const HOOK = 'wcpp_approve_due';

	private CommissionRepository $commissions;

	public function __construct() {
		$this->commissions = new CommissionRepository();
	}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'approve_due' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	public function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( self::HOOK, array(), 'wcpp' ) ) {
			return;
		}
		as_schedule_recurring_action( strtotime( 'tomorrow 01:00' ), DAY_IN_SECONDS, self::HOOK, array(), 'wcpp' );
	}

	/** Moves pending rows past their hold date to approved. Returns the number approved. */
	public function approve_due(): int {
		$approved   = 0;
		$by_partner = array();
		$paid       = Settings::paid_statuses();
		$base       = new BaseCalculator();

		foreach ( $this->commissions->due_for_approval( 500, Settings::bool( 'fraud_hold' ) ) as $row ) {
			$order = wc_get_order( (int) $row->order_id );
			if ( ! $order || ! in_array( $order->get_status(), $paid, true ) || $base->kept_ratio( $order ) <= 0 ) {
				// Order no longer paid: leave for the status handlers, push the date out.
				$this->commissions->update( (int) $row->id, array( 'approve_after' => Time::plus_days( 1 ) ) );
				continue;
			}
			$this->commissions->update( (int) $row->id, array( 'status' => Commission::APPROVED ) );
			$by_partner[ (int) $row->partner_id ] = ( $by_partner[ (int) $row->partner_id ] ?? 0 ) + (float) $row->amount;
			++$approved;
		}

		$partners = new PartnerRepository();
		foreach ( $by_partner as $partner_id => $total ) {
			$partner = $partners->find( $partner_id );
			if ( $partner && $total > 0 ) {
				Mailer::send( 'commission_approved', $partner, $total );
			}
		}
		return $approved;
	}

	/** Order cancelled/failed: reject unpaid rows, claw back paid ones. */
	public function on_unpaid( \WC_Order $order ): void {
		foreach ( $this->commissions->for_order( $order->get_id() ) as $row ) {
			if ( Commission::TYPE_ADJUSTMENT === $row->type ) {
				continue;
			}
			if ( in_array( $row->status, array( Commission::PENDING, Commission::APPROVED ), true ) ) {
				$this->commissions->update( (int) $row->id, array( 'status' => Commission::REJECTED, 'note' => 'order ' . $order->get_status() ) );
			} elseif ( Commission::PAID === $row->status ) {
				$this->clawback( $row, 0.0, 'order ' . $order->get_status() );
			}
		}
	}

	/** Order went back to a paid status after being cancelled/failed: revive rejected rows. */
	public function on_repaid( \WC_Order $order ): void {
		foreach ( $this->commissions->for_order( $order->get_id() ) as $row ) {
			if ( Commission::REJECTED === $row->status && Commission::TYPE_ADJUSTMENT !== $row->type && 'manual' !== $row->note ) {
				$this->commissions->update(
					(int) $row->id,
					array(
						'status'        => Commission::PENDING,
						'approve_after' => Time::plus_days( Settings::int( 'hold_days' ) ),
						'note'          => 'order re-paid',
					)
				);
			}
		}
		$this->recalculate_for_refunds( $order );
	}

	/** Applies the share of the order still kept after refunds to every commission. */
	public function recalculate_for_refunds( \WC_Order $order ): void {
		$ratio = ( new BaseCalculator() )->kept_ratio( $order );
		$rows  = $this->commissions->for_order( $order->get_id() );

		foreach ( $rows as $row ) {
			if ( Commission::TYPE_ADJUSTMENT === $row->type ) {
				continue;
			}
			$target = round( (float) $row->original_amount * $ratio, 4 );

			if ( in_array( $row->status, array( Commission::PENDING, Commission::APPROVED ), true ) ) {
				$data = array( 'amount' => $target );
				if ( $ratio <= 0 ) {
					$data['status'] = Commission::REJECTED;
					$data['note']   = 'fully refunded';
				}
				$this->commissions->update( (int) $row->id, $data );
			} elseif ( Commission::PAID === $row->status ) {
				$this->clawback( $row, $target, 'refund' );
			}
		}
	}

	/** Creates a negative adjustment so a paid commission nets to $target. */
	private function clawback( object $row, float $target, string $reason ): void {
		$net = (float) $row->amount;
		foreach ( $this->commissions->for_order( (int) $row->order_id ) as $adj ) {
			if ( Commission::TYPE_ADJUSTMENT === $adj->type && (int) $adj->parent_commission_id === (int) $row->id && Commission::REJECTED !== $adj->status ) {
				$net += (float) $adj->amount;
			}
		}
		$diff = round( $target - $net, 4 );
		if ( abs( $diff ) < 0.0001 ) {
			return;
		}
		$id = $this->commissions->insert(
			array(
				'referral_id'          => (int) $row->referral_id,
				'order_id'             => (int) $row->order_id,
				'partner_id'           => (int) $row->partner_id,
				'parent_commission_id' => (int) $row->id,
				'level'                => (int) $row->level,
				'type'                 => Commission::TYPE_ADJUSTMENT,
				'base_amount'          => 0,
				'rate'                 => 0,
				'original_amount'      => $diff,
				'amount'               => $diff,
				'currency'             => $row->currency,
				'status'               => Commission::APPROVED,
				'note'                 => $reason,
			)
		);
		AuditLog::record( 'commission', $id, 'clawback', array( 'commission_id' => (int) $row->id ), array( 'amount' => $diff ) );
	}
}
