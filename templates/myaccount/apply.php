<?php
/**
 * Apply / join form for logged-in non-partners.
 *
 * @var WCPP\Domain\Partner|null $inviter
 * @var bool                     $open
 * @var WP_User                  $user
 */
use WCPP\Frontend\Forms;
use WCPP\Partners\Invitations;

defined( 'ABSPATH' ) || exit;
?>
<div class="wcpp wcpp-apply">
	<?php if ( $inviter ) : ?>
		<h3><?php esc_html_e( 'Join the Partner Program', 'wc-partner-program' ); ?></h3>
		<p>
			<?php
			/* translators: %s: inviter name */
			printf( esc_html__( 'You were invited by %s. Join to get your own referral link and earn commission on every sale you bring in.', 'wc-partner-program' ), '<strong>' . esc_html( $inviter->display_name() ) . '</strong>' );
			?>
		</p>
		<form method="post" class="wcpp-form">
			<?php Invitations::consent_field(); ?>
			<?php Forms::nonce_field( 'join' ); ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Join now', 'wc-partner-program' ); ?></button></p>
		</form>
	<?php elseif ( $open ) : ?>
		<h3><?php esc_html_e( 'Become a partner', 'wc-partner-program' ); ?></h3>
		<p><?php esc_html_e( 'Earn commission on every sale you refer. Tell us a little about yourself and we will review your application.', 'wc-partner-program' ); ?></p>
		<form method="post" class="wcpp-form">
			<p class="form-row form-row-wide">
				<label for="wcpp_phone"><?php esc_html_e( 'Phone number', 'wc-partner-program' ); ?>&nbsp;<span class="required">*</span></label>
				<input type="tel" class="input-text" name="wcpp_phone" id="wcpp_phone" required value="<?php echo esc_attr( get_user_meta( $user->ID, 'billing_phone', true ) ); ?>" />
			</p>
			<p class="form-row form-row-wide">
				<label for="wcpp_website"><?php esc_html_e( 'Website or social media profile', 'wc-partner-program' ); ?></label>
				<input type="url" class="input-text" name="wcpp_website" id="wcpp_website" placeholder="https://" />
			</p>
			<p class="form-row form-row-wide">
				<label for="wcpp_promotion"><?php esc_html_e( 'How will you promote our products?', 'wc-partner-program' ); ?>&nbsp;<span class="required">*</span></label>
				<textarea name="wcpp_promotion" id="wcpp_promotion" rows="4" required></textarea>
			</p>
			<?php Invitations::consent_field(); ?>
			<?php Forms::nonce_field( 'apply' ); ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Submit application', 'wc-partner-program' ); ?></button></p>
		</form>
	<?php else : ?>
		<p><?php esc_html_e( 'Our Partner Program is by invitation only. Ask an existing partner for an invite link.', 'wc-partner-program' ); ?></p>
	<?php endif; ?>
</div>
