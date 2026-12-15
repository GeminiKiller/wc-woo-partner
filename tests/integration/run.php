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

foreach ( wc_get_products( array( 'limit' => -1, 'return' => 'ids', 'status' => 'any', 's' => 'wcpptest' ) ) as $old ) {
	wc_get_product( $old )->delete( true );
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

/* ------------------------------------------------------------------ v0.3 */
/**
 * Order with several products and optional billing phone / address / IP.
 *
 * @param array<int, float> $lines product_id => line total
 */
function t_order_lines( array $lines, array $opts = array() ): WC_Order {
	$_COOKIE = array();
	if ( ! empty( $opts['cookie'] ) ) {
		$_COOKIE[ Cookie::REF ] = $opts['cookie'] . '|0';
	}
	$order = wc_create_order( array( 'customer_id' => 0 ) );
	foreach ( $lines as $pid => $total ) {
		$order->add_product( wc_get_product( $pid ), 1, array( 'subtotal' => $total, 'total' => $total ) );
	}
	$order->set_billing_email( $opts['email'] ?? 'wcpptest-guest-' . wp_generate_password( 6, false ) . '@example.test' );
	$order->set_billing_first_name( 'Guest' );
	$order->set_billing_phone( $opts['phone'] ?? '' );
	$order->set_billing_address_1( $opts['address'] ?? '' );
	$order->set_billing_postcode( $opts['postcode'] ?? '' );
	$order->set_customer_ip_address( $opts['ip'] ?? '' );
	$order->calculate_totals( false );
	$order->save();
	do_action( 'woocommerce_store_api_checkout_order_processed', $order );
	$_COOKIE = array();
	$order   = wc_get_order( $order->get_id() );
	$order->update_status( 'processing' );
	return wc_get_order( $order->get_id() );
}
function t_product( string $name, array $meta = array(), array $cats = array() ): int {
	$p = new WC_Product_Simple();
	$p->set_name( 'wcpptest ' . $name );
	$p->set_status( 'publish' );
	$p->set_regular_price( '100' );
	$p->set_category_ids( $cats );
	foreach ( $meta as $k => $v ) {
		$p->update_meta_data( $k, $v );
	}
	return $p->save();
}
function t_cat( string $name, array $meta = array() ): int {
	$existing = term_exists( 'wcpptest-' . $name, 'product_cat' );
	$id       = $existing ? (int) $existing['term_id'] : (int) wp_insert_term( 'wcpptest-' . $name, 'product_cat' )['term_id'];
	foreach ( array( '_wcpp_rate_direct', '_wcpp_rate_override' ) as $k ) {
		delete_term_meta( $id, $k );
	}
	foreach ( $meta as $k => $v ) {
		update_term_meta( $id, $k, $v );
	}
	return $id;
}

t_section( 'Per-product and per-category rates' );
$cat_low  = t_cat( 'low', array( '_wcpp_rate_direct' => '2' ) );
$cat_hi   = t_cat( 'high', array( '_wcpp_rate_direct' => '8', '_wcpp_rate_override' => '4' ) );
$cat_mid  = t_cat( 'mid', array( '_wcpp_rate_direct' => '3' ) );
$p_own    = t_product( 'own-rate', array( '_wcpp_rate_direct' => '10', '_wcpp_rate_override' => '1' ), array( $cat_low ) );
$p_low    = t_product( 'low-cat', array(), array( $cat_low ) );
$p_two    = t_product( 'two-cats', array(), array( $cat_hi, $cat_mid ) );
$p_plain  = t_product( 'plain' );
$p_zero   = t_product( 'zero', array( '_wcpp_rate_direct' => '0', '_wcpp_rate_override' => '0' ) );
$rr       = new \WCPP\Commission\RateResolver();
t_eq( 10.0, $rr->product_rate( $p_own, 0, 'direct' ), 'Product rate beats its category rate' );
t_eq( 2.0, $rr->product_rate( $p_low, 0, 'direct' ), 'Category rate used when the product has none' );
t_eq( 3.0, $rr->product_rate( $p_two, 0, 'direct' ), 'Lowest category rate used when a product is in several' );
t_eq( null, $rr->product_rate( $p_plain, 0, 'direct' ), 'No product or category rate → partner/store rate' );

$var_parent = new WC_Product_Variable();
$var_parent->set_name( 'wcpptest variable' );
$var_parent->set_status( 'publish' );
$var_parent->update_meta_data( '_wcpp_rate_direct', '6' );
$var_parent_id = $var_parent->save();
$v1 = new WC_Product_Variation();
$v1->set_parent_id( $var_parent_id );
$v1->set_regular_price( '100' );
$v1->update_meta_data( '_wcpp_rate_direct', '12' );
$v1_id = $v1->save();
$v2 = new WC_Product_Variation();
$v2->set_parent_id( $var_parent_id );
$v2->set_regular_price( '100' );
$v2_id = $v2->save();
$rr2 = new \WCPP\Commission\RateResolver();
t_eq( 12.0, $rr2->product_rate( $var_parent_id, $v1_id, 'direct' ), 'Variation\'s own rate used' );
t_eq( 6.0, $rr2->product_rate( $var_parent_id, $v2_id, 'direct' ), 'Variation without a rate uses the parent product\'s' );

$bob_now   = $repo->find( $bob->id );
$alice_now = $repo->find( $alice->id );
$o_mix     = t_order_lines( array( $p_own => 100, $p_low => 100, $p_two => 100, $p_plain => 100 ), array( 'cookie' => $bob->code ) );
$fb_d      = $rr->direct( $bob_now );
$fb_o      = $rr->override( $alice_now );
$d_row     = t_row_for( $o_mix->get_id(), $bob->id, Commission::TYPE_DIRECT );
$o_row     = t_row_for( $o_mix->get_id(), $alice->id, Commission::TYPE_OVERRIDE );
t_eq( round( 10 + 2 + 3 + $fb_d, 4 ), (float) $d_row?->amount, 'Mixed order: Bob earns 10% + 2% + 3% + his own rate, line by line' );
t_eq( round( 1 + $fb_o + 4 + $fb_o, 4 ), (float) $o_row?->amount, 'Mixed order: Alice\'s team commission uses product, category and default team rates' );
t_eq( round( ( 15 + $fb_d ) / 400 * 100, 4 ), (float) $d_row?->rate, 'Stored rate is the blended rate on the order' );
$o_zero = t_order_lines( array( $p_zero => 100 ), array( 'cookie' => $bob->code ) );
t_eq( 0, count( t_rows( $o_zero->get_id() ) ), 'A product set to 0% pays no commission' );
wc_create_refund( array( 'order_id' => $o_mix->get_id(), 'amount' => 200, 'reason' => 'half' ) );
t_eq( round( ( 15 + $fb_d ) / 2, 4 ), (float) t_row_for( $o_mix->get_id(), $bob->id, Commission::TYPE_DIRECT )->amount, 'Refund still scales a mixed-rate commission' );

t_section( 'Possible self-referral flags' );
update_user_meta( $ub, 'billing_phone', '012-345 6789' );
update_user_meta( $ub, 'billing_address_1', '12, Jalan Ampang' );
update_user_meta( $ub, 'billing_postcode', '50450' );
update_user_meta( $ua, 'billing_phone', '019-888 7777' );
\WCPP\Commission\FraudCheck::remember_ip( $ub, '203.0.113.5' );

$f_clean = t_order_lines( array( $p_plain => 100 ), array( 'cookie' => $bob->code, 'phone' => '017-111 2222', 'address' => '1 Jalan Lain', 'postcode' => '10000', 'ip' => '198.51.100.9' ) );
t_eq( '', (string) t_row_for( $f_clean->get_id(), $bob->id )->flags, 'Unrelated customer is not flagged' );
$f_phone = t_order_lines( array( $p_plain => 100 ), array( 'cookie' => $bob->code, 'phone' => '+60123456789' ) );
t_eq( 'phone', (string) t_row_for( $f_phone->get_id(), $bob->id )->flags, 'Same phone in another format is flagged' );
t_eq( 'phone', (string) t_row_for( $f_phone->get_id(), $alice->id )->flags, 'The upline\'s row on that order is flagged too' );
$f_addr = t_order_lines( array( $p_plain => 100 ), array( 'cookie' => $bob->code, 'address' => '12 jalan ampang', 'postcode' => '50450' ) );
t_eq( 'address', (string) t_row_for( $f_addr->get_id(), $bob->id )->flags, 'Same address (different punctuation) is flagged' );
$f_ip = t_order_lines( array( $p_plain => 100 ), array( 'cookie' => $bob->code, 'ip' => '203.0.113.5' ) );
t_eq( 'ip', (string) t_row_for( $f_ip->get_id(), $bob->id )->flags, 'Order from the partner\'s recent IP is flagged' );
$f_up = t_order_lines( array( $p_plain => 100 ), array( 'cookie' => $bob->code, 'phone' => '0198887777' ) );
t_eq( 'upline_phone', (string) t_row_for( $f_up->get_id(), $bob->id )->flags, 'Order with the upline\'s phone is flagged' );
t_assert( false !== strpos( implode( ' ', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $f_phone->get_id() ) ), 'content' ) ), 'flagged for review' ), 'Order note explains the flag' );
$hashes = (array) get_user_meta( $ub, \WCPP\Commission\FraudCheck::META_IPS, true );
t_assert( ! in_array( '203.0.113.5', $hashes, true ) && 64 === strlen( (string) $hashes[0] ), 'Partner IPs stored only as hashes' );
t_eq( 4, $comms->search( array( 'flagged' => true, 'partner_id' => $bob->id, 'per_page' => 0 ) )['total'], 'Needs-review filter finds Bob\'s flagged rows' );

