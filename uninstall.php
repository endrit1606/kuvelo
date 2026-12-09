<?php
/**
 * Removes all plugin data on uninstall.
 *
 * @package Kuvelo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'kuvelo_settings' );
delete_option( 'kuvelo_db_version' );
wp_clear_scheduled_hook( 'kuvelo_daily_cleanup' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup of this plugin's transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_kuvelo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_kuvelo_' ) . '%'
	)
);

// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kuvelo_visitors" );
