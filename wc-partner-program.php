<?php
/**
 * Plugin Name:       Partner Program for WooCommerce
 * Description:       Partner (affiliate) program with 1-level downlines, commissions, payouts and reporting.
 * Version:           0.2.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 * Text Domain:       wc-partner-program
 * Domain Path:       /languages
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 */

defined( 'ABSPATH' ) || exit;

define( 'WCPP_VERSION', '0.2.1' );
define( 'WCPP_DB_VERSION', '2' );
define( 'WCPP_FILE', __FILE__ );
define( 'WCPP_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCPP_URL', plugin_dir_url( __FILE__ ) );

// PSR-4 autoloader for the WCPP\ namespace (no Composer needed at runtime).
spl_autoload_register(
	static function ( string $class ): void {
		if ( 0 !== strpos( $class, 'WCPP\\' ) ) {
			return;
		}
		$file = WCPP_DIR . 'src/' . str_replace( '\\', '/', substr( $class, 5 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// Declare compatibility with HPOS and the Cart/Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \WCPP\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \WCPP\Install\Installer::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Partner Program for WooCommerce needs WooCommerce to be active.', 'wc-partner-program' ) . '</p></div>';
				}
			);
			return;
		}
		\WCPP\Plugin::instance()->boot();
	},
	20
);
