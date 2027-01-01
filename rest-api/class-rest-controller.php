<?php
/**
 * REST API: status, findings, scans and documents.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Rest_Controller
 *
 * Namespace erdo-craguard/v1. Every route needs a capability; none is public.
 *   GET  /status            scores and open finding counts
 *   GET  /findings          findings (framework, status)
 *   POST /findings/status   dismiss or reopen findings
 *   GET  /scan              progress; also moves a stuck scan forward
 *   POST /scan              start a scan
 *   GET  /document/{type}   vdp, sbom, security_txt, conformity_declaration
 *   GET  /sbom              CycloneDX SBOM as JSON (kept from v1)
 *   POST /patchstack-test   test the saved Patchstack key
 */
class Erdo_CRAGuard_Rest_Controller {

	const NAMESPACE = 'erdo-craguard/v1';

	/**
	 * Seconds between two manually started scans.
	 */
	const SCAN_COOLDOWN = 30;

	/**
	 * Register all REST routes.
	 */
	public function register_routes() {
		$this->route( '/status', 'GET', 'get_status', 'erdo_craguard_view_dashboard' );
		$this->route(
			'/findings',
			'GET',
			'get_findings',
			'erdo_craguard_view_dashboard',
			array(
				'framework' => array(
					'type' => 'string',
					'enum' => array_keys( Erdo_CRAGuard_Check_Registry::get_frameworks() ),
				),
				'status'    => array(
					'type'    => 'string',
					'enum'    => array( 'open', 'dismissed', 'resolved' ),
					'default' => 'open',
				),
			)
		);
		$this->route(
			'/findings/status',
			'POST',
			'set_finding_status',
			'erdo_craguard_manage_settings',
			array(
				'ids'    => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'integer' ),
					'minItems' => 1,
					'maxItems' => 500,
					'required' => true,
				),
				'status' => array(
					'type'     => 'string',
					'enum'     => array( 'open', 'dismissed' ),
					'required' => true,
				),
				'reason' => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_textarea_field',
				),
			)
		);
		$this->route( '/scan', 'GET', 'get_scan', 'erdo_craguard_run_scan' );
		$this->route( '/scan', 'POST', 'start_scan', 'erdo_craguard_run_scan' );
		$this->route( '/document/(?P<type>vdp|sbom|security_txt|conformity_declaration)', 'GET', 'get_document', 'erdo_craguard_view_technical' );
		$this->route( '/sbom', 'GET', 'get_sbom', 'erdo_craguard_view_technical' );
		$this->route( '/patchstack-test', 'POST', 'test_patchstack', 'erdo_craguard_manage_settings' );
	}

	/**
	 * Register one route.
	 *
	 * @param string $path       Path.
	 * @param string $method     HTTP method.
	 * @param string $callback   Method of this class.
	 * @param string $capability Required capability.
	 * @param array  $args       Arguments.
	 */
	private function route( $path, $method, $callback, $capability, array $args = array() ) {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => function () use ( $capability ) {
					return current_user_can( $capability );
				},
				'args'                => $args,
			)
		);
	}

	/**
	 * GET /status.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response(
			array_merge(
				array( 'plugin_version' => ERDO_CRAGUARD_VERSION ),
				Erdo_CRAGuard_Score_History::get_current_status()
			)
		);
	}

	/**
	 * GET /findings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_findings( WP_REST_Request $request ) {
		$rows = Erdo_CRAGuard_Admin_Actions::filtered_findings(
			array(
				'framework' => (string) $request['framework'],
				'severity'  => '',
				'status'    => $request['status'],
				's'         => '',
			)
		);

		// Evidence can hold user names and file paths; editors only get the text.
		if ( ! current_user_can( 'erdo_craguard_view_technical' ) ) {
			foreach ( $rows as $i => $row ) {
				unset( $rows[ $i ]['evidence'] );
			}
		}
		return rest_ensure_response( $rows );
	}

	/**
	 * POST /findings/status. Dismissing needs a reason, so the record shows why.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_finding_status( WP_REST_Request $request ) {
		$reason = trim( (string) $request['reason'] );
		if ( 'dismissed' === $request['status'] && '' === $reason ) {
			return new WP_Error( 'erdo_craguard_reason', __( 'Please give a reason.', 'erdo-cra-compliance' ), array( 'status' => 400 ) );
		}

		$store   = new Erdo_CRAGuard_Findings_Store();
		$changed = 0;
		foreach ( $request['ids'] as $id ) {
			$changed += $store->set_status( $id, $request['status'], $reason ) ? 1 : 0;
		}
		return rest_ensure_response( array( 'changed' => $changed ) );
	}

	/**
	 * GET /scan.
	 *
	 * @return WP_REST_Response
	 */
	public function get_scan() {
		return rest_ensure_response( Erdo_CRAGuard_Scan_Queue::poll() );
	}

	/**
	 * POST /scan.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function start_scan() {
		$job = Erdo_CRAGuard_Scan_Queue::get_job();
		if ( $job && 'completed' === $job['status'] && time() - (int) $job['finished_at'] < self::SCAN_COOLDOWN ) {
			return new WP_Error( 'erdo_craguard_cooldown', __( 'The last scan has only just finished. Please wait half a minute.', 'erdo-cra-compliance' ), array( 'status' => 429 ) );
		}
		Erdo_CRAGuard_Scan_Queue::start( 'manual' );
		return rest_ensure_response( Erdo_CRAGuard_Scan_Queue::get_progress() );
	}

	/**
	 * GET /document/{type}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_document( WP_REST_Request $request ) {
		switch ( $request['type'] ) {
			case 'sbom':
				$content = ( new Erdo_CRAGuard_Sbom_Generator() )->generate_json();
				break;
			case 'security_txt':
				$content = ( new Erdo_CRAGuard_Security_Txt() )->generate();
				break;
			case 'conformity_declaration':
				$content = ( new Erdo_CRAGuard_Conformity_Declaration() )->generate();
				break;
			default:
				$content = ( new Erdo_CRAGuard_Vdp_Generator() )->generate();
		}
		return rest_ensure_response( array( 'content' => $content ) );
	}

	/**
	 * GET /sbom.
	 *
	 * @return WP_REST_Response
	 */
	public function get_sbom() {
		$response = rest_ensure_response( ( new Erdo_CRAGuard_Sbom_Generator() )->generate() );
		$response->header( 'Content-Type', 'application/vnd.cyclonedx+json; version=1.5' );
		return $response;
	}

	/**
	 * POST /patchstack-test.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_patchstack() {
		$service = new Erdo_CRAGuard_Patchstack_Service();
		if ( ! $service->has_api_key() ) {
			return new WP_Error( 'erdo_craguard_no_key', __( 'No API key is saved. Save your settings first.', 'erdo-cra-compliance' ), array( 'status' => 400 ) );
		}
		$result = $service->test_connection();
		return $result['success']
			? rest_ensure_response( array( 'message' => $result['message'] ) )
			: new WP_Error( 'erdo_craguard_patchstack', $result['message'], array( 'status' => 400 ) );
	}
}
