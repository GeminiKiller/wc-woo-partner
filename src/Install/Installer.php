<?php
namespace WCPP\Install;

use WCPP\Commission\Lifecycle;
use WCPP\Frontend\MyAccount;
use WCPP\Settings;
use WCPP\Tracking\ReferralRouter;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public static function activate(): void {
		self::create_tables();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}
		// Register rewrite rules before flushing.
		ReferralRouter::add_rewrites();
		MyAccount::add_endpoint();
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Lifecycle::HOOK );
		}
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'wcpp_db_version' ) !== WCPP_DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( Schema::sql() as $sql ) {
			dbDelta( $sql );
		}
		update_option( 'wcpp_db_version', WCPP_DB_VERSION );
		update_option( 'wcpp_flush_rewrite', 'yes' );
	}
}
