<?php
/**
 * PDF compliance report generator — FPDF 1.9.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Pdf_Generator
 *
 * Builds a multi-section PDF compliance report: Cover, Executive Summary,
 * CRA Analysis, GDPR Findings, Recommendations. Uses FPDF built-in fonts
 * (Latin-1) — UTF-8 strings are converted via enc().
 */
class Erdo_CRAGuard_Pdf_Generator {

	// Layout — all values in mm, A4 portrait.
	const PAGE_W    = 210;
	const MARGIN    = 20;
	const CONTENT_W = 170; // PAGE_W - 2 * MARGIN.

	// Brand palette [R, G, B].
	const C_NAVY   = array( 15, 23, 42 );
	const C_BLUE   = array( 37, 99, 235 );
	const C_RED    = array( 220, 38, 38 );
	const C_AMBER  = array( 217, 119, 6 );
	const C_GREEN  = array( 22, 163, 74 );
	const C_GRAY   = array( 100, 116, 139 );
	const C_SILVER = array( 241, 245, 249 );
	const C_WHITE  = array( 255, 255, 255 );
	const C_DARK   = array( 30, 41, 59 );

	/**
	 * FPDF instance for the current report.
	 *
	 * @var FPDF
	 */
	private $pdf;

	/**
	 * Aggregated scan data passed to all page builders.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Generate the PDF and save it to a file path.
	 *
	 * @param  string $file_path Absolute writable path.
	 * @throws Exception If FPDF is unavailable or file can't be written.
	 */
	public function generate_to_file( $file_path ) {
		if ( ! class_exists( 'FPDF' ) ) {
			throw new Exception( 'FPDF library not found. Run composer install in the plugin directory.' );
		}

		$this->data = $this->collect_scan_data();

		$this->pdf = new FPDF( 'P', 'mm', 'A4' );
		$this->pdf->SetAuthor( 'Erdo CRA Compliance' );
		$this->pdf->SetTitle( $this->enc( 'EU Compliance Report - ' . get_bloginfo( 'name' ) ) );
		$this->pdf->SetSubject( 'CRA / GDPR / NIS2 Compliance Analysis' );
		$this->pdf->SetCreator( 'Erdo CRA Compliance v' . ERDO_CRAGUARD_VERSION );
		$this->pdf->SetMargins( self::MARGIN, self::MARGIN, self::MARGIN );
		$this->pdf->SetAutoPageBreak( true, 25 );

		$this->add_cover();
		$this->add_executive_summary();
		$this->add_cra_section();
		$this->add_gdpr_section();
		$this->add_recommendations();

		$this->pdf->Output( $file_path, 'F' );
	}

	// ── Data collection ──────────────────────────────────────────────────

