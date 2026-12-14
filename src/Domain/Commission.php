<?php
namespace WCPP\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Commission status/type constants and labels. Rows are plain objects from the DB.
 */
final class Commission {

	public const PENDING  = 'pending';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';
	public const PAID     = 'paid';

	public const TYPE_DIRECT       = 'direct';
	public const TYPE_OVERRIDE     = 'override';
	public const TYPE_OWN_PURCHASE = 'own_purchase';
	public const TYPE_ADJUSTMENT   = 'adjustment';

	public static function statuses(): array {
		return array(
			self::PENDING  => __( 'Pending', 'wc-partner-program' ),
			self::APPROVED => __( 'Approved', 'wc-partner-program' ),
			self::PAID     => __( 'Paid', 'wc-partner-program' ),
			self::REJECTED => __( 'Rejected', 'wc-partner-program' ),
		);
	}

	public static function types(): array {
		return array(
			self::TYPE_DIRECT       => __( 'Direct sale', 'wc-partner-program' ),
			self::TYPE_OVERRIDE     => __( 'Downline sale', 'wc-partner-program' ),
			self::TYPE_OWN_PURCHASE => __( 'Downline purchase', 'wc-partner-program' ),
			self::TYPE_ADJUSTMENT   => __( 'Adjustment', 'wc-partner-program' ),
		);
	}

	public static function status_label( string $s ): string {
		return self::statuses()[ $s ] ?? $s;
	}

	public static function type_label( string $t ): string {
		return self::types()[ $t ] ?? $t;
	}
}
