<?php
/**
 * Patchstack vulnerability intelligence service.
 *
 * Queries the Patchstack vulnerability API for known CVEs affecting
 * installed plugins. API key is stored base64-encoded in wp_options.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Patchstack_Service
 *
 * Wraps the Patchstack vulnerability API:
 * - test_connection(): validates the stored API key
 * - scan_plugins(): batch-checks installed plugins for known CVEs
 * - save_results(): persists findings to the DB scan results table
 */
class Erdo_CRAGuard_Patchstack_Service {

	/** Patchstack API base URL. */
	const API_BASE = 'https://patchstack.com/database/api/v2';

	/** HTTP request timeout in seconds. */
	const HTTP_TIMEOUT = 15;

	/** Transient TTL for cached vulnerability responses (6 hours). */
	const CACHE_TTL = 21600;

	/** @var string Decoded API key, empty string if not configured. */
	private $api_key = '';

	public function __construct() {
		$settings  = get_option( 'erdo_craguard_settings', array() );
		$raw       = isset( $settings['patchstack_key'] ) ? $settings['patchstack_key'] : '';
		if ( $raw ) {
			$decoded = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$this->api_key = ( false !== $decoded ) ? sanitize_text_field( $decoded ) : '';
		}
	}

	/**
	 * Check whether a Patchstack API key is configured.
	 *
	 * @return bool
	 */
	public function has_api_key() {
		return '' !== $this->api_key;
	}

