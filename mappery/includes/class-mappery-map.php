<?php
defined( 'ABSPATH' ) || exit;

/**
 * [mappery_map] shortcode and front-end assets.
 */
class Mappery_Map {

	public static function init() {
		add_shortcode( 'mappery_map', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style(
			'maplibre-gl',
			MAPPERY_PLUGIN_URL . 'assets/vendor/maplibre-gl.css',
			array(),
			MAPPERY_VERSION
		);
		wp_register_style(
			'mappery-map',
			MAPPERY_PLUGIN_URL . 'assets/css/map.css',
			array( 'maplibre-gl' ),
			MAPPERY_VERSION
		);
		wp_register_script(
			'maplibre-gl',
			MAPPERY_PLUGIN_URL . 'assets/vendor/maplibre-gl.js',
			array(),
			MAPPERY_VERSION,
			true
		);
		wp_register_script(
			'mappery-map',
			MAPPERY_PLUGIN_URL . 'assets/js/map.js',
			array( 'maplibre-gl' ),
			MAPPERY_VERSION,
			true
		);
		wp_localize_script( 'mappery-map', 'mapperyMapConfig', self::config() );
	}

	/**
	 * Tile source config. With a Thunderforest key we use the Atlas style;
	 * otherwise fall back to openstreetmap.org tiles so local dev works
	 * without any keys.
	 *
	 * Note: raster tile URLs (and therefore the Thunderforest key) are always
	 * visible to the browser — restrict the key by domain in the
	 * Thunderforest dashboard. Stage 4 will move this behind a proxy.
	 */
	private static function config() {
		$tf_key = get_option( 'mappery_thunderforest_api_key' );

		if ( $tf_key ) {
			$tiles       = array( 'https://tile.thunderforest.com/atlas/{z}/{x}/{y}.png?apikey=' . rawurlencode( $tf_key ) );
			$attribution = 'Maps &copy; <a href="https://www.thunderforest.com/">Thunderforest</a>, Data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
		} else {
			$tiles       = array( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' );
			$attribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
		}

		return array(
			'markersUrl'  => rest_url( 'mappery/v1/markers' ),
			'tiles'       => $tiles,
			'attribution' => $attribution,
			// Glyphs are required for the cluster-count labels. TODO Stage 4:
			// ship these with the plugin instead of using the MapLibre demo host.
			'glyphs'      => 'https://demotiles.maplibre.org/font/{fontstack}/{range}.pbf',
		);
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'height' => '600px',
				'lat'    => '25',
				'lng'    => '10',
				'zoom'   => '1.7',
			),
			$atts,
			'mappery_map'
		);

		wp_enqueue_style( 'mappery-map' );
		wp_enqueue_script( 'mappery-map' );

		return sprintf(
			'<div class="mappery-map" style="height:%s" data-lat="%s" data-lng="%s" data-zoom="%s"></div>',
			esc_attr( $atts['height'] ),
			esc_attr( $atts['lat'] ),
			esc_attr( $atts['lng'] ),
			esc_attr( $atts['zoom'] )
		);
	}
}
