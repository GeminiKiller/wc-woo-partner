<?php
/**
 * @var WCPP\Domain\Partner $partner
 * @var array               $products  [{name, url, rate}]
 * @var float               $rate      partner's own direct rate
 */
use WCPP\Frontend\Forms;
use WCPP\Support\Materials;

defined( 'ABSPATH' ) || exit;

$shop     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
$products = $products ?? array();
$home     = $partner->referral_url();
$pitch    = sprintf( /* translators: 1: store name, 2: link */ __( 'Check out %1$s: %2$s', 'wc-partner-program' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $home );
?>
<h3><?php esc_html_e( 'Referral links', 'wc-partner-program' ); ?></h3>
<p><?php esc_html_e( 'Anyone who buys within the cookie period after clicking your link earns you commission. Customers you bring in stay linked to you for future orders.', 'wc-partner-program' ); ?></p>

<div class="wcpp-copy-row">
	<label for="wcpp-link-home"><?php esc_html_e( 'Home page', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-home" type="text" readonly value="<?php echo esc_attr( $partner->referral_url() ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-home"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
	<div class="wcpp-share">
		<span><?php esc_html_e( 'Share:', 'wc-partner-program' ); ?></span>
		<a class="button wcpp-share--wa" target="_blank" rel="noopener" href="<?php echo esc_url( Materials::whatsapp_url( $pitch ) ); ?>">WhatsApp</a>
		<a class="button wcpp-share--fb" target="_blank" rel="noopener" href="<?php echo esc_url( Materials::facebook_url( $home ) ); ?>">Facebook</a>
		<a class="button wcpp-share--tg" target="_blank" rel="noopener" href="<?php echo esc_url( Materials::telegram_url( $home, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ); ?>">Telegram</a>
	</div>
</div>
<div class="wcpp-copy-row">
	<label for="wcpp-link-shop"><?php esc_html_e( 'Shop page', 'wc-partner-program' ); ?></label>
	<div class="wcpp-copy">
		<input id="wcpp-link-shop" type="text" readonly value="<?php echo esc_attr( $partner->referral_url( $shop ) ); ?>" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-shop"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
	</div>
</div>
<?php if ( $products ) : ?>
<div class="wcpp-copy-row wcpp-product-picker">
	<label for="wcpp-product-pick"><?php esc_html_e( 'Link to a product', 'wc-partner-program' ); ?></label>
	<select id="wcpp-product-pick">
		<option value=""><?php esc_html_e( '— Choose a product —', 'wc-partner-program' ); ?></option>
		<?php foreach ( $products as $p ) : ?>
			<option value="<?php echo esc_attr( $p['url'] ); ?>" data-name="<?php echo esc_attr( $p['name'] ); ?>">
				<?php
				/* translators: 1: product name, 2: commission rate */
				echo esc_html( sprintf( __( '%1$s — you earn %2$s%%', 'wc-partner-program' ), $p['name'], wc_format_localized_decimal( (string) $p['rate'] ) ) );
				?>
			</option>
		<?php endforeach; ?>
	</select>
	<div class="wcpp-copy" hidden>
		<input id="wcpp-link-product" type="text" readonly value="" />
		<button type="button" class="button wcpp-copy-btn" data-target="wcpp-link-product"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
		<a class="button wcpp-share--wa" id="wcpp-product-wa" target="_blank" rel="noopener" href="#">WhatsApp</a>
	</div>
</div>
<?php endif; ?>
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
