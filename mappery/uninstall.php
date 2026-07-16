<?php
/**
 * Runs when the plugin is deleted from the admin. Removes the marker table
 * and all plugin options.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mappery_marker" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

delete_option( 'mappery_db_version' );
delete_option( 'mappery_opencage_api_key' );
delete_option( 'mappery_thunderforest_api_key' );
