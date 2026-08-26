<?php
/**
 * REST API controller — /wp-json/erdo-craguard/v1/ endpoints.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Rest_Controller
 *
 * Registers REST routes for developer/programmatic access.
 * All routes require authentication — no public endpoints.
 */
class Erdo_CRAGuard_Rest_Controller {

	const NAMESPACE = 'erdo-craguard/v1';

	/**
	 * Register all REST routes.
	 */
	public function register_routes() {
		// GET /erdo-craguard/v1/scan-results.
		register_rest_route(
			self::NAMESPACE,
			'/scan-results',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_scan_results' ),
				'permission_callback' => array( $this, 'require_view_dashboard' ),
				'args'                => array(
					'scan_type' => array(
						'type'              => 'string',
						'enum'              => array( 'cra', 'gdpr', 'nis2', 'patchstack' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'limit'     => array(
						'type'              => 'integer',
						'default'           => 50,
						'minimum'           => 1,
						'maximum'           => 200,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// GET /erdo-craguard/v1/sbom.
		register_rest_route(
			self::NAMESPACE,
			'/sbom',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_sbom' ),
				'permission_callback' => array( $this, 'require_view_technical' ),
			)
		);

		// GET /erdo-craguard/v1/status.
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'require_view_dashboard' ),
			)
		);
	}

	// ── Callbacks ─────────────────────────────────────────────────────────────

	/**
	 * GET /scan-results
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_scan_results( WP_REST_Request $request ) {
		global $wpdb;

		$table     = $wpdb->prefix . 'erdo_craguard_scan_results';
		$scan_type = $request->get_param( 'scan_type' );
		$limit     = $request->get_param( 'limit' );

		if ( $scan_type ) {
			$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT * FROM %i WHERE scan_type = %s ORDER BY scanned_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
					$table,
					$scan_type,
					$limit
				)
			);
		} else {
			$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY scanned_at DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
					$table,
					$limit
				)
			);
		}

		// Decode JSON findings field.
		foreach ( $results as &$row ) {
			$row->findings = json_decode( $row->findings, true );
		}

		return rest_ensure_response( $results );
	}

	/**
	 * GET /sbom — returns CycloneDX 1.5 SBOM for this WordPress installation.
	 *
	 * @param WP_REST_Request $request Request object, unused — required by the REST callback signature.
	 * @return WP_REST_Response
	 */
	public function get_sbom( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- required by the REST callback signature.
		$generator = new Erdo_CRAGuard_Sbom_Generator();
		$sbom      = $generator->generate();

		$response = rest_ensure_response( $sbom );
		$response->header( 'Content-Type', 'application/vnd.cyclonedx+json; version=1.5' );

		return $response;
	}

	/**
	 * GET /status — plugin health and last scan info.
	 *
	 * @param WP_REST_Request $request Request object, unused — required by the REST callback signature.
	 * @return WP_REST_Response
	 */
	public function get_status( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- required by the REST callback signature.
		$last_scan = get_option( 'erdo_craguard_last_scan_results', null );
		$settings  = get_option( 'erdo_craguard_settings', array() );

		return rest_ensure_response(
			array(
				'plugin_version' => ERDO_CRAGUARD_VERSION,
				'scan_frequency' => $settings['scan_frequency'] ?? 'daily',
				'next_scan'      => wp_next_scheduled( 'erdo_craguard_daily_scan' ),
				'last_scan'      => $last_scan,
			)
		);
	}

	// ── Permission callbacks ───────────────────────────────────────────────────

	/**
	 * Permission check for routes viewable by dashboard users.
	 *
	 * @return bool
	 */
	public function require_view_dashboard() {
		return current_user_can( 'erdo_craguard_view_dashboard' );
	}

	/**
	 * Permission check for routes viewable by technical users (SBOM, etc.).
	 *
	 * @return bool
	 */
	public function require_view_technical() {
		return current_user_can( 'erdo_craguard_view_technical' );
	}
}