$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'commissions' ) . ' SET approve_after = %s WHERE order_id IN (%d,%d)', gmdate( 'Y-m-d H:i:s', time() - 60 ), $f_phone->get_id(), $f_clean->get_id() ) ); // phpcs:ignore
( new Lifecycle() )->approve_due();
t_eq( Commission::PENDING, t_row_for( $f_phone->get_id(), $bob->id )->status, 'Flagged commission is held after the hold period' );
t_eq( Commission::APPROVED, t_row_for( $f_clean->get_id(), $bob->id )->status, 'Unflagged commission is approved as usual' );
$comms->update( (int) t_row_for( $f_phone->get_id(), $bob->id )->id, array( 'flags' => null ) );
( new Lifecycle() )->approve_due();
t_eq( Commission::APPROVED, t_row_for( $f_phone->get_id(), $bob->id )->status, 'After review it is approved on the next run' );

$settings               = Settings::all();
$settings['fraud_hold'] = 'no';
update_option( Settings::OPTION, $settings );
$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'commissions' ) . ' SET approve_after = %s WHERE order_id = %d', gmdate( 'Y-m-d H:i:s', time() - 60 ), $f_addr->get_id() ) ); // phpcs:ignore
( new Lifecycle() )->approve_due();
t_eq( Commission::APPROVED, t_row_for( $f_addr->get_id(), $bob->id )->status, 'With holding turned off, flagged commissions are approved (flag only shown)' );
$settings['fraud_hold'] = 'yes';
update_option( Settings::OPTION, $settings );
$f_own = t_order_lines( array( $p_plain => 100 ), array( 'email' => 'wcpptest-bob@example.test', 'phone' => '0123456789' ) );
t_eq( 'own_purchase', $f_own->get_meta( '_wcpp_method' ), 'Partner buying as a guest with their email is an own purchase' );
t_eq( '', (string) t_row_for( $f_own->get_id(), $alice->id )->flags, 'Own purchases are not flagged' );

