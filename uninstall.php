<?php
/**
 * Removes all plugin data on uninstall.
 *
 * @package OncePop
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'gcp_settings' );
delete_option( 'gcp_db_version' );
wp_clear_scheduled_hook( 'gcp_daily_cleanup' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup of this plugin's transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_gcp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_gcp_' ) . '%'
	)
);

// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}gcp_visitors" );
