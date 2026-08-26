<?php
/**
 * CRA-focused plugin scanner.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Plugin_Scanner
 *
 * Scans all active plugins against CRA compliance criteria:
 * - Queries WP.org Plugins API for metadata (last_updated, tested, requires_php, …)
 * - Delegates risk scoring to Erdo_CRAGuard_Risk_Scorer
 * - Persists results to the erdo_craguard_scan_results table
 */
class Erdo_CRAGuard_Plugin_Scanner {

	/** WP.org Plugins API endpoint template. */
	const WPORG_API_URL = 'https://api.wordpress.org/plugins/info/1.0/%s.json';

	/** How long to cache WP.org responses per plugin slug (12 h). */
	const CACHE_TTL = 43200;

	/** Timeout for each WP.org HTTP request in seconds. */
	const HTTP_TIMEOUT = 5;

	/**
	 * Risk scoring engine used to evaluate each scanned plugin.
	 *
	 * @var Erdo_CRAGuard_Risk_Scorer
	 */
	private $scorer;

	/**
	 * Set up the risk scorer used by this scanner.
	 */
	public function __construct() {
		$this->scorer = new Erdo_CRAGuard_Risk_Scorer();
	}

	/**
	 * Run a full CRA scan of all active plugins.
	 *
	 * @return array Scan results — one entry per active plugin.
	 */
	public function scan() {
		$plugins = $this->get_active_plugins();
		$results = array();

		foreach ( $plugins as $slug => $plugin_data ) {
			$wporg = $this->fetch_wporg_metadata( $slug );

			// Closed/removed plugins are flagged HIGH immediately — no further scoring needed.
			$wp_status = is_array( $wporg ) && isset( $wporg['__erdo_wp_status__'] )
				? $wporg['__erdo_wp_status__']
				: null;

			if ( 'closed' === $wp_status ) {
				$assessed = array(
					'risk_level' => 'high',
					'reasons'    => array(
						'This plugin has been removed from WordPress.org. It is no longer maintained and may have been closed due to a security issue. Replace immediately.',
					),
					'score'      => 90,
				);
			} else {
				$clean_data = ( is_array( $wporg ) && ! isset( $wporg['__erdo_wp_status__'] ) )
					? $wporg
					: array();
				$assessed   = $this->scorer->score( $clean_data );
			}

			$results[] = array(
				'plugin_slug'    => $slug,
				'plugin_name'    => $plugin_data['Name'],
				'plugin_version' => $plugin_data['Version'],
				'risk_level'     => $assessed['risk_level'],
				'findings'       => array(
					'plugin_name'    => $plugin_data['Name'],
					'plugin_version' => $plugin_data['Version'],
					'reasons'        => $assessed['reasons'],
					'score'          => $assessed['score'],
					'meta'           => ( is_array( $wporg ) && ! isset( $wporg['__erdo_wp_status__'] ) ) ? array(
						'last_updated'    => isset( $wporg['last_updated'] ) ? $wporg['last_updated'] : '',
						'tested'          => isset( $wporg['tested'] ) ? $wporg['tested'] : '',
						'requires_php'    => isset( $wporg['requires_php'] ) ? $wporg['requires_php'] : '',
						'active_installs' => isset( $wporg['active_installs'] ) ? $wporg['active_installs'] : 0,
						'support_url'     => isset( $wporg['support_url'] ) ? $wporg['support_url'] : '',
					) : null,
				),
			);
		}

		$this->save_results( $results );

		return $results;
	}

	/**
	 * Return a flat map of active plugin slugs → plugin data arrays.
	 *
	 * @return array<string, array> slug => get_plugins() data.
	 */
	private function get_active_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = get_option( 'active_plugins', array() );
		$result         = array();

		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}

			// Derive the plugin slug: directory name for a folder plugin, filename for a single-file plugin.
			$slug            = strpos( $plugin_file, '/' ) !== false
				? dirname( $plugin_file )
				: basename( $plugin_file, '.php' );
			$result[ $slug ] = $all_plugins[ $plugin_file ];
		}

		return $result;
	}

	/**
	 * Fetch plugin metadata from the WP.org Plugins API, with transient caching.
	 *
	 * Returns null if the plugin is not on WP.org or the request fails.
	 *
	 * @param  string $slug Plugin slug.
	 * @return array|null WP.org API response, or null on failure.
	 */
	public function fetch_wporg_metadata( $slug ) {
		$cache_key = 'erdo_craguard_wporg_' . sanitize_key( $slug );
		$cached    = get_transient( $cache_key );

		// '__miss__' sentinel = previously tried and failed; distinguishes from "not cached yet"
		// because get_transient() returns false both for missing keys and stored false values.
		if ( false !== $cached ) {
			return '__miss__' === $cached ? null : $cached;
		}

		$url      = sprintf( self::WPORG_API_URL, rawurlencode( $slug ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => self::HTTP_TIMEOUT,
				'user-agent' => 'Erdo CRA Compliance/' . ERDO_CRAGUARD_VERSION . '; ' . get_bloginfo( 'url' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, '__miss__', HOUR_IN_SECONDS );
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body ) ) {
			set_transient( $cache_key, '__miss__', HOUR_IN_SECONDS );
			return null;
		}

		if ( isset( $body['error'] ) ) {
			// Mark 'closed' plugins distinctly so the scanner can flag HIGH risk.
			$marker = array( '__erdo_wp_status__' => sanitize_key( $body['error'] ) );
			set_transient( $cache_key, $marker, HOUR_IN_SECONDS );
			return $marker;
		}

		set_transient( $cache_key, $body, self::CACHE_TTL );

		return $body;
	}

	/**
	 * Persist CRA scan results to the database.
	 * Replaces any previous CRA scan rows before inserting.
	 *
	 * @param array $results Scan result entries.
	 * @return int Number of rows inserted.
	 */
	private function save_results( array $results ) {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'scan_type' => 'cra' ), array( '%s' ) );

		$inserted = 0;
		foreach ( $results as $result ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'scan_type'   => 'cra',
					'plugin_slug' => $result['plugin_slug'],
					'risk_level'  => $result['risk_level'],
					'findings'    => wp_json_encode( $result['findings'] ),
					'scanned_at'  => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
			++$inserted;
		}

		update_option( 'erdo_craguard_last_scan_at', $now );

		return $inserted;
	}
}
