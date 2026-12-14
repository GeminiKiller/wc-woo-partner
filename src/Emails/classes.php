<?php
/**
 * WooCommerce email classes for the Partner Program.
 * Loaded only inside the woocommerce_email_classes filter (WC_Email is available then).
 *
 * @package WCPP
 */

use WCPP\Domain\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour: one generic template that renders a heading, paragraphs and an optional button.
 */
abstract class WCPP_Email_Base extends WC_Email {

	/** @var array{lines: string[], button: ?array} */
	protected array $body = array(
		'lines'  => array(),
		'button' => null,
	);

	public function __construct() {
		$this->template_base  = WCPP_DIR . 'templates/';
		$this->template_html  = 'emails/wcpp-generic.php';
		$this->template_plain = 'emails/plain/wcpp-generic.php';
		$this->placeholders   = array_merge(
			array(
				'{partner_name}' => '',
				'{partner_code}' => '',
			),
			$this->placeholders
		);
		parent::__construct();
	}

	protected function set_partner( Partner $partner ): void {
		$this->object                          = $partner;
		$this->placeholders['{partner_name}'] = $partner->display_name();
		$this->placeholders['{partner_code}'] = $partner->code;
	}

	protected function dashboard_url(): string {
		return wc_get_account_endpoint_url( 'partner' );
	}

	protected function deliver(): bool {
		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return false;
		}
		$this->setup_locale();
		$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return (bool) $sent;
	}

	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'email_heading' => $this->get_heading(),
				'lines'         => $this->body['lines'],
				'button'        => $this->body['button'],
				'additional'    => $this->get_additional_content(),
				'email'         => $this,
				'sent_to_admin' => ! $this->is_customer_email(),
				'plain_text'    => false,
			),
			'wc-partner-program/',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'email_heading' => $this->get_heading(),
				'lines'         => $this->body['lines'],
				'button'        => $this->body['button'],
				'additional'    => $this->get_additional_content(),
				'email'         => $this,
				'sent_to_admin' => ! $this->is_customer_email(),
				'plain_text'    => true,
			),
			'wc-partner-program/',
			$this->template_base
		);
	}

	public function get_default_additional_content() {
		return '';
	}
}

class WCPP_Email_Application_Received extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_application_received';
		$this->customer_email = true;
		$this->title          = __( 'Partner: application received', 'wc-partner-program' );
		$this->description    = __( 'Sent to an applicant after they apply to become a partner.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] We received your partner application', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'Application received', 'wc-partner-program' );
	}
	public function trigger( $partner ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			/* translators: %s: name */
			'lines'  => array( sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ), __( 'Thanks for applying to our Partner Program. We will review your application and let you know by email.', 'wc-partner-program' ) ),
			'button' => null,
		);
		return $this->deliver();
	}
}

