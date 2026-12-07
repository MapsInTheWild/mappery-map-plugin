<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom table storage for post markers. A post can have any number of
 * markers (since schema v2).
 */
class Mappery_DB {

	const DB_VERSION = '2';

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
			KEY post_id (post_id)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( 'mappery_db_version', self::DB_VERSION );
	}

	/**
	 * Activation hook and upgrade path: always migrate before dbDelta, so
	 * the schema version is only recorded once the table really matches it.
	 */
	public static function install() {
		self::migrate();
		self::create_table();
	}

	public static function maybe_upgrade() {
		if ( self::DB_VERSION === get_option( 'mappery_db_version' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Explicit migrations dbDelta cannot express. Runs before dbDelta.
	 *
	 * Inspects the actual table rather than trusting the stored version
	 * option, which may be missing or stale (e.g. a reactivation over a
	 * table left behind by an older version).
	 */
	private static function migrate() {
		global $wpdb;
		$table = self::table_name();

		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return; // Fresh install: dbDelta creates the table.
		}

		// v1 → v2: post_id was UNIQUE (one marker per post). dbDelta never
		// drops indexes, so convert it to a plain index by hand.
		$unique = $wpdb->get_row( "SHOW INDEX FROM {$table} WHERE Key_name = 'post_id' AND Non_unique = 0" );
		if ( $unique ) {
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX post_id, ADD INDEX post_id (post_id)" );
		}
	}

	/**
	 * All markers for one post, oldest first.
	 *
	 * @return object[]
	 */
	public static function get_markers( $post_id ) {
		global $wpdb;
		$table = self::table_name();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id ASC", $post_id )
		);
	}

	public static function add_marker( $post_id, $place_name, $latitude, $longitude, $source = 'manual', $confidence = null ) {
		global $wpdb;

		if ( ! in_array( $source, self::SOURCES, true ) ) {
			$source = 'manual';
		}
		$now = current_time( 'mysql', true );

		$data = array(
			'post_id'        => (int) $post_id,
			'place_name'     => (string) $place_name,
			'latitude'       => (float) $latitude,
			'longitude'      => (float) $longitude,
			'geocode_source' => $source,
			'created_at'     => $now,
			'updated_at'     => $now,
		);
		$formats = array( '%d', '%s', '%f', '%f', '%s', '%s', '%s' );

		if ( null !== $confidence ) {
			$data['geocode_confidence'] = (int) $confidence;
			$formats[]                  = '%d';
		}

		return $wpdb->insert( self::table_name(), $data, $formats );
	}

	/**
	 * Replace all markers of a post with the given set.
	 *
	 * @param array[] $markers Each: place_name, latitude, longitude,
	 *                         geocode_source, geocode_confidence (null ok).
	 */
	public static function replace_markers( $post_id, array $markers ) {
		self::delete_markers( $post_id );
		foreach ( $markers as $marker ) {
			self::add_marker(
				$post_id,
				$marker['place_name'] ?? '',
				$marker['latitude'],
				$marker['longitude'],
				$marker['geocode_source'] ?? 'manual',
				$marker['geocode_confidence'] ?? null
			);
		}
	}

	public static function delete_markers( $post_id ) {
		global $wpdb;
		return $wpdb->delete( self::table_name(), array( 'post_id' => $post_id ), array( '%d' ) );
	}

	/**
	 * Markers of publicly viewable posts, optionally filtered: published,
	 * not password-protected, and of a public post type Mappery geotags.
	 *
	 * @param array $args {
	 *     @type int   $post_id      Only markers of this post.
	 *     @type int[] $category_ids Only markers of posts in these categories.
	 * }
	 * @return object[]
	 */
	public static function get_published_markers( $args = array() ) {
		global $wpdb;
		$table = self::table_name();

		$join  = "INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id";
		$where = array( "p.post_status = 'publish'", "p.post_password = ''" );

		$post_types = array_values( array_filter( Mappery_Admin::post_types(), 'is_post_type_viewable' ) );
		if ( ! $post_types ) {
			return array();
		}
		$where[] = $wpdb->prepare( 'p.post_type IN (' . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ')', $post_types );

		if ( ! empty( $args['post_id'] ) ) {
			$where[] = $wpdb->prepare( 'm.post_id = %d', $args['post_id'] );
		}

		if ( ! empty( $args['category_ids'] ) ) {
			$ids   = implode( ',', array_map( 'intval', (array) $args['category_ids'] ) );
			$join .= " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id";
			$where[] = "tt.taxonomy = 'category' AND tt.term_id IN ({$ids})";
		}

		$where_sql = implode( ' AND ', $where );

		return $wpdb->get_results(
			"SELECT DISTINCT m.id, m.post_id, m.place_name, m.latitude, m.longitude
			 FROM {$table} m {$join}
			 WHERE {$where_sql}"
		);
	}
}
