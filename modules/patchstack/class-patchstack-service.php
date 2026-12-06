<?php
/**
 * Patchstack Threat Intelligence API client.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Patchstack_Service
 *
 * Implements the Patchstack Threat Intelligence API (v2) as documented in
 * its OpenAPI spec (docs.patchstack.com/schemas/threat-intel-standard.yaml):
 *
 *   Base URL  https://patchstack.com/database/api/v2
 *   Auth      "PSKey: <key>" request header
 *   Lookup    GET /product/{plugin|theme|WordPress}/{slug}/{version}
 *             → { "vulnerabilities": [ { id, title, fixed_in, direct_url, … } ] }
 *             404 = product/version unknown to Patchstack (not an error)
 *   Exists    GET /product/{type}/{slug}/{version}/exists → { "vulnerable": bool }
 *   Errors    401 missing/invalid key, 403 key not allowed, 429 rate limit
 *
 * v1 sent "Authorization: Bearer", called /plugins/{slug}?version= and
 * validated keys against a /user endpoint — none of which exist — and it
 * treated every failed request as "no vulnerabilities".
 */
class Erdo_CRAGuard_Patchstack_Service {

	const API_BASE     = 'https://patchstack.com/database/api/v2';
	const HTTP_TIMEOUT = 15;
	const CACHE_TTL    = 6 * HOUR_IN_SECONDS;

	/**
	 * Decrypted API key, '' if not configured.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Load the configured key.
	 *
	 * @param string|null $api_key Override (tests); null reads the stored key.
	 */
	public function __construct( $api_key = null ) {
		$this->api_key = null === $api_key ? Erdo_CRAGuard_Secrets::get( 'patchstack_key' ) : (string) $api_key;
	}

	/**
	 * Whether a key is configured.
	 *
	 * @return bool
	 */
	public function has_api_key() {
		return '' !== $this->api_key;
	}

	/**
	 * Validate the key with a cheap "exists" lookup for the running WordPress version.
	 *
	 * @return array { success: bool, message: string }
	 */
	public function test_connection() {
		if ( ! $this->has_api_key() ) {
			return array(
				'success' => false,
				'message' => __( 'No API key configured.', 'erdo-cra-compliance' ),
			);
		}

		$response = $this->request( '/product/wordpress/wordpress/' . rawurlencode( get_bloginfo( 'version' ) ) . '/exists' );

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				/* translators: %s: error message */
				'message' => sprintf( __( 'Connection failed: %s', 'erdo-cra-compliance' ), $response->get_error_message() ),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code || 404 === $code ) {
			return array(
				'success' => true,
				'message' => __( 'Connection successful. The API key is valid.', 'erdo-cra-compliance' ),
			);
		}

