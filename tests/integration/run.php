<?php
/**
 * End-to-end integration test against a real WordPress + WooCommerce install.
 *
 *   WCPP_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file tests/integration/run.php
 *
 * WARNING: empties the plugin's tables and creates test users/orders. Dev/staging sites only.
 */

use WCPP\Commission\Lifecycle;
use WCPP\Domain\Commission;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\CustomerLinkRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Domain\PayoutRepository;
use WCPP\Install\Schema;
use WCPP\Partners\Invitations;
use WCPP\Partners\PartnerService;
use WCPP\Settings;
use WCPP\Support\Crypto;
use WCPP\Support\Mask;
use WCPP\Tracking\Cookie;

if ( ! getenv( 'WCPP_ALLOW_DESTRUCTIVE_TESTS' ) ) {
	WP_CLI::error( 'Refusing to run: set WCPP_ALLOW_DESTRUCTIVE_TESTS=1 (this empties the plugin tables).' );
}

$GLOBALS['wcpp_fail'] = 0;
$GLOBALS['wcpp_pass'] = 0;
function t_assert( $cond, string $label ): void {
	if ( $cond ) {
		++$GLOBALS['wcpp_pass'];
		WP_CLI::log( "  ✔ $label" );
	} else {
		++$GLOBALS['wcpp_fail'];
		WP_CLI::warning( "  ✘ $label" );
	}
}
function t_eq( $expected, $actual, string $label ): void {
	$ok = is_float( $expected ) || is_float( $actual ) ? abs( (float) $expected - (float) $actual ) < 0.0001 : $expected === $actual;
	t_assert( $ok, $label . ( $ok ? '' : ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' ) );
}
function t_section( string $s ): void {
	WP_CLI::log( "\n== $s" );
}

/* ------------------------------------------------------------------ reset */
global $wpdb;
foreach ( Schema::tables() as $table ) {
	$wpdb->query( "TRUNCATE TABLE $table" ); // phpcs:ignore
}
PartnerRepository::flush_cache();
foreach ( get_users( array( 'search' => 'wcpptest-*', 'search_columns' => array( 'user_login' ) ) ) as $u ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $u->ID );
}
update_option( Settings::OPTION, Settings::defaults() );
add_filter( 'wcpp_send_email', '__return_true' );

function t_user( string $slug, string $first ): int {
	$id = wp_insert_user(
		array(
			'user_login' => 'wcpptest-' . $slug,
			'user_email' => "wcpptest-$slug@example.test",
			'user_pass'  => wp_generate_password(),
			'first_name' => $first,
			'last_name'  => 'Tester',
			'role'       => 'customer',
		)
	);
	return (int) $id;
}

$GLOBALS['product_id'] = (int) wc_get_products( array( 'limit' => 1, 'return' => 'ids', 'status' => 'publish' ) )[0];

/**
 * Creates an order like the block checkout would, and fires the Store API hook.
 */
function t_order( int $customer_id, float $price, array $opts = array() ): WC_Order {
	global $product_id;
	$_COOKIE = array();
	if ( ! empty( $opts['cookie'] ) ) {
		$_COOKIE[ Cookie::REF ] = $opts['cookie'] . '|0';
	}
	$order = wc_create_order( array( 'customer_id' => $customer_id ) );
	$product = wc_get_product( $product_id );
	$item_id = $order->add_product( $product, 1, array( 'subtotal' => $price, 'total' => $price ) );
	$email   = $customer_id ? get_userdata( $customer_id )->user_email : ( $opts['email'] ?? 'guest@example.test' );
	$order->set_billing_email( $email );
	$order->set_billing_first_name( $opts['first'] ?? 'Guest' );
	$order->set_billing_last_name( 'Buyer' );
	// RM10 shipping line: must be excluded from commission.
	$ship = new WC_Order_Item_Shipping();
	$ship->set_method_title( 'Flat rate' );
	$ship->set_method_id( 'flat_rate' );
	$ship->set_total( 10 );
	$order->add_item( $ship );
	$order->calculate_totals( false );
	if ( ! empty( $opts['coupon'] ) ) {
		$applied = $order->apply_coupon( $opts['coupon'] );
		if ( is_wp_error( $applied ) ) {
			WP_CLI::warning( 'coupon: ' . $applied->get_error_message() );
		}
	}
	$order->save();
	if ( empty( $opts['admin'] ) ) {
		do_action( 'woocommerce_store_api_checkout_order_processed', $order );
	}
	$_COOKIE = array();
	return wc_get_order( $order->get_id() );
}

function t_rows( int $order_id ): array {
	$out = array();
	foreach ( ( new CommissionRepository() )->for_order( $order_id ) as $r ) {
		$out[] = $r;
	}
	return $out;
}
function t_row_for( int $order_id, int $partner_id, string $type = '' ): ?object {
	foreach ( t_rows( $order_id ) as $r ) {
		if ( (int) $r->partner_id === $partner_id && ( ! $type || $r->type === $type ) ) {
			return $r;
		}
	}
	return null;
}

$svc   = new PartnerService();
$repo  = new PartnerRepository();
$comms = new CommissionRepository();

/* ------------------------------------------------------------------ partners */
t_section( 'Partner creation, invite and application' );
$ua    = t_user( 'alice', 'Alice' );
$ub    = t_user( 'bob', 'Bob' );
$uc    = t_user( 'chong', 'Chong' );
$ud    = t_user( 'devi', 'Devi' );
$ue    = t_user( 'ewan', 'Ewan' );

$alice = $svc->create( $ua, array( 'join_method' => 'admin', 'status' => Partner::ACTIVE ) );
t_assert( $alice instanceof Partner && $alice->is_active(), 'Admin-created partner is active' );
t_eq( 'alice', $alice->code, 'Code generated from first name' );
t_assert( user_can( $ua, PartnerService::CAP ), 'Partner capability granted' );

$_COOKIE[ Cookie::JOIN ] = $alice->code;
t_eq( $alice->id, Invitations::inviter()?->id, 'Invite cookie resolves inviter' );
$bob = Invitations::join_under( $ub, $alice );
t_assert( $bob instanceof Partner && $bob->is_active(), 'Invited partner auto-approved' );
t_eq( $alice->id, $bob->parent_id, 'Invited partner has inviter as upline' );
t_eq( 'invite', $bob->join_method, 'Join method recorded as invite' );

$ewan = $svc->create( $ue, array( 'application' => array( 'phone' => '0123456789', 'promotion' => 'Instagram' ) ) );
t_eq( Partner::PENDING, $ewan->status, 'Open application starts pending' );
$svc->set_status( $ewan, Partner::REJECTED );
t_eq( Partner::REJECTED, $repo->find( $ewan->id )->status, 'Application can be rejected' );
t_assert( is_wp_error( $svc->create( $ua ) ), 'Cannot create a second partner record for the same user' );
t_assert( is_wp_error( $svc->set_upline( $repo->find( $alice->id ), $alice->id ) ), 'Partner cannot be own upline' );

/* ------------------------------------------------------------------ direct + override */
t_section( 'Referral link: direct 5% + upline 5% (shipping and tax excluded)' );
$o1 = t_order( $uc, 100, array( 'cookie' => $bob->code ) );
t_eq( 'cookie', $o1->get_meta( '_wcpp_method' ), 'Order attributed via cookie at block checkout' );
t_eq( 0, count( t_rows( $o1->get_id() ) ), 'No commission before payment' );
$o1->update_status( 'processing' );
$b1 = t_row_for( $o1->get_id(), $bob->id, Commission::TYPE_DIRECT );
$a1 = t_row_for( $o1->get_id(), $alice->id, Commission::TYPE_OVERRIDE );
t_eq( 5.0, (float) $b1?->amount, 'Bob earns 5% direct on RM100 (shipping excluded)' );
t_eq( 5.0, (float) $a1?->amount, 'Alice earns 5% upline commission' );
t_eq( Commission::PENDING, $b1?->status, 'Commission starts pending' );
t_assert( strtotime( $b1->approve_after . ' UTC' ) > time() + 29 * DAY_IN_SECONDS, 'Approval date is 30 days out' );
$o1->update_status( 'completed' );
t_eq( 2, count( t_rows( $o1->get_id() ) ), 'Completing the order does not duplicate commissions' );

t_section( 'Lifetime customer link' );
$link = ( new CustomerLinkRepository() )->find_for_customer( $uc, 'wcpptest-chong@example.test' );
t_eq( $bob->id, (int) $link?->partner_id, 'Customer linked to Bob for life' );
$o2 = t_order( $uc, 50, array( 'admin' => true ) );
$o2->update_status( 'processing' );
t_eq( 'lifetime', $o2->get_meta( '_wcpp_method' ), 'Later admin-created order attributed via lifetime link' );
t_eq( 2.5, (float) t_row_for( $o2->get_id(), $bob->id )?->amount, 'Bob earns 5% on repeat order' );
t_eq( 2.5, (float) t_row_for( $o2->get_id(), $alice->id )?->amount, 'Alice earns upline commission on repeat order' );
$o2b = t_order( $uc, 40, array( 'cookie' => $alice->code ) );
$o2b->update_status( 'processing' );
t_eq( 'cookie', $o2b->get_meta( '_wcpp_method' ), 'Another partner\'s link wins that one order' );
t_eq( $bob->id, (int) ( new CustomerLinkRepository() )->find_for_customer( $uc, '' )->partner_id, '…but the customer stays linked to Bob' );
$masked = ( new \WCPP\Frontend\MyAccount() );
t_eq( 'Ch*** Te***', Mask::name( 'Chong Tester' ), 'Customer name masked for partners' );
t_eq( 'w***@example.test', Mask::email( 'wcpptest-chong@example.test' ), 'Customer email masked for partners' );

t_section( 'Recruit\'s own purchase → upline earns, recruit does not' );
$o3 = t_order( $ub, 200, array( 'cookie' => $alice->code ) );
$o3->update_status( 'processing' );
t_eq( 'own_purchase', $o3->get_meta( '_wcpp_method' ), 'Partner purchase detected (cookie ignored)' );
t_eq( 10.0, (float) t_row_for( $o3->get_id(), $alice->id, Commission::TYPE_OWN_PURCHASE )?->amount, 'Alice earns 5% on Bob\'s RM200 purchase' );
t_eq( null, t_row_for( $o3->get_id(), $bob->id ), 'Bob earns nothing on his own order' );

t_section( 'Self-referral and top-level partner purchase' );
$o4 = t_order( $ua, 100, array( 'cookie' => $alice->code ) );
$o4->update_status( 'processing' );
t_eq( 0, count( t_rows( $o4->get_id() ) ), 'Partner with no upline buying with own link earns nothing' );

t_section( 'Partner coupon beats cookie' );
$coupon = new WC_Coupon();
$coupon->set_code( 'wcpptest-alice10' );
$coupon->set_discount_type( 'percent' );
$coupon->set_amount( 10 );
$coupon->update_meta_data( '_wcpp_partner_id', $alice->id );
$coupon->save();
$o5 = t_order( $ud, 100, array( 'cookie' => $bob->code, 'coupon' => 'wcpptest-alice10' ) );
$o5->update_status( 'processing' );
t_eq( 'coupon', $o5->get_meta( '_wcpp_method' ), 'Attributed via partner coupon' );
t_eq( 4.5, (float) t_row_for( $o5->get_id(), $alice->id )?->amount, 'Alice earns 5% of RM90 (after 10% discount)' );
t_eq( 1, count( t_rows( $o5->get_id() ) ), 'No upline row because Alice has no upline' );
$coupon->delete( true );

t_section( 'Per-partner rate' );
$svc->set_rates( $repo->find( $bob->id ), 8.0, null );
$o6 = t_order( 0, 100, array( 'cookie' => $bob->code, 'email' => 'wcpptest-guest1@example.test', 'first' => 'Guest' ) );
$o6->update_status( 'processing' );
t_eq( 8.0, (float) t_row_for( $o6->get_id(), $bob->id )?->amount, 'Bob\'s 8% custom rate applied (guest checkout)' );
t_eq( 5.0, (float) t_row_for( $o6->get_id(), $alice->id )?->amount, 'Alice still on 5% default' );
$svc->set_rates( $repo->find( $bob->id ), null, null );

t_section( 'Refunds and cancellations' );
wc_create_refund( array( 'order_id' => $o1->get_id(), 'amount' => 55, 'reason' => 'partial' ) ); // half of RM110 total
t_eq( 2.5, (float) t_row_for( $o1->get_id(), $bob->id )->amount, 'Partial refund halves Bob\'s pending commission' );
t_eq( 5.0, (float) t_row_for( $o1->get_id(), $bob->id )->original_amount, 'Original amount kept for reference' );
$o2->update_status( 'cancelled' );
t_eq( Commission::REJECTED, t_row_for( $o2->get_id(), $bob->id )->status, 'Cancelled order → commission rejected' );
$o2->update_status( 'processing' );
t_eq( Commission::PENDING, t_row_for( $o2->get_id(), $bob->id )->status, 'Re-paid order → commission pending again' );

t_section( 'Approval after hold period' );
$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'commissions' ) . ' SET approve_after = %s WHERE order_id IN (%d,%d)', gmdate( 'Y-m-d H:i:s', time() - 60 ), $o3->get_id(), $o1->get_id() ) ); // phpcs:ignore
$n = ( new Lifecycle() )->approve_due();
t_eq( 3, $n, 'Three due commissions approved' );
t_eq( Commission::APPROVED, t_row_for( $o3->get_id(), $alice->id )->status, 'Own-purchase commission approved' );
t_eq( Commission::PENDING, t_row_for( $o6->get_id(), $bob->id )->status, 'Commission not yet due stays pending' );

