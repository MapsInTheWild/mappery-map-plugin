<?php
/**
 * Dev-only seed data, run via `wp eval-file`. Creates sample posts with
 * coordinates (several clustered around Paris to demo clustering) and a
 * generated placeholder featured image for each. Idempotent: skips posts
 * that already exist.
 */

defined( 'WP_CLI' ) || exit;

$samples = array(
	array( 'Map mural on a Belleville wall', 'Paris, France', 48.8722, 2.3768, 'opencage', 9 ),
	array( 'Métro map printed on a tote bag', 'Paris, France', 48.8566, 2.3522, 'manual', null ),
	array( 'World map latte art in the Marais', 'Paris, France', 48.8590, 2.3620, 'opencage', 7 ),
	array( 'Tube map umbrella outside a pub', 'London, United Kingdom', 51.5074, -0.1278, 'opencage', 9 ),
	array( 'Map of Portugal in azulejo tiles', 'Lisbon, Portugal', 38.7223, -9.1393, 'import', null ),
	array( 'Subway map sneakers in SoHo', 'New York, USA', 40.7231, -74.0007, 'opencage', 8 ),
	array( 'Hand-painted map on a fishing boat', 'Hoi An, Vietnam', 15.8801, 108.3380, 'manual', null ),
	array( 'Map-shaped chocolate in a shop window', 'Melbourne, Australia', -37.8136, 144.9631, 'opencage', 9 ),
	array( 'Continent-shaped ice cubes at a rooftop bar', 'Cape Town, South Africa', -33.9249, 18.4241, 'opencage', 8 ),
	array( 'Antique globe tattoo spotted at a café', 'Buenos Aires, Argentina', -34.6037, -58.3816, 'manual', null ),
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

$created = 0;
foreach ( $samples as $index => $sample ) {
	list( $title, $place, $lat, $lng, $source, $confidence ) = $sample;

	if ( get_page_by_path( sanitize_title( $title ), OBJECT, 'post' ) ) {
		continue;
	}

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => "Spotted in {$place}: {$title}. Maps turn up in the most unexpected places — "
				. 'this one caught our eye and had to be photographed. Another entry for the atlas of maps in the wild.',
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		WP_CLI::warning( "Could not create '{$title}': " . $post_id->get_error_message() );
		continue;
	}

	Mappery_DB::upsert_marker( $post_id, $place, $lat, $lng, $source, $confidence );
	mappery_seed_thumbnail( $post_id, $title, $index );
	$created++;
}

WP_CLI::success( "Seeded {$created} new post(s) (" . count( $samples ) . ' total in seed list).' );
