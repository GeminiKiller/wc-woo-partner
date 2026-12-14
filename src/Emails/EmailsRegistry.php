<?php
namespace WCPP\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's emails under WooCommerce → Settings → Emails.
 */
final class EmailsRegistry {

	public function register(): void {
		add_filter( 'woocommerce_email_classes', array( $this, 'add' ) );
	}

	public function add( array $emails ): array {
		require_once __DIR__ . '/classes.php';
		foreach ( Mailer::map() as $class ) {
			$emails[ $class ] = new $class();
		}
		return $emails;
	}
}
