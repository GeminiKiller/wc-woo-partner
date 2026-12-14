<?php
namespace WCPP\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one of our WC_Email classes by key, e.g. Mailer::send( 'application_approved', $partner ).
 */
final class Mailer {

	public static function map(): array {
		return array(
			'application_received'  => 'WCPP_Email_Application_Received',
			'admin_new_application' => 'WCPP_Email_Admin_New_Application',
			'application_approved'  => 'WCPP_Email_Application_Approved',
			'application_rejected'  => 'WCPP_Email_Application_Rejected',
			'new_referral_sale'     => 'WCPP_Email_New_Referral_Sale',
			'new_downline'          => 'WCPP_Email_New_Downline',
			'commission_approved'   => 'WCPP_Email_Commission_Approved',
			'partner_invite'        => 'WCPP_Email_Partner_Invite',
			'payout_sent'           => 'WCPP_Email_Payout_Sent',
		);
	}

	public static function send( string $key, ...$args ): bool {
		if ( ! function_exists( 'WC' ) || ! apply_filters( 'wcpp_send_email', true, $key, $args ) ) {
			return false;
		}
		$id     = self::map()[ $key ] ?? '';
		$emails = WC()->mailer()->get_emails();
		if ( ! $id || empty( $emails[ $id ] ) ) {
			return false;
		}
		return (bool) $emails[ $id ]->trigger( ...$args );
	}
}
