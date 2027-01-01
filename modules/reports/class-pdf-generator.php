<?php
/**
 * PDF compliance report.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Pdf_Generator
 *
 * Built from the same scores and findings the screens show. White-label:
 * the issuer's name, logo and colour come from the settings, and the
 * plugin's own name appears only when no issuer is set.
 *
 * FPDF's built-in fonts only know Windows-1252. Other characters are
 * transliterated ("ş" becomes "s"), so the report stays readable in
 * languages that need more than that.
 */
class Erdo_CRAGuard_Pdf_Generator {

	const LEFT  = 18;
	const WIDTH = 174;

	/**
	 * PDF document.
	 *
	 * @var FPDF
	 */
	private $pdf;

	/**
	 * Accent colour as RGB.
	 *
	 * @var int[]
	 */
	private $accent;

	/**
	 * Colours of severity marks.
	 *
	 * @var array
	 */
	const COLORS = array(
		'critical' => array( 138, 16, 32 ),
		'high'     => array( 220, 53, 69 ),
		'medium'   => array( 253, 126, 20 ),
		'low'      => array( 40, 167, 69 ),
		'info'     => array( 108, 117, 125 ),
	);

	/**
	 * Create the report.
	 *
	 * @return string PDF bytes.
	 * @throws RuntimeException If FPDF is missing.
	 */
	public function generate() {
		if ( ! class_exists( 'FPDF' ) ) {
			throw new RuntimeException( 'FPDF is not installed.' );
		}

		$settings = (array) get_option( 'erdo_craguard_settings', array() );
		$issuer   = isset( $settings['report_name'] ) ? trim( (string) $settings['report_name'] ) : '';
		$color    = isset( $settings['report_color'] ) ? sscanf( (string) $settings['report_color'], '#%02x%02x%02x' ) : null;

		$this->accent = is_array( $color ) && 3 === count( array_filter( $color, 'is_int' ) ) ? $color : array( 20, 35, 60 );

		$profile  = Erdo_CRAGuard_Site_Profile::current();
		$scores   = Erdo_CRAGuard_Scorer::calculate();
		$findings = ( new Erdo_CRAGuard_Findings_Store() )->query( array( 'framework' => $profile->get_frameworks() ) );
		$footer   = '' !== $issuer ? $issuer : 'Erdo EU Compliance';

		$this->pdf = $this->document( $this->enc( $footer . ' - ' . wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$this->pdf->SetTitle( __( 'EU compliance report', 'erdo-cra-compliance' ), true );
		$this->pdf->SetAuthor( $footer, true );
		$this->pdf->SetMargins( self::LEFT, 18, self::LEFT );
		$this->pdf->SetAutoPageBreak( true, 22 );
		$this->pdf->AliasNbPages();
		$this->pdf->AddPage();

		$this->head( $issuer, isset( $settings['report_logo'] ) ? (int) $settings['report_logo'] : 0 );
		$this->summary( $findings );
		$this->scores( $scores );
		$this->findings( $findings, $scores );
		$this->unchecked( $scores );
		$this->dates( $profile );

		$this->heading( __( 'About this report', 'erdo-cra-compliance' ) );
		$this->text( __( 'This report shows what an automated scan could see on the date above, plus measures the site owner declared. It is a work aid, not legal advice, and does not certify compliance.', 'erdo-cra-compliance' ) );

		return $this->pdf->Output( 'S' );
	}

	/**
	 * FPDF with a page footer.
	 *
	 * @param string $footer Encoded footer text.
	 * @return FPDF
	 */
	private function document( $footer ) {
		$pdf = new class() extends FPDF {
			/**
			 * Footer text.
			 *
			 * @var string
			 */
			public $erdo_craguard_footer = '';

			/**
			 * Called by FPDF at the end of each page.
			 */
			public function Footer() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FPDF API.
				$this->SetY( -15 );
				$this->SetFont( 'Helvetica', '', 8 );
				$this->SetTextColor( 90, 96, 104 );
				$this->Cell( 120, 6, $this->erdo_craguard_footer );
				$this->Cell( 0, 6, $this->PageNo() . ' / {nb}', 0, 0, 'R' );
			}
		};

		$pdf->erdo_craguard_footer = $footer;
		return $pdf;
	}

	/**
	 * Title block.
	 *
	 * @param string $issuer  Issuer name.
	 * @param int    $logo_id Attachment id.
	 */
	private function head( $issuer, $logo_id ) {
		$logo = $logo_id ? (string) get_attached_file( $logo_id ) : '';
		$type = $logo && file_exists( $logo ) ? wp_get_image_mime( $logo ) : '';
		if ( in_array( $type, array( 'image/png', 'image/jpeg' ), true ) ) {
			try {
				$this->pdf->Image( $logo, self::LEFT, 16, 0, 14, 'image/png' === $type ? 'PNG' : 'JPG' );
				$this->pdf->SetY( 36 );
			} catch ( \Exception $e ) {
				$this->pdf->SetY( 18 ); // FPDF can't read interlaced PNGs; a report without a logo beats no report.
			}
		}

		$this->pdf->SetFont( 'Times', '', 27 );
		$this->pdf->SetTextColor( ...$this->accent );
		$this->pdf->Cell( 0, 12, $this->enc( __( 'EU compliance report', 'erdo-cra-compliance' ) ), 0, 1 );
		$this->pdf->SetFont( 'Helvetica', '', 10 );
		$this->pdf->SetTextColor( 70, 76, 84 );

		$last = Erdo_CRAGuard_Scan_Engine::get_last_run();
		$meta = array(
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' - ' . home_url( '/' ),
			/* translators: %s: date and time */
			$last ? sprintf( __( 'Scanned on %s', 'erdo-cra-compliance' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $last . ' UTC' ) ) ) : __( 'No scan yet', 'erdo-cra-compliance' ),
		);
		if ( '' !== $issuer ) {
			/* translators: %s: agency or company name */
			$meta[] = sprintf( __( 'Prepared by %s', 'erdo-cra-compliance' ), $issuer );
		}
		$this->pdf->MultiCell( 0, 5.5, $this->enc( implode( "\n", $meta ) ) );
		$this->pdf->Ln( 2 );
		$this->pdf->SetDrawColor( ...$this->accent );
		$this->pdf->SetLineWidth( 0.5 );
		$y = $this->pdf->GetY();
		$this->pdf->Line( self::LEFT, $y, self::LEFT + self::WIDTH, $y );
		$this->pdf->Line( self::LEFT, $y + 1, self::LEFT + self::WIDTH, $y + 1 );
		$this->pdf->Ln( 4 );
	}

