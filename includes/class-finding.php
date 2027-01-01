<?php
/**
 * Finding value object — one problem a check found.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Finding
 *
 * Immutable description of a single issue produced by an
 * Erdo_CRAGuard_Check. The pair (check id, subject) identifies a finding
 * across scans, so the store can track first_seen / last_seen and keep a
 * dismissal in place when the same issue is found again.
 */
class Erdo_CRAGuard_Finding {

	const SEVERITY_CRITICAL = 'critical';
	const SEVERITY_HIGH     = 'high';
	const SEVERITY_MEDIUM   = 'medium';
	const SEVERITY_LOW      = 'low';
	const SEVERITY_INFO     = 'info';

	/**
	 * Severities from most to least severe.
	 *
	 * @var string[]
	 */
	const SEVERITIES = array( 'critical', 'high', 'medium', 'low', 'info' );

	/**
	 * Severity, one of self::SEVERITIES.
	 *
	 * @var string
	 */
	private $severity;

	/**
	 * Short, human-readable summary of this specific occurrence.
	 *
	 * @var string
	 */
	private $title;

	/**
	 * What the subject of the finding is (plugin slug, URL, …); '' for site-wide.
	 *
	 * @var string
	 */
	private $subject;

	/**
	 * Longer explanation of what was found.
	 *
	 * @var string
	 */
	private $details;

	/**
	 * Machine-readable evidence (JSON-serialisable).
	 *
	 * @var array
	 */
	private $evidence;

	/**
	 * Build a finding.
	 *
	 * @param string $severity One of self::SEVERITIES.
	 * @param string $title    Short summary of this occurrence.
	 * @param string $subject  Subject key, '' for site-wide findings. Max 127 chars.
	 * @param string $details  Longer explanation.
	 * @param array  $evidence JSON-serialisable evidence.
	 *
	 * @throws InvalidArgumentException When the severity is unknown.
	 */
	public function __construct( $severity, $title, $subject = '', $details = '', array $evidence = array() ) {
		if ( ! in_array( $severity, self::SEVERITIES, true ) ) {
			throw new InvalidArgumentException( 'Unknown finding severity: ' . esc_html( $severity ) );
		}

		$this->severity = $severity;
		$this->title    = (string) $title;
		$this->subject  = Erdo_CRAGuard_Html_Scan::cut( $subject, 127 );
		$this->details  = (string) $details;
		$this->evidence = $evidence;
	}

	/**
	 * Severity of the finding.
	 *
	 * @return string
	 */
	public function get_severity() {
		return $this->severity;
	}

	/**
	 * Short summary.
	 *
	 * @return string
	 */
	public function get_title() {
		return $this->title;
	}

	/**
	 * Subject key ('' for site-wide).
	 *
	 * @return string
	 */
	public function get_subject() {
		return $this->subject;
	}

	/**
	 * Longer explanation.
	 *
	 * @return string
	 */
	public function get_details() {
		return $this->details;
	}

	/**
	 * Evidence array.
	 *
	 * @return array
	 */
	public function get_evidence() {
		return $this->evidence;
	}

	/**
	 * Whether this finding counts against the score (anything above info).
	 *
	 * @return bool
	 */
	public function is_actionable() {
		return self::SEVERITY_INFO !== $this->severity;
	}

	/**
	 * Rank of a severity, 0 = most severe. Unknown severities sort last.
	 *
	 * @param string $severity Severity string.
	 * @return int
	 */
	public static function severity_rank( $severity ) {
		$rank = array_search( $severity, self::SEVERITIES, true );
		return false === $rank ? count( self::SEVERITIES ) : (int) $rank;
	}

	/**
	 * One severity step lower (low and info stay as they are). Used for
	 * inactive components, where the fix is usually just deleting them.
	 *
	 * @param string $severity Severity.
	 * @return string
	 */
	public static function lower_severity( $severity ) {
		$map = array(
			'critical' => 'high',
			'high'     => 'medium',
			'medium'   => 'low',
		);
		return isset( $map[ $severity ] ) ? $map[ $severity ] : $severity;
	}

	/**
	 * Translated label for a severity.
	 *
	 * @param string $severity Severity string.
	 * @return string
	 */
	public static function severity_label( $severity ) {
		$labels = array(
			'critical' => __( 'Critical', 'erdo-cra-compliance' ),
			'high'     => __( 'High', 'erdo-cra-compliance' ),
			'medium'   => __( 'Medium', 'erdo-cra-compliance' ),
			'low'      => __( 'Low', 'erdo-cra-compliance' ),
			'info'     => __( 'Info', 'erdo-cra-compliance' ),
		);
		return isset( $labels[ $severity ] ) ? $labels[ $severity ] : $severity;
	}
}
