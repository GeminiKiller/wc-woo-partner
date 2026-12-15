<?php
/**
 * Ready-made messages and banners for partners to share.
 *
 * @var WCPP\Domain\Partner $partner
 * @var array               $messages [{title, text}]
 * @var array               $banners  [{id, url, width, height, name}]
 */
use WCPP\Support\Materials;

defined( 'ABSPATH' ) || exit;

$link = $partner->referral_url();
$alt  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
?>
<h3><?php esc_html_e( 'Ready-made messages', 'wc-partner-program' ); ?></h3>
<?php if ( $messages ) : ?>
	<p><?php esc_html_e( 'Your link is already in each message. Copy one, or send it straight to WhatsApp or Telegram.', 'wc-partner-program' ); ?></p>
	<?php foreach ( $messages as $i => $m ) : ?>
		<div class="wcpp-message">
			<?php if ( $m['title'] ) : ?>
				<label for="wcpp-msg-<?php echo (int) $i; ?>"><?php echo esc_html( $m['title'] ); ?></label>
			<?php endif; ?>
			<textarea id="wcpp-msg-<?php echo (int) $i; ?>" rows="3" readonly><?php echo esc_textarea( $m['text'] ); ?></textarea>
			<div class="wcpp-share">
				<button type="button" class="button wcpp-copy-btn" data-target="wcpp-msg-<?php echo (int) $i; ?>"><?php esc_html_e( 'Copy', 'wc-partner-program' ); ?></button>
				<a class="button wcpp-share--wa" target="_blank" rel="noopener" href="<?php echo esc_url( Materials::whatsapp_url( $m['text'] ) ); ?>">WhatsApp</a>
				<a class="button wcpp-share--tg" target="_blank" rel="noopener" href="<?php echo esc_url( Materials::telegram_url( $link, $m['text'] ) ); ?>">Telegram</a>
			</div>
		</div>
	<?php endforeach; ?>
<?php else : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No messages yet.', 'wc-partner-program' ); ?></p>
<?php endif; ?>

<h3><?php esc_html_e( 'Banners', 'wc-partner-program' ); ?></h3>
<?php if ( $banners ) : ?>
	<p><?php esc_html_e( 'Download an image to post on social media with your link, or copy the code to put it on your website or blog.', 'wc-partner-program' ); ?></p>
	<div class="wcpp-banner-grid">
		<?php foreach ( $banners as $b ) : ?>
			<?php $embed = '<a href="' . esc_url( $link ) . '"><img src="' . esc_url( $b['url'] ) . '" width="' . (int) $b['width'] . '" height="' . (int) $b['height'] . '" alt="' . esc_attr( $alt ) . '" /></a>'; ?>
			<figure class="wcpp-banner-card">
				<img src="<?php echo esc_url( $b['url'] ); ?>" alt="<?php echo esc_attr( $b['name'] ); ?>" loading="lazy" />
				<figcaption>
					<span class="wcpp-meta"><?php echo esc_html( $b['width'] . ' × ' . $b['height'] ); ?></span>
					<a class="button" href="<?php echo esc_url( $b['url'] ); ?>" download><?php esc_html_e( 'Download', 'wc-partner-program' ); ?></a>
					<textarea id="wcpp-banner-<?php echo (int) $b['id']; ?>" class="wcpp-visually-hidden" readonly><?php echo esc_textarea( $embed ); ?></textarea>
					<button type="button" class="button wcpp-copy-btn" data-target="wcpp-banner-<?php echo (int) $b['id']; ?>"><?php esc_html_e( 'Copy website code', 'wc-partner-program' ); ?></button>
				</figcaption>
			</figure>
		<?php endforeach; ?>
	</div>
<?php else : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No banners yet.', 'wc-partner-program' ); ?></p>
<?php endif; ?>
