<?php
namespace WCPP\Admin;

use WCPP\Domain\AuditLog;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\CustomerLinkRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\PayoutRepository;
use WCPP\Reports\ReportQuery;
use WCPP\Settings;
use WCPP\Support\Banks;
use WCPP\Support\Crypto;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce → Partners admin screens.
 */
final class Menu {

	public const SLUG = 'wcpp';
	public const CAP  = 'manage_woocommerce';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	public function menu(): void {
		$pending = ( new PartnerRepository() )->count_by_status()[ Partner::PENDING ] ?? 0;
		$badge   = $pending ? ' <span class="awaiting-mod count-' . (int) $pending . '"><span class="pending-count">' . (int) $pending . '</span></span>' : '';
		add_submenu_page( 'woocommerce', __( 'Partners', 'wc-partner-program' ), __( 'Partners', 'wc-partner-program' ) . $badge, self::CAP, self::SLUG, array( $this, 'render' ) );
	}

	public function assets( string $hook ): void {
		$screen   = get_current_screen();
		$is_order = $screen && function_exists( 'wc_get_page_screen_id' ) && wc_get_page_screen_id( 'shop-order' ) === $screen->id;
		if ( $is_order ) {
			wp_enqueue_style( 'wcpp-admin', WCPP_URL . 'assets/css/admin.css', array(), WCPP_VERSION );
			return;
		}
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'wcpp-admin', WCPP_URL . 'assets/css/admin.css', array(), WCPP_VERSION );
		wp_enqueue_script( 'wcpp-admin', WCPP_URL . 'assets/js/admin.js', array(), WCPP_VERSION, true );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tab'] ) && 'materials' === $_GET['tab'] ) {
			wp_enqueue_media();
			wp_localize_script(
				'wcpp-admin',
				'wcppAdmin',
				array(
					'mediaTitle'  => __( 'Choose banners', 'wc-partner-program' ),
					'mediaButton' => __( 'Add to share kit', 'wc-partner-program' ),
					'remove'      => __( 'Remove', 'wc-partner-program' ),
				)
			);
		}
	}

	public function notices(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, self::SLUG ) ) {
			return;
		}
		if ( ! Crypto::has_dedicated_key() ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( __( '<strong>Partner Program:</strong> add <code>define( \'WCPP_ENCRYPTION_KEY\', \'a-long-random-string\' );</code> to <code>wp-config.php</code> to encrypt bank and IC details with a dedicated key. Set it <em>before</em> partners enter bank details, and never change it afterwards.', 'wc-partner-program' ) ) . '</p></div>';
		}
		if ( 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post( sprintf( /* translators: %s: settings URL */ __( '<strong>Partner Program:</strong> invite links need customers to be able to register on the My account page. Go to <a href="%s">WooCommerce → Settings → Accounts &amp; Privacy</a>, and under <em>Account creation → Allow customers to create an account</em> tick <strong>On "My account" page</strong>, then click Save changes.', 'wc-partner-program' ), esc_url( admin_url( 'admin.php?page=wc-settings&tab=account' ) ) ) ) . '</p></div>';
		}
		$flagged = ( new CommissionRepository() )->count_flagged();
		if ( $flagged ) {
			echo '<div class="notice notice-warning"><p>' . wp_kses_post(
				sprintf(
					/* translators: 1: count, 2: URL */
					_n( '<strong>Partner Program:</strong> %1$d commission looks like a possible self-referral and is waiting for your review. <a href="%2$s">Review it</a>.', '<strong>Partner Program:</strong> %1$d commissions look like possible self-referrals and are waiting for your review. <a href="%2$s">Review them</a>.', $flagged, 'wc-partner-program' ),
					$flagged,
					esc_url( self::url( array( 'tab' => 'commissions', 'flagged' => 1 ) ) )
				)
			) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['wcpp_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['wcpp_msg'] ) ) : '';
		if ( $msg ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type = isset( $_GET['wcpp_err'] ) ? 'error' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	public function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'wc-partner-program' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable
		$tabs = array(
			'overview'    => __( 'Overview', 'wc-partner-program' ),
			'partners'    => __( 'Partners', 'wc-partner-program' ),
			'commissions' => __( 'Commissions', 'wc-partner-program' ),
			'payouts'     => __( 'Payouts', 'wc-partner-program' ),
			'materials'   => __( 'Share kit', 'wc-partner-program' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		echo '<div class="wrap wcpp-admin">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Partner Program', 'wc-partner-program' ) . '</h1>';
		echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=wcpp' ) ) . '">' . esc_html__( 'Settings', 'wc-partner-program' ) . '</a>';
		echo '<hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( self::url( array( 'tab' => $key ) ) ), $key === $tab ? 'nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'partners':
				'edit' === $action ? $this->partner_edit() : ( 'new' === $action ? $this->partner_new() : $this->partners() );
				break;
			case 'commissions':
				$this->commissions();
				break;
			case 'payouts':
				$this->payouts();
				break;
			case 'materials':
				$this->materials();
				break;
			default:
				$this->overview();
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------- Overview */

	private function overview(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : current_time( 'Y-m-d' );
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : gmdate( 'Y-m-d', strtotime( $to ) - 29 * DAY_IN_SECONDS );
		// phpcs:enable
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $from > $to ) {
			$to   = current_time( 'Y-m-d' );
			$from = gmdate( 'Y-m-d', strtotime( $to ) - 29 * DAY_IN_SECONDS );
		}
		$q        = new ReportQuery();
		$kpi      = $q->overview( $from, $to );
		$daily    = $q->daily( $from, $to );
		$top      = $q->top_partners( $from, $to );
		$statuses = ( new PartnerRepository() )->count_by_status();
		$balances = ( new CommissionRepository() )->approved_balances();
		$due      = array_sum( array_map( static fn( $b ) => (float) $b->total, $balances ) );
		?>
		<form method="get" class="wcpp-range-form">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="tab" value="overview" />
			<label><?php esc_html_e( 'From', 'wc-partner-program' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $from ); ?>" /></label>
			<label><?php esc_html_e( 'To', 'wc-partner-program' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $to ); ?>" /></label>
			<button class="button"><?php esc_html_e( 'Apply', 'wc-partner-program' ); ?></button>
			<?php foreach ( array( 7, 30, 90, 365 ) as $d ) : ?>
				<a class="button-link" href="<?php echo esc_url( self::url( array( 'tab' => 'overview', 'from' => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - ( $d - 1 ) * DAY_IN_SECONDS ), 'to' => current_time( 'Y-m-d' ) ) ) ); ?>"><?php echo esc_html( $d ); ?>d</a>
			<?php endforeach; ?>
		</form>

		<div class="wcpp-kpis">
			<?php
			$tiles = array(
				__( 'Referred revenue', 'wc-partner-program' )   => wc_price( $kpi['revenue'] ),
				__( 'Referred orders', 'wc-partner-program' )    => number_format_i18n( $kpi['orders'] ),
				__( 'Link clicks', 'wc-partner-program' )        => number_format_i18n( $kpi['clicks'] ),
				__( 'Click → order rate', 'wc-partner-program' ) => $kpi['conversion'] . '%',
				__( 'Commission pending', 'wc-partner-program' ) => wc_price( $kpi['commissions']['pending'] ),
				__( 'Commission approved', 'wc-partner-program' ) => wc_price( $kpi['commissions']['approved'] ),
				__( 'Commission paid', 'wc-partner-program' )    => wc_price( $kpi['commissions']['paid'] ),
				__( 'New partners', 'wc-partner-program' )       => number_format_i18n( $kpi['new_partners'] ),
			);
			foreach ( $tiles as $label => $value ) {
				echo '<div class="wcpp-kpi"><span>' . esc_html( $label ) . '</span><strong>' . wp_kses_post( $value ) . '</strong></div>';
			}
			?>
		</div>

		<div class="wcpp-columns">
			<div class="wcpp-card wcpp-card--wide">
				<h2><?php esc_html_e( 'Referred revenue and commission per day', 'wc-partner-program' ); ?></h2>
				<?php echo $this->chart( $daily ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'At a glance', 'wc-partner-program' ); ?></h2>
				<ul class="wcpp-glance">
					<li><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'status' => 'active' ) ) ); ?>"><?php echo esc_html( number_format_i18n( $statuses['active'] ) ); ?></a> <?php esc_html_e( 'active partners', 'wc-partner-program' ); ?></li>
					<li><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'status' => 'pending' ) ) ); ?>"><?php echo esc_html( number_format_i18n( $statuses['pending'] ) ); ?></a> <?php esc_html_e( 'applications to review', 'wc-partner-program' ); ?></li>
					<li><a href="<?php echo esc_url( self::url( array( 'tab' => 'payouts' ) ) ); ?>"><?php echo wp_kses_post( wc_price( $due ) ); ?></a> <?php esc_html_e( 'approved and waiting for payout', 'wc-partner-program' ); ?></li>
					<li><a href="<?php echo esc_url( self::url( array( 'tab' => 'commissions', 'flagged' => 1 ) ) ); ?>"><?php echo esc_html( number_format_i18n( ( new CommissionRepository() )->count_flagged() ) ); ?></a> <?php esc_html_e( 'commissions flagged for review', 'wc-partner-program' ); ?></li>
				</ul>
			</div>
		</div>

		<div class="wcpp-card">
			<h2><?php esc_html_e( 'Top partners', 'wc-partner-program' ); ?></h2>
			<?php if ( ! $top ) : ?>
				<p><?php esc_html_e( 'No referred sales in this period.', 'wc-partner-program' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Referred orders', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Referred revenue', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Earned (all types)', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Team size', 'wc-partner-program' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $top as $row ) :
						$u = get_userdata( (int) $row->user_id );
						?>
						<tr>
							<td><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $row->id ) ) ); ?>"><?php echo esc_html( $u ? $u->display_name : '#' . $row->id ); ?></a> <code><?php echo esc_html( $row->code ); ?></code></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->orders ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $row->revenue ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $row->earned ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->downline ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Simple server-rendered SVG bar chart (no external libraries). */
	private function chart( array $daily ): string {
		$max = 0.0;
		foreach ( $daily as $d ) {
			$max = max( $max, $d['revenue'], $d['commission'] );
		}
		$n = count( $daily );
		if ( ! $n ) {
			return '';
		}
		$w      = 800;
		$h      = 220;
		$pad    = 24;
		$slot   = ( $w - $pad ) / $n;
		$bar    = max( 1, $slot * 0.38 );
		$scale  = $max > 0 ? ( $h - $pad ) / $max : 0;
		$svg    = '<svg class="wcpp-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__( 'Daily referred revenue and commission', 'wc-partner-program' ) . '">';
		$svg   .= '<line x1="' . $pad . '" y1="' . ( $h - $pad ) . '" x2="' . $w . '" y2="' . ( $h - $pad ) . '" class="axis"/>';
		$i      = 0;
		$labels = max( 1, (int) ceil( $n / 10 ) );
		foreach ( $daily as $date => $d ) {
			$x    = $pad + $i * $slot + ( $slot - 2 * $bar ) / 2;
			$rh   = $d['revenue'] * $scale;
			$ch   = $d['commission'] * $scale;
			$tip  = esc_attr( $date . ' · ' . wp_strip_all_tags( wc_price( $d['revenue'] ) ) . ' / ' . wp_strip_all_tags( wc_price( $d['commission'] ) ) );
			$svg .= sprintf( '<rect class="rev" x="%.1f" y="%.1f" width="%.1f" height="%.1f"><title>%s</title></rect>', $x, $h - $pad - $rh, $bar, $rh, $tip );
			$svg .= sprintf( '<rect class="com" x="%.1f" y="%.1f" width="%.1f" height="%.1f"><title>%s</title></rect>', $x + $bar, $h - $pad - $ch, $bar, $ch, $tip );
			if ( 0 === $i % $labels ) {
				$svg .= sprintf( '<text x="%.1f" y="%d">%s</text>', $x, $h - 6, esc_html( wp_date( 'j M', strtotime( $date . ' 12:00:00' ) ) ) );
			}
			++$i;
		}
		$svg .= '<text x="' . $pad . '" y="12" class="max">' . esc_html( wp_strip_all_tags( wc_price( $max ) ) ) . '</text>';
		$svg .= '</svg>';
		$svg .= '<p class="wcpp-legend"><span class="rev"></span>' . esc_html__( 'Referred revenue', 'wc-partner-program' ) . ' <span class="com"></span>' . esc_html__( 'Commission', 'wc-partner-program' ) . '</p>';
		return $svg;
	}

	/* ---------------------------------------------------------------- Partners */

	private function partners(): void {
		$table = new PartnersTable();
		$table->prepare_items();
		echo '<p><a class="button" href="' . esc_url( self::url( array( 'tab' => 'partners', 'action' => 'new' ) ) ) . '">' . esc_html__( 'Add partner', 'wc-partner-program' ) . '</a></p>';
		$table->views();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="tab" value="partners" />';
		$table->search_box( __( 'Search partners', 'wc-partner-program' ), 'wcpp-partner' );
		echo '</form>';
		echo '<form method="post">';
		wp_nonce_field( 'wcpp_bulk_partners', '_wcpp_bulk_nonce' );
		echo '<input type="hidden" name="wcpp_bulk" value="partners" />';
		$table->display();
		echo '</form>';
	}

	private function partner_new(): void {
		?>
		<h2><?php esc_html_e( 'Add partner', 'wc-partner-program' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'wcpp_partner_create' ); ?>
			<input type="hidden" name="action" value="wcpp_partner_create" />
			<table class="form-table">
				<tr>
					<th><label for="wcpp_user"><?php esc_html_e( 'Existing user (email or username)', 'wc-partner-program' ); ?></label></th>
					<td><input type="text" id="wcpp_user" name="user" class="regular-text" required /></td>
				</tr>
				<tr>
					<th><label for="wcpp_parent"><?php esc_html_e( 'Upline', 'wc-partner-program' ); ?></label></th>
					<td><?php $this->partner_select( 'parent_id', 0 ); ?></td>
				</tr>
			</table>
			<?php submit_button( __( 'Create active partner', 'wc-partner-program' ) ); ?>
		</form>
		<?php
	}

	private function partner_select( string $name, int $selected, int $exclude = 0 ): void {
		$options = ( new PartnerRepository() )->all_active_for_select();
		echo '<select name="' . esc_attr( $name ) . '" class="wc-enhanced-select" style="min-width:320px">';
		echo '<option value="0">' . esc_html__( '— None —', 'wc-partner-program' ) . '</option>';
		foreach ( $options as $id => $label ) {
			if ( $id === $exclude ) {
				continue;
			}
			echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $selected, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		// Keep a non-active current upline selectable.
		if ( $selected && ! isset( $options[ $selected ] ) ) {
			$p = ( new PartnerRepository() )->find( $selected );
			if ( $p ) {
				echo '<option value="' . esc_attr( (string) $p->id ) . '" selected>' . esc_html( $p->display_name() . ' (' . $p->code . ') — ' . $p->status ) . '</option>';
			}
		}
		echo '</select>';
	}

	private function partner_edit(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id      = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$repo    = new PartnerRepository();
		$partner = $repo->find( $id );
		if ( ! $partner ) {
			echo '<p>' . esc_html__( 'Partner not found.', 'wc-partner-program' ) . '</p>';
			return;
		}
		$user     = $partner->user();
		$parent   = $partner->parent_id ? $repo->find( $partner->parent_id ) : null;
		$totals   = ( new CommissionRepository() )->totals_for_partner( $partner->id );
		$stats    = ( new ReportQuery() )->partner_stats( $partner->id, '2000-01-01', current_time( 'Y-m-d' ) );
		$downline = ( new ReportQuery() )->downline( $partner->id );
		$payout   = $partner->payout();
		$app      = $partner->application_data();
		$recent   = ( new CommissionRepository() )->search( array( 'partner_id' => $partner->id, 'per_page' => 10 ) );
		$base     = self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $partner->id ) );
		?>
		<h2>
			<?php echo esc_html( $partner->display_name() ); ?>
			<span class="wcpp-badge wcpp-badge--<?php echo esc_attr( $partner->status ); ?>"><?php echo esc_html( Partner::statuses()[ $partner->status ] ?? $partner->status ); ?></span>
		</h2>
		<p>
			<?php if ( $user ) : ?>
				<a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->user_email ); ?></a> ·
			<?php endif; ?>
			<?php esc_html_e( 'Joined', 'wc-partner-program' ); ?> <?php echo esc_html( Time::local( $partner->created_at ) ); ?>
			(<?php echo esc_html( $partner->join_method ); ?>)
			· <a href="<?php echo esc_url( self::url( array( 'tab' => 'commissions', 'partner_id' => $partner->id ) ) ); ?>"><?php esc_html_e( 'All commissions', 'wc-partner-program' ); ?></a>
		</p>

		<div class="wcpp-kpis">
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Pending', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['pending'] ) ); ?></strong></div>
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Approved (unpaid)', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['approved'] ) ); ?></strong></div>
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Paid', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['paid'] ) ); ?></strong></div>
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Clicks (all time)', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['clicks'] ) ); ?></strong></div>
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Referred orders', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['orders'] ) ); ?></strong></div>
			<div class="wcpp-kpi"><span><?php esc_html_e( 'Linked customers', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( number_format_i18n( ( new CustomerLinkRepository() )->count_for_partner( $partner->id ) ) ); ?></strong></div>
		</div>

		<div class="wcpp-columns">
			<div class="wcpp-card wcpp-card--wide">
				<h2><?php esc_html_e( 'Settings', 'wc-partner-program' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'wcpp_partner_save_' . $partner->id ); ?>
					<input type="hidden" name="action" value="wcpp_partner_save" />
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $partner->id ); ?>" />
					<table class="form-table">
						<tr>
							<th><?php esc_html_e( 'Status', 'wc-partner-program' ); ?></th>
							<td><select name="status">
								<?php foreach ( Partner::statuses() as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $partner->status, $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></td>
						</tr>
						<tr>
							<th><label for="wcpp_code"><?php esc_html_e( 'Referral code', 'wc-partner-program' ); ?></label></th>
							<td><input type="text" id="wcpp_code" name="code" value="<?php echo esc_attr( $partner->code ); ?>" class="regular-text" />
							<p class="description"><?php echo esc_html( $partner->referral_url() ); ?></p></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Upline', 'wc-partner-program' ); ?></th>
							<td><?php $this->partner_select( 'parent_id', (int) $partner->parent_id, $partner->id ); ?>
							<p class="description"><?php esc_html_e( 'Changing the upline affects future orders only. Past commissions keep the upline at the time of the order.', 'wc-partner-program' ); ?></p></td>
						</tr>
						<tr>
							<th><label for="wcpp_rate_direct"><?php esc_html_e( 'Direct rate (%)', 'wc-partner-program' ); ?></label></th>
							<td><input type="number" step="0.01" min="0" max="100" id="wcpp_rate_direct" name="rate_direct" value="<?php echo esc_attr( null === $partner->rate_direct ? '' : (string) (float) $partner->rate_direct ); ?>" placeholder="<?php echo esc_attr( (string) Settings::float( 'rate_direct' ) ); ?>" class="small-text" />
							<span class="description"><?php esc_html_e( 'On sales this partner refers. Leave empty to use the store default. Products or categories with their own rate use that rate instead.', 'wc-partner-program' ); ?></span></td>
						</tr>
						<tr>
							<th><label for="wcpp_rate_override"><?php esc_html_e( 'Team rate (%)', 'wc-partner-program' ); ?></label></th>
							<td><input type="number" step="0.01" min="0" max="100" id="wcpp_rate_override" name="rate_override" value="<?php echo esc_attr( null === $partner->rate_override ? '' : (string) (float) $partner->rate_override ); ?>" placeholder="<?php echo esc_attr( (string) Settings::float( 'rate_override' ) ); ?>" class="small-text" />
							<span class="description"><?php esc_html_e( 'What this partner earns on their team\'s sales and purchases. Leave empty to use the store default.', 'wc-partner-program' ); ?></span></td>
						</tr>
						<tr>
							<th><label for="wcpp_note"><?php esc_html_e( 'Internal note', 'wc-partner-program' ); ?></label></th>
							<td><textarea id="wcpp_note" name="note" rows="3" class="large-text"><?php echo esc_textarea( (string) $partner->note ); ?></textarea></td>
						</tr>
					</table>
					<?php submit_button( __( 'Save partner', 'wc-partner-program' ) ); ?>
				</form>
			</div>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Upline', 'wc-partner-program' ); ?></h2>
				<p><?php echo $parent ? '<a href="' . esc_url( self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $parent->id ) ) ) . '">' . esc_html( $parent->display_name() ) . '</a> <code>' . esc_html( $parent->code ) . '</code>' : esc_html__( 'None', 'wc-partner-program' ); ?></p>

				<h2><?php esc_html_e( 'Bank details', 'wc-partner-program' ); ?></h2>
				<?php if ( $payout ) : ?>
					<p><?php echo esc_html( Banks::label( $payout['bank'] ?? '' ) ); ?><br>
					<?php echo esc_html( $payout['acct_no'] ?? '' ); ?><br>
					<?php echo esc_html( $payout['acct_name'] ?? '' ); ?><br>
					<?php esc_html_e( 'IC:', 'wc-partner-program' ); ?> <?php echo esc_html( $payout['ic'] ?? '—' ); ?><br>
					<?php esc_html_e( 'TIN:', 'wc-partner-program' ); ?> <?php echo esc_html( $payout['tin'] ?? '—' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Not provided yet.', 'wc-partner-program' ); ?></p>
				<?php endif; ?>

				<?php if ( $app ) : ?>
					<h2><?php esc_html_e( 'Application', 'wc-partner-program' ); ?></h2>
					<dl class="wcpp-dl">
						<?php foreach ( $app as $k => $v ) : ?>
							<?php if ( is_scalar( $v ) && '' !== (string) $v ) : ?>
								<dt><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $k ) ) ); ?></dt><dd><?php echo esc_html( (string) $v ); ?></dd>
							<?php endif; ?>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</div>
		</div>

		<div class="wcpp-card">
			<h2>
			<?php
			/* translators: %d: count */
			printf( esc_html__( 'Team (%d)', 'wc-partner-program' ), count( $downline ) );
			?>
			</h2>
			<?php if ( $downline ) : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Status', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Joined', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Referred sales', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Own purchases', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Upline earned', 'wc-partner-program' ); ?></th></tr></thead>
					<tbody>
					<?php
					foreach ( $downline as $row ) :
						$child = Partner::from_row( $row );
						?>
						<tr>
							<td><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $child->id ) ) ); ?>"><?php echo esc_html( $child->display_name() ); ?></a> <code><?php echo esc_html( $child->code ); ?></code></td>
							<td><?php echo esc_html( Partner::statuses()[ $child->status ] ?? $child->status ); ?></td>
							<td><?php echo esc_html( Time::local( $child->created_at ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $row->sales ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $row->purchases ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $row->earned ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'No team members.', 'wc-partner-program' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="wcpp-card">
			<h2><?php esc_html_e( 'Recent commissions', 'wc-partner-program' ); ?></h2>
			<?php CommissionsTable::simple( $recent['items'] ); ?>
		</div>

		<div class="wcpp-card">
			<h2><?php esc_html_e( 'Audit log', 'wc-partner-program' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'When', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Action', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Before', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'After', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'By', 'wc-partner-program' ); ?></th></tr></thead>
				<tbody>
				<?php
				foreach ( AuditLog::for_object( 'partner', $partner->id ) as $log ) :
					$by = $log->user_id ? get_userdata( (int) $log->user_id ) : null;
					?>
					<tr>
						<td><?php echo esc_html( Time::local( $log->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
						<td><?php echo esc_html( $log->action ); ?></td>
						<td><code><?php echo esc_html( (string) $log->before_json ); ?></code></td>
						<td><code><?php echo esc_html( (string) $log->after_json ); ?></code></td>
						<td><?php echo esc_html( $by ? $by->display_name : __( 'system', 'wc-partner-program' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners' ) ) ); ?>">&larr; <?php esc_html_e( 'Back to partners', 'wc-partner-program' ); ?></a></p>
		<?php
		unset( $base );
	}

	/* ---------------------------------------------------------------- Commissions */

	private function commissions(): void {
		$table = new CommissionsTable();
		$table->prepare_items();
		?>
		<form method="get" class="wcpp-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="tab" value="commissions" />
			<?php $table->filters(); ?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'wcpp_bulk_commissions', '_wcpp_bulk_nonce' ); ?>
			<input type="hidden" name="wcpp_bulk" value="commissions" />
			<?php $table->display(); ?>
		</form>

		<div class="wcpp-columns">
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Manual adjustment', 'wc-partner-program' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'wcpp_commission_manual' ); ?>
					<input type="hidden" name="action" value="wcpp_commission_manual" />
					<p><label><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?><br><?php $this->partner_select( 'partner_id', 0 ); ?></label></p>
					<p><label><?php esc_html_e( 'Amount (negative to deduct)', 'wc-partner-program' ); ?><br><input type="number" step="0.01" name="amount" required /></label></p>
					<p><label><?php esc_html_e( 'Reason', 'wc-partner-program' ); ?><br><input type="text" name="note" class="regular-text" required /></label></p>
					<?php submit_button( __( 'Add approved adjustment', 'wc-partner-program' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Tools', 'wc-partner-program' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'wcpp_approve_due' ); ?>
					<input type="hidden" name="action" value="wcpp_approve_due" />
					<p><?php esc_html_e( 'Commissions are approved automatically every night once their hold period has passed. Run it now:', 'wc-partner-program' ); ?></p>
					<?php submit_button( __( 'Approve due commissions now', 'wc-partner-program' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/* -------------------------------------------------------------- Share kit */

	private function materials(): void {
		$m = \WCPP\Support\Materials::get();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wcpp-materials-form">
			<input type="hidden" name="action" value="wcpp_materials_save" />
			<?php wp_nonce_field( 'wcpp_materials_save' ); ?>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Ready-made messages', 'wc-partner-program' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Partners see these on My account → Partner Program → Share kit, with their own details filled in, and can copy them or send them to WhatsApp or Telegram in one tap.', 'wc-partner-program' ); ?><br>
					<?php echo wp_kses_post( __( 'Placeholders: <code>{link}</code> their referral link, <code>{code}</code> their partner code, <code>{coupon}</code> their coupon (messages using it are hidden from partners without a coupon), <code>{name}</code> their name, <code>{store}</code> your store name.', 'wc-partner-program' ) ); ?>
				</p>
				<div id="wcpp-messages">
					<?php foreach ( array_merge( $m['messages'], array( array( 'title' => '', 'text' => '' ) ) ) as $i => $msg ) : ?>
						<div class="wcpp-msg-row">
							<input type="text" name="messages[<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr( $msg['title'] ); ?>" placeholder="<?php esc_attr_e( 'Title, e.g. WhatsApp (English)', 'wc-partner-program' ); ?>" />
							<textarea name="messages[<?php echo (int) $i; ?>][text]" rows="3" placeholder="<?php esc_attr_e( 'Message text with {link}', 'wc-partner-program' ); ?>"><?php echo esc_textarea( $msg['text'] ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" id="wcpp-add-message"><?php esc_html_e( 'Add another message', 'wc-partner-program' ); ?></button>
				<span class="description"><?php esc_html_e( 'To delete a message, empty its text.', 'wc-partner-program' ); ?></span></p>
			</div>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Banners', 'wc-partner-program' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Images partners can download for social media, or put on their website with their link. Square (1080 × 1080) works well for Instagram and Facebook; 1080 × 1920 for stories and WhatsApp status.', 'wc-partner-program' ); ?></p>
				<input type="hidden" name="banners" id="wcpp-banner-ids" value="<?php echo esc_attr( implode( ',', $m['banners'] ) ); ?>" />
				<div class="wcpp-banners" id="wcpp-banner-list">
					<?php foreach ( $m['banners'] as $id ) : ?>
						<?php $src = wp_get_attachment_image_src( $id, 'medium' ); ?>
						<?php if ( $src ) : ?>
							<div class="wcpp-banner" data-id="<?php echo (int) $id; ?>"><img src="<?php echo esc_url( $src[0] ); ?>" alt="" /><button type="button" class="wcpp-banner-remove" aria-label="<?php esc_attr_e( 'Remove', 'wc-partner-program' ); ?>">×</button></div>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<p><button type="button" class="button" id="wcpp-add-banners"><?php esc_html_e( 'Add banners', 'wc-partner-program' ); ?></button></p>
			</div>
			<?php submit_button( __( 'Save share kit', 'wc-partner-program' ) ); ?>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------- Payouts */

	private function payouts(): void {
		$balances = ( new CommissionRepository() )->approved_balances();
		$repo     = new PartnerRepository();
		$min      = Settings::float( 'payout_min' );
		$history  = ( new PayoutRepository() )->recent( 50 );
		$ready    = array();
		$waiting  = array();
		foreach ( $balances as $b ) {
			$p = $repo->find( (int) $b->partner_id );
			if ( ! $p ) {
				continue;
			}
			$bank   = $p->payout();
			$total  = round( (float) $b->total, 2 );
			$reason = '';
			if ( ! $p->is_active() ) {
				$reason = __( 'Partner is not active', 'wc-partner-program' );
			} elseif ( $total <= 0 ) {
				$reason = __( 'Owes back a refunded commission; it comes off their next commissions', 'wc-partner-program' );
			} elseif ( $total < $min ) {
				/* translators: %s: minimum payout */
				$reason = sprintf( __( 'Below the %s minimum', 'wc-partner-program' ), wp_strip_all_tags( wc_price( $min ) ) );
			} elseif ( empty( $bank['acct_no'] ) ) {
				$reason = __( 'No bank details yet', 'wc-partner-program' );
			}
			$row = array(
				'partner' => $p,
				'bank'    => $bank,
				'total'   => $total,
				'n'       => (int) $b->n,
				'reason'  => $reason,
			);
			if ( $reason ) {
				$waiting[] = $row;
			} else {
				$ready[] = $row;
			}
		}
		$csv_url = wp_nonce_url( admin_url( 'admin-post.php?action=wcpp_payout_csv' ), 'wcpp_payout_csv' );
		?>
		<div class="wcpp-card">
			<h2><?php esc_html_e( 'Ready to pay', 'wc-partner-program' ); ?></h2>
			<ol class="wcpp-steps">
				<li><?php esc_html_e( 'In CIMB (or your bank app), make a DuitNow / IBG transfer to each partner below. Use the copy buttons.', 'wc-partner-program' ); ?></li>
				<li><?php esc_html_e( 'Paste the bank\'s transaction reference into the row and click "Mark paid". The partner is emailed and the balance is cleared.', 'wc-partner-program' ); ?></li>
			</ol>
			<?php if ( ! $ready ) : ?>
				<p><?php esc_html_e( 'Nobody is due a payout right now.', 'wc-partner-program' ); ?></p>
			<?php else : ?>
				<table class="widefat striped wcpp-pay-table">
					<thead><tr>
						<th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Bank', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Account number', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Account name', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Recipient reference', 'wc-partner-program' ); ?></th>
						<th><?php esc_html_e( 'Record payment', 'wc-partner-program' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $ready as $r ) :
						$p    = $r['partner'];
						$ref  = self::suggested_reference( $p->code );
						$form = 'wcpp-pay-' . $p->id;
						?>
						<tr>
							<td><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $p->id ) ) ); ?>"><?php echo esc_html( $p->display_name() ); ?></a><br><small><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d commission', '%d commissions', $r['n'], 'wc-partner-program' ), $r['n'] ) ); ?></small></td>
							<td><?php echo esc_html( Banks::label( $r['bank']['bank'] ?? '' ) ); ?></td>
							<td><?php self::copyable( $r['bank']['acct_no'] ?? '' ); ?></td>
							<td><?php self::copyable( $r['bank']['acct_name'] ?? '' ); ?></td>
							<td><?php self::copyable( number_format( $r['total'], 2, '.', '' ), 'RM ' ); ?></td>
							<td><?php self::copyable( $ref ); ?></td>
							<td>
								<form id="<?php echo esc_attr( $form ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wcpp-pay-form">
									<?php wp_nonce_field( 'wcpp_payout_mark_one_' . $p->id ); ?>
									<input type="hidden" name="action" value="wcpp_payout_mark_one" />
									<input type="hidden" name="partner_id" value="<?php echo esc_attr( (string) $p->id ); ?>" />
									<input type="hidden" name="expected" value="<?php echo esc_attr( number_format( $r['total'], 2, '.', '' ) ); ?>" />
									<input type="text" name="bank_reference" placeholder="<?php esc_attr_e( 'Bank ref no.', 'wc-partner-program' ); ?>" maxlength="64" required />
									<button class="button button-primary" onclick="return confirm('<?php echo esc_js( sprintf( /* translators: 1: amount, 2: name */ __( 'Record %1$s paid to %2$s?', 'wc-partner-program' ), 'RM ' . number_format( $r['total'], 2 ), $p->display_name() ) ); ?>')"><?php esc_html_e( 'Mark paid', 'wc-partner-program' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot><tr><th colspan="4"><?php esc_html_e( 'Total to pay', 'wc-partner-program' ); ?></th><th colspan="3"><?php echo wp_kses_post( wc_price( array_sum( array_column( $ready, 'total' ) ) ) ); ?></th></tr></tfoot>
				</table>
				<p><a class="button" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Download this list (CSV)', 'wc-partner-program' ); ?></a>
				<span class="description"><?php esc_html_e( 'For your records, or to fill into a bank bulk-payment template later.', 'wc-partner-program' ); ?></span></p>
			<?php endif; ?>
		</div>

		<?php if ( $waiting ) : ?>
			<div class="wcpp-card">
				<h2><?php esc_html_e( 'Not ready yet', 'wc-partner-program' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Approved balance', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Why', 'wc-partner-program' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $waiting as $r ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( self::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $r['partner']->id ) ) ); ?>"><?php echo esc_html( $r['partner']->display_name() ); ?></a></td>
							<td><?php echo wp_kses_post( wc_price( $r['total'] ) ); ?></td>
							<td><?php echo esc_html( $r['reason'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<div class="wcpp-card">
			<h2><?php esc_html_e( 'Payout history', 'wc-partner-program' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wcpp-range-form">
				<input type="hidden" name="action" value="wcpp_payout_year_csv" />
				<?php wp_nonce_field( 'wcpp_payout_year_csv', '_wpnonce', false ); ?>
				<label><?php esc_html_e( 'Yearly totals per partner (starting point for CP58):', 'wc-partner-program' ); ?>
					<select name="year">
						<?php for ( $y = (int) current_time( 'Y' ); $y >= (int) current_time( 'Y' ) - 5; $y-- ) : ?>
							<option value="<?php echo esc_attr( (string) $y ); ?>" <?php selected( $y, (int) current_time( 'Y' ) - ( (int) current_time( 'n' ) <= 2 ? 1 : 0 ) ); ?>><?php echo esc_html( (string) $y ); ?></option>
						<?php endfor; ?>
					</select>
				</label>
				<button class="button"><?php esc_html_e( 'Download CSV', 'wc-partner-program' ); ?></button>
			</form>
			<?php if ( ! $history ) : ?>
				<p><?php esc_html_e( 'No payouts yet.', 'wc-partner-program' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Date', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Amount', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Bank reference', 'wc-partner-program' ); ?></th><th><?php esc_html_e( 'Recorded by', 'wc-partner-program' ); ?></th></tr></thead>
					<tbody>
					<?php
					foreach ( $history as $h ) :
						$p  = $repo->find( (int) $h->partner_id );
						$by = ! empty( $h->recorded_by ) ? get_userdata( (int) $h->recorded_by ) : null;
						?>
						<tr>
							<td><?php echo esc_html( Time::local( $h->paid_at ?: $h->created_at ) ); ?></td>
							<td><?php echo esc_html( $p ? $p->display_name() : '#' . $h->partner_id ); ?></td>
							<td><?php echo wp_kses_post( wc_price( (float) $h->amount, array( 'currency' => $h->currency ) ) ); ?></td>
							<td><?php echo esc_html( (string) $h->reference ); ?></td>
							<td><?php echo esc_html( $by ? $by->display_name : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Reference shown to the recipient in their bank statement (kept ≤ 20 chars, safe characters only). */
	public static function suggested_reference( string $code ): string {
		$ref = 'COMM' . current_time( 'ym' ) . ' ' . strtoupper( $code );
		return substr( preg_replace( '/[^A-Za-z0-9 ]/', '', $ref ), 0, 20 );
	}

	private static function copyable( string $value, string $prefix = '' ): void {
		if ( '' === $value ) {
			echo '—';
			return;
		}
		printf(
			'<span class="wcpp-copyable"><code>%1$s%2$s</code> <button type="button" class="button-link wcpp-copy" data-copy="%3$s" aria-label="%4$s">%5$s</button></span>',
			esc_html( $prefix ),
			esc_html( $value ),
			esc_attr( $value ),
			esc_attr__( 'Copy', 'wc-partner-program' ),
			esc_html__( 'Copy', 'wc-partner-program' )
		);
	}
}
