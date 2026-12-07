<?php
defined( 'ABSPATH' ) || exit;

class Mappery_REST {

	const NAMESPACE = 'mappery/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/markers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_markers' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'category' => array(
						'description'       => __( 'Category ID or slug (includes sub-categories).', 'mappery' ),
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post'     => array(
						'description' => __( 'Only markers of this post ID.', 'mappery' ),
						'type'        => 'integer',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tiles/(?P<z>\d+)/(?P<x>\d+)/(?P<y>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'Mappery_Proxy_Tiles', 'serve' ),
				'permission_callback' => array( 'Mappery_Proxy_Tiles', 'permission' ),
				'args'                => array(
					'z' => array( 'sanitize_callback' => 'absint' ),
					'x' => array( 'sanitize_callback' => 'absint' ),
					'y' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/geocode',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'geocode' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'q' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Public GeoJSON FeatureCollection of geotagged, published posts,
	 * optionally filtered by category or post.
	 */
	public static function get_markers( WP_REST_Request $request ) {
		$args = array();

		if ( $request['post'] ) {
			$args['post_id'] = (int) $request['post'];
		}

		if ( $request['category'] ) {
			$category_ids = self::resolve_category( $request['category'] );
			if ( ! $category_ids ) {
				return rest_ensure_response( self::collection( array() ) );
			}
			$args['category_ids'] = $category_ids;
		}

		$markers  = Mappery_DB::get_published_markers( $args );
		$post_ids = array_unique( array_map( 'intval', wp_list_pluck( $markers, 'post_id' ) ) );

		if ( $post_ids ) {
			_prime_post_caches( $post_ids, false, true );
		}

		$features = array();
		foreach ( $markers as $marker ) {
			$post = get_post( (int) $marker->post_id );
			// Belt-and-braces with the SQL filter: never expose excerpts or
			// locations of posts an anonymous visitor couldn't read.
			if ( ! $post || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password ) {
				continue;
			}

			$features[] = array(
				'type'       => 'Feature',
				'geometry'   => array(
					'type'        => 'Point',
					'coordinates' => array( (float) $marker->longitude, (float) $marker->latitude ),
				),
				'properties' => array(
					'marker_id'  => (int) $marker->id,
					'post_id'    => $post->ID,
					'title'      => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
					'url'        => get_permalink( $post ),
					'image'      => get_the_post_thumbnail_url( $post, 'medium' ) ?: '',
					'excerpt'    => self::excerpt( $post ),
					'place_name' => $marker->place_name,
					// Unix timestamp, used client-side to order multi-point popups newest-first.
					'date'       => (int) get_post_timestamp( $post ),
				),
			);
		}

		return rest_ensure_response( self::collection( $features ) );
	}

	/**
	 * Category ID-or-slug → list of term IDs including children,
	 * or null when the category does not exist.
	 */
	private static function resolve_category( $category ) {
		$term = is_numeric( $category )
			? get_term( (int) $category, 'category' )
			: get_category_by_slug( $category );

		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}

		$children = get_term_children( $term->term_id, 'category' );
		if ( is_wp_error( $children ) ) {
			$children = array();
		}

		return array_merge( array( $term->term_id ), $children );
	}

	private static function collection( $features ) {
		return array(
			'type'     => 'FeatureCollection',
			'features' => $features,
		);
	}

	private static function excerpt( $post ) {
		$text = $post->post_excerpt ?: $post->post_content;
		$text = wp_strip_all_tags( strip_shortcodes( $text ) );
		return wp_trim_words( $text, 30, '…' );
	}

	public static function geocode( WP_REST_Request $request ) {
		$results = Mappery_Geocoder::geocode( $request['q'] );
		if ( is_wp_error( $results ) ) {
			$results->add_data( array( 'status' => 400 ) );
			return $results;
		}
		return rest_ensure_response( array( 'results' => $results ) );
	}
}
