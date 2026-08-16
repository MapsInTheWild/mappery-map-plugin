<?php
defined( 'ABSPATH' ) || exit;

/**
 * Post-edit metabox, settings page and posts-list column.
 */
class Mappery_Admin {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_post' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );

		foreach ( self::post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * Post types that get the geocoding metabox. Filterable so sites can add
	 * custom post types.
	 */
	public static function post_types() {
		return apply_filters( 'mappery_post_types', array( 'post' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Metabox                                                          */
	/* ---------------------------------------------------------------- */

	public static function add_meta_box() {
		add_meta_box(
			'mappery_location',
			__( 'Locations', 'mappery' ),
			array( __CLASS__, 'render_meta_box' ),
			self::post_types(),
			'side',
			'default'
		);
	}

	public static function render_meta_box( $post ) {
		$markers = Mappery_DB::get_markers( $post->ID );

		wp_nonce_field( 'mappery_save_markers', 'mappery_nonce' );
		?>
		<div class="mappery-metabox">
			<p>
				<label for="mappery-search"><strong><?php esc_html_e( 'Find a place', 'mappery' ); ?></strong></label>
				<span class="mappery-search-row">
					<input type="text" id="mappery-search" class="widefat"
						placeholder="<?php esc_attr_e( 'e.g. Montmartre, Paris', 'mappery' ); ?>">
					<button type="button" class="button" id="mappery-search-btn"><?php esc_html_e( 'Search', 'mappery' ); ?></button>
				</span>
			</p>
			<div id="mappery-results" aria-live="polite"></div>

			<input type="hidden" name="mappery_markers_present" value="1">
			<div id="mappery-rows" data-next-index="<?php echo esc_attr( count( $markers ) ); ?>">
				<?php
				foreach ( array_values( $markers ) as $index => $marker ) {
					self::render_marker_row( $index, $marker );
				}
				?>
			</div>

			<p>
				<button type="button" class="button" id="mappery-add-manual"><?php esc_html_e( 'Add coordinates manually', 'mappery' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'A post can have several locations. Remove every row to un-tag the post.', 'mappery' ); ?></p>

			<template id="mappery-row-template">
				<?php self::render_marker_row( '__INDEX__', null ); ?>
			</template>
		</div>
		<?php
	}

	private static function render_marker_row( $index, $marker ) {
		$place      = $marker ? $marker->place_name : '';
		$latitude   = $marker ? self::trim_coord( $marker->latitude ) : '';
		$longitude  = $marker ? self::trim_coord( $marker->longitude ) : '';
		$source     = $marker ? $marker->geocode_source : '';
		$confidence = ( $marker && null !== $marker->geocode_confidence ) ? (int) $marker->geocode_confidence : '';

		$badge = $source;
		if ( '' !== $confidence ) {
			$badge .= " · {$confidence}/10";
		}
		?>
		<div class="mappery-row">
			<button type="button" class="mappery-row-remove button-link" aria-label="<?php esc_attr_e( 'Remove this location', 'mappery' ); ?>">&times;</button>
			<input type="text" class="widefat mappery-field-place"
				name="mappery_markers[<?php echo esc_attr( $index ); ?>][place_name]"
				value="<?php echo esc_attr( $place ); ?>"
				placeholder="<?php esc_attr_e( 'Place name', 'mappery' ); ?>">
			<span class="mappery-coords">
				<input type="text" class="mappery-field-lat" inputmode="decimal"
					name="mappery_markers[<?php echo esc_attr( $index ); ?>][latitude]"
					value="<?php echo esc_attr( $latitude ); ?>"
					placeholder="<?php esc_attr_e( 'Latitude', 'mappery' ); ?>"
					aria-label="<?php esc_attr_e( 'Latitude', 'mappery' ); ?>">
				<input type="text" class="mappery-field-lng" inputmode="decimal"
					name="mappery_markers[<?php echo esc_attr( $index ); ?>][longitude]"
					value="<?php echo esc_attr( $longitude ); ?>"
					placeholder="<?php esc_attr_e( 'Longitude', 'mappery' ); ?>"
					aria-label="<?php esc_attr_e( 'Longitude', 'mappery' ); ?>">
			</span>
			<input type="hidden" class="mappery-field-source"
				name="mappery_markers[<?php echo esc_attr( $index ); ?>][geocode_source]"
				value="<?php echo esc_attr( $source ); ?>">
			<input type="hidden" class="mappery-field-confidence"
				name="mappery_markers[<?php echo esc_attr( $index ); ?>][geocode_confidence]"
				value="<?php echo esc_attr( $confidence ); ?>">
			<small class="mappery-row-badge"><?php echo esc_html( $badge ); ?></small>
		</div>
		<?php
	}

	private static function trim_coord( $value ) {
		return rtrim( rtrim( (string) $value, '0' ), '.' );
	}

	public static function save_post( $post_id ) {
		if ( ! isset( $_POST['mappery_nonce'] ) || ! wp_verify_nonce( $_POST['mappery_nonce'], 'mappery_save_markers' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// Metabox not part of this submission (e.g. quick edit): leave markers alone.
		if ( ! isset( $_POST['mappery_markers_present'] ) ) {
			return;
		}

		$rows    = isset( $_POST['mappery_markers'] ) && is_array( $_POST['mappery_markers'] )
			? wp_unslash( $_POST['mappery_markers'] )
			: array();
		$markers = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$latitude  = trim( $row['latitude'] ?? '' );
			$longitude = trim( $row['longitude'] ?? '' );
			if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
				continue;
			}
			$latitude  = (float) $latitude;
			$longitude = (float) $longitude;
			if ( $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 ) {
				continue;
			}

			$confidence = $row['geocode_confidence'] ?? '';
			$markers[]  = array(
				'place_name'         => sanitize_text_field( $row['place_name'] ?? '' ),
				'latitude'           => $latitude,
				'longitude'          => $longitude,
				'geocode_source'     => sanitize_key( $row['geocode_source'] ?? 'manual' ),
				'geocode_confidence' => ( '' === $confidence || ! is_numeric( $confidence ) )
					? null
					: max( 1, min( 10, (int) $confidence ) ),
			);
		}

		Mappery_DB::replace_markers( $post_id, $markers );
	}

	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, self::post_types(), true ) ) {
			return;
		}

		wp_enqueue_style(
			'mappery-admin',
			MAPPERY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			MAPPERY_VERSION
		);
		wp_enqueue_script(
			'mappery-admin',
			MAPPERY_PLUGIN_URL . 'assets/js/admin-metabox.js',
			array( 'wp-api-fetch' ),
			MAPPERY_VERSION,
			true
		);
		wp_localize_script(
			'mappery-admin',
			'mapperyAdmin',
			array(
				'i18n' => array(
					'searching'  => __( 'Searching…', 'mappery' ),
					'noResults'  => __( 'No results found.', 'mappery' ),
					'emptyQuery' => __( 'Type a place to search for.', 'mappery' ),
					'confidence' => __( 'confidence', 'mappery' ),
					'add'        => __( 'Add', 'mappery' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Posts list column                                                */
	/* ---------------------------------------------------------------- */

	public static function add_column( $columns ) {
		$columns['mappery_location'] = __( 'Locations', 'mappery' );
		return $columns;
	}

	public static function render_column( $column, $post_id ) {
		if ( 'mappery_location' !== $column ) {
			return;
		}
		$markers = Mappery_DB::get_markers( $post_id );
		if ( ! $markers ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}

		$first = $markers[0];
		$label = $first->place_name ?: sprintf( '%s, %s', $first->latitude, $first->longitude );
		if ( count( $markers ) > 1 ) {
			$label .= sprintf( ' +%d', count( $markers ) - 1 );
		}
		$sources = array_unique( wp_list_pluck( $markers, 'geocode_source' ) );

		echo esc_html( $label );
		echo '<br><small>' . esc_html( implode( ', ', $sources ) ) . '</small>';
	}

	/* ---------------------------------------------------------------- */
	/* Settings page                                                    */
	/* ---------------------------------------------------------------- */

	public static function add_settings_page() {
		add_options_page(
			__( 'Mappery', 'mappery' ),
			__( 'Mappery', 'mappery' ),
			'manage_options',
			'mappery',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting( 'mappery', 'mappery_opencage_api_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'mappery', 'mappery_thunderforest_api_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'mappery', 'mappery_proxy_tiles', array( 'sanitize_callback' => 'absint' ) );
		register_setting( 'mappery', 'mappery_delete_data_on_uninstall', array( 'sanitize_callback' => 'absint' ) );

		add_settings_section( 'mappery_api_keys', __( 'API keys', 'mappery' ), '__return_false', 'mappery' );

		add_settings_field(
			'mappery_opencage_api_key',
			__( 'OpenCage API key', 'mappery' ),
			array( __CLASS__, 'render_key_field' ),
			'mappery',
			'mappery_api_keys',
			array(
				'option'      => 'mappery_opencage_api_key',
				'description' => __( 'Used to geocode place names from the post editor. Get a key at opencagedata.com.', 'mappery' ),
			)
		);
		add_settings_field(
			'mappery_thunderforest_api_key',
			__( 'Thunderforest API key', 'mappery' ),
			array( __CLASS__, 'render_key_field' ),
			'mappery',
			'mappery_api_keys',
			array(
				'option'      => 'mappery_thunderforest_api_key',
				'description' => __( 'Used for the Atlas map tiles. Without a key the map falls back to openstreetmap.org tiles (fine for development only).', 'mappery' ),
			)
		);
		add_settings_field(
			'mappery_proxy_tiles',
			__( 'Tile proxy', 'mappery' ),
			array( __CLASS__, 'render_proxy_tiles_field' ),
			'mappery',
			'mappery_api_keys'
		);

		add_settings_section( 'mappery_data', __( 'Data', 'mappery' ), '__return_false', 'mappery' );

		add_settings_field(
			'mappery_delete_data_on_uninstall',
			__( 'On uninstall', 'mappery' ),
			array( __CLASS__, 'render_uninstall_field' ),
			'mappery',
			'mappery_data'
		);
	}

	public static function render_key_field( $args ) {
		$value = get_option( $args['option'], '' );
		printf(
			'<input type="text" class="regular-text code" name="%1$s" id="%1$s" value="%2$s" autocomplete="off">',
			esc_attr( $args['option'] ),
			esc_attr( $value )
		);
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
		}
	}

	public static function render_proxy_tiles_field() {
		printf(
			'<input type="hidden" name="mappery_proxy_tiles" value="0">
			<label><input type="checkbox" name="mappery_proxy_tiles" value="1" %s> %s</label><p class="description">%s</p>',
			checked( 1, (int) get_option( 'mappery_proxy_tiles' ), false ),
			esc_html__( 'Serve map tiles through this site instead of directly from Thunderforest', 'mappery' ),
			esc_html__( 'Keeps the Thunderforest API key out of the browser. Requires a Thunderforest API key above. Tile requests are checked against this site\'s address and rate-limited per visitor.', 'mappery' )
		);
	}

	public static function render_uninstall_field() {
		printf(
			'<label><input type="checkbox" name="mappery_delete_data_on_uninstall" value="1" %s> %s</label><p class="description">%s</p>',
			checked( 1, (int) get_option( 'mappery_delete_data_on_uninstall' ), false ),
			esc_html__( 'Remove all Mappery data when the plugin is deleted', 'mappery' ),
			esc_html__( 'Deletes the marker table, all maps and the plugin settings. Leave unchecked to keep everything for a later reinstall.', 'mappery' )
		);
	}

	public static function render_settings_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Mappery', 'mappery' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'mappery' );
				do_settings_sections( 'mappery' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
