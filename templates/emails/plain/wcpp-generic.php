<?php
/**
 * Generic Partner Program email (plain text).
 *
 * @var string     $email_heading
 * @var string[]   $lines
 * @var array|null $button
 * @var string     $additional
 */
defined( 'ABSPATH' ) || exit;

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n";
echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

foreach ( $lines as $line ) {
	echo esc_html( wp_strip_all_tags( $line ) ) . "\n\n";
}
if ( $button ) {
	echo esc_html( $button[1] ) . ': ' . esc_url_raw( $button[0] ) . "\n\n";
}
if ( $additional ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
