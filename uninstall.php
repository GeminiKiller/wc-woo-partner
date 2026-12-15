<?php
/**
 * Removes plugin data only when "Delete data on uninstall" is enabled.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wcpp_settings = get_option( 'wcpp_settings', array() );
if ( ! is_array( $wcpp_settings ) || 'yes' !== ( $wcpp_settings['delete_data_on_uninstall'] ?? 'no' ) ) {
	return;
}

global $wpdb;
foreach ( array( 'partners', 'referrals', 'commissions', 'customer_links', 'clicks', 'payouts', 'audit_log' ) as $wcpp_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wcpp_{$wcpp_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
delete_option( 'wcpp_settings' );
delete_option( 'wcpp_db_version' );
delete_option( 'wcpp_flush_rewrite' );
delete_option( 'wcpp_materials' );
delete_metadata( 'user', 0, '_wcpp_ip_hashes', '', true );
delete_metadata( 'post', 0, '_wcpp_rate_direct', '', true );
delete_metadata( 'post', 0, '_wcpp_rate_override', '', true );
delete_metadata( 'term', 0, '_wcpp_rate_direct', '', true );
delete_metadata( 'term', 0, '_wcpp_rate_override', '', true );
