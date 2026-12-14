<?php
/**
 * @var WCPP\Domain\Partner $partner
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="wcpp wcpp-inactive">
	<?php if ( WCPP\Domain\Partner::SUSPENDED === $partner->status ) : ?>
		<p><?php esc_html_e( 'Your partner account is currently suspended. Please contact us for details.', 'wc-partner-program' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Your partner application was not approved.', 'wc-partner-program' ); ?></p>
	<?php endif; ?>
</div>
