<?php
/**
 * Form posts and downloads of the admin screens (admin-post.php).
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Actions
 *
 * Everything that is a plain form or link. What JavaScript calls lives in
 * the REST controllers. Each handler checks the capability and the nonce
 * before it reads any other input.
 */
class Erdo_CRAGuard_Admin_Actions {

	const CSV      = 'erdo_craguard_csv';
	const REPORT   = 'erdo_craguard_report';
	const INCIDENT = 'erdo_craguard_incident';

	/**
	 * Register the handlers.
	 */
	public function register() {
		add_action( 'admin_post_' . self::CSV, array( $this, 'download_csv' ) );
		add_action( 'admin_post_' . self::REPORT, array( $this, 'download_report' ) );
		add_action( 'admin_post_' . self::INCIDENT, array( $this, 'save_incident' ) );
	}

	/**
	 * Stop unless the user may do this and the nonce is valid.
	 *
	 * @param string $capability Capability.
	 * @param string $action     Nonce action.
	 */
	private static function guard( $capability, $action ) {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'erdo-cra-compliance' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	// ── Findings ──────────────────────────────────────────────────────────────

	/**
	 * Sanitised filters from the query string.
	 *
	 * @return array { framework, severity, status, s }
	 */
	public static function findings_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$status   = $get( 'status' );
		$severity = $get( 'severity' );
		return array(
			'framework' => sanitize_key( $get( 'framework' ) ),
			'severity'  => in_array( $severity, Erdo_CRAGuard_Finding::SEVERITIES, true ) ? $severity : '',
			'status'    => in_array( $status, array( 'open', 'dismissed', 'resolved' ), true ) ? $status : 'open',
			's'         => $get( 's' ),
		);
	}

	/**
	 * Findings matching the filters, limited to frameworks that apply.
	 *
	 * @param array $filters See findings_filters().
	 * @return array[]
	 */
	public static function filtered_findings( array $filters ) {
		$frameworks = Erdo_CRAGuard_Site_Profile::current()->get_frameworks();
		if ( '' !== $filters['framework'] ) {
			$frameworks = array_values( array_intersect( $frameworks, array( $filters['framework'] ) ) );
		}
		if ( empty( $frameworks ) ) {
			return array();
		}

		$rows = ( new Erdo_CRAGuard_Findings_Store() )->query(
			array(
				'framework' => $frameworks,
				'status'    => array( $filters['status'] ),
			)
		);

		return array_values(
			array_filter(
				$rows,
				function ( $row ) use ( $filters ) {
					if ( '' !== $filters['severity'] && $row['severity'] !== $filters['severity'] ) {
						return false;
					}
					return '' === $filters['s'] || false !== mb_stripos( $row['title'] . ' ' . $row['details'], $filters['s'] );
				}
			)
		);
	}

	/**
	 * CSV download link for the current filters.
	 *
	 * @param array $filters Filters.
	 * @return string
	 */
	public static function csv_url( array $filters ) {
		return wp_nonce_url( add_query_arg( array_merge( array_map( 'rawurlencode', $filters ), array( 'action' => self::CSV ) ), admin_url( 'admin-post.php' ) ), self::CSV );
	}

	/**
	 * Stream the filtered findings as CSV.
	 */
	public function download_csv() {
		self::guard( 'erdo_craguard_export_reports', self::CSV );

		$labels = Erdo_CRAGuard_Check_Registry::get_frameworks();
		$rows   = self::filtered_findings( self::findings_filters() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="eu-compliance-findings-' . wp_date( 'Y-m-d' ) . '.csv"' );

		$lines = array(
			array( 'severity', 'rules', 'finding', 'details', 'how_to_fix', 'legal_basis', 'status', 'dismissed_reason', 'first_seen_utc', 'last_seen_utc' ),
		);
		foreach ( $rows as $row ) {
			$check   = Erdo_CRAGuard_Check_Registry::get( $row['check_id'] );
			$lines[] = array(
				$row['severity'],
				isset( $labels[ $row['framework'] ] ) ? $labels[ $row['framework'] ] : $row['framework'],
				$row['title'],
				$row['details'],
				$check ? $check->get_fix() : '',
				$check ? $check->get_reference() : '',
				$row['status'],
				$row['dismissed_reason'],
				$row['first_seen'],
				$row['last_seen'],
			);
		}

		echo "\xEF\xBB\xBF"; // Byte order mark: Excel reads the file as UTF-8.
		foreach ( $lines as $line ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, not HTML; csv_cell() quotes and defuses formulas.
			echo implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $line ) ) . "\r\n";
		}
		exit;
	}

	/**
	 * Quoted CSV cell. Values a spreadsheet would run as a formula get a
	 * leading apostrophe.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	// ── Report ────────────────────────────────────────────────────────────────

	/**
	 * Report download link.
	 *
	 * @return string
	 */
	public static function report_url() {
		return wp_nonce_url( add_query_arg( 'action', self::REPORT, admin_url( 'admin-post.php' ) ), self::REPORT );
	}

	/**
	 * Stream the PDF report. Nothing is written to disk.
	 */
	public function download_report() {
		self::guard( 'erdo_craguard_export_reports', self::REPORT );

		try {
			$pdf = ( new Erdo_CRAGuard_Pdf_Generator() )->generate();
		} catch ( \Throwable $e ) {
			/* translators: %s: error message */
			wp_die( esc_html( sprintf( __( 'The report could not be created: %s', 'erdo-cra-compliance' ), $e->getMessage() ) ), '', array( 'back_link' => true ) );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="eu-compliance-report-' . wp_date( 'Y-m-d' ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
		exit;
	}

	// ── Incidents ─────────────────────────────────────────────────────────────

	/**
	 * Add, update or delete an incident.
	 */
	public function save_incident() {
		self::guard( 'erdo_craguard_manage_settings', self::INCIDENT );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$id     = isset( $_POST['incident'] ) ? sanitize_text_field( wp_unslash( $_POST['incident'] ) ) : '';
		$todo   = isset( $_POST['todo'] ) ? sanitize_key( wp_unslash( $_POST['todo'] ) ) : '';
		$stage  = isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
		$result = false;

		if ( 'add' === $todo ) {
			$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
			$aware = isset( $_POST['aware_at'] ) ? sanitize_text_field( wp_unslash( $_POST['aware_at'] ) ) : '';
			$time  = date_create_immutable_from_format( 'Y-m-d\TH:i', $aware, wp_timezone() );

			$result = $time && false !== Erdo_CRAGuard_Incidents::add( $title, $kind, $time->getTimestamp() );
		} elseif ( 'done' === $todo || 'undo' === $todo ) {
			$result = Erdo_CRAGuard_Incidents::mark( $id, $stage, 'done' === $todo );
		} elseif ( 'delete' === $todo ) {
			$result = Erdo_CRAGuard_Incidents::delete( $id );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		wp_safe_redirect( Erdo_CRAGuard_Admin_View::url( 'incidents', array( 'saved' => $result ? '1' : '0' ) ) );
		exit;
	}
}
