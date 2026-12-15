<?php
namespace WCPP\Commission;

use WCPP\Domain\ClickRepository;
use WCPP\Domain\Commission;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\CustomerLinkRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\ReferralRepository;
use WCPP\Emails\Mailer;
use WCPP\Settings;
use WCPP\Support\Crypto;
use WCPP\Support\Time;
use WCPP\Tracking\Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the referral row and its commission rows (direct L0 + upline L1) for a paid order.
 */
final class CommissionCreator {

	private PartnerRepository $partners;
	private ReferralRepository $referrals;
	private CommissionRepository $commissions;
	private RateResolver $rates;
	private BaseCalculator $base;

	public function __construct() {
		$this->partners    = new PartnerRepository();
		$this->referrals   = new ReferralRepository();
		$this->commissions = new CommissionRepository();
		$this->rates       = new RateResolver();
		$this->base        = new BaseCalculator();
	}

	/**
	 * @return int[] created commission ids
	 */
	public function create_for_order( \WC_Order $order ): array {
		$attr = Attribution::stored( $order );
		if ( ! $attr || $this->referrals->find_by_order( $order->get_id() ) ) {
			return array();
		}

		$direct = $attr['partner_id'] ? $this->partners->find( $attr['partner_id'] ) : null;
		$buyer  = $attr['buyer_partner_id'] ? $this->partners->find( $attr['buyer_partner_id'] ) : null;

		// Who sits one level up: the direct partner's upline, or the buying partner's upline.
		$source = Attribution::METHOD_OWN === $attr['method'] ? $buyer : $direct;
		if ( ! $source ) {
			return array();
		}
		$upline = $source->parent_id ? $this->partners->find( $source->parent_id ) : null;
		if ( $upline && ! $upline->is_active() ) {
			$upline = null;
		}
		if ( Attribution::METHOD_OWN === $attr['method'] && ! $upline ) {
			return array();
		}
		if ( Attribution::METHOD_OWN !== $attr['method'] && ! $direct->is_active() ) {
			return array();
		}

		$email       = strtolower( (string) $order->get_billing_email() );
		$base        = $this->base->for_order( $order );
		$currency    = $order->get_currency();
		$referral_id = $this->referrals->insert(
			array(
				'order_id'            => $order->get_id(),
				'partner_id'          => $direct?->id,
				'buyer_partner_id'    => $buyer?->id,
				'customer_user_id'    => $order->get_customer_id() ?: null,
				'customer_email_hash' => $email ? Crypto::hash( $email ) : null,
				'method'              => $attr['method'],
				'order_total'         => (float) $order->get_total(),
				'base_amount'         => $base,
				'currency'            => $currency,
			)
		);
		if ( ! $referral_id ) {
			return array(); // already created by a concurrent request.
		}

		$flags         = ( new FraudCheck() )->check( $order, $direct, $upline, $attr['method'] );
		$approve_after = Time::plus_days( Settings::int( 'hold_days' ) );
		$ids           = array();
		$common        = array(
			'referral_id'   => $referral_id,
			'order_id'      => $order->get_id(),
			'base_amount'   => $base,
			'currency'      => $currency,
			'status'        => Commission::PENDING,
			'approve_after' => $approve_after,
			'flags'         => $flags ? implode( ',', $flags ) : null,
		);

		if ( Attribution::METHOD_OWN !== $attr['method'] ) {
			$calc   = $this->rates->for_order( $order, $direct, RateResolver::DIRECT, $this->base );
			$rate   = $calc['rate'];
			$amount = $calc['amount'];
			if ( $amount > 0 ) {
				$ids[] = $this->commissions->insert(
					$common + array(
						'partner_id'      => $direct->id,
						'level'           => 0,
						'type'            => Commission::TYPE_DIRECT,
						'rate'            => $rate,
						'original_amount' => $amount,
						'amount'          => $amount,
					)
				);
				Mailer::send( 'new_referral_sale', $direct, $order, $amount );
			}
		}

		if ( $upline ) {
			$calc   = $this->rates->for_order( $order, $upline, RateResolver::OVERRIDE, $this->base );
			$rate   = $calc['rate'];
			$amount = $calc['amount'];
			if ( $amount > 0 ) {
				$ids[] = $this->commissions->insert(
					$common + array(
						'partner_id'      => $upline->id,
						'level'           => 1,
						'type'            => Attribution::METHOD_OWN === $attr['method'] ? Commission::TYPE_OWN_PURCHASE : Commission::TYPE_OVERRIDE,
						'rate'            => $rate,
						'original_amount' => $amount,
						'amount'          => $amount,
					)
				);
			}
		}

		// Lifetime link: the first partner to bring a customer keeps them.
		if ( $direct && Settings::bool( 'lifetime_links' ) && Attribution::METHOD_LIFETIME !== $attr['method'] ) {
			( new CustomerLinkRepository() )->link( $direct->id, (int) $order->get_customer_id(), $email, $order->get_id() );
		}
		if ( $attr['click_id'] ) {
			( new ClickRepository() )->mark_converted( $attr['click_id'], $order->get_id() );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: partner code, 2: method, 3: number of commissions */
				__( 'Partner Program: credited to %1$s via %2$s (%3$d commission rows).', 'wc-partner-program' ),
				$direct ? $direct->code : ( $buyer ? $buyer->code . ' → upline' : '—' ),
				$attr['method'],
				count( $ids )
			)
		);

		if ( $flags && $ids ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: list of reasons */
					__( 'Partner Program: commission flagged for review (%s). It will not be approved until an admin reviews it under WooCommerce → Partners → Commissions.', 'wc-partner-program' ),
					implode( '; ', FraudCheck::describe( implode( ',', $flags ) ) )
				)
			);
			do_action( 'wcpp_commissions_flagged', $order, $ids, $flags );
		}

		do_action( 'wcpp_commissions_created', $order, $ids );
		return $ids;
	}
}
