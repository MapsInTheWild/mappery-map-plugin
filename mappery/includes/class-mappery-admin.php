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
			__( 'Location', 'mappery' ),
			array( __CLASS__, 'render_meta_box' ),
			self::post_types(),
			'side',
			'default'
		);
	}

	public static function render_meta_box( $post ) {
		$marker     = Mappery_DB::get_marker( $post->ID );
		$place_name = $marker ? $marker->place_name : '';
		$latitude   = $marker ? rtrim( rtrim( $marker->latitude, '0' ), '.' ) : '';
		$longitude  = $marker ? rtrim( rtrim( $marker->longitude, '0' ), '.' ) : '';
		$source     = $marker ? $marker->geocode_source : '';
		$confidence = ( $marker && null !== $marker->geocode_confidence ) ? (int) $marker->geocode_confidence : '';

		wp_nonce_field( 'mappery_save_marker', 'mappery_nonce' );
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

			<p>
				<label for="mappery-place-name"><?php esc_html_e( 'Place name', 'mappery' ); ?></label>
				<input type="text" id="mappery-place-name" name="mappery_place_name" class="widefat"
					value="<?php echo esc_attr( $place_name ); ?>">
			</p>
			<p class="mappery-coords">
				<span>
					<label for="mappery-latitude"><?php esc_html_e( 'Latitude', 'mappery' ); ?></label>
					<input type="text" id="mappery-latitude" name="mappery_latitude" inputmode="decimal"
						value="<?php echo esc_attr( $latitude ); ?>">
				</span>
				<span>
					<label for="mappery-longitude"><?php esc_html_e( 'Longitude', 'mappery' ); ?></label>
					<input type="text" id="mappery-longitude" name="mappery_longitude" inputmode="decimal"
						value="<?php echo esc_attr( $longitude ); ?>">
				</span>
			</p>

			<input type="hidden" id="mappery-source" name="mappery_source" value="<?php echo esc_attr( $source ); ?>">
			<input type="hidden" id="mappery-confidence" name="mappery_confidence" value="<?php echo esc_attr( $confidence ); ?>">

			<?php if ( $marker ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: 1: geocode source, 2: confidence description */
						esc_html__( 'Source: %1$s%2$s', 'mappery' ),
						esc_html( $source ),
						'' !== $confidence ? esc_html( sprintf( __( ', confidence %d/10', 'mappery' ), $confidence ) ) : ''
					);
					?>
				</p>
				<p>
					<label>
						<input type="checkbox" name="mappery_remove" value="1">
						<?php esc_html_e( 'Remove location on save', 'mappery' ); ?>
					</label>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_post( $post_id ) {
		if ( ! isset( $_POST['mappery_nonce'] ) || ! wp_verify_nonce( $_POST['mappery_nonce'], 'mappery_save_marker' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['mappery_remove'] ) ) {
			Mappery_DB::delete_marker( $post_id );
			return;
		}

		$latitude  = trim( wp_unslash( $_POST['mappery_latitude'] ?? '' ) );
		$longitude = trim( wp_unslash( $_POST['mappery_longitude'] ?? '' ) );

		// Both fields empty: nothing to do (an existing marker is only removed
		// via the explicit checkbox, never implicitly).
		if ( '' === $latitude && '' === $longitude ) {
			return;
		}

		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
			return;
		}
		$latitude  = (float) $latitude;
		$longitude = (float) $longitude;
		if ( $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 ) {
			return;
		}

		$place_name = sanitize_text_field( wp_unslash( $_POST['mappery_place_name'] ?? '' ) );
		$source     = sanitize_key( $_POST['mappery_source'] ?? 'manual' );
		$confidence = $_POST['mappery_confidence'] ?? '';
		$confidence = ( '' === $confidence || ! is_numeric( $confidence ) )
			? null
			: max( 1, min( 10, (int) $confidence ) );

		Mappery_DB::upsert_marker( $post_id, $place_name, $latitude, $longitude, $source, $confidence );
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
				),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Posts list column                                                */
	/* ---------------------------------------------------------------- */

	public static function add_column( $columns ) {
		$columns['mappery_location'] = __( 'Location', 'mappery' );
		return $columns;
	}

	public static function render_column( $column, $post_id ) {
		if ( 'mappery_location' !== $column ) {
			return;
		}
		$marker = Mappery_DB::get_marker( $post_id );
		if ( ! $marker ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		echo esc_html( $marker->place_name ?: sprintf( '%s, %s', $marker->latitude, $marker->longitude ) );
		echo '<br><small>' . esc_html( $marker->geocode_source ) . '</small>';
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