	/**
	 * Validate the stored API key by hitting the /user endpoint.
	 *
	 * @return array { success: bool, message: string }
	 */
	public function test_connection() {
		if ( ! $this->has_api_key() ) {
			return array(
				'success' => false,
				'message' => 'No API key configured.',
			);
		}

		$response = wp_remote_get(
			self::API_BASE . '/user',
			array(
				'timeout' => self::HTTP_TIMEOUT,
				'headers' => $this->get_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => 'Connection failed: ' . $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $code || 403 === $code ) {
			return array(
				'success' => false,
				'message' => 'Invalid API key. Please check your Patchstack credentials.',
			);
		}

		if ( $code >= 200 && $code < 300 ) {
			return array(
				'success' => true,
				'message' => 'Connection successful. API key is valid.',
			);
		}

		return array(
			'success' => false,
			'message' => 'Unexpected response (HTTP ' . $code . '). Please try again.',
		);
	}

	/**
	 * Scan a list of plugins for known vulnerabilities.
	 *
	 * @param  array $plugins Array of [ 'slug' => string, 'version' => string, 'name' => string ].
	 * @return array          Flat list of vulnerability result rows (same structure as other scanners).
	 */
	public function scan_plugins( array $plugins ) {
		if ( empty( $plugins ) ) {
			return array();
		}

		$results = array();

		foreach ( $plugins as $plugin ) {
			$slug    = isset( $plugin['slug'] )    ? $plugin['slug']    : '';
			$version = isset( $plugin['version'] ) ? $plugin['version'] : '';
			$name    = isset( $plugin['name'] )    ? $plugin['name']    : $slug;

			if ( empty( $slug ) ) {
				continue;
			}

			$vulns = $this->fetch_plugin_vulns( $slug, $version );

			if ( empty( $vulns ) ) {
				continue;
			}

			foreach ( $vulns as $vuln ) {
				$severity = $this->map_cvss_to_risk( isset( $vuln['cvss'] ) ? (float) $vuln['cvss'] : 0.0 );

				$results[] = array(
					'plugin_slug'    => $slug,
					'plugin_name'    => $name,
					'plugin_version' => $version,
					'risk_level'     => $severity,
					'findings'       => array(
						'plugin_name'    => $name,
						'plugin_version' => $version,
						'vuln_id'        => isset( $vuln['id'] )          ? $vuln['id']          : '',
						'vuln_title'     => isset( $vuln['title'] )        ? $vuln['title']       : 'Unknown vulnerability',
						'cve'            => isset( $vuln['cve'] )          ? $vuln['cve']         : '',
						'cvss'           => isset( $vuln['cvss'] )         ? (float) $vuln['cvss'] : null,
						'fixed_in'       => isset( $vuln['fixed_in'] )     ? $vuln['fixed_in']    : '',
						'patched'        => isset( $vuln['fixed_in'] ) && ! empty( $vuln['fixed_in'] ),
						'references'     => isset( $vuln['references'] )   ? (array) $vuln['references'] : array(),
						'reasons'        => array( $this->build_reason( $vuln, $version ) ),
						'score'          => $this->cvss_to_score( isset( $vuln['cvss'] ) ? (float) $vuln['cvss'] : 0.0 ),
					),
				);
			}
		}

		$this->save_results( $results );

		return $results;
	}

	/**
	 * Fetch vulnerability data for a single plugin slug+version pair, with caching.
	 *
	 * @param  string $slug    Plugin slug.
	 * @param  string $version Installed version.
	 * @return array           Array of vulnerability objects (may be empty).
	 */
	private function fetch_plugin_vulns( $slug, $version ) {
		$cache_key = 'erdo_craguard_ps_' . sanitize_key( $slug ) . '_' . sanitize_key( $version );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$url = add_query_arg(
			array( 'version' => $version ),
			self::API_BASE . '/plugins/' . rawurlencode( $slug )
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => self::HTTP_TIMEOUT,
				'headers' => $this->get_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 404 === $code ) {
			// Plugin not in the database — clean bill of health.
			set_transient( $cache_key, array(), self::CACHE_TTL );
			return array();
		}

		if ( $code < 200 || $code >= 300 ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		// Normalise: the API may return a top-level object with a 'vulnerabilities' key,
		// or a direct array of vulnerability objects.
		$vulns = array();
		if ( isset( $body['vulnerabilities'] ) && is_array( $body['vulnerabilities'] ) ) {
			$vulns = $body['vulnerabilities'];
		} elseif ( isset( $body[0] ) ) {
			$vulns = $body;
		}

		// Keep only vulns that affect the installed version (unfixed, or fixed_in > current).
		$vulns = $this->filter_affecting( $vulns, $version );

		set_transient( $cache_key, $vulns, self::CACHE_TTL );

		return $vulns;
	}

	/**
	 * Remove vulnerabilities that have been fixed in a version <= the installed version.
	 *
	 * @param  array  $vulns   Raw vulnerability list from API.
	 * @param  string $version Installed plugin version.
	 * @return array           Vulnerabilities still affecting this version.
	 */
	private function filter_affecting( array $vulns, $version ) {
		$active = array();

		foreach ( $vulns as $vuln ) {
			$fixed_in = isset( $vuln['fixed_in'] ) ? $vuln['fixed_in'] : '';

			// No fix available yet → still affected.
			if ( empty( $fixed_in ) ) {
				$active[] = $vuln;
				continue;
			}

			// Fixed in a version higher than what's installed → still affected.
			if ( version_compare( $version, $fixed_in, '<' ) ) {
				$active[] = $vuln;
			}
		}

		return $active;
	}

	/**
	 * Map CVSS score to our internal risk level.
	 *
	 * @param  float  $cvss CVSS base score (0.0–10.0).
	 * @return string       'high' | 'medium' | 'low' | 'unknown'
	 */
	private function map_cvss_to_risk( $cvss ) {
		if ( $cvss <= 0 ) {
			return 'unknown';
		}
		if ( $cvss >= 7.0 ) {
			return 'high';
		}
		if ( $cvss >= 4.0 ) {
			return 'medium';
		}
		return 'low';
	}

	/**
	 * Convert CVSS score to a 0–100 integer score for the PDF/display layer.
	 *
	 * @param  float $cvss CVSS score.
	 * @return int
	 */
	private function cvss_to_score( $cvss ) {
		return (int) round( $cvss * 10 );
	}

	/**
	 * Build a human-readable reason string for a vulnerability.
	 *
	 * @param  array  $vuln    Vulnerability data.
	 * @param  string $version Installed version.
	 * @return string
	 */
	private function build_reason( array $vuln, $version ) {
		$title    = isset( $vuln['title'] )    ? $vuln['title']    : 'Unknown vulnerability';
		$cve      = isset( $vuln['cve'] )      ? ' (' . $vuln['cve'] . ')' : '';
		$cvss     = isset( $vuln['cvss'] )     ? ' — CVSS ' . number_format( (float) $vuln['cvss'], 1 ) : '';
		$fixed_in = isset( $vuln['fixed_in'] ) && $vuln['fixed_in']
			? ' Fixed in v' . $vuln['fixed_in'] . '. Update immediately.'
			: ' No patch available yet.';

		return $title . $cve . $cvss . '. Installed: v' . $version . '.' . $fixed_in;
	}

	/**
	 * Build default request headers for all API calls.
	 *
	 * @return array
	 */
	private function get_headers() {
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Accept'        => 'application/json',
			'User-Agent'    => 'Erdo CRA Compliance/' . ERDO_CRAGUARD_VERSION . '; ' . get_bloginfo( 'url' ),
		);
	}

	/**
	 * Persist Patchstack scan results to the database.
	 * Replaces any previous Patchstack rows before inserting.
	 *
	 * @param  array $results Scan result entries.
	 * @return int            Number of rows inserted.
	 */
	private function save_results( array $results ) {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'scan_type' => 'patchstack' ), array( '%s' ) );

		$inserted = 0;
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
			++$inserted;
		}

		if ( $inserted > 0 ) {
			update_option( 'erdo_craguard_last_patchstack_scan_at', $now );
			update_option( 'erdo_craguard_patchstack_vuln_count', count( $results ) );
		} else {
			// Clean scan — reset vuln count.
			update_option( 'erdo_craguard_patchstack_vuln_count', 0 );
		}

		return $inserted;
	}
}
