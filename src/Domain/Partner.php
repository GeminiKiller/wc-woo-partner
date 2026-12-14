<?php
namespace WCPP\Domain;

use WCPP\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class Partner {

	public const PENDING   = 'pending';
	public const ACTIVE    = 'active';
	public const SUSPENDED = 'suspended';
	public const REJECTED  = 'rejected';

	public int $id;
	public int $user_id;
	public ?int $parent_id;
	public string $code;
	public string $status;
	public ?float $rate_direct;
	public ?float $rate_override;
	public string $join_method;
	public ?string $application;
	public ?string $payout_details;
	public ?string $note;
	public string $created_at;
	public ?string $approved_at;

	public static function from_row( object $row ): self {
		$p                 = new self();
		$p->id             = (int) $row->id;
		$p->user_id        = (int) $row->user_id;
		$p->parent_id      = null !== $row->parent_id ? (int) $row->parent_id : null;
		$p->code           = (string) $row->code;
		$p->status         = (string) $row->status;
		$p->rate_direct    = null !== $row->rate_direct ? (float) $row->rate_direct : null;
		$p->rate_override  = null !== $row->rate_override ? (float) $row->rate_override : null;
		$p->join_method    = (string) $row->join_method;
		$p->application    = $row->application;
		$p->payout_details = $row->payout_details;
		$p->note           = $row->note;
		$p->created_at     = (string) $row->created_at;
		$p->approved_at    = $row->approved_at;
		return $p;
	}

	public static function statuses(): array {
		return array(
			self::PENDING   => __( 'Pending', 'wc-partner-program' ),
			self::ACTIVE    => __( 'Active', 'wc-partner-program' ),
			self::SUSPENDED => __( 'Suspended', 'wc-partner-program' ),
			self::REJECTED  => __( 'Rejected', 'wc-partner-program' ),
		);
	}

	public function is_active(): bool {
		return self::ACTIVE === $this->status;
	}

	public function user(): ?\WP_User {
		$u = get_userdata( $this->user_id );
		return $u ?: null;
	}

	public function display_name(): string {
		$u = $this->user();
		if ( ! $u ) {
			return '#' . $this->id;
		}
		$name = trim( $u->first_name . ' ' . $u->last_name );
		return $name ?: $u->display_name;
	}

	public function email(): string {
		$u = $this->user();
		return $u ? $u->user_email : '';
	}

	public function payout(): array {
		return Crypto::decrypt_array( $this->payout_details );
	}

	public function application_data(): array {
		$d = $this->application ? json_decode( $this->application, true ) : null;
		return is_array( $d ) ? $d : array();
	}

	public function referral_url( string $base = '' ): string {
		$base = $base ?: home_url( '/' );
		return add_query_arg( 'ref', $this->code, $base );
	}

	public function invite_url(): string {
		return add_query_arg( 'join', $this->code, home_url( '/' ) );
	}
}