	/**
	 * Key figures and, if there is one, the AI summary.
	 *
	 * @param array[] $findings Open findings.
	 */
	private function summary( array $findings ) {
		$counts = array_count_values( wp_list_pluck( $findings, 'severity' ) );
		$labels = Erdo_CRAGuard_Admin_View::severity_labels();
		$parts  = array();
		foreach ( array( 'critical', 'high', 'medium', 'low' ) as $severity ) {
			$parts[] = $labels[ $severity ] . ': ' . ( isset( $counts[ $severity ] ) ? $counts[ $severity ] : 0 );
		}

		$this->heading( __( 'Summary', 'erdo-cra-compliance' ) );
		$this->text( __( 'Open findings', 'erdo-cra-compliance' ) . ' - ' . implode( '   ', $parts ) );

		// Only while it still describes these results.
		$ai = Erdo_CRAGuard_Ai_Service::get_summary();
		if ( $ai && $ai['is_current'] ) {
			$this->text( $ai['text'] );
			$this->text( isset( $ai['notice'] ) ? $ai['notice'] : '', 8, array( 90, 96, 104 ) );
		}
	}

	/**
	 * Score per framework.
	 *
	 * @param array $scores Scorer result.
	 */
	private function scores( array $scores ) {
		$this->heading( __( 'Readiness', 'erdo-cra-compliance' ) );
		foreach ( $scores['frameworks'] as $row ) {
			$this->space( 12 );
			$y = $this->pdf->GetY();
			$this->pdf->SetFont( 'Helvetica', '', 10 );
			$this->pdf->SetTextColor( 44, 51, 56 );
			$this->pdf->Cell( 76, 7, $this->enc( $row['label'] ) );
			$this->pdf->SetFillColor( 233, 236, 240 );
			$this->pdf->Rect( self::LEFT + 78, $y + 2, 70, 3, 'F' );
			if ( $row['score'] ) {
				$this->pdf->SetFillColor( ...$this->accent );
				$this->pdf->Rect( self::LEFT + 78, $y + 2, 70 * $row['score'] / 100, 3, 'F' );
			}
			$this->pdf->SetX( self::LEFT + 150 );
			$this->pdf->Cell( 24, 7, null === $row['score'] ? '-' : $row['score'] . ' / 100', 0, 1, 'R' );
		}
		$this->pdf->Ln( 1 );
		$this->text( Erdo_CRAGuard_Scorer::explain(), 8, array( 90, 96, 104 ) );
	}

