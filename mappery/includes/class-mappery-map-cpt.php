<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Maps" custom post type: a saved marker filter (all posts, a category or a
 * single post) plus display defaults, referenced by [mappery_map id="…"].
 */
class Mappery_Map_CPT {

	const POST_TYPE = 'mappery_map';

	const SCOPES = array( 'all', 'category', 'post' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
	}

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Maps', 'mappery' ),
					'singular_name' => __( 'Map', 'mappery' ),
					'add_new_item'  => __( 'Add New Map', 'mappery' ),
					'edit_item'     => __( 'Edit Map', 'mappery' ),
					'not_found'     => __( 'No maps yet. Create one and paste its shortcode into any page or post.', 'mappery' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => true,
				'menu_icon'    => 'dashicons-location-alt',
				'supports'     => array( 'title' ),
			)
		);
	}

	/**
	 * Config for the shortcode.
	 *
	 * @return array|null Null if $map_id is not a map.
	 */
	public static function get_config( $map_id ) {
		$post = get_post( $map_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$scope = get_post_meta( $post->ID, '_mappery_scope', true );

		return array(
			'scope'    => in_array( $scope, self::SCOPES, true ) ? $scope : 'all',
			'category' => (int) get_post_meta( $post->ID, '_mappery_category', true ),
			'post'     => (int) get_post_meta( $post->ID, '_mappery_post', true ),
			'lat'      => (string) get_post_meta( $post->ID, '_mappery_lat', true ),
			'lng'      => (string) get_post_meta( $post->ID, '_mappery_lng', true ),
			'zoom'     => (string) get_post_meta( $post->ID, '_mappery_zoom', true ),
			'height'   => (string) get_post_meta( $post->ID, '_mappery_height', true ),
		);
	}

	public static function add_meta_box() {
		add_meta_box(
			'mappery_map_settings',
			__( 'Map settings', 'mappery' ),
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( $post ) {
		$config = self::get_config( $post->ID );
		wp_nonce_field( 'mappery_save_map', 'mappery_map_nonce' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show markers from', 'mappery' ); ?></th>
				<td>
					<fieldset>
						<label>
							<input type="radio" name="mappery_scope" value="all" <?php checked( 'all', $config['scope'] ); ?>>
							<?php esc_html_e( 'All geotagged posts', 'mappery' ); ?>
						</label><br>
						<label>
							<input type="radio" name="mappery_scope" value="category" <?php checked( 'category', $config['scope'] ); ?>>
							<?php esc_html_e( 'Posts in a category:', 'mappery' ); ?>
						</label>
						<?php
						wp_dropdown_categories(
							array(
								'name'             => 'mappery_category',
								'selected'         => $config['category'],
								'hide_empty'       => false,
								'hierarchical'     => true,
								'show_option_none' => __( '— Select —', 'mappery' ),
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'Includes posts in sub-categories.', 'mappery' ); ?></p>
						<label>
							<input type="radio" name="mappery_scope" value="post" <?php checked( 'post', $config['scope'] ); ?>>
							<?php esc_html_e( 'A single post — ID:', 'mappery' ); ?>
						</label>
						<input type="number" name="mappery_post" min="1" class="small-text"
							value="<?php echo esc_attr( $config['post'] ?: '' ); ?>">
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Initial view', 'mappery' ); ?></th>
				<td>
					<label><?php esc_html_e( 'Lat', 'mappery' ); ?>
						<input type="text" name="mappery_lat" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $config['lat'] ); ?>"></label>
					<label><?php esc_html_e( 'Lng', 'mappery' ); ?>
						<input type="text" name="mappery_lng" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $config['lng'] ); ?>"></label>
					<label><?php esc_html_e( 'Zoom', 'mappery' ); ?>
						<input type="text" name="mappery_zoom" class="small-text" inputmode="decimal" value="<?php echo esc_attr( $config['zoom'] ); ?>"></label>
					<p class="description"><?php esc_html_e( 'Leave empty to zoom automatically to the markers (filtered maps) or show the world (all posts).', 'mappery' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mappery_height"><?php esc_html_e( 'Height', 'mappery' ); ?></label></th>
				<td>
					<input type="text" name="mappery_height" id="mappery_height" class="regular-text"
						value="<?php echo esc_attr( $config['height'] ); ?>" placeholder="600px">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Shortcode', 'mappery' ); ?></th>
				<td>
					<code>[mappery_map id="<?php echo (int) $post->ID; ?>"]</code>
					<p class="description"><?php esc_html_e( 'Paste this into any page or post to display the map.', 'mappery' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function save( $post_id ) {
		if ( ! isset( $_POST['mappery_map_nonce'] ) || ! wp_verify_nonce( $_POST['mappery_map_nonce'], 'mappery_save_map' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$scope = sanitize_key( $_POST['mappery_scope'] ?? 'all' );
		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			$scope = 'all';
		}
		update_post_meta( $post_id, '_mappery_scope', $scope );
		update_post_meta( $post_id, '_mappery_category', max( 0, (int) ( $_POST['mappery_category'] ?? 0 ) ) );
		update_post_meta( $post_id, '_mappery_post', max( 0, (int) ( $_POST['mappery_post'] ?? 0 ) ) );

		foreach ( array( 'lat', 'lng', 'zoom' ) as $key ) {
			$value = trim( wp_unslash( $_POST[ "mappery_{$key}" ] ?? '' ) );
			update_post_meta( $post_id, "_mappery_{$key}", is_numeric( $value ) ? $value : '' );
		}
		update_post_meta( $post_id, '_mappery_height', sanitize_text_field( wp_unslash( $_POST['mappery_height'] ?? '' ) ) );
	}

	/* ---------------------------------------------------------------- */
	/* List table columns                                               */
	/* ---------------------------------------------------------------- */

	public static function columns( $columns ) {
		unset( $columns['date'] );
		$columns['mappery_scope']     = __( 'Shows', 'mappery' );
		$columns['mappery_shortcode'] = __( 'Shortcode', 'mappery' );
		$columns['date']              = __( 'Date', 'mappery' );
		return $columns;
	}

	public static function render_column( $column, $post_id ) {
		if ( 'mappery_shortcode' === $column ) {
			printf( '<code>[mappery_map id="%d"]</code>', (int) $post_id );
			return;
		}
		if ( 'mappery_scope' !== $column ) {
			return;
		}

		$config = self::get_config( $post_id );
		switch ( $config['scope'] ) {
			case 'category':
				$category = get_term( $config['category'], 'category' );
				printf(
					/* translators: %s: category name */
					esc_html__( 'Category: %s', 'mappery' ),
					$category && ! is_wp_error( $category ) ? esc_html( $category->name ) : '—'
				);
				break;
			case 'post':
				$title = $config['post'] ? get_the_title( $config['post'] ) : '';
				printf(
					/* translators: %s: post title */
					esc_html__( 'Post: %s', 'mappery' ),
					$title ? esc_html( $title ) : '—'
				);
				break;
			default:
				esc_html_e( 'All geotagged posts', 'mappery' );
		}
	}
}
