<?php
/**
 * Plugin Name: Mappery
 * Plugin URI:  https://mappery.org
 * Description: Geocode posts with OpenCage and display them as clustered pins on an interactive MapLibre map.
 * Version:     0.7.0
 * Author:      Mappery
 * License:     GPL-2.0-or-later
 * Text Domain: mappery
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'MAPPERY_VERSION', '0.7.0' );
define( 'MAPPERY_PLUGIN_FILE', __FILE__ );
define( 'MAPPERY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAPPERY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-db.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-geocoder.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-proxy-tiles.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-rest.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-admin.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-map.php';
require_once MAPPERY_PLUGIN_DIR . 'includes/class-mappery-map-cpt.php';

register_activation_hook( __FILE__, array( 'Mappery_DB', 'create_table' ) );

add_action( 'plugins_loaded', function () {
	Mappery_DB::maybe_upgrade();
	Mappery_REST::init();
	Mappery_Map::init();
	Mappery_Map_CPT::init();
	if ( is_admin() ) {
		Mappery_Admin::init();
	}
} );