		return array(
			'success' => false,
			'message' => self::status_message( $code ),
		);
	}

	/**
	 * Vulnerabilities affecting one installed component.
	 *
	 * @param string $type    'plugin', 'theme' or 'WordPress'.
	 * @param string $slug    Slug ('WordPress' for core).
	 * @param string $version Installed version.
	 * @return array { status: ok|error, vulns: array[], message: string, code: int }
	 */
	public function lookup( $type, $slug, $version ) {
		$type    = in_array( $type, array( 'plugin', 'theme', 'wordpress' ), true ) ? $type : 'plugin';
		$slug    = strtolower( (string) $slug );
		$version = (string) $version;

		if ( '' === $slug || '' === $version ) {
			return self::lookup_result( 'error', array(), __( 'Missing slug or version.', 'erdo-cra-compliance' ) );
		}

		$cache_key = 'erdo_craguard_ps3_' . md5( $this->api_key . '|' . $type . '|' . $slug . '|' . $version );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			return $cached;
		}

		$response = $this->request( '/product/' . $type . '/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) );

		if ( is_wp_error( $response ) ) {
			return self::lookup_result( 'error', array(), $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 404 === $code ) {
			$result = self::lookup_result( 'ok', array() );
			set_transient( $cache_key, $result, self::CACHE_TTL );
			return $result;
		}

		if ( 200 !== $code ) {
			return self::lookup_result( 'error', array(), self::status_message( $code ), $code );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['vulnerabilities'] ) || ! is_array( $body['vulnerabilities'] ) ) {
			return self::lookup_result( 'error', array(), __( 'Unexpected response from Patchstack.', 'erdo-cra-compliance' ), $code );
		}

		$vulns = array();
		foreach ( $body['vulnerabilities'] as $vuln ) {
			if ( is_array( $vuln ) && self::affects( $vuln, $version ) ) {
				$vulns[] = self::normalize( $vuln );
			}
		}

		$result = self::lookup_result( 'ok', $vulns );
		set_transient( $cache_key, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * Version 1 compatibility: scan active plugins and write rows the v1 screens read.
	 *
	 * @param array $plugins List of [ slug, version, name ].
	 * @return array Result rows in the v1 shape.
	 */
	public function scan_plugins( array $plugins ) {
		$results = array();

		foreach ( $plugins as $plugin ) {
			$slug    = isset( $plugin['slug'] ) ? $plugin['slug'] : '';
			$version = isset( $plugin['version'] ) ? $plugin['version'] : '';
			$name    = isset( $plugin['name'] ) ? $plugin['name'] : $slug;

			$lookup = $this->lookup( 'plugin', $slug, $version );
			if ( 'ok' !== $lookup['status'] ) {
				continue;
			}

			foreach ( $lookup['vulns'] as $vuln ) {
				$results[] = array(
					'plugin_slug' => $slug,
					'risk_level'  => self::v1_risk_level( $vuln ),
					'findings'    => array(
						'plugin_name'    => $name,
						'plugin_version' => $version,
						'vuln_id'        => $vuln['id'],
						'vuln_title'     => $vuln['title'],
						'cve'            => implode( ', ', $vuln['cve'] ),
						'cvss'           => $vuln['cvss'],
						'fixed_in'       => $vuln['fixed_in'],
						'patched'        => '' !== $vuln['fixed_in'],
						'references'     => '' !== $vuln['url'] ? array( $vuln['url'] ) : array(),
						'reasons'        => array( $vuln['title'] ),
						'score'          => null === $vuln['cvss'] ? 0 : (int) round( $vuln['cvss'] * 10 ),
					),
				);
			}
		}

		$this->save_v1_results( $results );

		return $results;
	}

	/**
	 * Send an authenticated GET request.
	 *
	 * @param string $path Path below API_BASE.
	 * @return array|WP_Error
	 */
	private function request( $path ) {
		return wp_remote_get(
			self::API_BASE . $path,
			array(
				'timeout' => self::HTTP_TIMEOUT,
				'headers' => array(
					'PSKey'  => $this->api_key,
					'Accept' => 'application/json',
				),
			)
		);
	}

	/**
	 * Whether an advisory affects the installed version. The API already
	 * filters by version; this is a safety net using fixed_in.
	 *
	 * @param array  $vuln    Advisory.
	 * @param string $version Installed version.
	 * @return bool
	 */
	private static function affects( array $vuln, $version ) {
		$fixed_in = isset( $vuln['fixed_in'] ) ? (string) $vuln['fixed_in'] : '';
		return '' === $fixed_in || version_compare( $version, $fixed_in, '<' );
	}

	/**
	 * Normalise an advisory to the fields this plugin uses. Standard-tier
	 * responses have no CVSS/CVE; extended-tier fields are used when present.
	 *
	 * @param array $vuln Raw advisory.
	 * @return array
	 */
	private static function normalize( array $vuln ) {
		$cve = isset( $vuln['cve'] ) ? (array) $vuln['cve'] : array();
		$cve = array_map(
			function ( $id ) {
				$id = sanitize_text_field( (string) $id );
				return 0 === stripos( $id, 'CVE-' ) ? $id : 'CVE-' . $id;
			},
			array_filter( $cve )
		);

		return array(
			'id'           => isset( $vuln['id'] ) ? (int) $vuln['id'] : 0,
			// Not sanitize_text_field(): it would encode "<= 3.6" as "&lt;= 3.6". Escaped on output instead.
			'title'        => isset( $vuln['title'] ) ? trim( wp_strip_all_tags( html_entity_decode( (string) $vuln['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) : '',
			'fixed_in'     => isset( $vuln['fixed_in'] ) ? sanitize_text_field( (string) $vuln['fixed_in'] ) : '',
			'url'          => isset( $vuln['direct_url'] ) ? esc_url_raw( $vuln['direct_url'] ) : '',
			'disclosed'    => isset( $vuln['disclosed_at'] ) ? sanitize_text_field( $vuln['disclosed_at'] ) : '',
			'cvss'         => isset( $vuln['cvss_score'] ) && is_numeric( $vuln['cvss_score'] ) ? (float) $vuln['cvss_score'] : null,
			'cve'          => array_values( $cve ),
			'is_exploited' => ! empty( $vuln['is_exploited'] ),
		);
	}

	/**
	 * Version 1 risk level (high/medium/low) for the legacy rows.
	 *
	 * @param array $vuln Normalised advisory.
	 * @return string
	 */
	private static function v1_risk_level( array $vuln ) {
		if ( null === $vuln['cvss'] ) {
			return 'high';
		}
		if ( $vuln['cvss'] >= 7.0 ) {
			return 'high';
		}
		return $vuln['cvss'] >= 4.0 ? 'medium' : 'low';
	}

	/**
	 * Human-readable message for an HTTP status.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	private static function status_message( $code ) {
		switch ( $code ) {
			case 401:
				return __( 'Patchstack rejected the API key (missing or invalid).', 'erdo-cra-compliance' );
			case 403:
				// In practice Patchstack also answers 403 (not 401) for an unknown key.
				return __( 'Patchstack refused the API key: it is invalid, or not allowed to use the vulnerability lookup.', 'erdo-cra-compliance' );
			case 429:
				return __( 'Patchstack rate limit reached. Lookups will resume later.', 'erdo-cra-compliance' );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'Unexpected response from Patchstack (HTTP %d).', 'erdo-cra-compliance' ), $code );
	}

	/**
	 * Build a lookup result.
	 *
	 * @param string $status  ok|error.
	 * @param array  $vulns   Normalised advisories.
	 * @param string $message Error message.
	 * @param int    $code    HTTP status (errors).
	 * @return array
	 */
	private static function lookup_result( $status, array $vulns, $message = '', $code = 0 ) {
		return array(
			'status'  => $status,
			'vulns'   => $vulns,
			'message' => $message,
			'code'    => (int) $code,
		);
	}

	/**
	 * Replace the v1 "patchstack" rows in the legacy scan_results table.
	 *
	 * @param array $results v1-shaped rows.
	 */
	private function save_v1_results( array $results ) {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'scan_type' => 'patchstack' ), array( '%s' ) );

		foreach ( $results as $result ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'scan_type'   => 'patchstack',
					'plugin_slug' => $result['plugin_slug'],
					'risk_level'  => $result['risk_level'],
					'findings'    => wp_json_encode( $result['findings'] ),
					'scanned_at'  => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
		}

		update_option( 'erdo_craguard_last_patchstack_scan_at', $now );
		update_option( 'erdo_craguard_patchstack_vuln_count', count( $results ) );
	}
}