foreach ( array( 'billing_phone', 'billing_address_1', 'billing_postcode', \WCPP\Commission\FraudCheck::META_IPS ) as $k ) {
	delete_user_meta( $ub, $k );
}
delete_user_meta( $ua, 'billing_phone' );

t_section( 'Share kit' );
delete_option( \WCPP\Support\Materials::OPTION );
$msgs = \WCPP\Support\Materials::messages_for( $repo->find( $bob->id ) );
t_eq( 2, count( $msgs ), 'Default messages shown; coupon message hidden without a coupon' );
t_assert( false !== strpos( $msgs[0]['text'], 'ref=' . $bob->code ) && false === strpos( $msgs[0]['text'], '{' ), 'Placeholders filled with Bob\'s link' );
$bcoupon = new WC_Coupon();
$bcoupon->set_code( 'wcpptest-bob5' );
$bcoupon->set_discount_type( 'percent' );
$bcoupon->set_amount( 5 );
$bcoupon->update_meta_data( '_wcpp_partner_id', $bob->id );
$bcoupon->save();
$msgs = \WCPP\Support\Materials::messages_for( $repo->find( $bob->id ) );
t_eq( 3, count( $msgs ), 'Coupon message appears once Bob has a coupon' );
t_assert( false !== strpos( $msgs[2]['text'], 'WCPPTEST-BOB5' ), 'Coupon code filled in' );
$bcoupon->delete( true );
\WCPP\Support\Materials::save( array( array( 'title' => 'T', 'text' => 'Buy {code} <script>x</script>' ), array( 'title' => 'empty', 'text' => '  ' ) ), array( 999999 ) );
$saved = \WCPP\Support\Materials::get();
t_eq( 1, count( $saved['messages'] ), 'Empty messages dropped on save' );
t_assert( false === strpos( $saved['messages'][0]['text'], '<script>' ), 'Message text sanitised' );
t_eq( array(), $saved['banners'], 'Non-image attachment ids rejected' );
$picker = \WCPP\Support\Materials::products_for( $repo->find( $bob->id ) );
$own    = array_values( array_filter( $picker, static fn( $p ) => 'wcpptest own-rate' === $p['name'] ) );
t_assert( $own && 10.0 === (float) $own[0]['rate'] && false !== strpos( $own[0]['url'], 'ref=' . $bob->code ), 'Product picker shows the product rate and a link with Bob\'s code' );
delete_option( \WCPP\Support\Materials::OPTION );

/* ------------------------------------------------------------------ summary */
WP_CLI::log( '' );
if ( $GLOBALS['wcpp_fail'] ) {
	WP_CLI::error( sprintf( '%d passed, %d failed', $GLOBALS['wcpp_pass'], $GLOBALS['wcpp_fail'] ) );
}
WP_CLI::success( sprintf( 'All %d checks passed.', $GLOBALS['wcpp_pass'] ) );
