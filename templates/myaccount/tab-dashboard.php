<?php
/**
 * @var WCPP\Domain\Partner      $partner
 * @var int                      $days
 * @var array                    $stats
 * @var array                    $totals
 * @var int                      $team_size
 * @var int                      $customers
 * @var WCPP\Domain\Partner|null $upline
 */
use WCPP\Frontend\MyAccount;

defined( 'ABSPATH' ) || exit;
?>
<div class="wcpp-copy-row">
	<label for="wcpp-ref-link"><?php esc_html_e( 'Your referral link', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-ref-link" type="text" readonly value="<?php echo esc_attr( $partner->referral_url() ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-ref-link"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
</div>

<h3><?php esc_html_e( 'Earnings', 'wc-partner-program' ); ?></h3>
<div class="wcpp-tiles">
	<div class="wcpp-tile"><span><?php esc_html_e( 'Pending', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['pending'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Approved (unpaid)', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['approved'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Paid out', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $totals['paid'] ) ); ?></strong></div>
</div>

<h3 class="wcpp-h-with-filter">
	<?php
	/* translators: %d: number of days */
	printf( esc_html__( 'Last %d days', 'wc-partner-program' ), (int) $days );
	?>
	<span class="wcpp-range">
		<?php foreach ( array( 7, 30, 90, 365 ) as $d ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'days', $d, MyAccount::tab_url( 'dashboard' ) ) ); ?>" class="<?php echo $d === $days ? 'is-active' : ''; ?>"><?php echo esc_html( $d ); ?>d</a>
		<?php endforeach; ?>
	</span>
</h3>
<div class="wcpp-tiles">
	<div class="wcpp-tile"><span><?php esc_html_e( 'Link clicks', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['clicks'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Referred orders', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( number_format_i18n( $stats['orders'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Click → order rate', 'wc-partner-program' ); ?></span><strong><?php echo esc_html( $stats['conversion'] ); ?>%</strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Referred sales', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $stats['revenue'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'Earned', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $stats['earned'] ) ); ?></strong></div>
	<div class="wcpp-tile"><span><?php esc_html_e( 'From my team', 'wc-partner-program' ); ?></span><strong><?php echo wp_kses_post( wc_price( $stats['team'] ) ); ?></strong></div>
</div>

<p class="wcpp-meta">
	<?php
	printf(
		/* translators: 1: team size, 2: customers count */
		esc_html__( 'Team: %1$s active partners · Linked customers: %2$s', 'wc-partner-program' ),
		'<strong>' . esc_html( number_format_i18n( $team_size ) ) . '</strong>',
		'<strong>' . esc_html( number_format_i18n( $customers ) ) . '</strong>'
	);
	if ( $upline ) {
		/* translators: %s: upline name */
		echo ' · ' . sprintf( esc_html__( 'Invited by %s', 'wc-partner-program' ), esc_html( $upline->display_name() ) );
	}
	?>
</p>