	/**
	 * Pull scan results from DB and structure them for the report.
	 *
	 * @return array
	 */
	private function collect_scan_data() {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY scan_type, risk_level DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				$table,
				500
			),
			ARRAY_A
		);

		$cra_rows  = array();
		$gdpr_rows = array();

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$decoded_findings     = json_decode( $row['findings'], true );
				$row['findings_data'] = $decoded_findings ? $decoded_findings : array();
				if ( 'cra' === $row['scan_type'] ) {
					$cra_rows[] = $row;
				} elseif ( 'gdpr' === $row['scan_type'] ) {
					$gdpr_rows[] = $row;
				}
			}
		}

		$counts = array(
			'high'    => 0,
			'medium'  => 0,
			'low'     => 0,
			'unknown' => 0,
		);
		foreach ( $cra_rows as $row ) {
			$lvl = isset( $row['risk_level'] ) ? $row['risk_level'] : 'unknown';
			if ( isset( $counts[ $lvl ] ) ) {
				++$counts[ $lvl ];
			}
		}

		$last_scan = get_option( 'erdo_craguard_last_scan_at', '' );
		$score     = $last_scan
			? max( 0, 100 - ( $counts['high'] * 10 ) - ( $counts['medium'] * 5 ) )
			: null;

		$settings   = get_option( 'erdo_craguard_settings', array() );
		$frameworks = isset( $settings['active_frameworks'] )
			? $settings['active_frameworks']
			: array( 'cra', 'gdpr', 'nis2' );

		$last_scan_display = $last_scan ? $last_scan : 'Not yet scanned';

		return array(
			'site_name'    => get_bloginfo( 'name' ),
			'site_url'     => get_site_url(),
			'generated_at' => wp_date( 'Y-m-d H:i:s' ) . ' UTC',
			'last_scan'    => $last_scan_display,
			'score'        => $score,
			'frameworks'   => $frameworks,
			'risk_counts'  => $counts,
			'cra_rows'     => $cra_rows,
			'gdpr_rows'    => $gdpr_rows,
		);
	}

	// ── Pages ────────────────────────────────────────────────────────────

	/**
	 * Render the cover page.
	 */
	private function add_cover() {
		$this->pdf->AddPage();
		$d     = $this->data;
		$score = null !== $d['score'] ? (int) $d['score'] : null;

		// Header band.
		$this->fill( self::C_NAVY );
		$this->pdf->Rect( 0, 0, self::PAGE_W, 62, 'F' );

		$this->text_color( self::C_BLUE );
		$this->pdf->SetFont( 'Helvetica', 'B', 8 );
		$this->pdf->SetXY( self::MARGIN, 13 );
		$this->pdf->Cell( self::CONTENT_W, 5, 'ERDO CRA COMPLIANCE', 0, 1, 'L' );

		$this->text_color( self::C_WHITE );
		$this->pdf->SetFont( 'Helvetica', 'B', 26 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->Cell( self::CONTENT_W, 12, 'EU COMPLIANCE', 0, 1, 'L' );
		$this->pdf->SetFont( 'Helvetica', '', 26 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->Cell( self::CONTENT_W, 12, 'REPORT', 0, 1, 'L' );

		$this->text_color( array( 148, 163, 184 ) );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetXY( self::PAGE_W - self::MARGIN - 70, 52 );
		$this->pdf->Cell( 70, 5, 'CRA full application: ' . self::milestone_date( 'cra_full_application' ), 0, 0, 'R' );

		// Site details block.
		$this->text_color( self::C_DARK );
		$y  = 74;
		$lw = 32;

		$detail_rows = array(
			array( 'Site', $d['site_name'] ),
			array( 'URL', $d['site_url'] ),
			array( 'Generated', $d['generated_at'] ),
			array( 'Last Scan', $d['last_scan'] ),
		);

		foreach ( $detail_rows as $dr ) {
			$this->pdf->SetFont( 'Helvetica', '', 10 );
			$this->text_color( self::C_GRAY );
			$this->pdf->SetXY( self::MARGIN, $y );
			$this->pdf->Cell( $lw, 7, $dr[0] . ':', 0, 0 );
			$this->text_color( self::C_DARK );
			$this->pdf->SetFont( 'Helvetica', 'B', 10 );
			$this->pdf->Cell( self::CONTENT_W - $lw, 7, $this->enc( $this->truncate( $dr[1], 60 ) ), 0, 1 );
			$y += 7;
		}

		// Score box.
		$y_box = $y + 6;
		$this->fill( self::C_SILVER );
		$this->pdf->Rect( self::MARGIN, $y_box, self::CONTENT_W, 52, 'F' );

		$this->text_color( self::C_GRAY );
		$this->pdf->SetFont( 'Helvetica', 'B', 8 );
		$this->pdf->SetXY( self::MARGIN + 5, $y_box + 6 );
		$this->pdf->Cell( 70, 5, 'COMPLIANCE SCORE', 0, 1 );

		if ( null !== $score ) {
			$sc = $score >= 80 ? self::C_GREEN : ( $score >= 60 ? self::C_AMBER : self::C_RED );
			$this->text_color( $sc );
			$this->pdf->SetFont( 'Helvetica', 'B', 44 );
			$this->pdf->SetXY( self::MARGIN + 5, $y_box + 10 );
			$this->pdf->Cell( 46, 28, (string) $score, 0, 0 );
			$this->text_color( self::C_GRAY );
			$this->pdf->SetFont( 'Helvetica', '', 14 );
			$this->pdf->SetXY( self::MARGIN + 50, $y_box + 28 );
			$this->pdf->Cell( 18, 8, '/ 100', 0, 0 );

			$risk_label = $score >= 80 ? 'LOW RISK' : ( $score >= 60 ? 'MEDIUM RISK' : 'HIGH RISK' );
			$this->text_color( $sc );
			$this->pdf->SetFont( 'Helvetica', 'B', 12 );
			$this->pdf->SetXY( self::MARGIN + 80, $y_box + 16 );
			$this->pdf->Cell( 85, 8, $risk_label, 0, 1 );

			$this->text_color( self::C_DARK );
			$this->pdf->SetFont( 'Helvetica', '', 9 );
			$this->pdf->SetXY( self::MARGIN + 80, $y_box + 26 );
			$this->pdf->Cell(
				85,
				6,
				'HIGH: ' . $d['risk_counts']['high'] .
				'   MEDIUM: ' . $d['risk_counts']['medium'] .
				'   LOW: ' . $d['risk_counts']['low'],
				0,
				1
			);
		} else {
			$this->text_color( self::C_GRAY );
			$this->pdf->SetFont( 'Helvetica', '', 10 );
			$this->pdf->SetXY( self::MARGIN + 5, $y_box + 20 );
			$this->pdf->Cell( self::CONTENT_W - 10, 8, 'No scan data available. Run a scan to generate compliance data.', 0, 0, 'C' );
		}

		// Frameworks in scope.
		$fw_labels = array(
			'cra'  => 'EU Cyber Resilience Act',
			'gdpr' => 'GDPR',
			'nis2' => 'NIS2',
		);
		$fw_str    = array();
		foreach ( $d['frameworks'] as $fw ) {
			$fw_str[] = isset( $fw_labels[ $fw ] ) ? $fw_labels[ $fw ] : strtoupper( $fw );
		}
		$this->text_color( self::C_GRAY );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetXY( self::MARGIN, $y_box + 44 );
		$this->pdf->Cell( self::CONTENT_W, 5, 'Frameworks in scope: ' . implode( '  |  ', $fw_str ), 0, 0 );

		$this->add_page_footer();
	}

	/**
	 * Render the executive summary page.
	 */
	private function add_executive_summary() {
		$this->pdf->AddPage();
		$d = $this->data;

		$this->section_header( 'EXECUTIVE SUMMARY' );

		// Overview table.
		$w = array( 80, 90 );
		$this->table_row_header( array( 'Metric', 'Value' ), $w );
		$this->table_row( array( 'Site', $this->enc( $d['site_name'] ) ), $w, false );
		$this->table_row( array( 'Last Scan', $this->enc( $d['last_scan'] ) ), $w, true );
		$this->table_row( array( 'Report Generated', $this->enc( $d['generated_at'] ) ), $w, false );
		$score_str = null !== $d['score'] ? $d['score'] . ' / 100' : 'N/A — run a scan first';
		$this->table_row( array( 'Compliance Score', $score_str ), $w, true );
		$this->table_row( array( 'Plugins Assessed (CRA)', (string) count( $d['cra_rows'] ) ), $w, false );
		$this->pdf->Ln( 5 );

		// Risk breakdown.
		$this->subsection_header( 'Risk Breakdown' );
		$this->pdf->Ln( 2 );
		$total  = count( $d['cra_rows'] );
		$levels = array(
			'high'    => array( 'HIGH', self::C_RED ),
			'medium'  => array( 'MEDIUM', self::C_AMBER ),
			'low'     => array( 'LOW', self::C_GREEN ),
			'unknown' => array( 'UNKNOWN', self::C_GRAY ),
		);
		foreach ( $levels as $key => $meta ) {
			$cnt = isset( $d['risk_counts'][ $key ] ) ? (int) $d['risk_counts'][ $key ] : 0;
			$this->risk_bar_row( $meta[0], $cnt, $total, $meta[1] );
		}
		$this->pdf->Ln( 5 );

		// Key findings.
		$this->subsection_header( 'Key Findings' );
		$this->pdf->Ln( 2 );
		$findings = $this->build_key_findings();
		if ( empty( $findings ) ) {
			$this->body_text( 'No significant issues detected. Review the detailed sections for full analysis.' );
		} else {
			foreach ( $findings as $f ) {
				$this->bullet_item( $f );
			}
		}

		$this->add_page_footer();
	}

	/**
	 * Render the CRA plugin risk assessment page(s).
	 */
	private function add_cra_section() {
		$this->pdf->AddPage();
		$d = $this->data;

		$this->section_header( 'CRA ANALYSIS — PLUGIN RISK ASSESSMENT' );
		$this->body_text( 'Risk levels are based on: time since last update, WordPress version compatibility, and PHP requirement. All active plugins were assessed against the WP.org metadata API.' );
		$this->pdf->Ln( 3 );

		if ( empty( $d['cra_rows'] ) ) {
			$this->body_text( 'No CRA scan data available. Run a scan from the dashboard.' );
			$this->add_page_footer();
			return;
		}

		// Column widths in mm: Plugin, Version, Risk, then Key Finding.
		$cols = array( 68, 18, 22, 62 );
		$this->table_row_header( array( 'Plugin', 'Version', 'Risk', 'Key Finding' ), $cols );

		$alt = false;
		foreach ( $d['cra_rows'] as $row ) {
			if ( $this->pdf->GetY() > 252 ) {
				$this->add_page_footer();
				$this->pdf->AddPage();
				$this->section_header( 'CRA ANALYSIS (continued)' );
				$this->table_row_header( array( 'Plugin', 'Version', 'Risk', 'Key Finding' ), $cols );
				$alt = false;
			}

			$fd      = $row['findings_data'];
			$name    = isset( $fd['plugin_name'] ) ? $fd['plugin_name'] : $row['plugin_slug'];
			$version = isset( $fd['plugin_version'] ) ? $fd['plugin_version'] : '';
			$reasons = isset( $fd['reasons'] ) ? $fd['reasons'] : array();
			$finding = ! empty( $reasons ) ? $this->truncate( $reasons[0], 78 ) : 'No issues detected.';

			$this->cra_table_row(
				$this->enc( $this->truncate( $name, 34 ) ),
				$this->enc( $this->truncate( $version, 9 ) ),
				$row['risk_level'],
				$this->enc( $finding ),
				$cols,
				$alt
			);
			$alt = ! $alt;
		}

		$this->pdf->Ln( 4 );
		$this->text_color( self::C_GRAY );
		$this->pdf->SetFont( 'Helvetica', 'I', 7 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->MultiCell(
			self::CONTENT_W,
			4,
			'HIGH: 1+ critical signal detected (stale >2yr, WP lag >=2 major, or EOL PHP). ' .
			'MEDIUM: 1+ moderate signal. LOW: no signals. UNKNOWN: no WP.org data.',
			0,
			'L'
		);

		$this->add_page_footer();
	}

	/**
	 * Render the GDPR findings page.
	 */
	private function add_gdpr_section() {
		$this->pdf->AddPage();
		$d = $this->data;

		$this->section_header( 'GDPR ANALYSIS' );

		if ( empty( $d['gdpr_rows'] ) ) {
			$this->body_text( 'No GDPR scan data available. Run a scan from the dashboard.' );
			$this->add_page_footer();
			return;
		}

		$gf      = $d['gdpr_rows'][0]['findings_data'];
		$scripts = isset( $gf['third_party_scripts'] ) ? $gf['third_party_scripts'] : array();
		$forms   = isset( $gf['form_plugins'] ) ? $gf['form_plugins'] : array();
		$consent = isset( $gf['consent_plugin'] ) ? $gf['consent_plugin'] : array();
		$summary = isset( $gf['summary'] ) ? $gf['summary'] : array();

		// 1. Third-party scripts.
		$this->subsection_header( '1. Third-Party Services' );
		$this->pdf->Ln( 1 );
		if ( empty( $scripts ) ) {
			$this->body_text( 'No third-party tracking or analytics services detected in registered scripts.' );
		} else {
			$sw = array( 48, 115 );
			$this->table_row_header( array( 'Service', 'Script Handle' ), $sw );
			$alt = false;
			foreach ( $scripts as $s ) {
				$svc    = isset( $s['service'] ) ? $s['service'] : 'unknown';
				$handle = isset( $s['handle'] ) ? $s['handle'] : '';
				$this->table_row(
					array( $this->enc( $svc ), $this->enc( $this->truncate( $handle, 60 ) ) ),
					$sw,
					$alt
				);
				$alt = ! $alt;
			}
		}
		$this->pdf->Ln( 5 );

		// 2. Form plugins.
		$this->subsection_header( '2. Form Plugins (Personal Data)' );
		$this->pdf->Ln( 1 );
		if ( empty( $forms ) ) {
			$this->body_text( 'No known form plugins detected.' );
		} else {
			foreach ( $forms as $fp ) {
				$name = isset( $fp['name'] ) ? $fp['name'] : ( isset( $fp['slug'] ) ? $fp['slug'] : 'Unknown' );
				$this->bullet_item( $this->enc( $name ) . ' — verify GDPR consent checkboxes are active on all forms.' );
			}
		}
		$this->pdf->Ln( 5 );

		// 3. Consent mechanism.
		$this->subsection_header( '3. Cookie Consent Mechanism' );
		$this->pdf->Ln( 1 );
		$is_detected = isset( $consent['detected'] ) ? (bool) $consent['detected'] : false;
		if ( $is_detected ) {
			$plugin_name = isset( $consent['plugin'] ) ? $consent['plugin'] : 'unknown';
			$this->colored_notice( 'Consent plugin detected: ' . $this->enc( $plugin_name ), self::C_GREEN );
		} else {
			$this->colored_notice( 'No cookie consent plugin found. GDPR requires informed consent before setting non-essential cookies.', self::C_RED );
		}
		$this->pdf->Ln( 5 );

		// 4. Summary.
		$this->subsection_header( '4. Summary' );
		$this->pdf->Ln( 1 );
		if ( empty( $summary ) ) {
			$this->body_text( 'No summary data available.' );
		} else {
			foreach ( $summary as $msg ) {
				$this->bullet_item( $this->enc( $msg ) );
			}
		}

		$this->add_page_footer();
	}

	/**
	 * Render the recommendations and action plan page.
	 */
	private function add_recommendations() {
		$this->pdf->AddPage();
		$d = $this->data;

		$this->section_header( 'RECOMMENDATIONS & ACTION PLAN' );
		$this->body_text( 'Prioritised action items based on scan findings. Resolve CRITICAL items before the CRA Article 14 deadline.' );
		$this->pdf->Ln( 3 );

		// Build prioritised items.
		$items = array();

		$high_names = array();
		foreach ( $d['cra_rows'] as $row ) {
			if ( 'high' === $row['risk_level'] ) {
				$n            = isset( $row['findings_data']['plugin_name'] )
					? $row['findings_data']['plugin_name']
					: $row['plugin_slug'];
				$high_names[] = $n;
			}
		}

		if ( ! empty( $high_names ) ) {
			$items[] = array(
				'priority' => 'CRITICAL',
				'color'    => self::C_RED,
				'text'     => 'Update or replace HIGH-risk plugins: ' .
					implode( ', ', array_map( array( $this, 'enc' ), $high_names ) ) .
					'. CRA Article 13 requires operators to use actively maintained components.',
			);
		}

		$gf      = ! empty( $d['gdpr_rows'] ) ? $d['gdpr_rows'][0]['findings_data'] : array();
		$consent = isset( $gf['consent_plugin']['detected'] ) ? (bool) $gf['consent_plugin']['detected'] : true;

		if ( ! $consent ) {
			$items[] = array(
				'priority' => 'HIGH',
				'color'    => self::C_RED,
				'text'     => 'Install a cookie consent plugin (Cookiebot, Complianz, Real Cookie Banner) to comply with GDPR Art. 7 and ePrivacy Directive.',
			);
		}

		$items[] = array(
			'priority' => 'HIGH',
			'color'    => self::C_AMBER,
			'text'     => 'If you distribute software (plugins, themes, apps): publish a coordinated vulnerability disclosure policy and a security contact (CRA Annex I Part II, required from ' . self::milestone_date( 'cra_full_application' ) . '), and be ready to report actively exploited vulnerabilities within 24 hours (CRA Article 14, in force since ' . self::milestone_date( 'cra_reporting' ) . '). Generate a policy in Erdo CRA Compliance > Developer Tools.',
		);

		$items[] = array(
			'priority' => 'MEDIUM',
			'color'    => self::C_AMBER,
			'text'     => 'Verify security.txt is live at ' . trailingslashit( $d['site_url'] ) . '.well-known/security.txt and update the Expires field annually.',
		);

		$items[] = array(
			'priority' => 'MEDIUM',
			'color'    => self::C_AMBER,
			'text'     => 'Review the EU Declaration of Conformity template for products in scope of the CRA. CE marking is required for products placed on the market from ' . self::milestone_date( 'cra_full_application' ) . '.',
		);

		$items[] = array(
			'priority' => 'LOW',
			'color'    => self::C_GREEN,
			'text'     => 'Keep the SBOM up to date after major plugin/theme changes. REST endpoint: ' .
				trailingslashit( $d['site_url'] ) . 'wp-json/erdo-craguard/v1/sbom',
		);

		$items[] = array(
			'priority' => 'LOW',
			'color'    => self::C_GREEN,
			'text'     => 'Schedule weekly automated scans via Erdo CRA Compliance > Settings to monitor compliance drift.',
		);

		foreach ( $items as $item ) {
			$this->recommendation_row( $item['priority'], $item['color'], $this->enc( $item['text'] ) );
			$this->pdf->Ln( 3 );
		}

		// Deadline box.
		$this->pdf->Ln( 3 );
		$box_y = $this->pdf->GetY();
		$this->fill( array( 255, 245, 245 ) );
		$this->draw_color( self::C_RED );
		$this->pdf->Rect( self::MARGIN, $box_y, self::CONTENT_W, 22, 'DF' );
		$this->text_color( self::C_RED );
		$this->pdf->SetFont( 'Helvetica', 'B', 8 );
		$this->pdf->SetXY( self::MARGIN + 4, $box_y + 4 );
		$this->pdf->Cell( self::CONTENT_W - 8, 5, 'CRA COMPLIANCE DEADLINES', 0, 1 );
		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetX( self::MARGIN + 4 );
		$this->pdf->Cell( self::CONTENT_W - 8, 4, $this->enc( self::milestone_date( 'cra_reporting' ) . '  —  Manufacturers report exploited vulnerabilities and incidents (CRA Art. 14)' ), 0, 1 );
		$this->pdf->SetX( self::MARGIN + 4 );
		$this->pdf->Cell( self::CONTENT_W - 8, 4, $this->enc( self::milestone_date( 'cra_full_application' ) . '  —  Full CRA application: essential requirements, CE marking (Art. 71)' ), 0, 1 );

		// Legal disclaimer.
		$this->pdf->Ln( 5 );
		$this->text_color( self::C_GRAY );
		$this->pdf->SetFont( 'Helvetica', 'I', 7 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->MultiCell(
			self::CONTENT_W,
			3.5,
			'Disclaimer: This report is generated by automated analysis and does not constitute legal advice. ' .
			'Compliance assessments should be reviewed by a qualified legal or compliance professional before making regulatory decisions. ' .
			'Generated by Erdo CRA Compliance v' . ERDO_CRAGUARD_VERSION . '.',
			0,
			'L'
		);

		$this->add_page_footer();
	}

	// ── Drawing helpers ──────────────────────────────────────────────────

	/**
	 * Draw a full-width navy section title band.
	 *
	 * @param string $title Section title text.
	 */
	private function section_header( $title ) {
		$this->fill( self::C_NAVY );
		$this->pdf->Rect( self::MARGIN, $this->pdf->GetY(), self::CONTENT_W, 10, 'F' );
		$this->text_color( self::C_WHITE );
		$this->pdf->SetFont( 'Helvetica', 'B', 10 );
		$this->pdf->SetX( self::MARGIN + 4 );
		$this->pdf->Cell( self::CONTENT_W - 8, 10, $title, 0, 1 );
		$this->reset_colors();
		$this->pdf->Ln( 3 );
	}

	/**
	 * Draw a subsection title with an underline rule.
	 *
	 * @param string $title Subsection title text.
	 */
	private function subsection_header( $title ) {
		$this->text_color( self::C_NAVY );
		$this->pdf->SetFont( 'Helvetica', 'B', 10 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->Cell( self::CONTENT_W, 6, $title, 0, 1 );
		$y = $this->pdf->GetY();
		$this->draw_color( self::C_BLUE );
		$this->pdf->Line( self::MARGIN, $y, self::MARGIN + self::CONTENT_W, $y );
		$this->pdf->Ln( 2 );
		$this->reset_colors();
	}

	/**
	 * Render a wrapped paragraph of body text.
	 *
	 * @param string $text Paragraph text.
	 */
	private function body_text( $text ) {
		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 9 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->MultiCell( self::CONTENT_W, 5, $text, 0, 'L' );
	}

	/**
	 * Render a single bulleted line item.
	 *
	 * @param string $text Item text.
	 */
	private function bullet_item( $text ) {
		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 9 );
		$this->pdf->SetX( self::MARGIN + 3 );
		$this->pdf->Cell( 5, 5, chr( 149 ), 0, 0 );
		$this->pdf->MultiCell( self::CONTENT_W - 8, 5, $text, 0, 'L' );
	}

	/**
	 * Render a navy table header row.
	 *
	 * @param array $cells   Header cell labels.
	 * @param array $widths  Column widths in mm, matched by index to $cells.
	 */
	private function table_row_header( $cells, $widths ) {
		$this->fill( self::C_NAVY );
		$this->text_color( self::C_WHITE );
		$this->pdf->SetFont( 'Helvetica', 'B', 8 );
		$this->pdf->SetX( self::MARGIN );
		foreach ( $cells as $i => $cell ) {
			$w = isset( $widths[ $i ] ) ? $widths[ $i ] : 40;
			$this->pdf->Cell( $w, 7, $cell, 1, 0, 'L', true );
		}
		$this->pdf->Ln();
		$this->reset_colors();
	}

	/**
	 * Render a plain data row, optionally shaded for zebra striping.
	 *
	 * @param array $cells   Cell values.
	 * @param array $widths  Column widths in mm, matched by index to $cells.
	 * @param bool  $alt     Whether to use the alternate (shaded) background.
	 */
	private function table_row( $cells, $widths, $alt = false ) {
		$bg = $alt ? self::C_SILVER : self::C_WHITE;
		$this->fill( $bg );
		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetX( self::MARGIN );
		foreach ( $cells as $i => $cell ) {
			$w = isset( $widths[ $i ] ) ? $widths[ $i ] : 40;
			$this->pdf->Cell( $w, 6, $cell, 1, 0, 'L', true );
		}
		$this->pdf->Ln();
		$this->reset_colors();
	}

	/**
	 * Render one row of the CRA plugin risk table, with a colored risk cell.
	 *
	 * @param string $name       Plugin display name.
	 * @param string $version    Plugin version string.
	 * @param string $risk_level One of 'high', 'medium', 'low', 'unknown'.
	 * @param string $finding    Truncated top finding text.
	 * @param array  $cols       Column widths in mm.
	 * @param bool   $alt        Whether to use the alternate (shaded) background.
	 */
	private function cra_table_row( $name, $version, $risk_level, $finding, $cols, $alt = false ) {
		$risk_colors = array(
			'high'    => self::C_RED,
			'medium'  => self::C_AMBER,
			'low'     => self::C_GREEN,
			'unknown' => self::C_GRAY,
		);
		$rc          = isset( $risk_colors[ $risk_level ] ) ? $risk_colors[ $risk_level ] : self::C_GRAY;
		$bg          = $alt ? self::C_SILVER : self::C_WHITE;

		$this->fill( $bg );
		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->Cell( $cols[0], 6, $name, 1, 0, 'L', true );
		$this->pdf->Cell( $cols[1], 6, $version, 1, 0, 'C', true );

		$this->fill( $rc );
		$this->text_color( self::C_WHITE );
		$this->pdf->SetFont( 'Helvetica', 'B', 7 );
		$this->pdf->Cell( $cols[2], 6, strtoupper( $risk_level ), 1, 0, 'C', true );

		$this->text_color( self::C_DARK );
		$this->fill( $bg );
		$this->pdf->SetFont( 'Helvetica', '', 7 );
		$this->pdf->Cell( $cols[3], 6, $finding, 1, 1, 'L', true );
		$this->reset_colors();
	}

	/**
	 * Render one labeled horizontal bar in the risk breakdown chart.
	 *
	 * @param string $label Row label (e.g. "HIGH").
	 * @param int    $count Count for this risk level.
	 * @param int    $total Total plugins assessed, for the bar fill ratio.
	 * @param array  $color RGB triple for the filled portion of the bar.
	 */
	private function risk_bar_row( $label, $count, $total, $color ) {
		$bar_w  = self::CONTENT_W - 45 - 18;
		$filled = $total > 0 ? (int) round( ( $count / $total ) * $bar_w ) : 0;

		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', 'B', 9 );
		$this->pdf->SetX( self::MARGIN );
		$this->pdf->Cell( 45, 7, $label, 0, 0 );

		$bar_y = $this->pdf->GetY() + 1;
		$this->fill( self::C_SILVER );
		$this->pdf->Rect( self::MARGIN + 45, $bar_y, $bar_w, 5, 'F' );

		if ( $filled > 0 ) {
			$this->fill( $color );
			$this->pdf->Rect( self::MARGIN + 45, $bar_y, $filled, 5, 'F' );
		}

		$this->text_color( $color );
		$this->pdf->SetFont( 'Helvetica', 'B', 9 );
		$this->pdf->SetXY( self::MARGIN + 45 + $bar_w + 3, $this->pdf->GetY() );
		$this->pdf->Cell( 15, 7, (string) $count, 0, 1 );
		$this->reset_colors();
	}

	/**
	 * Render one prioritized recommendation row with a colored priority badge.
	 *
	 * @param string $priority Priority label (e.g. "CRITICAL", "HIGH").
	 * @param array  $color    RGB triple for the priority badge.
	 * @param string $text     Recommendation body text.
	 */
	private function recommendation_row( $priority, $color, $text ) {
		$y = $this->pdf->GetY();
		$this->fill( $color );
		$this->pdf->Rect( self::MARGIN, $y, 22, 7, 'F' );
		$this->text_color( self::C_WHITE );
		$this->pdf->SetFont( 'Helvetica', 'B', 7 );
		$this->pdf->SetXY( self::MARGIN, $y );
		$this->pdf->Cell( 22, 7, $priority, 0, 0, 'C' );
		$this->reset_colors();

		$this->text_color( self::C_DARK );
		$this->pdf->SetFont( 'Helvetica', '', 8 );
		$this->pdf->SetXY( self::MARGIN + 25, $y );
		$this->pdf->MultiCell( self::CONTENT_W - 25, 5, $text, 0, 'L' );
	}

	/**
	 * Render a colored callout bar (e.g. consent status).
	 *
	 * @param string $text  Notice text.
	 * @param array  $color RGB triple for the accent bar and text.
	 */
	private function colored_notice( $text, $color ) {
		$y = $this->pdf->GetY();
		$this->fill( $color );
		$this->pdf->Rect( self::MARGIN, $y, 3, 8, 'F' );
		$this->fill( self::C_SILVER );
		$this->pdf->Rect( self::MARGIN + 3, $y, self::CONTENT_W - 3, 8, 'F' );
		$this->text_color( $color );
		$this->pdf->SetFont( 'Helvetica', 'B', 9 );
		$this->pdf->SetXY( self::MARGIN + 7, $y + 1 );
		$this->pdf->Cell( self::CONTENT_W - 10, 6, $text, 0, 1 );
		$this->reset_colors();
	}

	/**
	 * Draw the footer rule, plugin version, and page number on the current page.
	 */
	private function add_page_footer() {
		$this->text_color( self::C_GRAY );
		$this->draw_color( array( 203, 213, 225 ) );
		$this->pdf->SetFont( 'Helvetica', '', 7 );
		$y = 282;
		$this->pdf->Line( self::MARGIN, $y, self::PAGE_W - self::MARGIN, $y );
		$this->pdf->SetXY( self::MARGIN, $y + 2 );
		$this->pdf->Cell( 85, 4, 'Erdo CRA Compliance v' . ERDO_CRAGUARD_VERSION . '  |  erdo-cra-compliance', 0, 0 );
		$this->pdf->Cell( 85, 4, $this->enc( get_bloginfo( 'name' ) ) . '  |  Page ' . $this->pdf->PageNo(), 0, 0, 'R' );
		$this->reset_colors();
	}

	// ── Key findings ─────────────────────────────────────────────────────

	/**
	 * Build the short list of headline findings shown on the summary page.
	 *
	 * @return string[] Human-readable finding strings.
	 */
	private function build_key_findings() {
		$out = array();
		$d   = $this->data;
		$h   = (int) $d['risk_counts']['high'];
		$m   = (int) $d['risk_counts']['medium'];

		if ( $h > 0 ) {
			$out[] = $h . ' plugin(s) rated HIGH risk — immediate action required under CRA Article 13.';
		}
		if ( $m > 0 ) {
			$out[] = $m . ' plugin(s) rated MEDIUM risk — monitor and plan updates within 90 days.';
		}
		if ( null === $d['score'] ) {
			$out[] = 'No scan data available. Run a scan to generate compliance findings.';
			return $out;
		}

		if ( ! empty( $d['gdpr_rows'] ) ) {
			$gf      = $d['gdpr_rows'][0]['findings_data'];
			$scripts = isset( $gf['third_party_scripts'] ) ? $gf['third_party_scripts'] : array();
			$consent = isset( $gf['consent_plugin']['detected'] ) ? (bool) $gf['consent_plugin']['detected'] : true;

			if ( ! empty( $scripts ) && ! $consent ) {
				$out[] = count( $scripts ) . ' third-party service(s) without a cookie consent mechanism.';
			} elseif ( ! empty( $scripts ) ) {
				$out[] = count( $scripts ) . ' third-party service(s) detected — consent mechanism is in place.';
			}
			if ( ! $consent ) {
				$out[] = 'No cookie consent plugin found — required before collecting analytics or marketing data.';
			}
		}

		if ( empty( $out ) ) {
			$out[] = 'Compliance score: ' . $d['score'] . '/100 — no major issues detected. Continue monitoring.';
		}

		return $out;
	}

	// ── Utility ──────────────────────────────────────────────────────────

	/**
	 * Convert UTF-8 to ISO-8859-1 (FPDF built-in font encoding).
	 *
	 * @param string $str Source string, assumed UTF-8.
	 * @return string ISO-8859-1 encoded string, or '' if $str isn't a string.
	 */
	private function enc( $str ) {
		if ( ! is_string( $str ) ) {
			return '';
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $str, 'ISO-8859-1', 'UTF-8' );
		}
		$converted = iconv( 'UTF-8', 'ISO-8859-1//TRANSLIT', $str );
		return $converted ? $converted : $str;
	}

	/**
	 * Truncate a string to a maximum length, appending a period if cut.
	 *
	 * @param string $str Source string.
	 * @param int    $max Maximum length in characters.
	 * @return string Truncated string.
	 */
	private function truncate( $str, $max ) {
		if ( ! is_string( $str ) || mb_strlen( $str ) <= $max ) {
			return (string) $str;
		}
		return mb_substr( $str, 0, $max - 1 ) . '.';
	}

	/**
	 * Set the FPDF fill color.
	 *
	 * @param array $c RGB triple.
	 */
	private function fill( array $c ) {
		$this->pdf->SetFillColor( $c[0], $c[1], $c[2] );
	}

	/**
	 * Set the FPDF text color.
	 *
	 * @param array $c RGB triple.
	 */
	private function text_color( array $c ) {
		$this->pdf->SetTextColor( $c[0], $c[1], $c[2] );
	}

	/**
	 * Set the FPDF line/border draw color.
	 *
	 * @param array $c RGB triple.
	 */
	private function draw_color( array $c ) {
		$this->pdf->SetDrawColor( $c[0], $c[1], $c[2] );
	}

	/**
	 * Reset fill, text, and draw colors to the default palette.
	 */
	private function reset_colors() {
		$this->pdf->SetFillColor( 255, 255, 255 );
		$this->pdf->SetTextColor( 30, 41, 59 );
		$this->pdf->SetDrawColor( 203, 213, 225 );
	}

	/**
	 * English display date of a verified regulatory milestone.
	 *
	 * @param string $id Milestone id from Erdo_CRAGuard_Regulatory_Calendar.
	 * @return string
	 */
	private static function milestone_date( $id ) {
		$milestone = Erdo_CRAGuard_Regulatory_Calendar::get( $id );
		return $milestone ? gmdate( 'F j, Y', Erdo_CRAGuard_Regulatory_Calendar::timestamp( $milestone ) ) : '';
	}
}
