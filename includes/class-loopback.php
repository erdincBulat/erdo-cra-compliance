<?php
/**
 * HTTP requests from the site to itself.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Loopback
 *
 * Checks that look at what visitors actually receive (headers, files
 * reachable over HTTP) request the site's own URLs as an anonymous
 * visitor. Many hosts block such loopback requests; checks must then
 * report "not checked", never "pass". Only small parts of response bodies
 * are read (limit_response_size) and bodies are never stored.
 *
 * Responses are memoised per request, so several checks can share them.
 */
class Erdo_CRAGuard_Loopback {

	const TIMEOUT   = 10;
	const BODY_SIZE = 4096;

	/**
	 * Per-request cache: cache key => response|WP_Error.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Request a URL of this site.
	 *
	 * @param string $path     Path relative to the home URL (e.g. 'readme.html'), or a full URL on this site.
	 * @param array  $args     { method: GET|POST, redirection: int, scheme: http|https|null, limit: int bytes }.
	 * @return array|WP_Error  wp_remote_request() response.
	 */
	public static function request( $path, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'method'      => 'GET',
				'redirection' => 0,
				'scheme'      => null,
				'limit'       => self::BODY_SIZE,
			)
		);

		$url = 0 === strpos( $path, 'http' ) ? $path : home_url( '/' . ltrim( $path, '/' ) );
		if ( $args['scheme'] ) {
			$url = set_url_scheme( $url, $args['scheme'] );
		}

		$key = md5( $args['method'] . '|' . $args['redirection'] . '|' . (int) $args['limit'] . '|' . $url );
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		/** This filter is documented in wp-includes/class-wp-http-streams.php (core's own loopback requests use it too). */
		$sslverify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		self::$cache[ $key ] = wp_remote_request(
			$url,
			array(
				'method'              => $args['method'],
				/**
				 * Filter the timeout (seconds) of the site's requests to itself.
				 *
				 * @param int $timeout Default 10.
				 */
				'timeout'             => (int) apply_filters( 'erdo_craguard_loopback_timeout', self::TIMEOUT ),
				'redirection'         => (int) $args['redirection'],
				'sslverify'           => $sslverify,
				'limit_response_size' => (int) $args['limit'],
				'user-agent'          => 'Erdo EU Compliance/' . ERDO_CRAGUARD_VERSION . ' (self-check)',
				'cookies'             => array(),
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		return self::$cache[ $key ];
	}

	/**
	 * Whether the home page can be fetched at all. If not, loopback-based
	 * checks return this message as their "not checked" reason.
	 *
	 * @return true|string True, or why the site could not reach itself.
	 */
	public static function available() {
		$response = self::request( '', array( 'redirection' => 3 ) );
		if ( is_wp_error( $response ) ) {
			return sprintf(
				/* translators: %s: error message */
				__( 'The site could not reach its own home page (%s). Your host may block loopback requests; WordPress\'s Site Health screen shows the same problem.', 'erdo-cra-compliance' ),
				$response->get_error_message()
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 500 || 0 === $code ) {
			return sprintf(
				/* translators: %d: HTTP status */
				__( 'The site\'s own home page answered with HTTP %d, so what visitors receive could not be checked.', 'erdo-cra-compliance' ),
				$code
			);
		}
		return true;
	}

	/**
	 * Forget memoised responses.
	 */
	public static function reset() {
		self::$cache = array();
	}
}
