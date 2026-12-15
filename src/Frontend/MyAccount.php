<?php
namespace WCPP\Frontend;

use WCPP\Domain\CommissionRepository;
use WCPP\Domain\CustomerLinkRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\PayoutRepository;
use WCPP\Partners\Invitations;
use WCPP\Reports\ReportQuery;
use WCPP\Settings;
use WCPP\Support\Materials;
use WCPP\Support\Template;

defined( 'ABSPATH' ) || exit;

/**
 * My Account → Partner endpoint with sub-tabs.
 */
final class MyAccount {

	public const ENDPOINT = 'partner';

	public function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu_item' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		( new Forms() )->register();
	}

	public static function add_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public function menu_item( array $items ): array {
		$label = __( 'Partner Program', 'wc-partner-program' );
		$out   = array();
		foreach ( $items as $key => $value ) {
			if ( 'customer-logout' === $key ) {
				$out[ self::ENDPOINT ] = $label;
			}
			$out[ $key ] = $value;
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = $label;
		}
		return $out;
	}

	public function title(): string {
		return __( 'Partner Program', 'wc-partner-program' );
	}

	public function assets(): void {
		if ( ! is_account_page() && ! self::page_has_shortcode() ) {
			return;
		}
		wp_enqueue_style( 'wcpp-partner', WCPP_URL . 'assets/css/partner.css', array(), WCPP_VERSION );
		wp_enqueue_script( 'wcpp-partner', WCPP_URL . 'assets/js/partner.js', array(), WCPP_VERSION, true );
		wp_localize_script(
			'wcpp-partner',
			'wcppPartner',
			array( 'copied' => __( 'Copied!', 'wc-partner-program' ) )
		);
	}

	private static function page_has_shortcode(): bool {
		global $post;
		return $post instanceof \WP_Post && ( has_shortcode( $post->post_content, 'wcpp_dashboard' ) || has_shortcode( $post->post_content, 'wcpp_apply' ) );
	}

	public static function tabs(): array {
		return array(
			'dashboard'   => __( 'Dashboard', 'wc-partner-program' ),
			'links'       => __( 'Links & invite', 'wc-partner-program' ),
			'materials'   => __( 'Share kit', 'wc-partner-program' ),
			'customers'   => __( 'My customers', 'wc-partner-program' ),
			'downline'    => __( 'My team', 'wc-partner-program' ),
			'commissions' => __( 'Commissions', 'wc-partner-program' ),
			'payouts'     => __( 'Payouts', 'wc-partner-program' ),
		);
	}

	public static function tab_url( string $tab ): string {
		$base = is_account_page() ? wc_get_account_endpoint_url( self::ENDPOINT ) : get_permalink();
		return add_query_arg( 'tab', $tab, $base );
	}

	/** Renders the right view for the current user. Used by the endpoint and [wcpp_dashboard]. */
	public function render(): void {
		if ( ! is_user_logged_in() ) {
			Template::render( 'myaccount/logged-out.php', array( 'inviter' => Invitations::inviter() ) );
			return;
		}
		$partner = ( new PartnerRepository() )->find_by_user( get_current_user_id() );

		if ( ! $partner ) {
			$inviter = Invitations::inviter();
			Template::render(
				'myaccount/apply.php',
				array(
					'inviter'    => $inviter,
					'open'       => Settings::bool( 'open_applications' ),
					'user'       => wp_get_current_user(),
				)
			);
			return;
		}

		if ( Partner::PENDING === $partner->status ) {
			Template::render( 'myaccount/pending.php', array( 'partner' => $partner ) );
			return;
		}
		if ( ! $partner->is_active() ) {
			Template::render( 'myaccount/inactive.php', array( 'partner' => $partner ) );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		if ( ! array_key_exists( $tab, self::tabs() ) ) {
			$tab = 'dashboard';
		}

		Template::render(
			'myaccount/partner.php',
			array(
				'partner' => $partner,
				'tab'     => $tab,
				'tabs'    => self::tabs(),
				'data'    => $this->tab_data( $partner, $tab ),
			)
		);
	}

	private function tab_data( Partner $partner, string $tab ): array {
		$reports = new ReportQuery();
		switch ( $tab ) {
			case 'dashboard':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$days  = isset( $_GET['days'] ) ? max( 1, min( 365, absint( $_GET['days'] ) ) ) : 30;
				$to    = current_time( 'Y-m-d' );
				$from  = gmdate( 'Y-m-d', strtotime( $to ) - ( $days - 1 ) * DAY_IN_SECONDS );
				$users = new PartnerRepository();
				return array(
					'days'      => $days,
					'stats'     => $reports->partner_stats( $partner->id, $from, $to ),
					'totals'    => ( new CommissionRepository() )->totals_for_partner( $partner->id ),
					'team_size' => $users->count_children( $partner->id, Partner::ACTIVE ),
					'customers' => ( new CustomerLinkRepository() )->count_for_partner( $partner->id ),
					'upline'    => $partner->parent_id ? $users->find( $partner->parent_id ) : null,
				);
			case 'links':
				return array( 'products' => Materials::products_for( $partner ) );
			case 'materials':
				return array(
					'messages' => Materials::messages_for( $partner ),
					'banners'  => Materials::banners(),
				);
			case 'customers':
				return array( 'customers' => $this->customers( $partner ) );
			case 'downline':
				return array( 'rows' => $reports->downline( $partner->id ) );
			case 'commissions':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$page = isset( $_GET['pg'] ) ? max( 1, absint( $_GET['pg'] ) ) : 1;
				$res  = ( new CommissionRepository() )->search(
					array(
						'partner_id' => $partner->id,
						'per_page'   => 20,
						'page'       => $page,
					)
				);
				return $res + array(
					'page'  => $page,
					'pages' => (int) ceil( $res['total'] / 20 ),
				);
			case 'payouts':
				return array(
					'payout'  => $partner->payout(),
					'history' => ( new PayoutRepository() )->for_partner( $partner->id ),
					'totals'  => ( new CommissionRepository() )->totals_for_partner( $partner->id ),
					'min'     => Settings::float( 'payout_min' ),
				);
		}
		return array();
	}

	/** Linked customers with masked identity. */
	private function customers( Partner $partner ): array {
		$out = array();
		foreach ( ( new CustomerLinkRepository() )->for_partner( $partner->id ) as $row ) {
			$name  = '';
			$email = '';
			if ( $row->customer_user_id ) {
				$u = get_userdata( (int) $row->customer_user_id );
				if ( $u ) {
					$name  = trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name;
					$email = $u->user_email;
				}
			}
			if ( ! $email && $row->first_order_id ) {
				$o = wc_get_order( (int) $row->first_order_id );
				if ( $o ) {
					$name  = $o->get_formatted_billing_full_name();
					$email = $o->get_billing_email();
				}
			}
			$out[] = array(
				'name'    => \WCPP\Support\Mask::name( $name ),
				'email'   => \WCPP\Support\Mask::email( $email ),
				'since'   => $row->created_at,
				'orders'  => (int) $row->orders,
				'earned'  => (float) $row->earned,
			);
		}
		return $out;
	}
}
