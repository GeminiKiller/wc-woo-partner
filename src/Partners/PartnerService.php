<?php
namespace WCPP\Partners;

use WCPP\Domain\AuditLog;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Emails\Mailer;
use WCPP\Support\Crypto;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * Partner lifecycle: create (apply/invite/admin), approve, reject, suspend, upline and rate changes.
 */
final class PartnerService {

	public const CAP = 'wcpp_partner';

	private PartnerRepository $partners;

	public function __construct( ?PartnerRepository $partners = null ) {
		$this->partners = $partners ?? new PartnerRepository();
	}

	/**
	 * Creates a partner record for a user.
	 *
	 * @param array $args parent_id, join_method (application|invite|admin), status, application (array).
	 * @return Partner|\WP_Error
	 */
	public function create( int $user_id, array $args = array() ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'wcpp_no_user', __( 'User not found.', 'wc-partner-program' ) );
		}
		if ( $this->partners->find_by_user( $user_id ) ) {
			return new \WP_Error( 'wcpp_exists', __( 'This user is already a partner.', 'wc-partner-program' ) );
		}

		$parent_id = isset( $args['parent_id'] ) ? (int) $args['parent_id'] : 0;
		$parent    = $parent_id ? $this->partners->find( $parent_id ) : null;
		if ( $parent && ( $parent->user_id === $user_id || ! $parent->is_active() ) ) {
			$parent = null;
		}

		$id = $this->partners->insert(
			array(
				'user_id'     => $user_id,
				'parent_id'   => $parent ? $parent->id : null,
				'code'        => $this->generate_code( $user ),
				'status'      => Partner::PENDING,
				'join_method' => $args['join_method'] ?? 'application',
				'application' => ! empty( $args['application'] ) ? wp_json_encode( $args['application'] ) : null,
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'wcpp_db', __( 'Could not create partner.', 'wc-partner-program' ) );
		}
		AuditLog::record( 'partner', $id, 'created', null, array( 'parent_id' => $parent?->id, 'join_method' => $args['join_method'] ?? 'application' ) );

		$partner = $this->partners->find( $id );
		do_action( 'wcpp_partner_created', $partner );

		$status = $args['status'] ?? Partner::PENDING;
		if ( Partner::ACTIVE === $status ) {
			$this->approve( $partner );
		} else {
			Mailer::send( 'application_received', $partner );
			Mailer::send( 'admin_new_application', $partner );
		}
		return $this->partners->find( $id );
	}

	public function approve( Partner $partner, bool $notify = true ): void {
		$before     = $partner->status;
		$first_time = null === $partner->approved_at;
		$this->partners->update(
			$partner->id,
			array(
				'status'      => Partner::ACTIVE,
				'approved_at' => $partner->approved_at ?: Time::now(),
			)
		);
		$user = $partner->user();
		if ( $user ) {
			$user->add_cap( self::CAP );
		}
		AuditLog::record( 'partner', $partner->id, 'status', $before, Partner::ACTIVE );
		$partner = $this->partners->find( $partner->id );
		if ( $notify && Partner::ACTIVE !== $before ) {
			Mailer::send( 'application_approved', $partner );
		}

		// Tell the upline the first time this partner becomes active.
		if ( $first_time && $partner->parent_id ) {
			$parent = $this->partners->find( $partner->parent_id );
			if ( $parent && $parent->is_active() ) {
				Mailer::send( 'new_downline', $parent, $partner );
			}
		}
		do_action( 'wcpp_partner_approved', $partner );
	}

	public function set_status( Partner $partner, string $status ): void {
		if ( Partner::ACTIVE === $status ) {
			$this->approve( $partner );
			return;
		}
		if ( ! array_key_exists( $status, Partner::statuses() ) || $status === $partner->status ) {
			return;
		}
		$this->partners->update( $partner->id, array( 'status' => $status ) );
		$user = $partner->user();
		if ( $user ) {
			$user->remove_cap( self::CAP );
		}
		AuditLog::record( 'partner', $partner->id, 'status', $partner->status, $status );
		if ( Partner::REJECTED === $status && Partner::PENDING === $partner->status ) {
			Mailer::send( 'application_rejected', $this->partners->find( $partner->id ) );
		}
		do_action( 'wcpp_partner_status_changed', $partner, $status );
	}

	/** @return true|\WP_Error */
	public function set_upline( Partner $partner, ?int $parent_id ) {
		$parent_id = $parent_id ?: null;
		if ( $parent_id === $partner->parent_id ) {
			return true;
		}
		if ( $parent_id ) {
			if ( $parent_id === $partner->id ) {
				return new \WP_Error( 'wcpp_self', __( 'A partner cannot be their own upline.', 'wc-partner-program' ) );
			}
			if ( ! $this->partners->find( $parent_id ) ) {
				return new \WP_Error( 'wcpp_parent', __( 'Upline not found.', 'wc-partner-program' ) );
			}
		}
		$this->partners->update( $partner->id, array( 'parent_id' => $parent_id ) );
		AuditLog::record( 'partner', $partner->id, 'upline', $partner->parent_id, $parent_id );
		return true;
	}

	public function set_rates( Partner $partner, ?float $direct, ?float $override ): void {
		$data = array(
			'rate_direct'   => $direct,
			'rate_override' => $override,
		);
		$this->partners->update( $partner->id, $data );
		AuditLog::record(
			'partner',
			$partner->id,
			'rates',
			array(
				'rate_direct'   => $partner->rate_direct,
				'rate_override' => $partner->rate_override,
			),
			$data
		);
	}

	/** @return true|\WP_Error */
	public function set_code( Partner $partner, string $code ) {
		$code = $this->normalise_code( $code );
		if ( strlen( $code ) < 3 ) {
			return new \WP_Error( 'wcpp_code', __( 'Code must be at least 3 characters (a–z, 0–9, dash).', 'wc-partner-program' ) );
		}
		if ( $code !== $partner->code && $this->partners->code_exists( $code ) ) {
			return new \WP_Error( 'wcpp_code_taken', __( 'That code is already taken.', 'wc-partner-program' ) );
		}
		$this->partners->update( $partner->id, array( 'code' => $code ) );
		AuditLog::record( 'partner', $partner->id, 'code', $partner->code, $code );
		return true;
	}

	public function save_payout_details( Partner $partner, array $details ): void {
		$clean = array(
			'bank'      => sanitize_text_field( $details['bank'] ?? '' ),
			'acct_no'   => preg_replace( '/[^0-9]/', '', (string) ( $details['acct_no'] ?? '' ) ),
			'acct_name' => sanitize_text_field( $details['acct_name'] ?? '' ),
			'ic'        => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $details['ic'] ?? '' ) ) ),
			'tin'       => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $details['tin'] ?? '' ) ) ),
		);
		$this->partners->update( $partner->id, array( 'payout_details' => Crypto::encrypt_array( $clean ) ) );
		AuditLog::record( 'partner', $partner->id, 'payout_details_updated' );
	}

	public function normalise_code( string $code ): string {
		$code = strtolower( remove_accents( $code ) );
		$code = preg_replace( '/[^a-z0-9-]+/', '-', $code );
		return substr( trim( (string) $code, '-' ), 0, 32 );
	}

	private function generate_code( \WP_User $user ): string {
		$base = $this->normalise_code( $user->first_name ?: $user->user_login );
		if ( strlen( $base ) < 3 ) {
			$base = 'p' . $user->ID;
		}
		$base = substr( $base, 0, 20 );
		$code = $base;
		while ( $this->partners->code_exists( $code ) ) {
			$code = $base . '-' . strtolower( wp_generate_password( 4, false, false ) );
		}
		return $code;
	}
}