	/**
	 * Every open finding, grouped by framework.
	 *
	 * @param array[] $findings Open findings, most severe first.
	 * @param array   $scores   Scorer result.
	 */
	private function findings( array $findings, array $scores ) {
		$labels = Erdo_CRAGuard_Admin_View::severity_labels();
		foreach ( $scores['frameworks'] as $fw => $row ) {
			$this->heading( $row['label'] );
			$shown = '';
			$any   = false;
			foreach ( $findings as $finding ) {
				if ( $fw !== $finding['framework'] ) {
					continue;
				}
				$any = true;
				$this->space( 24 );
				$y = $this->pdf->GetY();
				$this->pdf->SetFillColor( ...self::COLORS[ $finding['severity'] ] );
				$this->pdf->Rect( self::LEFT, $y + 0.8, 1.6, 4, 'F' );
				$this->pdf->SetX( self::LEFT + 4 );
				$this->pdf->SetFont( 'Helvetica', 'B', 10 );
				$this->pdf->SetTextColor( 20, 35, 60 );
				$this->pdf->MultiCell( self::WIDTH - 4, 5.5, $this->enc( $labels[ $finding['severity'] ] . ' - ' . $finding['title'] ), 0, 'L' );
				if ( '' !== (string) $finding['details'] ) {
					$this->text( $finding['details'], 9, array( 44, 51, 56 ), 4 );
				}
				// The fix belongs to the check; printing it once per group is enough.
				$check = Erdo_CRAGuard_Check_Registry::get( $finding['check_id'] );
				if ( $check && $shown !== $finding['check_id'] ) {
					$this->text( __( 'How to fix it', 'erdo-cra-compliance' ) . ': ' . $check->get_fix(), 9, array( 44, 51, 56 ), 4 );
					$this->text( $check->get_reference(), 8, array( 90, 96, 104 ), 4 );
				}
				$shown = $finding['check_id'];
				$this->pdf->Ln( 2 );
			}
			if ( ! $any ) {
				$this->text( __( 'No open findings.', 'erdo-cra-compliance' ) );
			}
		}
	}

	/**
	 * Checks without a result, so a good score is never read as "all clear".
	 *
	 * @param array $scores Scorer result.
	 */
	private function unchecked( array $scores ) {
		$statuses = ( new Erdo_CRAGuard_Findings_Store() )->get_check_statuses();
		$lines    = array();
		foreach ( Erdo_CRAGuard_Check_Registry::get_checks() as $id => $check ) {
			if ( isset( $scores['frameworks'][ $check->get_framework() ], $statuses[ $id ] ) && 'not_checked' === $statuses[ $id ]['status'] ) {
				$lines[] = '- ' . $check->get_title() . ': ' . $statuses[ $id ]['note'];
			}
		}
		if ( $lines ) {
			$this->heading( __( 'Could not be checked', 'erdo-cra-compliance' ) );
			$this->text( implode( "\n", $lines ), 9 );
		}
	}

