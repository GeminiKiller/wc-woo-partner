<?php
namespace WCPP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Malaysian banks for payout details. Filterable for other countries later.
 */
final class Banks {

	public static function all(): array {
		$banks = array(
			'AFFIN'   => 'Affin Bank',
			'AGRO'    => 'Agrobank',
			'ALLIANCE'=> 'Alliance Bank',
			'AMBANK'  => 'AmBank',
			'BIMB'    => 'Bank Islam',
			'BKRM'    => 'Bank Rakyat',
			'BMMB'    => 'Bank Muamalat',
			'BSN'     => 'BSN',
			'CIMB'    => 'CIMB Bank',
			'HLB'     => 'Hong Leong Bank',
			'HSBC'    => 'HSBC Bank Malaysia',
			'MBB'     => 'Maybank',
			'OCBC'    => 'OCBC Bank Malaysia',
			'PBB'     => 'Public Bank',
			'RHB'     => 'RHB Bank',
			'SCB'     => 'Standard Chartered Malaysia',
			'UOB'     => 'UOB Malaysia',
			'GXB'     => 'GXBank',
			'BOOST'   => 'Boost Bank',
			'AEON'    => 'AEON Bank',
		);
		return apply_filters( 'wcpp_banks', $banks );
	}

	public static function label( string $code ): string {
		return self::all()[ $code ] ?? $code;
	}
}
