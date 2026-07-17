<?php
/**
 * Runs when the plugin is deleted from the admin. Only removes data when the
 * "Remove all Mappery data when the plugin is deleted" setting is enabled
 * (Settings → Mappery); otherwise everything is kept for a later reinstall.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( '1' !== (string) get_option( 'mappery_delete_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mappery_marker" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$map_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'mappery_map'" );
foreach ( $map_ids as $map_id ) {
	wp_delete_post( (int) $map_id, true );
}

delete_option( 'mappery_db_version' );
delete_option( 'mappery_opencage_api_key' );
delete_option( 'mappery_thunderforest_api_key' );
delete_option( 'mappery_delete_data_on_uninstall' );
