<?php
namespace WCPP;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module together.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function boot(): void {
		Install\Installer::maybe_upgrade();

		add_action( 'init', array( $this, 'load_textdomain' ) );

		( new Tracking\ReferralRouter() )->register();
		( new Partners\Invitations() )->register();
		( new Integration\Checkout() )->register();
		( new Integration\OrderStatus() )->register();
		( new Integration\Coupons() )->register();
		( new Commission\Lifecycle() )->register();
		( new Commission\FraudCheck() )->register();
		( new Frontend\MyAccount() )->register();
		( new Frontend\Shortcodes() )->register();
		( new Emails\EmailsRegistry() )->register();
		( new Privacy\Privacy() )->register();

		if ( is_admin() ) {
			( new Admin\Menu() )->register();
			( new Admin\OrderMetaBox() )->register();
			( new Admin\ProductRates() )->register();
			( new Admin\Actions() )->register();
			add_filter(
				'woocommerce_get_settings_pages',
				static function ( array $pages ): array {
					$pages[] = new Admin\SettingsPage();
					return $pages;
				}
			);
			add_filter(
				'plugin_action_links_' . plugin_basename( WCPP_FILE ),
				static function ( array $links ): array {
					array_unshift(
						$links,
						'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=wcpp' ) ) . '">' . esc_html__( 'Settings', 'wc-partner-program' ) . '</a>',
						'<a href="' . esc_url( admin_url( 'admin.php?page=wcpp' ) ) . '">' . esc_html__( 'Partners', 'wc-partner-program' ) . '</a>'
					);
					return $links;
				}
			);
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'wcpp', Cli::class );
		}
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'wc-partner-program', false, dirname( plugin_basename( WCPP_FILE ) ) . '/languages' );
	}
}
