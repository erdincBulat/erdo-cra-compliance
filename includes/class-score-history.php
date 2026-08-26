<?php
/**
 * Compliance score history — one snapshot recorded per completed scan.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Score_History
 *
 * Stores a capped, append-only list of {timestamp, score} snapshots in a
 * single option, since modules/scanner/*::save_results() replaces (rather
 * than accumulates) rows in the scan_results table on every scan — the raw
 * findings carry no history of their own.
 */
class Erdo_CRAGuard_Score_History {

	/**
	 * Option key the history is stored under.
	 */
	const OPTION_KEY = 'erdo_craguard_score_history';

	/**
	 * Maximum number of snapshots to retain (oldest are dropped first).
	 */
	const MAX_ENTRIES = 30;

	/**
	 * Recompute the current compliance score from the database and append
	 * it to the history. Mirrors the score formula used on the dashboard
	 * and in the PDF report: 100 minus 10 points per HIGH and 5 points per
	 * MEDIUM finding across the CRA, GDPR, and NIS2 scan types, floored at 0.
	 */
	public static function record() {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT scan_type, risk_level, COUNT(*) as total FROM %i WHERE scan_type IN (%s, %s, %s) GROUP BY scan_type, risk_level', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				$table,
				'cra',
				'gdpr',
				'nis2'
			),
			ARRAY_A
		);

		if ( ! $rows ) {
			return;
		}

		$high   = 0;
		$medium = 0;
		foreach ( $rows as $row ) {
			if ( 'high' === $row['risk_level'] ) {
				$high += (int) $row['total'];
			} elseif ( 'medium' === $row['risk_level'] ) {
				$medium += (int) $row['total'];
			}
		}

		$score = max( 0, 100 - ( $high * 10 ) - ( $medium * 5 ) );

		$history   = self::get_history();
		$history[] = array(
			't'     => time(),
			'score' => $score,
		);

		if ( count( $history ) > self::MAX_ENTRIES ) {
			$history = array_slice( $history, -1 * self::MAX_ENTRIES );
		}

		update_option( self::OPTION_KEY, $history, false );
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
}
