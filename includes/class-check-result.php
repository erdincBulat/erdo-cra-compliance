<?php
/**
 * Outcome of running one check.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Result
 *
 * A check either ran (and then passed or failed, depending on whether it
 * produced actionable findings) or could not run at all. "Not checked" is
 * deliberately distinct from "pass": the plugin must never report a clean
 * result for something it could not verify.
 */
class Erdo_CRAGuard_Check_Result {

	const STATUS_PASS           = 'pass';
	const STATUS_FAIL           = 'fail';
	const STATUS_NOT_CHECKED    = 'not_checked';
	const STATUS_NOT_APPLICABLE = 'not_applicable';

	/**
	 * Result status, one of the STATUS_* constants.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Findings produced by the check.
	 *
	 * @var Erdo_CRAGuard_Finding[]
	 */
	private $findings;

	/**
	 * Human-readable note (what passed, or why it could not run).
	 *
	 * @var string
	 */
	private $note;

	/**
	 * Use the named constructors.
	 *
	 * @param string                  $status   Status constant.
	 * @param Erdo_CRAGuard_Finding[] $findings Findings.
	 * @param string                  $note     Note.
	 */
	private function __construct( $status, array $findings, $note ) {
		$this->status   = $status;
		$this->findings = $findings;
		$this->note     = (string) $note;
	}

	/**
	 * The check ran and found nothing.
	 *
	 * @param string $note What was verified.
	 * @return self
	 */
	public static function pass( $note = '' ) {
		return new self( self::STATUS_PASS, array(), $note );
	}

	/**
	 * The check ran and produced findings. Status is "fail" if any finding is
	 * actionable (above info), otherwise "pass" with informational findings.
	 *
	 * @param Erdo_CRAGuard_Finding[] $findings Findings.
	 * @param string                  $note     Optional note.
	 * @return self
	 */
	public static function with_findings( array $findings, $note = '' ) {
		$status = self::STATUS_PASS;
		foreach ( $findings as $finding ) {
			if ( ! $finding instanceof Erdo_CRAGuard_Finding ) {
				continue;
			}
			if ( $finding->is_actionable() ) {
				$status = self::STATUS_FAIL;
				break;
			}
		}

		$findings = array_values(
			array_filter(
				$findings,
				function ( $finding ) {
					return $finding instanceof Erdo_CRAGuard_Finding;
				}
			)
		);

		return new self( $status, $findings, $note );
	}

	/**
	 * The check could not determine the answer (network error, missing data…).
	 * Existing findings from earlier runs are left untouched.
	 *
	 * @param string $reason Why the check could not run, and how to fix that.
	 * @return self
	 */
	public static function not_checked( $reason ) {
		return new self( self::STATUS_NOT_CHECKED, array(), $reason );
	}

	/**
	 * The check does not apply to this site's profile.
	 *
	 * @param string $reason Optional explanation.
	 * @return self
	 */
	public static function not_applicable( $reason = '' ) {
		return new self( self::STATUS_NOT_APPLICABLE, array(), $reason );
	}

	/**
	 * Status constant.
	 *
	 * @return string
	 */
	public function get_status() {
		return $this->status;
	}

	/**
	 * Findings.
	 *
	 * @return Erdo_CRAGuard_Finding[]
	 */
	public function get_findings() {
		return $this->findings;
	}

	/**
	 * Note.
	 *
	 * @return string
	 */
	public function get_note() {
		return $this->note;
	}

	/**
	 * Whether the check actually reached a verdict (pass or fail).
	 *
	 * @return bool
	 */
	public function is_conclusive() {
		return self::STATUS_PASS === $this->status || self::STATUS_FAIL === $this->status;
	}
}
