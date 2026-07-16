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
	 * Public GeoJSON FeatureCollection of all geotagged, published posts.
	 */
	public static function get_markers() {
		$markers  = Mappery_DB::get_published_markers();
		$post_ids = array_map( 'intval', wp_list_pluck( $markers, 'post_id' ) );

		if ( $post_ids ) {
			_prime_post_caches( $post_ids, false, true );
		}

		$features = array();
		foreach ( $markers as $marker ) {
			$post = get_post( (int) $marker->post_id );
			if ( ! $post ) {
				continue;
			}

			$features[] = array(
				'type'       => 'Feature',
				'geometry'   => array(
					'type'        => 'Point',
					'coordinates' => array( (float) $marker->longitude, (float) $marker->latitude ),
				),
				'properties' => array(
					'post_id'    => $post->ID,
					'title'      => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
					'url'        => get_permalink( $post ),
					'image'      => get_the_post_thumbnail_url( $post, 'medium' ) ?: '',
					'excerpt'    => self::excerpt( $post ),
					'place_name' => $marker->place_name,
				),
			);
		}

		return rest_ensure_response(
			array(
				'type'     => 'FeatureCollection',
				'features' => $features,
			)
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
