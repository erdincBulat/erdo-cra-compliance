<?php
/**
 * AJAX request handlers for admin actions.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Ajax
 *
 * All wp_ajax_ handlers live here. Each method:
 * 1. Verifies nonce
 * 2. Checks capability
 * 3. Validates/sanitizes input
 * 4. Delegates to the relevant service class
 * 5. Returns JSON
 */
class Erdo_CRAGuard_Admin_Ajax {

	/**
	 * Handle "Run Scan" AJAX request.
	 * Action: erdo_craguard_run_scan
	 *
	 * Runs the scanner(s) synchronously and returns the results summary.
	 * The job_id/polling pattern is kept so the JS progress bar works without changes.
	 */
	public function handle_run_scan() {
		check_ajax_referer( 'erdo_craguard_run_scan', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_run_scan' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		// Rate limit: enforce a minimum 5-minute gap between scans.
		$last_scan_at = get_option( 'erdo_craguard_last_scan_at' );
		if ( $last_scan_at ) {
			$elapsed  = time() - strtotime( $last_scan_at );
			$cooldown = 5 * MINUTE_IN_SECONDS;
			if ( $elapsed < $cooldown ) {
				wp_send_json_error(
					array(
						'message'          => 'Last scan completed ' . human_time_diff( strtotime( $last_scan_at ) ) . ' ago. Next scan available in ' . ceil( ( $cooldown - $elapsed ) / 60 ) . ' minute(s).',
						'cooldown_seconds' => (int) ( $cooldown - $elapsed ),
					),
					429
				);
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification -- nonce verified above via check_ajax_referer
		$raw_frameworks = isset( $_POST['frameworks'] )
			? array_map( 'sanitize_key', wp_unslash( (array) $_POST['frameworks'] ) )
			: array( 'cra', 'gdpr', 'nis2' );
		$allowed        = array( 'cra', 'gdpr', 'nis2' );
		$frameworks     = array_values( array_intersect( $raw_frameworks, $allowed ) );

		if ( empty( $frameworks ) ) {
			$frameworks = array( 'cra', 'gdpr', 'nis2' );
		}

		$job_id = 'scan_' . time() . '_' . wp_generate_uuid4();

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		// Concurrent scan guard — stale after 90 seconds.
		$lock_started = get_transient( 'erdo_craguard_scan_running' );
		if ( false !== $lock_started && ( time() - (int) $lock_started ) < 90 ) {
			wp_send_json_error(
				array( 'message' => 'A scan is already in progress. Please wait a moment.' ),
				409
			);
		}

		set_transient( 'erdo_craguard_scan_running', time(), 3 * MINUTE_IN_SECONDS );
		update_option( 'erdo_craguard_last_scan_job', $job_id );

		try {
			$all_results = array();

			if ( in_array( 'cra', $frameworks, true ) ) {
				$scanner     = new Erdo_CRAGuard_Plugin_Scanner();
				$all_results = array_merge( $all_results, $scanner->scan() );
			}

			if ( in_array( 'gdpr', $frameworks, true ) ) {
				$gdpr_scanner = new Erdo_CRAGuard_Gdpr_Scanner();
				$all_results  = array_merge( $all_results, $gdpr_scanner->scan() );
			}

			if ( in_array( 'nis2', $frameworks, true ) ) {
				$nis2_scanner = new Erdo_CRAGuard_Nis2_Scanner();
				$all_results  = array_merge( $all_results, $nis2_scanner->scan() );
			}

			$patchstack = new Erdo_CRAGuard_Patchstack_Service();
			if ( $patchstack->has_api_key() ) {
				$ps_results  = $patchstack->scan_plugins( $this->get_active_plugin_list() );
				$all_results = array_merge( $all_results, $ps_results );
			}

			$summary = $this->build_scan_summary( $all_results );

			// Delete lock BEFORE wp_send_json — wp_send_json calls die() which prevents
			// finally blocks from running, so cleanup must happen here explicitly.
			delete_transient( 'erdo_craguard_scan_running' );

			wp_send_json_success(
				array(
					'job_id'           => $job_id,
					'status'           => 'completed',
					'summary'          => $summary,
					'message'          => 'Scan completed successfully.',
					'cooldown_seconds' => 5 * MINUTE_IN_SECONDS,
				)
			);

		} catch ( \Throwable $e ) {
			delete_transient( 'erdo_craguard_scan_running' );
			wp_send_json_error( array( 'message' => 'Scan failed: ' . esc_html( $e->getMessage() ) ), 500 );
		}
	}

	/**
	 * Return a list of active plugins with slug, version, and name.
	 * Used to feed the Patchstack scanner.
	 *
	 * @return array Array of [ 'slug' => string, 'version' => string, 'name' => string ].
	 */
	private function get_active_plugin_list() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = get_option( 'active_plugins', array() );
		$list           = array();

		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}

			$slug = strpos( $plugin_file, '/' ) !== false
				? dirname( $plugin_file )
				: basename( $plugin_file, '.php' );

			$list[] = array(
				'slug'    => $slug,
				'version' => $all_plugins[ $plugin_file ]['Version'],
				'name'    => $all_plugins[ $plugin_file ]['Name'],
			);
		}

		return $list;
	}

