<?php
namespace WCPP\Privacy;

use WCPP\Domain\AuditLog;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\PayoutRepository;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress personal-data export/erase tools (Tools → Export/Erase Personal Data) and privacy-policy text.
 */
final class Privacy {

	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( 'admin_init', array( $this, 'policy_text' ) );
	}

	public function exporters( array $exporters ): array {
		$exporters['wc-partner-program'] = array(
			'exporter_friendly_name' => __( 'Partner Program', 'wc-partner-program' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	public function erasers( array $erasers ): array {
		$erasers['wc-partner-program'] = array(
			'eraser_friendly_name' => __( 'Partner Program', 'wc-partner-program' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	public function export( string $email, int $page = 1 ): array {
		$user    = get_user_by( 'email', $email );
		$partner = $user ? ( new PartnerRepository() )->find_by_user( $user->ID ) : null;
		$items   = array();
		if ( $partner ) {
			$bank = $partner->payout();
			$data = array(
				array( 'name' => __( 'Partner code', 'wc-partner-program' ), 'value' => $partner->code ),
				array( 'name' => __( 'Status', 'wc-partner-program' ), 'value' => $partner->status ),
				array( 'name' => __( 'Joined', 'wc-partner-program' ), 'value' => $partner->created_at ),
			);
			foreach ( array( 'bank', 'acct_no', 'acct_name', 'ic', 'tin' ) as $k ) {
				if ( ! empty( $bank[ $k ] ) ) {
					$data[] = array( 'name' => $k, 'value' => $bank[ $k ] );
				}
			}
			foreach ( $partner->application_data() as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$data[] = array( 'name' => (string) $k, 'value' => (string) $v );
				}
			}
			$items[] = array(
				'group_id'    => 'wcpp-partner',
				'group_label' => __( 'Partner Program', 'wc-partner-program' ),
				'item_id'     => 'partner-' . $partner->id,
				'data'        => $data,
			);
			$rows = ( new CommissionRepository() )->search( array( 'partner_id' => $partner->id, 'per_page' => 0 ) )['items'];
			foreach ( $rows as $r ) {
				$items[] = array(
					'group_id'    => 'wcpp-commissions',
					'group_label' => __( 'Partner commissions', 'wc-partner-program' ),
					'item_id'     => 'commission-' . $r->id,
					'data'        => array(
						array( 'name' => 'Date', 'value' => $r->created_at ),
						array( 'name' => 'Order', 'value' => (string) $r->order_id ),
						array( 'name' => 'Type', 'value' => $r->type ),
						array( 'name' => 'Amount', 'value' => $r->amount . ' ' . $r->currency ),
						array( 'name' => 'Status', 'value' => $r->status ),
					),
				);
			}
			foreach ( ( new PayoutRepository() )->for_partner( $partner->id, 1000 ) as $p ) {
				$items[] = array(
					'group_id'    => 'wcpp-payouts',
					'group_label' => __( 'Partner payouts', 'wc-partner-program' ),
					'item_id'     => 'payout-' . $p->id,
					'data'        => array(
						array( 'name' => 'Date', 'value' => (string) $p->paid_at ),
						array( 'name' => 'Amount', 'value' => $p->amount . ' ' . $p->currency ),
						array( 'name' => 'Reference', 'value' => (string) $p->reference ),
					),
				);
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Removes bank/IC/TIN and application details. Commission and payout amounts are kept
	 * (financial records the store must retain), but no longer tied to identifiable details.
	 */
	public function erase( string $email, int $page = 1 ): array {
		$user    = get_user_by( 'email', $email );
		$repo    = new PartnerRepository();
		$partner = $user ? $repo->find_by_user( $user->ID ) : null;
		$removed = false;
		$kept    = false;
		$msgs    = array();
		if ( $partner ) {
			$repo->update(
				$partner->id,
				array(
					'payout_details' => null,
					'application'    => null,
					'note'           => null,
					'status'         => 'suspended',
				)
			);
			delete_user_meta( $user->ID, \WCPP\Commission\FraudCheck::META_IPS );
			AuditLog::record( 'partner', $partner->id, 'privacy_erase' );
			$removed = true;
			$kept    = true;
			$msgs[]  = __( 'Partner bank, ID and application details were removed. Commission and payout amounts were kept for accounting and tax records.', 'wc-partner-program' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $kept,
			'messages'       => $msgs,
			'done'           => true,
		);
	}

	public function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Partner Program', 'wc-partner-program' ),
			wp_kses_post(
				wpautop(
					__(
						"When you visit through a partner's link we set a cookie (wcpp_ref) for up to 30 days so the partner can be credited for your order. Partners only see a masked version of your name and email.\n\nIf you join the Partner Program we collect your phone number, bank account, IC/passport number and income tax number to pay commissions and to issue yearly commission statements (e.g. CP58). Bank and ID details are stored encrypted.",
						'wc-partner-program'
					)
				)
			)
		);
	}
}