t_section( 'Payout and clawback' );
$alice_bal = 0.0;
foreach ( $comms->approved_balances() as $b ) {
	if ( (int) $b->partner_id === $alice->id ) {
		$alice_bal = (float) $b->total;
	}
}
t_eq( 12.5, $alice_bal, 'Alice approved balance = 10 + 2.5' );
$pid = ( new PayoutRepository() )->insert( array( 'partner_id' => $alice->id, 'amount' => $alice_bal, 'currency' => 'MYR', 'method' => 'bank', 'status' => 'paid', 'paid_at' => gmdate( 'Y-m-d H:i:s' ) ) );
t_eq( 2, $comms->mark_paid_for_partner( $alice->id, $pid ), 'Two commissions marked paid' );
wc_create_refund( array( 'order_id' => $o3->get_id(), 'amount' => $o3->get_total(), 'reason' => 'full' ) );
$o3 = wc_get_order( $o3->get_id() );
$adj = t_row_for( $o3->get_id(), $alice->id, Commission::TYPE_ADJUSTMENT );
t_eq( -10.0, (float) $adj?->amount, 'Full refund after payout → −RM10 clawback adjustment' );
t_eq( Commission::APPROVED, $adj?->status, 'Clawback is deducted from the next payout' );
t_eq( Commission::PAID, t_row_for( $o3->get_id(), $alice->id, Commission::TYPE_OWN_PURCHASE )->status, 'Paid row itself is not changed' );
wc_create_refund( array( 'order_id' => $o3->get_id(), 'amount' => 0.01, 'reason' => 'noop' ) );
t_eq( 1, count( array_filter( t_rows( $o3->get_id() ), fn( $r ) => Commission::TYPE_ADJUSTMENT === $r->type ) ), 'Clawback is not duplicated' );

