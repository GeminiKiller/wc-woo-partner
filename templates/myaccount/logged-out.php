<?php
/**
 * Partner area for logged-out visitors.
 *
 * @var WCPP\Domain\Partner|null $inviter
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wcpp wcpp-logged-out">
	<?php if ( $inviter ) : ?>
		<p class="wcpp-invited">
			<?php
			/* translators: %s: inviter name */
			printf( esc_html__( '%s has invited you to join our Partner Program.', 'wc-partner-program' ), '<strong>' . esc_html( $inviter->display_name() ) . '</strong>' );
			?>
		</p>
	<?php endif; ?>
	<p><?php esc_html_e( 'Please log in or create an account to join the Partner Program.', 'wc-partner-program' ); ?></p>
	<p><a class="button" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'Log in / Register', 'wc-partner-program' ); ?></a></p>
</div>