	/**
	 * Build a summary count array from flat scan results.
	 *
	 * @param  array $results All scan result rows.
	 * @return array { total, high, medium, low, unknown }
	 */
	private function build_scan_summary( array $results ) {
		$summary = array(
			'total'   => count( $results ),
			'high'    => 0,
			'medium'  => 0,
			'low'     => 0,
			'unknown' => 0,
		);

		foreach ( $results as $result ) {
			$level = isset( $result['risk_level'] ) ? $result['risk_level'] : 'unknown';
			if ( isset( $summary[ $level ] ) ) {
				++$summary[ $level ];
			}
		}

		return $summary;
	}

	/**
	 * Handle scan status polling.
	 * Action: erdo_craguard_scan_status
	 */
	public function handle_scan_status() {
		check_ajax_referer( 'erdo_craguard_scan_status', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';

		if ( ! $job_id ) {
			wp_send_json_error( array( 'message' => 'Missing job ID.' ), 400 );
		}

		$status = get_transient( 'erdo_craguard_job_' . $job_id );

		if ( false === $status ) {
			wp_send_json_error( array( 'message' => 'Job not found or expired.' ), 404 );
		}

		wp_send_json_success( $status );
	}

	/**
	 * Handle document generation (VDP, SBOM, security.txt, conformity declaration).
	 * Action: erdo_craguard_generate_doc
	 */
	public function handle_generate_doc() {
		check_ajax_referer( 'erdo_craguard_generate_doc', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_view_technical' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$doc_type = isset( $_POST['doc_type'] ) ? sanitize_key( wp_unslash( $_POST['doc_type'] ) ) : '';
		$allowed  = array( 'vdp', 'sbom', 'security_txt', 'conformity_declaration' );

		if ( ! in_array( $doc_type, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid document type.' ), 400 );
		}

		try {
			$content = $this->generate_document( $doc_type );

			wp_send_json_success(
				array(
					'doc_type' => $doc_type,
					'content'  => $content,
				)
			);
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Generation failed: ' . esc_html( $e->getMessage() ) ), 500 );
		}
	}

	/**
	 * Dispatch document generation to the correct generator class.
	 *
	 * @param  string $doc_type Validated document type key.
	 * @return string Generated document content.
	 * @throws Exception On generation failure.
	 */
	private function generate_document( $doc_type ) {
		switch ( $doc_type ) {
			case 'vdp':
				$gen = new Erdo_CRAGuard_Vdp_Generator();
				return $gen->generate();

			case 'sbom':
				$gen = new Erdo_CRAGuard_Sbom_Generator();
				return $gen->generate_json();

			case 'security_txt':
				$gen = new Erdo_CRAGuard_Security_Txt();
				return $gen->generate();

			case 'conformity_declaration':
				$gen = new Erdo_CRAGuard_Conformity_Declaration();
				return $gen->generate();

			default:
				throw new Exception( 'Unknown document type.' );
		}
	}

	/**
	 * Test the stored Patchstack API key.
	 * Action: erdo_craguard_patchstack_test
	 */
	public function handle_patchstack_test() {
		check_ajax_referer( 'erdo_craguard_patchstack_test', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_manage_settings' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$service = new Erdo_CRAGuard_Patchstack_Service();

		if ( ! $service->has_api_key() ) {
			wp_send_json_error( array( 'message' => 'No API key saved. Save your settings first.' ), 400 );
		}

		$result = $service->test_connection();

		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		} else {
			wp_send_json_error( array( 'message' => $result['message'] ), 400 );
		}
	}

	/**
	 * Handle CRA checklist item toggle.
	 * Action: erdo_craguard_save_checklist
	 */
	public function handle_save_checklist() {
		check_ajax_referer( 'erdo_craguard_checklist', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$item_id = isset( $_POST['item_id'] ) ? sanitize_key( wp_unslash( $_POST['item_id'] ) ) : '';
		$checked = isset( $_POST['checked'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['checked'] ) );

		if ( ! preg_match( '/^[a-z][a-z0-9_]{1,19}$/', $item_id ) ) {
			wp_send_json_error( array( 'message' => 'Invalid item ID.' ), 400 );
		}

		$state = get_option( 'erdo_craguard_checklist_state', array() );

		if ( $checked ) {
			$state[ $item_id ] = true;
		} else {
			unset( $state[ $item_id ] );
		}

		update_option( 'erdo_craguard_checklist_state', $state );

		wp_send_json_success(
			array(
				'item_id'   => $item_id,
				'checked'   => $checked,
				'completed' => count( $state ),
			)
		);
	}

	/**
	 * Handle PDF report download.
	 * Action: erdo_craguard_download_pdf
	 *
	 * Generates the compliance PDF, saves it to the uploads directory,
	 * and returns the URL for the JS to trigger a browser download.
	 *
	 * @throws Exception If FPDF is unavailable, the uploads directory can't be
	 *                    created, or the PDF file isn't written — caught below
	 *                    and returned as a JSON error.
	 */
	public function handle_download_pdf() {
		check_ajax_referer( 'erdo_craguard_download_pdf', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_export_reports' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		try {
			$upload_dir = wp_upload_dir();
			$dir        = trailingslashit( $upload_dir['basedir'] ) . 'erdo-craguard/';
			$dir_url    = trailingslashit( $upload_dir['baseurl'] ) . 'erdo-craguard/';

			if ( ! wp_mkdir_p( $dir ) ) {
				throw new Exception( 'Could not create uploads directory.' );
			}

			$this->cleanup_old_reports( $dir );

			$filename  = 'cra-compliance-report-' . wp_date( 'Y-m-d-His' ) . '.pdf';
			$file_path = $dir . $filename;

			$generator = new Erdo_CRAGuard_Pdf_Generator();
			$generator->generate_to_file( $file_path );

			if ( ! file_exists( $file_path ) ) {
				throw new Exception( 'PDF file was not created.' );
			}

			$token = wp_generate_password( 24, false );
			set_transient( 'erdo_craguard_pdf_' . $token, $file_path, 60 );

			wp_send_json_success(
				array(
					'token'       => $token,
					'serve_nonce' => wp_create_nonce( 'erdo_craguard_serve_pdf_' . $token ),
					'filename'    => $filename,
				)
			);

		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'PDF generation failed: ' . $e->getMessage() ), 500 );
		}
	}

	/**
	 * Mark a CRA Article 14 / NIS2 reporting stage as completed.
	 * Action: erdo_craguard_mark_reported
	 *
	 * Stores the timestamp in the erdo_craguard_vuln_reports option keyed by vuln_key.
	 */
	public function handle_mark_reported() {
		check_ajax_referer( 'erdo_craguard_mark_reported', 'nonce' );

		if ( ! current_user_can( 'erdo_craguard_view_dashboard' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		$vuln_key = isset( $_POST['vuln_key'] ) ? sanitize_key( wp_unslash( $_POST['vuln_key'] ) ) : '';
		$stage    = isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';

		$allowed_stages = array( 'early_warning', 'notification', 'final_report' );

		if ( ! $vuln_key || ! in_array( $stage, $allowed_stages, true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid parameters.' ), 400 );
		}

		$store = get_option( 'erdo_craguard_vuln_reports', array() );
		$now   = current_time( 'mysql' );
		$field = $stage . '_at'; // e.g. 'early_warning_at'.

		if ( ! isset( $store[ $vuln_key ] ) ) {
			$store[ $vuln_key ] = array();
		}

		$store[ $vuln_key ][ $field ] = $now;
		update_option( 'erdo_craguard_vuln_reports', $store );

		wp_send_json_success(
			array(
				'vuln_key'    => $vuln_key,
				'stage'       => $stage,
				'reported_at' => wp_date( 'M j, Y H:i', strtotime( $now ) ),
			)
		);
	}

	/**
	 * Stream a previously generated PDF report to the browser.
	 * Action: erdo_craguard_serve_pdf (GET)
	 *
	 * Verifies nonce + capability, retrieves the file path from a short-lived
	 * transient, streams it with proper Content-Disposition headers, then deletes it.
	 */
	public function handle_serve_pdf() {
		$token = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $token || ! wp_verify_nonce( $nonce, 'erdo_craguard_serve_pdf_' . $token ) ) {
			wp_die( 'Security check failed.', '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'erdo_craguard_export_reports' ) ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
		}

		$file_path = get_transient( 'erdo_craguard_pdf_' . $token );
		delete_transient( 'erdo_craguard_pdf_' . $token );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			wp_die( 'File not found or link expired. Please generate the report again.', '', array( 'response' => 404 ) );
		}

		$filename = basename( $file_path );

		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $file_path ) );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		readfile( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $file_path );
		exit;
	}

	/**
	 * Delete report PDF files older than 1 hour from the uploads directory.
	 *
	 * @param string $dir Absolute path to the erdo-craguard uploads directory.
	 */
	private function cleanup_old_reports( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$files = glob( $dir . 'cra-compliance-report-*.pdf' );
		if ( ! $files ) {
			return;
		}

		foreach ( $files as $file ) {
			if ( is_file( $file ) && ( time() - filemtime( $file ) ) > HOUR_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}
}