t_section( 'Suspended upline' );
$svc->set_status( $repo->find( $alice->id ), Partner::SUSPENDED );
$o7 = t_order( $ud, 100, array( 'cookie' => $bob->code ) );
$o7->update_status( 'processing' );
t_eq( 5.0, (float) t_row_for( $o7->get_id(), $bob->id )?->amount, 'Recruit still earns direct commission' );
t_eq( null, t_row_for( $o7->get_id(), $alice->id ), 'Suspended upline earns nothing' );
t_assert( ! user_can( $ua, PartnerService::CAP ), 'Suspended partner loses capability' );
$o8 = t_order( $ue, 100, array( 'cookie' => $alice->code ) );
$o8->update_status( 'processing' );
t_eq( null, $o8->get_meta( '_wcpp_method' ) ?: null, 'Suspended partner\'s link is not credited' );
t_eq( 0, count( t_rows( $o8->get_id() ) ), 'No commission rows for a suspended partner\'s link' );
$svc->set_status( $repo->find( $alice->id ), Partner::ACTIVE );

t_section( 'Payout details encryption' );
$svc->save_payout_details( $repo->find( $bob->id ), array( 'bank' => 'CIMB', 'acct_no' => '7012-345-678', 'acct_name' => 'Bob Tester', 'ic' => '900101-14-5555', 'tin' => 'IG12345678090' ) );
$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT payout_details FROM ' . Schema::table( 'partners' ) . ' WHERE id = %d', $bob->id ) ); // phpcs:ignore
t_assert( false === strpos( (string) $raw, '7012345678' ) && false === strpos( (string) $raw, '900101145555' ), 'Account and IC not stored in plain text' );
$bank = $repo->find( $bob->id )->payout();
t_eq( '7012345678', $bank['acct_no'] ?? '', 'Account number decrypts' );
t_eq( '900101145555', $bank['ic'] ?? '', 'IC decrypts (normalised)' );
t_eq( 'secret', Crypto::decrypt( Crypto::encrypt( 'secret' ) ), 'Crypto round trip' );

t_section( 'Reports' );
$q   = new \WCPP\Reports\ReportQuery();
$kpi = $q->overview( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) );
t_assert( $kpi['orders'] >= 7, 'Overview counts referred orders (' . $kpi['orders'] . ')' );
$team = $q->downline( $alice->id );
t_eq( 1, count( $team ), 'Alice has one team member' );
t_assert( (float) $team[0]->earned > 0 && (float) $team[0]->purchases >= 200, 'Team report shows Bob\'s sales, purchases and Alice\'s earnings' );
$stats = $q->partner_stats( $bob->id, gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) );
t_assert( $stats['orders'] >= 4, 'Partner stats count Bob\'s referred orders' );

/* ------------------------------------------------------------------ summary */
WP_CLI::log( '' );
if ( $GLOBALS['wcpp_fail'] ) {
	WP_CLI::error( sprintf( '%d passed, %d failed', $GLOBALS['wcpp_pass'], $GLOBALS['wcpp_fail'] ) );
}
WP_CLI::success( sprintf( 'All %d checks passed.', $GLOBALS['wcpp_pass'] ) );
