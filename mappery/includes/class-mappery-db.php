<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom table storage for post markers.
 */
class Mappery_DB {

	const DB_VERSION = '1';

	const SOURCES = array( 'manual', 'opencage', 'import' );

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'mappery_marker';
	}

	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			place_name varchar(255) NOT NULL DEFAULT '',
			latitude decimal(10,7) NOT NULL,
			longitude decimal(10,7) NOT NULL,
			geocode_source varchar(20) NOT NULL DEFAULT 'manual',
			geocode_confidence tinyint(3) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_id (post_id)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( 'mappery_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'mappery_db_version' ) !== self::DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * @return object|null Row with post_id, place_name, latitude, longitude,
	 *                     geocode_source, geocode_confidence.
	 */
	public static function get_marker( $post_id ) {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d", $post_id )
		);
	}

	public static function upsert_marker( $post_id, $place_name, $latitude, $longitude, $source = 'manual', $confidence = null ) {
		global $wpdb;
		$table = self::table_name();

		if ( ! in_array( $source, self::SOURCES, true ) ) {
			$source = 'manual';
		}
		$now = current_time( 'mysql', true );

		return $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table}
					(post_id, place_name, latitude, longitude, geocode_source, geocode_confidence, created_at, updated_at)
				VALUES (%d, %s, %f, %f, %s, " . ( null === $confidence ? 'NULL' : '%d' ) . ", %s, %s)
				ON DUPLICATE KEY UPDATE
					place_name = VALUES(place_name),
					latitude = VALUES(latitude),
					longitude = VALUES(longitude),
					geocode_source = VALUES(geocode_source),
					geocode_confidence = VALUES(geocode_confidence),
					updated_at = VALUES(updated_at)",
				null === $confidence
					? array( $post_id, $place_name, $latitude, $longitude, $source, $now, $now )
					: array( $post_id, $place_name, $latitude, $longitude, $source, $confidence, $now, $now )
			)
		);
	}

	public static function delete_marker( $post_id ) {
		global $wpdb;
		return $wpdb->delete( self::table_name(), array( 'post_id' => $post_id ), array( '%d' ) );
	}

	/**
	 * All markers whose post is published, for the public map.
	 *
	 * @return object[]
	 */
	public static function get_published_markers() {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_results(
			"SELECT m.post_id, m.place_name, m.latitude, m.longitude
			 FROM {$table} m
			 INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			 WHERE p.post_status = 'publish'"
		);
	}
}
