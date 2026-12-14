<?php
/**
 * @var WCPP\Domain\Partner $partner
 */
use WCPP\Frontend\Forms;

defined( 'ABSPATH' ) || exit;

$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
?>
<h3><?php esc_html_e( 'Referral links', 'wc-partner-program' ); ?></h3>
<p><?php esc_html_e( 'Anyone who buys within the cookie period after clicking your link earns you commission. Customers you bring in stay linked to you for future orders.', 'wc-partner-program' ); ?></p>

<div class="wcpp-copy-row">
	<label for="wcpp-link-home"><?php esc_html_e( 'Home page', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-home" type="text" readonly value="<?php echo esc_attr( $partner->referral_url() ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-home"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
</div>
<div class="wcpp-copy-row">
	<label for="wcpp-link-shop"><?php esc_html_e( 'Shop page', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-shop" type="text" readonly value="<?php echo esc_attr( $partner->referral_url( $shop ) ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-shop"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
</div>
<div class="wcpp-copy-row">
	<label for="wcpp-link-builder"><?php esc_html_e( 'Any product or page: paste its address', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-builder" type="url" placeholder="<?php echo esc_attr( home_url( '/product/…' ) ); ?>" data-code="<?php echo esc_attr( $partner->code ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-builder" data-build="1"><?php esc_html_e( 'Copy with my code', 'wc-partner-program' ); ?></button>
	</div>
</div>
<p class="wcpp-meta">
	<?php
	/* translators: %s: partner code */
	printf( esc_html__( 'Your partner code: %s', 'wc-partner-program' ), '<code>' . esc_html( $partner->code ) . '</code>' );
	?>
</p>

<h3><?php esc_html_e( 'Invite partners to your team', 'wc-partner-program' ); ?></h3>
<p><?php esc_html_e( 'People who join through your invite link become your team. You earn commission on their referred sales and on their own purchases.', 'wc-partner-program' ); ?></p>
<div class="wcpp-copy-row">
	<label for="wcpp-link-invite"><?php esc_html_e( 'Invite link', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-invite" type="text" readonly value="<?php echo esc_attr( $partner->invite_url() ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-invite"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
</div>

<form method="post" class="wcpp-form wcpp-invite-form">
	<p class="form-row form-row-wide">
		<label for="wcpp_invite_email"><?php esc_html_e( 'Send an invitation by email', 'wc-partner-program' ); ?></label>
		<input type="email" class="input-text" name="wcpp_invite_email" id="wcpp_invite_email" placeholder="friend@example.com" required />
	</p>
	<p class="form-row form-row-wide">
		<label for="wcpp_invite_message"><?php esc_html_e( 'Personal message (optional)', 'wc-partner-program' ); ?></label>
		<textarea name="wcpp_invite_message" id="wcpp_invite_message" rows="2" maxlength="500"></textarea>
	</p>
	<?php Forms::nonce_field( 'invite' ); ?>
	<p><button type="submit" class="button"><?php esc_html_e( 'Send invite', 'wc-partner-program' ); ?></button></p>
</form>
