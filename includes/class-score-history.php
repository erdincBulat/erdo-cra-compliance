<?php
/**
 * Score snapshots over time, and the current status in one array.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Score_History
 *
 * One { t, score } entry per finished scan, capped. The findings table only
 * knows the present, so the trend needs its own record. v1 kept its history
 * under another option with a different formula; mixing the two would show a
 * jump that never happened, so v2 starts afresh.
 */
class Erdo_CRAGuard_Score_History {

	/**
	 * Option key the history is stored under.
	 */
	const OPTION_KEY = 'erdo_craguard_score_trend';

	/**
	 * Maximum number of snapshots to retain (oldest are dropped first).
	 */
	const MAX_ENTRIES = 60;

	/**
	 * Append the current score. Hooked to erdo_craguard_scan_completed.
	 */
	public static function record() {
		$scores = Erdo_CRAGuard_Scorer::calculate();
		if ( null === $scores['overall'] ) {
			return;
		}

		$history   = self::get_history();
		$history[] = array(
			't'     => time(),
			'score' => $scores['overall'],
		);

		update_option( self::OPTION_KEY, array_slice( $history, -1 * self::MAX_ENTRIES ), false );
	}

	/**
	 * Get the stored score history, oldest first.
	 *
	 * @return array[] List of ['t' => int timestamp, 'score' => int] entries.
	 */
	public static function get_history() {
		$history = get_option( self::OPTION_KEY, array() );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Current status without running a scan. Shared by WP-CLI, REST and the
	 * get-compliance-status ability.
	 *
	 * @return array {
	 *     @type int|null    $score      Overall score, or null if nothing has been checked.
	 *     @type string|null $last_scan  UTC MySQL datetime, or null.
	 *     @type array       $frameworks framework_id => { label, score, not_checked, open: severity => count }.
	 * }
	 */
	public static function get_current_status() {
		$scores = Erdo_CRAGuard_Scorer::calculate();
		$counts = ( new Erdo_CRAGuard_Findings_Store() )->count_open();

		$frameworks = array();
		foreach ( $scores['frameworks'] as $id => $row ) {
			$frameworks[ $id ] = array(
				'label'       => $row['label'],
				'score'       => $row['score'],
				'not_checked' => $row['not_checked'] + $row['not_run'],
				'open'        => array_merge(
					array_fill_keys( Erdo_CRAGuard_Finding::SEVERITIES, 0 ),
					isset( $counts[ $id ] ) ? $counts[ $id ] : array()
				),
			);
		}

		return array(
			'score'      => $scores['overall'],
			'last_scan'  => Erdo_CRAGuard_Scan_Engine::get_last_run(),
			'frameworks' => $frameworks,
		);
	}
}
