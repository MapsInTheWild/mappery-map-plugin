<?php
defined( 'ABSPATH' ) || exit;

/**
 * Server-side Thunderforest tile proxy. Keeps the Thunderforest API key out
 * of the browser when enabled in Settings → Mappery.
 *
 * Gated by a Referer/Origin host check plus a per-IP rate limit, rather
 * than a time-limited token: the map's HTML can sit behind a page cache
 * (this site runs behind Cloudflare) for far longer than a nonce or signed
 * token would stay valid, which would otherwise break tiles for visitors
 * loading a cached page.
 */
class Mappery_Proxy_Tiles {

	const ENDPOINT           = 'https://api.thunderforest.com/atlas-canvas';
	const RATE_LIMIT         = 300; // requests
	const RATE_LIMIT_WINDOW  = 60;  // seconds

	public static function enabled() {
		return (bool) ( get_option( 'mappery_thunderforest_api_key' ) && get_option( 'mappery_proxy_tiles' ) );
	}

	public static function permission( WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'mappery_proxy_disabled', __( 'Tile proxy is not enabled.', 'mappery' ), array( 'status' => 403 ) );
		}

		if ( ! self::referer_allowed( $request ) ) {
			return new WP_Error( 'mappery_bad_referer', __( 'Request origin not allowed.', 'mappery' ), array( 'status' => 403 ) );
		}

		if ( ! self::rate_limit_ok() ) {
			return new WP_Error( 'mappery_rate_limited', __( 'Too many tile requests.', 'mappery' ), array( 'status' => 429 ) );
		}

		return true;
	}

	/**
	 * Reject requests whose Referer/Origin host doesn't match this site. A
	 * real browser can't lie about its own origin, so this stops another
	 * site embedding our tile URLs directly.
	 *
	 * A missing header is only forgiven in local dev: browsers always send
	 * one for same-origin requests like our own map's tile fetches, so on a
	 * real deployment a missing header is exactly the loophole a scripted
	 * client (curl, a scraper) uses to bypass this check outright.
	 */
	private static function referer_allowed( WP_REST_Request $request ) {
		$referer = $request->get_header( 'referer' ) ?: $request->get_header( 'origin' );
		if ( ! $referer ) {
			return self::is_local_environment();
		}

		$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
		$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );

		return $referer_host && $site_host && 0 === strcasecmp( $referer_host, $site_host );
	}

	private static function is_local_environment() {
		if ( function_exists( 'wp_get_environment_type' )
			&& in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			return true;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && ( 'localhost' === $host || '127.0.0.1' === $host || preg_match( '/\.(local|test)$/i', $host ) );
	}

	/**
	 * Coarse per-IP request cap so a leaked/hotlinked tile URL can't run up
	 * the Thunderforest bill. Not a precision rate limiter, just a backstop.
	 */
	private static function rate_limit_ok() {
		$ip = self::client_ip();
		if ( ! $ip ) {
			return true;
		}

		$key   = 'mappery_tile_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_LIMIT_WINDOW );
		return true;
	}

	private static function client_ip() {
		// Site runs behind Cloudflare: that's the real visitor IP, REMOTE_ADDR is Cloudflare's edge.
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Fetch one tile from Thunderforest and stream it back. Sends headers
	 * and exits directly instead of returning a WP_REST_Response: the REST
	 * server would otherwise try to JSON-encode the binary PNG body.
	 */
	public static function serve( WP_REST_Request $request ) {
		$z = (int) $request['z'];
		$x = (int) $request['x'];
		$y = (int) $request['y'];

		if ( $z < 0 || $z > 22 || $x < 0 || $y < 0 || $x >= ( 1 << $z ) || $y >= ( 1 << $z ) ) {
			return new WP_Error( 'mappery_bad_tile', __( 'Invalid tile coordinates.', 'mappery' ), array( 'status' => 400 ) );
		}

		$key = get_option( 'mappery_thunderforest_api_key' );
		$url = sprintf( '%s/%d/%d/%d.png?apikey=%s', self::ENDPOINT, $z, $x, $y, rawurlencode( $key ) );

		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'mappery_tile_fetch_failed', $response->get_error_message(), array( 'status' => 502 ) );
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		if ( 200 !== $code || ! $body ) {
			return new WP_Error( 'mappery_tile_fetch_failed', __( 'Upstream tile request failed.', 'mappery' ), array( 'status' => 502 ) );
		}

		header( 'Content-Type: image/png' );
		header( 'Cache-Control: public, max-age=604800' ); // Tiles rarely change; cache a week.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary tile body, not HTML.
		echo $body;
		exit;
	}
}
