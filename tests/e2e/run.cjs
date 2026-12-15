/**
 * Browser end-to-end test: referral link → block checkout → commission, and invite link → signup → downline.
 *
 *   BASE_URL=http://localhost:8080 WP_PATH=/path/to/site node tests/e2e/run.cjs
 *
 * Expects: block Cart/Checkout pages, Cash on delivery enabled, My Account registration enabled,
 * an active partner with code "bob" (created by tests/integration/run.php) and a product with ID PRODUCT_ID.
 */
const { chromium } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const BASE = process.env.BASE_URL || 'http://localhost:8080';
const WP_PATH = process.env.WP_PATH;
const PRODUCT_ID = process.env.PRODUCT_ID || '10';
const SHOTS = process.env.SHOTS_DIR || path.join( __dirname, 'screenshots' );

let failures = 0;
function check( cond, label ) {
	console.log( `  ${ cond ? '✔' : '✘' } ${ label }` );
	if ( ! cond ) failures++;
}
function wp( ...args ) {
	return execFileSync( 'wp', [ '--allow-root', `--path=${ WP_PATH }`, ...args ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).trim();
}
function sql( q ) {
	return wp( 'db', 'query', q, '--skip-column-names' );
}

async function fillCheckout( page, email ) {
	await page.goto( `${ BASE }/checkout/` );
	await page.waitForSelector( '#email', { timeout: 30000 } );
	await page.fill( '#email', email );
	const prefix = ( await page.$( '#shipping-first_name' ) ) ? 'shipping' : 'billing';
	await page.fill( `#${ prefix }-first_name`, 'Siti' );
	await page.fill( `#${ prefix }-last_name`, 'Aminah' );
	await page.fill( `#${ prefix }-address_1`, '1 Jalan Ampang' );
	await page.fill( `#${ prefix }-city`, 'Kuala Lumpur' );
	await page.fill( `#${ prefix }-postcode`, '50450' );
	if ( await page.$( `#${ prefix }-phone` ) ) await page.fill( `#${ prefix }-phone`, '0123456789' );
	const state = await page.$( `#${ prefix }-state` );
	if ( state && ( await state.evaluate( ( el ) => el.tagName ) ) === 'SELECT' ) {
		await page.selectOption( `#${ prefix }-state`, 'KUL' ).catch( () => {} );
	}
	const cod = page.getByLabel( 'Cash on delivery' );
	if ( await cod.count() ) await cod.first().check().catch( () => {} );
}

( async () => {
	const browser = await chromium.launch();

	// ------------------------------------------------------------ 1. referral link → block checkout
	console.log( '\n== Referral link → block checkout' );
	{
		const ctx = await browser.newContext();
		const page = await ctx.newPage();
		await page.goto( `${ BASE }/?ref=bob` );
		check( ! page.url().includes( 'ref=' ), 'Referral parameter removed after redirect' );
		const cookie = ( await ctx.cookies() ).find( ( c ) => c.name === 'wcpp_ref' );
		check( !! cookie && cookie.value.startsWith( 'bob' ), 'wcpp_ref cookie set for partner bob' );
		check( !! cookie && cookie.httpOnly, 'Cookie is HttpOnly' );

		await page.goto( `${ BASE }/?add-to-cart=${ PRODUCT_ID }` );
		const email = `wcpptest-e2e-${ Date.now() }@example.test`;
		await fillCheckout( page, email );
		await page.click( '.wc-block-components-checkout-place-order-button' );
		await page.waitForURL( /order-received/, { timeout: 30000 } ).catch( () => {} );
		await page.screenshot( { path: `${ SHOTS }/checkout-result.png`, fullPage: true } );
		check( /order-received/.test( page.url() ), 'Order placed through the block checkout' );

		const orderId = ( page.url().match( /order-received\/(\d+)/ ) || [] )[ 1 ];
		if ( orderId ) {
			const meta = wp( 'eval', `$o=wc_get_order(${ orderId }); echo $o->get_meta('_wcpp_method'),'|',$o->get_meta('_wcpp_partner_id'),'|',$o->get_status();` );
			const [ method, partnerId, status ] = meta.split( '|' );
			const bobId = sql( "SELECT id FROM wp_wcpp_partners WHERE code='bob'" );
			check( method === 'cookie' && partnerId === bobId, `Order #${ orderId } credited to bob via cookie (${ meta })` );
			const rows = sql( `SELECT CONCAT(partner_id,':',type,':',amount,':',status) FROM wp_wcpp_commissions WHERE order_id=${ orderId } ORDER BY level` );
			console.log( '    commissions:', rows.replace( /\n/g, ', ' ) || '(none)' );
			if ( status === 'processing' ) {
				check( rows.includes( ':direct:' ) && rows.includes( ':override:' ), 'Direct and upline commissions created for the paid order' );
			} else {
				wp( 'wc', 'shop_order', 'update', orderId, '--status=processing', '--user=admin' );
				const rows2 = sql( `SELECT type FROM wp_wcpp_commissions WHERE order_id=${ orderId }` );
				check( rows2.includes( 'direct' ), 'Commissions created once the order is marked paid' );
			}
		}
		await ctx.close();
	}

	// ------------------------------------------------------------ 2. invite link → register → downline
	console.log( '\n== Invite link → register → joins bob\'s team' );
	{
		const ctx = await browser.newContext();
		const page = await ctx.newPage();
		await page.goto( `${ BASE }/join/bob/` );
		check( page.url().includes( '/my-account/partner' ), 'Invite link lands on the partner page' );
		const email = `wcpptest-recruit-${ Date.now() }@example.test`;
		await page.fill( '#reg_email', email );
		if ( await page.$( '#reg_password' ) ) {
			// WooCommerce's strength meter (zxcvbn) loads lazily and blocks submit until it has scored the password.
			await page.waitForFunction( () => typeof window.zxcvbn === 'function', null, { timeout: 15000 } ).catch( () => {} );
			await page.locator( '#reg_password' ).pressSequentially( 'Xq9#vL2!mZ7$pR4wT-recruit', { delay: 5 } );
			await page.waitForTimeout( 300 );
		}
		check( await page.isChecked( 'input[name="wcpp_join"]' ), '"Join the Partner Program" is ticked' );
		await page.locator( 'input[name="wcpp_consent"]' ).evaluate( ( el ) => { el.checked = true; } );
		await Promise.all( [ page.waitForNavigation( { timeout: 20000 } ).catch( () => {} ), page.click( 'button[name="register"]' ) ] );
		await page.goto( `${ BASE }/my-account/partner/` );
		await page.screenshot( { path: `${ SHOTS }/recruit-dashboard.png`, fullPage: true } );
		check( ( await page.locator( '.wcpp-tabs' ).count() ) > 0, 'New recruit sees the partner dashboard' );
		const parent = sql( `SELECT p.parent_id=(SELECT id FROM wp_wcpp_partners WHERE code='bob') FROM wp_wcpp_partners p JOIN wp_users u ON u.ID=p.user_id WHERE u.user_email='${ email }'` );
		check( parent === '1', 'Recruit\'s upline is bob' );
		await ctx.close();
	}

	// ------------------------------------------------------------ 3. partner dashboard screenshots
	console.log( '\n== Partner dashboard (bob)' );
	{
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 } );
		const page = await ctx.newPage();
		await page.goto( `${ BASE }/my-account/` );
		await page.fill( '#username', 'wcpptest-bob' );
		await page.fill( '#password', 'bobpass123' );
		await page.click( 'button[name="login"]' );
		await page.waitForLoadState( 'networkidle' );
		let partnerClean = true;
		for ( const tab of [ 'dashboard', 'links', 'materials', 'customers', 'downline', 'commissions', 'payouts' ] ) {
			await page.goto( `${ BASE }/my-account/partner/?tab=${ tab }` );
			if ( /Fatal error|<b>Warning<\/b>|<b>Notice<\/b>/.test( await page.content() ) ) {
				partnerClean = false;
				console.log( '    PHP error on partner tab', tab );
			}
			await page.screenshot( { path: `${ SHOTS }/partner-${ tab }.png`, fullPage: true } );
		}
		check( partnerClean, 'No PHP errors on partner pages' );
		await page.goto( `${ BASE }/my-account/partner/?tab=links` );
		if ( await page.$( '#wcpp-product-pick' ) ) {
			await page.selectOption( '#wcpp-product-pick', { index: 1 } );
			const link = await page.inputValue( '#wcpp-link-product' );
			const wa = await page.getAttribute( '#wcpp-product-wa', 'href' );
			check( link.includes( 'ref=bob' ) && wa.startsWith( 'https://wa.me/?text=' ), 'Product picker builds a link with the partner code and a WhatsApp share' );
		}
		await page.goto( `${ BASE }/my-account/partner/?tab=materials` );
		const msg = await page.locator( '.wcpp-message textarea' ).first().inputValue().catch( () => '' );
		check( msg.includes( 'ref=bob' ), 'Share kit messages include the partner\'s link' );
		await ctx.close();
	}

	// ------------------------------------------------------------ 4. admin screens
	console.log( '\n== Admin screens' );
	{
		const ctx = await browser.newContext( { viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 } );
		const page = await ctx.newPage();
		await page.goto( `${ BASE }/wp-login.php` );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'admin' );
		await page.click( '#wp-submit' );
		await page.waitForLoadState( 'networkidle' );
		const screens = {
			overview: '/wp-admin/admin.php?page=wcpp',
			partners: '/wp-admin/admin.php?page=wcpp&tab=partners',
			commissions: '/wp-admin/admin.php?page=wcpp&tab=commissions',
			payouts: '/wp-admin/admin.php?page=wcpp&tab=payouts',
			settings: '/wp-admin/admin.php?page=wc-settings&tab=wcpp',
		};
		// Manual payout: make bob's balance payable, record it with a bank reference.
		wp( 'eval', "$s=get_option('wcpp_settings'); $s['payout_min']='1'; update_option('wcpp_settings',$s);" );
		sql( "UPDATE wp_wcpp_commissions c JOIN wp_wcpp_partners p ON p.id=c.partner_id SET c.status='approved' WHERE p.code='bob' AND c.status='pending'" );
		const before = sql( "SELECT ROUND(SUM(amount),2) FROM wp_wcpp_commissions c JOIN wp_wcpp_partners p ON p.id=c.partner_id WHERE p.code='bob' AND c.status='approved' AND c.payout_id IS NULL" );
		await page.goto( `${ BASE }/wp-admin/admin.php?page=wcpp&tab=payouts` );
		const bobId = sql( "SELECT id FROM wp_wcpp_partners WHERE code='bob'" );
		const form = page.locator( `#wcpp-pay-${ bobId }` );
		check( ( await form.count() ) === 1, `Bob is listed as ready to pay (RM ${ before })` );
		await page.screenshot( { path: `${ SHOTS }/admin-payouts-ready.png`, fullPage: true } );
		page.once( 'dialog', ( d ) => d.accept() );
		await form.locator( 'input[name="bank_reference"]' ).fill( 'CIMB-TEST-778899' );
		await Promise.all( [ page.waitForNavigation(), form.locator( 'button' ).click() ] );
		const payout = sql( "SELECT CONCAT(ROUND(amount,2),'|',reference,'|',IFNULL(recorded_by,'')) FROM wp_wcpp_payouts WHERE partner_id=" + bobId + " ORDER BY id DESC LIMIT 1" );
		check( payout === `${ before }|CIMB-TEST-778899|1`, `Payout recorded with bank reference and admin user (${ payout })` );
		const left = sql( "SELECT COUNT(*) FROM wp_wcpp_commissions c JOIN wp_wcpp_partners p ON p.id=c.partner_id WHERE p.code='bob' AND c.status='approved' AND c.payout_id IS NULL" );
		check( left === '0', 'Bob\'s approved commissions are now marked paid' );
		check( ( await page.locator( '.notice-success' ).count() ) > 0, 'Success notice shown' );

		const alice = sql( "SELECT id FROM wp_wcpp_partners WHERE code='alice'" );
		screens[ 'partner-edit' ] = `/wp-admin/admin.php?page=wcpp&tab=partners&action=edit&id=${ alice }`;
		let clean = true;
		for ( const [ name, url ] of Object.entries( screens ) ) {
			await page.goto( BASE + url );
			const html = await page.content();
			if ( /Fatal error|<b>Warning<\/b>|<b>Notice<\/b>/.test( html ) ) {
				clean = false;
				console.log( '    PHP error on', name );
			}
			await page.screenshot( { path: `${ SHOTS }/admin-${ name }.png`, fullPage: true } );
		}
		check( clean, 'Admin screens render without PHP errors' );

		// Bulk actions on the commissions list (regression: the list table's own nonce used to clash with ours).
		const pendingId = sql( "SELECT id FROM wp_wcpp_commissions WHERE status IN ('pending','approved') AND type<>'adjustment' ORDER BY id DESC LIMIT 1" );
		if ( pendingId ) {
			await page.goto( `${ BASE }/wp-admin/admin.php?page=wcpp&tab=commissions` );
			await page.check( `tbody#the-list input[name="ids[]"][value="${ pendingId }"]` );
			await page.selectOption( '#bulk-action-selector-top', 'reject' );
			await Promise.all( [ page.waitForNavigation(), page.click( '#doaction' ) ] );
			check( page.url().includes( 'tab=commissions' ) && ( await page.content() ).includes( '1 item updated' ), 'Bulk action on commissions works and returns to the list' );
			check( 'rejected' === sql( `SELECT status FROM wp_wcpp_commissions WHERE id=${ pendingId }` ), 'Bulk-rejected commission saved as rejected' );
		}

		// Share kit page and product rate field render.
		await page.goto( `${ BASE }/wp-admin/admin.php?page=wcpp&tab=materials` );
		check( !! ( await page.$( '#wcpp-add-banners' ) ), 'Share kit admin page renders' );
		await page.goto( `${ BASE }/wp-admin/post.php?post=${ PRODUCT_ID }&action=edit` );
		check( !! ( await page.$( '#_wcpp_rate_direct' ) ), 'Partner rate field shown on the product screen' );
		await ctx.close();
	}

	await browser.close();
	console.log( failures ? `\n${ failures } check(s) failed` : '\nAll browser checks passed' );
	process.exit( failures ? 1 : 0 );
} )();
