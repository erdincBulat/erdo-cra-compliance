<?php
/**
 * WordPress.org Plugins API client.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Wporg_Client
 *
 * Fetches public plugin metadata from api.wordpress.org with caching, and
 * keeps four outcomes apart that v1 conflated:
 *   - ok:         plugin is listed, metadata returned
 *   - closed:     plugin was closed (HTTP 404 with {"error":"closed",…} body —
 *                 v1 never read the body of a 404, so it never saw closures)
 *   - not_listed: plugin is not on WordPress.org (premium/custom plugin)
 *   - error:      request failed; the answer is unknown
 */
class Erdo_CRAGuard_Wporg_Client {

	const API_URL     = 'https://api.wordpress.org/plugins/info/1.0/%s.json';
	const TIMEOUT     = 5;
	const TTL_OK      = 12 * HOUR_IN_SECONDS;
	const TTL_MISSING = 12 * HOUR_IN_SECONDS;
	const TTL_ERROR   = 15 * MINUTE_IN_SECONDS;

	/**
	 * Errors in a row after which WordPress.org counts as unreachable and no
	 * further requests are made in this PHP request.
	 */
	const MAX_ERRORS = 3;

	/**
	 * Consecutive errors.
	 *
	 * @var int
	 */
	private static $errors_in_a_row = 0;

	/**
	 * Get metadata for a plugin slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return array { status: ok|closed|not_listed|error, data: array, message: string }
	 */
	public static function get_plugin( $slug ) {
		$slug      = sanitize_title( $slug );
		$cache_key = self::cache_key( $slug );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			self::$errors_in_a_row = 'error' === $cached['status'] ? self::$errors_in_a_row + 1 : 0;
			return $cached;
		}
		if ( self::$errors_in_a_row >= self::MAX_ERRORS ) {
			return self::result( 'error', array(), 'WordPress.org is not reachable right now.' );
		}

		$response = wp_remote_get(
			sprintf( self::API_URL, rawurlencode( $slug ) ),
			array(
				'timeout'    => self::TIMEOUT,
				'user-agent' => 'Erdo EU Compliance/' . ERDO_CRAGUARD_VERSION,
			)
		);

		$result = self::parse_response( $response );
		self::store( $cache_key, $result );

		self::$errors_in_a_row = 'error' === $result['status'] ? self::$errors_in_a_row + 1 : 0;

		return $result;
	}

	/**
	 * Cache plugins ahead of time until a deadline (see
	 * Erdo_CRAGuard_Check::prepare()).
	 *
	 * @param string[] $slugs    Plugin slugs.
	 * @param float    $deadline microtime( true ) after which to stop.
	 * @return bool True when nothing is left to fetch.
	 */
	public static function warm( array $slugs, $deadline ) {
		self::$errors_in_a_row = 0;
		foreach ( $slugs as $slug ) {
			$known = is_array( get_transient( self::cache_key( sanitize_title( $slug ) ) ) );
			self::get_plugin( $slug );
			if ( self::$errors_in_a_row >= self::MAX_ERRORS ) {
				break;
			}
			if ( ! $known && microtime( true ) >= $deadline ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Cache key of a slug.
	 *
	 * @param string $slug Sanitised slug.
	 * @return string
	 */
	private static function cache_key( $slug ) {
		return 'erdo_craguard_wporg2_' . md5( $slug );
	}

	/**
	 * Cache a result; failures only briefly.
	 *
	 * @param string $cache_key Key.
	 * @param array  $result    Result.
	 */
	private static function store( $cache_key, array $result ) {
		$ttl = self::TTL_ERROR;
		if ( 'ok' === $result['status'] ) {
			$ttl = self::TTL_OK;
		} elseif ( 'closed' === $result['status'] || 'not_listed' === $result['status'] ) {
			$ttl = self::TTL_MISSING;
		}
		set_transient( $cache_key, $result, $ttl );
	}

	/**
	 * Turn an HTTP response into a result array.
	 *
	 * @param array|WP_Error $response wp_remote_get() return value.
	 * @return array
	 */
	private static function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return self::result( 'error', array(), $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $body ) && isset( $body['error'] ) ) {
			if ( 'closed' === $body['error'] || ! empty( $body['closed'] ) ) {
				return self::result(
					'closed',
					array(
						'closed_date' => isset( $body['closed_date'] ) ? sanitize_text_field( $body['closed_date'] ) : '',
						'reason'      => isset( $body['reason'] ) ? sanitize_key( $body['reason'] ) : '',
						'reason_text' => isset( $body['reason_text'] ) ? sanitize_text_field( $body['reason_text'] ) : '',
					)
				);
			}
			return self::result( 'not_listed' );
		}

		if ( 404 === $code ) {
			return self::result( 'not_listed' );
		}

		if ( 200 !== $code || ! is_array( $body ) || empty( $body['slug'] ) ) {
			return self::result( 'error', array(), sprintf( 'Unexpected response (HTTP %d).', $code ) );
		}

		$keep = array( 'name', 'slug', 'version', 'requires', 'tested', 'requires_php', 'last_updated', 'active_installs' );
		return self::result( 'ok', array_intersect_key( $body, array_flip( $keep ) ) );
	}

	/**
	 * Build a result array.
	 *
	 * @param string $status  Status.
	 * @param array  $data    Data.
	 * @param string $message Error message.
	 * @return array
	 */
	private static function result( $status, array $data = array(), $message = '' ) {
		return array(
			'status'  => $status,
			'data'    => $data,
			'message' => $message,
		);
	}
}