	/**
	 * Regulatory dates that apply.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 */
	private function dates( Erdo_CRAGuard_Site_Profile $profile ) {
		$lines = array();
		foreach ( Erdo_CRAGuard_Regulatory_Calendar::for_profile( $profile ) as $milestone ) {
			$lines[] = Erdo_CRAGuard_Regulatory_Calendar::display_date( $milestone ) . ' - ' . $milestone['title'] . ' (' . $milestone['article'] . ')';
		}
		if ( $lines ) {
			$this->heading( __( 'Dates', 'erdo-cra-compliance' ) );
			$this->text( implode( "\n", $lines ), 9 );
		}
	}

	// ── Drawing helpers ───────────────────────────────────────────────────────

	/**
	 * Section heading.
	 *
	 * @param string $title Title.
	 */
	private function heading( $title ) {
		$this->space( 30 );
		$this->pdf->Ln( 5 );
		$this->pdf->SetFont( 'Times', '', 17 );
		$this->pdf->SetTextColor( ...$this->accent );
		$this->pdf->MultiCell( 0, 8, $this->enc( $title ), 0, 'L' );
		$this->pdf->Ln( 1 );
	}

	/**
	 * Paragraph.
	 *
	 * @param string $text   Text.
	 * @param int    $size   Font size.
	 * @param int[]  $color  RGB.
	 * @param int    $indent Left indent in mm.
	 */
	private function text( $text, $size = 10, array $color = array( 44, 51, 56 ), $indent = 0 ) {
		if ( '' === trim( (string) $text ) ) {
			return;
		}
		$this->pdf->SetFont( 'Helvetica', '', $size );
		$this->pdf->SetTextColor( ...$color );
		$this->pdf->SetX( self::LEFT + $indent );
		$this->pdf->SetLeftMargin( self::LEFT + $indent );
		$this->pdf->MultiCell( self::WIDTH - $indent, $size * 0.5, $this->enc( $text ), 0, 'L' );
		$this->pdf->SetLeftMargin( self::LEFT );
		$this->pdf->Ln( 1 );
	}

	/**
	 * Start a new page if less than this is left.
	 *
	 * @param float $height Height in mm.
	 */
	private function space( $height ) {
		if ( $this->pdf->GetY() + $height > $this->pdf->GetPageHeight() - 22 ) {
			$this->pdf->AddPage();
		}
	}

	/**
	 * UTF-8 to the encoding of FPDF's core fonts.
	 *
	 * @param string $text UTF-8 text.
	 * @return string
	 */
	private function enc( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( function_exists( 'mb_convert_encoding' ) && mb_convert_encoding( mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' ), 'UTF-8', 'Windows-1252' ) === $text ) {
			return mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		}
		// Letter by letter, so one "ş" does not also cost the text its "ü".
		$out = '';
		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			$converted = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $char, 'Windows-1252', 'UTF-8' ) : '?';
			$out      .= '?' === $converted && '?' !== $char ? self::ascii( $char ) : $converted;
		}
		return $out;
	}

	/**
	 * Closest ASCII for a character Windows-1252 lacks.
	 *
	 * @param string $char Character.
	 * @return string
	 */
	private static function ascii( $char ) {
		$map = array(
			'→' => '->',
			'≤' => '<=',
			'≥' => '>=',
			'ı' => 'i',
			'İ' => 'I',
		);
		if ( isset( $map[ $char ] ) ) {
			return $map[ $char ];
		}
		$plain = remove_accents( $char );
		return preg_match( '/^[\x20-\x7e]+$/', $plain ) ? $plain : '?';
	}
}
