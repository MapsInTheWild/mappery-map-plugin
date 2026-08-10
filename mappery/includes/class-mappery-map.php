<?php
defined( 'ABSPATH' ) || exit;

/**
 * [mappery_map] shortcode and front-end assets.
 *
 * Usage:
 *   [mappery_map id="42"]                 A map configured under Maps in the admin.
 *   [mappery_map]                         All geotagged posts.
 *   [mappery_map category="street-art"]   Posts in a category (slug or ID).
 *   [mappery_map post="123"]              Markers of one post.
 *   [mappery_map post="current"]          Markers of the post being viewed.
 *
 * Explicit attributes (category, post, height, lat, lng, zoom) override the
 * saved map config when both are given.
 */
class Mappery_Map {

	public static function init() {
		add_shortcode( 'mappery_map', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'exclude_from_rocket_loader' ), 10, 2 );
	}

	/**
	 * map.js is an ES module (it `import`s maplibre-gl.mjs directly, since
	 * MapLibre GL JS v6 dropped its UMD/global build), so it needs
	 * type="module" on its <script> tag. data-cfasync="false" is kept too,
	 * unverified whether Rocket Loader still needs it for module scripts,
	 * but harmless either way.
	 */
	public static function exclude_from_rocket_loader( $tag, $handle ) {
		if ( 'mappery-map' === $handle ) {
			$tag = str_replace( ' src=', ' type="module" data-cfasync="false" src=', $tag );
		}
		return $tag;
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
			self::asset_version( 'assets/css/map.css' )
		);
		// No separate 'maplibre-gl' script handle: map.js imports
		// assets/vendor/maplibre-gl.mjs itself (see the `import` at the top of
		// that file), and ES modules are fetched/cached by resolved URL, so
		// registering it again here under a different (versioned) URL would
		// just make the browser download it twice.
		wp_register_script(
			'mappery-map',
			MAPPERY_PLUGIN_URL . 'assets/js/map.js',
			array(),
			self::asset_version( 'assets/js/map.js' ),
			true
		);

		// Enqueue here (during wp_enqueue_scripts, before <head> is printed)
		// whenever we can already tell the page will render the shortcode.
		// Enqueuing only from inside the shortcode callback is too late for
		// styles: content renders after wp_head() has already printed every
		// <link>, so a style first enqueued there can silently never appear
		// on the page, even though scripts get away with it via the footer.
		if ( is_singular() ) {
			$post = get_post();
			if ( $post && has_shortcode( (string) $post->post_content, 'mappery_map' ) ) {
				wp_enqueue_style( 'mappery-map' );
				wp_enqueue_script( 'mappery-map' );
			}
		}
	}

	/**
	 * File-modified-time version string for our own map.js/map.css, so
	 * browsers and caches always fetch a fresh copy after an edit instead
	 * of relying on a hand-bumped plugin version. Falls back to the plugin
	 * version if the file can't be read (e.g. on a stripped-down build).
	 */
	private static function asset_version( $relative_path ) {
		$path = MAPPERY_PLUGIN_DIR . $relative_path;
		return file_exists( $path ) ? (string) filemtime( $path ) : MAPPERY_VERSION;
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
			// $tiles       = array( 'https://api.thunderforest.com/atlas/{z}/{x}/{y}.png?apikey=' . rawurlencode( $tf_key ) );
			$tiles       = array( 'https://api.thunderforest.com/atlas-canvas/{z}/{x}/{y}.png?apikey=' . rawurlencode( $tf_key ) );
			$attribution = 'Maps &copy; <a href="https://www.thunderforest.com/">Thunderforest</a>, Data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
		} else {
			$tiles       = array( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' );
			$attribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
		}

		return array(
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
				'id'       => '',
				'category' => '',
				'post'     => '',
				'height'   => '',
				'lat'      => '',
				'lng'      => '',
				'zoom'     => '',
			),
			$atts,
			'mappery_map'
		);

		$category = $atts['category'];
		$post     = $atts['post'];
		$height   = $atts['height'];
		$view     = array( 'lat' => $atts['lat'], 'lng' => $atts['lng'], 'zoom' => $atts['zoom'] );

		// A saved map fills in whatever the shortcode didn't specify.
		if ( $atts['id'] ) {
			$map = Mappery_Map_CPT::get_config( (int) $atts['id'] );
			if ( $map ) {
				if ( '' === $category && 'category' === $map['scope'] && $map['category'] ) {
					$category = (string) $map['category'];
				}
				if ( '' === $post && 'post' === $map['scope'] && $map['post'] ) {
					$post = (string) $map['post'];
				}
				if ( '' === $height && '' !== $map['height'] ) {
					$height = $map['height'];
				}
				foreach ( $view as $key => $value ) {
					if ( '' === $value && '' !== $map[ $key ] ) {
						$view[ $key ] = $map[ $key ];
					}
				}
			}
		}

		if ( 'current' === $post ) {
			$post = (string) get_the_ID();
		}

		$query = array();
		if ( '' !== $category ) {
			$query['category'] = $category;
		}
		if ( '' !== $post && (int) $post > 0 ) {
			$query['post'] = (int) $post;
		}
		$markers_url = add_query_arg( $query, rest_url( 'mappery/v1/markers' ) );

		// Filtered map without an explicit view: zoom to its markers.
		$autofit = ( $query && '' === $view['lat'] && '' === $view['lng'] && '' === $view['zoom'] ) ? '1' : '0';

		wp_enqueue_style( 'mappery-map' );
		wp_enqueue_script( 'mappery-map' );

		return sprintf(
			'<div class="mappery-map" style="height:%s" data-markers-url="%s" data-lat="%s" data-lng="%s" data-zoom="%s" data-autofit="%s" data-config="%s"></div>',
			esc_attr( '' !== $height ? $height : '600px' ),
			esc_url( $markers_url ),
			esc_attr( '' !== $view['lat'] ? $view['lat'] : '25' ),
			esc_attr( '' !== $view['lng'] ? $view['lng'] : '10' ),
			esc_attr( '' !== $view['zoom'] ? $view['zoom'] : '1.7' ),
			esc_attr( $autofit ),
			esc_attr( wp_json_encode( self::config() ) )
		);
	}
}
