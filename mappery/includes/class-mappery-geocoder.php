<?php
defined( 'ABSPATH' ) || exit;

/**
 * Server-side OpenCage client. The API key stays on the server.
 */
class Mappery_Geocoder {

	const ENDPOINT = 'https://api.opencagedata.com/geocode/v1/json';

	/**
	 * Forward-geocode a free-text query.
	 *
	 * @return array[]|WP_Error List of ['formatted', 'lat', 'lng', 'confidence'].
	 */
	public static function geocode( $query ) {
		$key = get_option( 'mappery_opencage_api_key' );
		if ( ! $key ) {
			return new WP_Error(
				'mappery_no_api_key',
				__( 'No OpenCage API key configured. Add one under Settings → Mappery.', 'mappery' )
			);
		}

		$url = self::ENDPOINT . '?' . http_build_query(
			array(
				'q'              => $query,
				'key'            => $key,
				'limit'          => 5,
				'no_annotations' => 1,
			)
		);

		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code ) {
			$message = isset( $body['status']['message'] )
				? $body['status']['message']
				: __( 'Unknown geocoder error.', 'mappery' );
			return new WP_Error( 'mappery_geocoder_error', sprintf(
				/* translators: 1: HTTP status code, 2: error message */
				__( 'OpenCage error (HTTP %1$d): %2$s', 'mappery' ),
				$code,
				$message
			) );
		}

		$results = array();
		foreach ( (array) ( $body['results'] ?? array() ) as $result ) {
			if ( ! isset( $result['geometry']['lat'], $result['geometry']['lng'] ) ) {
				continue;
			}
			$results[] = array(
				'formatted'  => (string) ( $result['formatted'] ?? '' ),
				'lat'        => (float) $result['geometry']['lat'],
				'lng'        => (float) $result['geometry']['lng'],
				'confidence' => isset( $result['confidence'] ) ? (int) $result['confidence'] : null,
			);
		}

		return $results;
	}
}