class WCPP_Email_Admin_New_Application extends WCPP_Email_Base {
	public function __construct() {
		$this->id          = 'wcpp_admin_new_application';
		$this->title       = __( 'Partner: new application (admin)', 'wc-partner-program' );
		$this->description = __( 'Sent to the admin when someone applies to become a partner.', 'wc-partner-program' );
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'woocommerce' ),
					'type'        => 'text',
					'placeholder' => get_option( 'admin_email' ),
					'default'     => '',
				),
			),
			$this->form_fields
		);
	}
	public function get_default_subject() {
		return __( '[{site_title}] New partner application: {partner_name}', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'New partner application', 'wc-partner-program' );
	}
	public function trigger( $partner ) {
		$this->set_partner( $partner );
		$lines = array(
			/* translators: 1: name, 2: email */
			sprintf( __( '%1$s (%2$s) has applied to become a partner.', 'wc-partner-program' ), esc_html( $partner->display_name() ), esc_html( $partner->email() ) ),
		);
		foreach ( $partner->application_data() as $k => $v ) {
			if ( is_scalar( $v ) && '' !== (string) $v ) {
				$lines[] = '<strong>' . esc_html( ucwords( str_replace( '_', ' ', (string) $k ) ) ) . ':</strong> ' . esc_html( (string) $v );
			}
		}
		$this->body = array(
			'lines'  => $lines,
			'button' => array( admin_url( 'admin.php?page=wcpp&tab=partners&action=edit&id=' . $partner->id ), __( 'Review application', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_Application_Approved extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_application_approved';
		$this->customer_email = true;
		$this->title          = __( 'Partner: approved / welcome', 'wc-partner-program' );
		$this->description    = __( 'Sent when a partner is approved (or joins through an invite link).', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] Welcome to our Partner Program', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'You are now a partner', 'wc-partner-program' );
	}
	public function trigger( $partner ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			'lines'  => array(
				/* translators: %s: name */
				sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ),
				__( 'Your partner account is active. Share your link and earn commission on every sale it brings in.', 'wc-partner-program' ),
				/* translators: %s: referral link */
				sprintf( __( 'Your referral link: %s', 'wc-partner-program' ), '<a href="' . esc_url( $partner->referral_url() ) . '">' . esc_html( $partner->referral_url() ) . '</a>' ),
			),
			'button' => array( $this->dashboard_url(), __( 'Open partner dashboard', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_Application_Rejected extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_application_rejected';
		$this->customer_email = true;
		$this->title          = __( 'Partner: application declined', 'wc-partner-program' );
		$this->description    = __( 'Sent when a partner application is declined.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] Your partner application', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'About your application', 'wc-partner-program' );
	}
	public function trigger( $partner ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			/* translators: %s: name */
			'lines'  => array( sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ), __( 'Thank you for your interest. Unfortunately we cannot approve your partner application at this time.', 'wc-partner-program' ) ),
			'button' => null,
		);
		return $this->deliver();
	}
}

class WCPP_Email_New_Referral_Sale extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_new_referral_sale';
		$this->customer_email = true;
		$this->title          = __( 'Partner: new referral sale', 'wc-partner-program' );
		$this->description    = __( 'Sent to a partner when an order they referred is paid.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] You earned a commission', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'New referral sale', 'wc-partner-program' );
	}
	public function trigger( $partner, $order = null, $amount = 0 ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			'lines'  => array(
				/* translators: %s: name */
				sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ),
				/* translators: 1: order number, 2: commission amount */
				sprintf( __( 'Order #%1$s came through your link. Commission pending: %2$s.', 'wc-partner-program' ), $order ? esc_html( $order->get_order_number() ) : '', wp_strip_all_tags( wc_price( (float) $amount, array( 'currency' => $order ? $order->get_currency() : '' ) ) ) ),
				__( 'Commissions are approved after the refund period ends.', 'wc-partner-program' ),
			),
			'button' => array( add_query_arg( 'tab', 'commissions', $this->dashboard_url() ), __( 'View commissions', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_New_Downline extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_new_downline';
		$this->customer_email = true;
		$this->title          = __( 'Partner: new downline joined', 'wc-partner-program' );
		$this->description    = __( 'Sent to a partner when someone they invited becomes an active partner.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] A new partner joined your team', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'New team member', 'wc-partner-program' );
	}
	public function trigger( $partner, $child = null ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			'lines'  => array(
				/* translators: %s: name */
				sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ),
				/* translators: %s: recruit name */
				sprintf( __( '%s has joined the Partner Program through your invite. You will earn commission on their sales and purchases.', 'wc-partner-program' ), esc_html( $child ? \WCPP\Support\Mask::name( $child->display_name() ) : '' ) ),
			),
			'button' => array( add_query_arg( 'tab', 'downline', $this->dashboard_url() ), __( 'View my team', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_Commission_Approved extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_commission_approved';
		$this->customer_email = true;
		$this->title          = __( 'Partner: commissions approved', 'wc-partner-program' );
		$this->description    = __( 'Daily summary sent to a partner when commissions are approved for payout.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] Commissions approved', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'Commissions approved', 'wc-partner-program' );
	}
	public function trigger( $partner, $total = 0 ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			'lines'  => array(
				/* translators: %s: name */
				sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ),
				/* translators: %s: amount */
				sprintf( __( '%s in commissions has been approved and will be included in your next payout.', 'wc-partner-program' ), wp_strip_all_tags( wc_price( (float) $total ) ) ),
			),
			'button' => array( $this->dashboard_url(), __( 'Open partner dashboard', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_Partner_Invite extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_partner_invite';
		$this->customer_email = true;
		$this->title          = __( 'Partner: invitation', 'wc-partner-program' );
		$this->description    = __( 'Sent when a partner invites someone by email to join their team.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '{partner_name} invited you to join the {site_title} Partner Program', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( "You're invited", 'wc-partner-program' );
	}
	public function trigger( $partner, $to = '', $message = '' ) {
		$this->set_partner( $partner );
		$this->recipient = sanitize_email( $to );
		$lines           = array(
			/* translators: 1: partner name, 2: site name */
			sprintf( __( '%1$s has invited you to join the %2$s Partner Program and earn commission on sales you refer.', 'wc-partner-program' ), esc_html( $partner->display_name() ), esc_html( $this->get_blogname() ) ),
		);
		if ( $message ) {
			$lines[] = '<em>“' . esc_html( $message ) . '”</em>';
		}
		$this->body = array(
			'lines'  => $lines,
			'button' => array( $partner->invite_url(), __( 'Accept invitation', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}

class WCPP_Email_Payout_Sent extends WCPP_Email_Base {
	public function __construct() {
		$this->id             = 'wcpp_payout_sent';
		$this->customer_email = true;
		$this->title          = __( 'Partner: payout sent', 'wc-partner-program' );
		$this->description    = __( 'Sent to a partner when their commission payout is marked as paid.', 'wc-partner-program' );
		parent::__construct();
	}
	public function get_default_subject() {
		return __( '[{site_title}] Your commission payout has been sent', 'wc-partner-program' );
	}
	public function get_default_heading() {
		return __( 'Payout sent', 'wc-partner-program' );
	}
	public function trigger( $partner, $amount = 0, $reference = '' ) {
		$this->set_partner( $partner );
		$this->recipient = $partner->email();
		$this->body      = array(
			'lines'  => array(
				/* translators: %s: name */
				sprintf( __( 'Hi %s,', 'wc-partner-program' ), esc_html( $partner->display_name() ) ),
				/* translators: 1: amount, 2: reference */
				sprintf( __( 'We have transferred %1$s to your bank account (reference: %2$s). It may take 1–2 working days to appear.', 'wc-partner-program' ), wp_strip_all_tags( wc_price( (float) $amount ) ), esc_html( $reference ) ),
			),
			'button' => array( add_query_arg( 'tab', 'payouts', $this->dashboard_url() ), __( 'View payouts', 'wc-partner-program' ) ),
		);
		return $this->deliver();
	}
}
