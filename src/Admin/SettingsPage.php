<?php
namespace WCPP\Admin;

use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce → Settings → Partners.
 */
final class SettingsPage extends \WC_Settings_Page {

	public function __construct() {
		$this->id    = 'wcpp';
		$this->label = __( 'Partners', 'wc-partner-program' );
		parent::__construct();
	}

	protected function get_settings_for_default_section() {
		$o       = Settings::OPTION;
		$d       = Settings::defaults();
		$pages   = array( '' => __( '— None —', 'wc-partner-program' ) );
		foreach ( get_pages() as $page ) {
			$pages[ $page->ID ] = $page->post_title;
		}
		$statuses = array();
		foreach ( wc_get_order_statuses() as $k => $label ) {
			$statuses[ preg_replace( '/^wc-/', '', $k ) ] = $label;
		}

		return array(
			array(
				'title' => __( 'Commission rates', 'wc-partner-program' ),
				'type'  => 'title',
				'desc'  => __( 'Store-wide defaults. You can set different rates for a single partner on their profile.', 'wc-partner-program' ),
				'id'    => 'wcpp_rates',
			),
			array(
				'title'             => __( 'Direct commission (%)', 'wc-partner-program' ),
				'desc'              => __( 'Paid to the partner who referred the order.', 'wc-partner-program' ),
				'id'                => "{$o}[rate_direct]",
				'type'              => 'number',
				'default'           => $d['rate_direct'],
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0', 'max' => '100' ),
				'css'               => 'width:100px',
			),
			array(
				'title'             => __( 'Team commission (%)', 'wc-partner-program' ),
				'desc'              => __( 'Paid to the upline on sales referred by their recruits and on their recruits\' own purchases.', 'wc-partner-program' ),
				'id'                => "{$o}[rate_override]",
				'type'              => 'number',
				'default'           => $d['rate_override'],
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0', 'max' => '100' ),
				'css'               => 'width:100px',
			),
			array(
				'title'   => __( 'Recruit purchases', 'wc-partner-program' ),
				'desc'    => __( 'Upline earns team commission when a recruit buys for themselves (the recruit earns nothing on their own order).', 'wc-partner-program' ),
				'id'      => "{$o}[own_purchase_override]",
				'type'    => 'checkbox',
				'default' => $d['own_purchase_override'],
			),
			array(
				'title'         => __( 'Commission is calculated on', 'wc-partner-program' ),
				'desc'          => __( 'Exclude tax', 'wc-partner-program' ),
				'id'            => "{$o}[exclude_tax]",
				'type'          => 'checkbox',
				'default'       => $d['exclude_tax'],
				'checkboxgroup' => 'start',
				'desc_tip'      => __( 'Product line totals after discounts are always included.', 'wc-partner-program' ),
			),
			array(
				'desc'          => __( 'Exclude shipping', 'wc-partner-program' ),
				'id'            => "{$o}[exclude_shipping]",
				'type'          => 'checkbox',
				'default'       => $d['exclude_shipping'],
				'checkboxgroup' => '',
			),
			array(
				'desc'          => __( 'Exclude fees', 'wc-partner-program' ),
				'id'            => "{$o}[exclude_fees]",
				'type'          => 'checkbox',
				'default'       => $d['exclude_fees'],
				'checkboxgroup' => 'end',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcpp_rates',
			),

			array(
				'title' => __( 'Approval and payouts', 'wc-partner-program' ),
				'type'  => 'title',
				'id'    => 'wcpp_payouts',
			),
			array(
				'title'   => __( 'Order statuses that count as paid', 'wc-partner-program' ),
				'id'      => "{$o}[paid_statuses]",
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'options' => $statuses,
				'default' => $d['paid_statuses'],
			),
			array(
				'title'             => __( 'Hold period (days)', 'wc-partner-program' ),
				'desc'              => __( 'Commissions stay pending this long before they are approved. Match your refund period.', 'wc-partner-program' ),
				'id'                => "{$o}[hold_days]",
				'type'              => 'number',
				'default'           => $d['hold_days'],
				'custom_attributes' => array( 'step' => '1', 'min' => '0' ),
				'css'               => 'width:100px',
			),
			array(
				'title'             => __( 'Minimum payout', 'wc-partner-program' ),
				'desc'              => get_woocommerce_currency_symbol(),
				'id'                => "{$o}[payout_min]",
				'type'              => 'number',
				'default'           => $d['payout_min'],
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0' ),
				'css'               => 'width:100px',
			),
			array(
				'title'   => __( 'Possible self-referrals', 'wc-partner-program' ),
				'desc'    => __( 'Hold flagged commissions until I review them', 'wc-partner-program' ),
				'desc_tip' => __( 'A referred order is flagged when it has the same email, phone number, address or internet connection (IP) as the partner or their upline. Flagged commissions stay pending until you mark them reviewed or approve them. Untick to only show the flag.', 'wc-partner-program' ),
				'id'      => "{$o}[fraud_hold]",
				'type'    => 'checkbox',
				'default' => $d['fraud_hold'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcpp_payouts',
			),

			array(
				'title' => __( 'Tracking', 'wc-partner-program' ),
				'type'  => 'title',
				'id'    => 'wcpp_tracking',
			),
			array(
				'title'             => __( 'Referral cookie (days)', 'wc-partner-program' ),
				'id'                => "{$o}[cookie_days]",
				'type'              => 'number',
				'default'           => $d['cookie_days'],
				'custom_attributes' => array( 'step' => '1', 'min' => '1' ),
				'css'               => 'width:100px',
			),
			array(
				'title'   => __( 'When two partners\' links are clicked', 'wc-partner-program' ),
				'id'      => "{$o}[attribution_model]",
				'type'    => 'select',
				'options' => array(
					'last_click'  => __( 'Last click wins', 'wc-partner-program' ),
					'first_click' => __( 'First click wins', 'wc-partner-program' ),
				),
				'default' => $d['attribution_model'],
			),
			array(
				'title'   => __( 'Lifetime customers', 'wc-partner-program' ),
				'desc'    => __( 'A referred customer stays linked to the partner who first referred them; their future orders earn that partner commission.', 'wc-partner-program' ),
				'id'      => "{$o}[lifetime_links]",
				'type'    => 'checkbox',
				'default' => $d['lifetime_links'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcpp_tracking',
			),

			array(
				'title' => __( 'Joining', 'wc-partner-program' ),
				'type'  => 'title',
				'id'    => 'wcpp_joining',
			),
			array(
				'title'   => __( 'Invite links', 'wc-partner-program' ),
				'desc'    => __( 'Approve people who join through a partner\'s invite link automatically', 'wc-partner-program' ),
				'id'      => "{$o}[invite_auto_approve]",
				'type'    => 'checkbox',
				'default' => $d['invite_auto_approve'],
			),
			array(
				'title'   => __( 'Open applications', 'wc-partner-program' ),
				'desc'    => __( 'Let customers without an invite apply (applications wait for your approval). Untick for invite-only.', 'wc-partner-program' ),
				'id'      => "{$o}[open_applications]",
				'type'    => 'checkbox',
				'default' => $d['open_applications'],
			),
			array(
				'title'   => __( 'Partner terms page', 'wc-partner-program' ),
				'id'      => "{$o}[terms_page_id]",
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'options' => $pages,
				'default' => '',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcpp_joining',
			),

			array(
				'title' => __( 'Data', 'wc-partner-program' ),
				'type'  => 'title',
				'id'    => 'wcpp_data',
			),
			array(
				'title'   => __( 'Delete data on uninstall', 'wc-partner-program' ),
				'desc'    => __( 'Remove all partners, commissions and payouts when the plugin is deleted. Cannot be undone.', 'wc-partner-program' ),
				'id'      => "{$o}[delete_data_on_uninstall]",
				'type'    => 'checkbox',
				'default' => $d['delete_data_on_uninstall'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'wcpp_data',
			),
		);
	}
}
