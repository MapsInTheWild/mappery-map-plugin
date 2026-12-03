<?php
/**
 * Dev-only seed data, run via `wp eval-file`. Creates sample posts with
 * coordinates (several clustered around Paris to demo clustering), categories,
 * one post with two locations, a category-scoped map and a page embedding it.
 * Idempotent: skips anything that already exists.
 */

defined( 'WP_CLI' ) || exit;

if ( ! defined( 'ABSPATH' ) ) exit;

// title, place, lat, lng, source, confidence, category slug
$samples = array(
	array( 'Map mural on a Belleville wall', 'Paris, France', 48.8722, 2.3768, 'opencage', 9, 'street-art' ),
	array( 'Métro map printed on a tote bag', 'Paris, France', 48.8566, 2.3522, 'manual', null, 'objects' ),
	array( 'World map latte art in the Marais', 'Paris, France', 48.8590, 2.3620, 'opencage', 7, 'food-and-drink' ),
	array( 'Tube map umbrella outside a pub', 'London, United Kingdom', 51.5074, -0.1278, 'opencage', 9, 'objects' ),
	array( 'Map of Portugal in azulejo tiles', 'Lisbon, Portugal', 38.7223, -9.1393, 'import', null, 'street-art' ),
	array( 'Subway map sneakers in SoHo', 'New York, USA', 40.7231, -74.0007, 'opencage', 8, 'objects' ),
	array( 'Hand-painted map on a fishing boat', 'Hoi An, Vietnam', 15.8801, 108.3380, 'manual', null, 'street-art' ),
	array( 'Map-shaped chocolate in a shop window', 'Melbourne, Australia', -37.8136, 144.9631, 'opencage', 9, 'food-and-drink' ),
	array( 'Continent-shaped ice cubes at a rooftop bar', 'Cape Town, South Africa', -33.9249, 18.4241, 'opencage', 8, 'food-and-drink' ),
	array( 'Antique globe tattoo spotted at a café', 'Buenos Aires, Argentina', -34.6037, -58.3816, 'manual', null, 'objects' ),
);

$category_names = array(
	'street-art'     => 'Street Art',
	'objects'        => 'Objects',
	'food-and-drink' => 'Food and Drink',
);

/**
 * Generate a simple placeholder JPEG with GD and attach it as the featured
 * image. Fully offline, so the seed never depends on an external service.
 */
function mappery_seed_thumbnail( $post_id, $title, $index ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return;
	}

	$width  = 640;
	$height = 400;
	$image  = imagecreatetruecolor( $width, $height );

	$hue        = ( $index * 137 ) % 360;
	$background = imagecolorallocate( $image, (int) ( 60 + ( $hue * 195 / 360 ) ), 90, 140 );
	$foreground = imagecolorallocate( $image, 255, 255, 255 );
	imagefilledrectangle( $image, 0, 0, $width, $height, $background );
	imagestring( $image, 5, 20, (int) ( $height / 2 ) - 8, substr( $title, 0, 60 ), $foreground );

	ob_start();
	imagejpeg( $image, null, 80 );
	$bytes = ob_get_clean();
	imagedestroy( $image );

	$upload = wp_upload_bits( sanitize_title( $title ) . '.jpg', null, $bytes );
	if ( ! empty( $upload['error'] ) ) {
		WP_CLI::warning( "Could not write image for '{$title}': {$upload['error']}" );
		return;
	}

	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $title,
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$post_id
	);

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
	set_post_thumbnail( $post_id, $attachment_id );
}

// Categories.
$category_ids = array();
foreach ( $category_names as $slug => $name ) {
	$existing = term_exists( $slug, 'category' );
	if ( $existing ) {
		$category_ids[ $slug ] = (int) $existing['term_id'];
	} else {
		$term                  = wp_insert_term( $name, 'category', array( 'slug' => $slug ) );
		$category_ids[ $slug ] = (int) $term['term_id'];
	}
}

// Posts + markers.
$created = 0;
foreach ( $samples as $index => $sample ) {
	list( $title, $place, $lat, $lng, $source, $confidence, $category_slug ) = $sample;

	$existing = get_page_by_path( sanitize_title( $title ), OBJECT, 'post' );
	if ( $existing ) {
		wp_set_post_categories( $existing->ID, array( $category_ids[ $category_slug ] ) );
		continue;
	}

	$post_id = wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => $title,
			'post_category' => array( $category_ids[ $category_slug ] ),
			'post_content'  => "Spotted in {$place}: {$title}. Maps turn up in the most unexpected places — "
				. 'this one caught our eye and had to be photographed. Another entry for the atlas of maps in the wild.',
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		WP_CLI::warning( "Could not create '{$title}': " . $post_id->get_error_message() );
		continue;
	}

	Mappery_DB::add_marker( $post_id, $place, $lat, $lng, $source, $confidence );
	mappery_seed_thumbnail( $post_id, $title, $index );
	$created++;
}

// Give the tote-bag post a second location (spotted again in London) to
// demonstrate multiple markers per post.
$tote = get_page_by_path( sanitize_title( 'Métro map printed on a tote bag' ), OBJECT, 'post' );
if ( $tote ) {
	Mappery_DB::replace_markers(
		$tote->ID,
		array(
			array(
				'place_name'         => 'Paris, France',
				'latitude'           => 48.8566,
				'longitude'          => 2.3522,
				'geocode_source'     => 'manual',
				'geocode_confidence' => null,
			),
			array(
				'place_name'         => 'London, United Kingdom',
				'latitude'           => 51.5099,
				'longitude'          => -0.1181,
				'geocode_source'     => 'manual',
				'geocode_confidence' => null,
			),
		)
	);
}

// A category-scoped map + a page embedding it.
$map = get_page_by_path( 'street-art-map', OBJECT, 'mappery_map' );
if ( ! $map ) {
	$map_id = wp_insert_post(
		array(
			'post_type'   => 'mappery_map',
			'post_status' => 'publish',
			'post_title'  => 'Street Art Map',
			'post_name'   => 'street-art-map',
		)
	);
	update_post_meta( $map_id, '_mappery_scope', 'category' );
	update_post_meta( $map_id, '_mappery_category', $category_ids['street-art'] );
} else {
	$map_id = $map->ID;
}

if ( ! get_page_by_path( 'street-art-map', OBJECT, 'page' ) ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Street Art Map',
			'post_name'    => 'street-art-map',
			'post_content' => "[mappery_map id=\"{$map_id}\"]",
		)
	);
}

WP_CLI::success(
	"Seeded {$created} new post(s) (" . count( $samples ) . " total in seed list), "
	. "map #{$map_id} 'Street Art Map' and page /street-art-map/."
);
