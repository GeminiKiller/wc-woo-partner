<?php
namespace WCPP\Frontend;

use WCPP\Domain\PartnerRepository;
use WCPP\Emails\Mailer;
use WCPP\Partners\Invitations;
use WCPP\Partners\PartnerService;
use WCPP\Settings;
use WCPP\Support\Banks;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end form handlers: apply, join (invite), payout details, send invite.
 */
final class Forms {

	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ), 5 );
	}

	public static function nonce_field( string $action ): void {
		wp_nonce_field( 'wcpp_' . $action, '_wcpp_nonce' );
		echo '<input type="hidden" name="wcpp_action" value="' . esc_attr( $action ) . '" />';
	}

	public function handle(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['wcpp_action'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['wcpp_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce  = isset( $_POST['_wcpp_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wcpp_nonce'] ) ) : '';
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'wcpp_' . $action ) ) {
			wc_add_notice( __( 'Your session expired. Please try again.', 'wc-partner-program' ), 'error' );
			return;
		}

		$redirect = wp_get_referer() ?: wc_get_account_endpoint_url( MyAccount::ENDPOINT );
		switch ( $action ) {
			case 'apply':
				$this->apply();
				break;
			case 'join':
				$this->join();
				break;
			case 'payout_details':
				$this->payout_details();
				break;
			case 'invite':
				$this->invite();
				break;
			default:
				return;
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle().

	private function apply(): void {
		if ( empty( $_POST['wcpp_consent'] ) ) {
			wc_add_notice( __( 'Please accept the Partner Terms.', 'wc-partner-program' ), 'error' );
			return;
		}
		if ( Invitations::inviter() ) {
			$this->join();
			return;
		}
		if ( ! Settings::bool( 'open_applications' ) ) {
			wc_add_notice( __( 'The Partner Program is by invitation only.', 'wc-partner-program' ), 'error' );
			return;
		}
		$application = array(
			'phone'      => sanitize_text_field( wp_unslash( $_POST['wcpp_phone'] ?? '' ) ),
			'website'    => esc_url_raw( wp_unslash( $_POST['wcpp_website'] ?? '' ) ),
			'promotion'  => sanitize_textarea_field( wp_unslash( $_POST['wcpp_promotion'] ?? '' ) ),
			'consent_at' => gmdate( 'c' ),
		);
		if ( '' === $application['phone'] || '' === $application['promotion'] ) {
			wc_add_notice( __( 'Please fill in your phone number and how you will promote us.', 'wc-partner-program' ), 'error' );
			return;
		}
		$result = ( new PartnerService() )->create( get_current_user_id(), array( 'application' => $application ) );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
			return;
		}
		wc_add_notice( __( 'Thanks! Your application has been submitted. We will email you once it is reviewed.', 'wc-partner-program' ) );
	}

	private function join(): void {
		if ( empty( $_POST['wcpp_consent'] ) ) {
			wc_add_notice( __( 'Please accept the Partner Terms.', 'wc-partner-program' ), 'error' );
			return;
		}
		$inviter = Invitations::inviter();
		if ( ! $inviter ) {
			wc_add_notice( __( 'This invitation is no longer valid.', 'wc-partner-program' ), 'error' );
			return;
		}
		$result = Invitations::join_under( get_current_user_id(), $inviter );
		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
			return;
		}
		wc_add_notice(
			$result->is_active()
				? __( 'Welcome to the Partner Program!', 'wc-partner-program' )
				: __( 'Thanks! Your application has been submitted for review.', 'wc-partner-program' )
		);
	}

	private function payout_details(): void {
		$partner = ( new PartnerRepository() )->find_by_user( get_current_user_id() );
		if ( ! $partner ) {
			return;
		}
		$data = array(
			'bank'      => sanitize_text_field( wp_unslash( $_POST['wcpp_bank'] ?? '' ) ),
			'acct_no'   => sanitize_text_field( wp_unslash( $_POST['wcpp_acct_no'] ?? '' ) ),
			'acct_name' => sanitize_text_field( wp_unslash( $_POST['wcpp_acct_name'] ?? '' ) ),
			'ic'        => sanitize_text_field( wp_unslash( $_POST['wcpp_ic'] ?? '' ) ),
			'tin'       => sanitize_text_field( wp_unslash( $_POST['wcpp_tin'] ?? '' ) ),
		);
		$existing = $partner->payout();
		// Masked fields left untouched keep their stored value.
		foreach ( array( 'acct_no', 'ic', 'tin' ) as $k ) {
			if ( false !== strpos( $data[ $k ], '•' ) ) {
				$data[ $k ] = $existing[ $k ] ?? '';
			}
		}
		$errors = array();
		if ( ! array_key_exists( $data['bank'], Banks::all() ) ) {
			$errors[] = __( 'Please choose your bank.', 'wc-partner-program' );
		}
		if ( ! preg_match( '/^[0-9]{6,20}$/', preg_replace( '/[\s-]/', '', $data['acct_no'] ) ) ) {
			$errors[] = __( 'Please enter a valid account number (digits only).', 'wc-partner-program' );
		}
		if ( strlen( $data['acct_name'] ) < 3 ) {
			$errors[] = __( 'Please enter the account holder name as shown by the bank.', 'wc-partner-program' );
		}
		if ( '' !== $data['ic'] && ! preg_match( '/^([0-9]{12}|[A-Za-z0-9]{6,20})$/', preg_replace( '/[\s-]/', '', $data['ic'] ) ) ) {
			$errors[] = __( 'Please enter a valid IC (12 digits) or passport number.', 'wc-partner-program' );
		}
		if ( $errors ) {
			foreach ( $errors as $e ) {
				wc_add_notice( $e, 'error' );
			}
			return;
		}
		( new PartnerService() )->save_payout_details( $partner, $data );
		wc_add_notice( __( 'Payout details saved.', 'wc-partner-program' ) );
	}

	private function invite(): void {
		$partner = ( new PartnerRepository() )->find_by_user( get_current_user_id() );
		if ( ! $partner || ! $partner->is_active() ) {
			return;
		}
		$email = sanitize_email( wp_unslash( $_POST['wcpp_invite_email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			wc_add_notice( __( 'Please enter a valid email address.', 'wc-partner-program' ), 'error' );
			return;
		}
		// Simple rate limit: 20 invites per partner per day.
		$key   = 'wcpp_invites_' . $partner->id . '_' . gmdate( 'Ymd' );
		$count = (int) get_transient( $key );
		if ( $count >= 20 ) {
			wc_add_notice( __( 'You have reached today\'s invite limit. Please try again tomorrow.', 'wc-partner-program' ), 'error' );
			return;
		}
		set_transient( $key, $count + 1, DAY_IN_SECONDS );
		$message = sanitize_textarea_field( wp_unslash( $_POST['wcpp_invite_message'] ?? '' ) );
		Mailer::send( 'partner_invite', $partner, $email, mb_substr( $message, 0, 500 ) );
		/* translators: %s: email */
		wc_add_notice( sprintf( __( 'Invitation sent to %s.', 'wc-partner-program' ), $email ) );
	}

	// phpcs:enable
}
