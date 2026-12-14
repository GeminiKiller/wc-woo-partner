<?php
/**
 * Generic Partner Program email (HTML).
 *
 * Override: yourtheme/wc-partner-program/emails/wcpp-generic.php
 *
 * @var string     $email_heading
 * @var string[]   $lines   Trusted HTML lines (escaped when built).
 * @var array|null $button  [url, label]
 * @var string     $additional
 * @var WC_Email   $email
 */
defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );

foreach ( $lines as $line ) {
	echo '<p>' . wp_kses_post( $line ) . '</p>';
}

if ( $button ) {
	printf(
		'<p style="margin:24px 0;"><a href="%1$s" style="display:inline-block;padding:12px 20px;background:%3$s;color:#ffffff;text-decoration:none;border-radius:4px;font-weight:bold;">%2$s</a></p>',
		esc_url( $button[0] ),
		esc_html( $button[1] ),
		esc_attr( get_option( 'woocommerce_email_base_color', '#7f54b3' ) )
	);
}

if ( $additional ) {
	echo wp_kses_post( wpautop( wptexturize( $additional ) ) );
}

do_action( 'woocommerce_email_footer', $email );
