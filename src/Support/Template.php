<?php
namespace WCPP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Template loader. Themes can override files in yourtheme/wc-partner-program/.
 */
final class Template {

	public static function render( string $name, array $args = array() ): void {
		wc_get_template( $name, $args, 'wc-partner-program/', WCPP_DIR . 'templates/' );
	}

	public static function html( string $name, array $args = array() ): string {
		return wc_get_template_html( $name, $args, 'wc-partner-program/', WCPP_DIR . 'templates/' );
	}
}
