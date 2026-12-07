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

	/**
	 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
	 * Filterable via `mappery_trusted_proxies` for other reverse proxies or
	 * when Cloudflare updates its list.
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * The visitor's IP. REMOTE_ADDR is the only value a client can't forge;
	 * CF-Connecting-IP is honoured only when the request actually arrived
	 * from a trusted proxy (Cloudflare's edge by default). Otherwise anyone
	 * reaching the origin directly could rotate that header to dodge the
	 * rate limit.
	 */
	private static function client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! $remote || ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$trusted = (array) apply_filters( 'mappery_trusted_proxies', self::CLOUDFLARE_RANGES );
			if ( self::ip_in_ranges( $remote, $trusted ) ) {
				$forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
				if ( filter_var( $forwarded, FILTER_VALIDATE_IP ) ) {
					return $forwarded;
				}
			}
		}

		return $remote;
	}

	private static function ip_in_ranges( $ip, array $ranges ) {
		$ip_bin = inet_pton( $ip );
		if ( false === $ip_bin ) {
			return false;
		}

		foreach ( $ranges as $range ) {
			$parts     = explode( '/', (string) $range, 2 );
			$range_bin = inet_pton( $parts[0] );
			if ( false === $range_bin || strlen( $range_bin ) !== strlen( $ip_bin ) ) {
				continue; // Unparseable, or IPv4 vs IPv6 mismatch.
			}

			$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ip_bin ) * 8;
			$full = intdiv( $bits, 8 );
			$rem  = $bits % 8;

			if ( 0 !== strncmp( $ip_bin, $range_bin, $full ) ) {
				continue;
			}
			if ( 0 === $rem ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			if ( ( $ip_bin[ $full ] & $mask ) === ( $range_bin[ $full ] & $mask ) ) {
				return true;
			}
		}

		return false;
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
