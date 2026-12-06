<?php
/**
 * Shared scan orchestration used by the AJAX handler, wp_cron, and WP-CLI.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scan_Runner
 *
 * Runs the requested CRA/GDPR/NIS2 scanners and records a score history
 * snapshot afterwards. Does not touch Patchstack — that scan is optional
 * and API-key-gated, and stays orchestrated by each caller separately.
 */
class Erdo_CRAGuard_Scan_Runner {

	/**
	 * Run the given scanners and record a score history snapshot.
	 *
	 * @param array  $frameworks Subset of 'cra', 'gdpr', 'nis2' to scan (v1 scanners).
	 * @param string $trigger    What started the scan (manual, cron, cli, ability).
	 * @param bool   $background Run the v2 checks in the background queue (true) or right now.
	 * @return array Merged scan result entries from the v1 scanners that ran.
	 */
	public static function run( array $frameworks, $trigger = 'manual', $background = true ) {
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

		// v2 check engine. Runs alongside the v1 scanners above until the v2
		// admin screens replace the v1 ones, which still read scan_results.
		if ( $background ) {
			Erdo_CRAGuard_Scan_Queue::start( $trigger );
		} else {
			Erdo_CRAGuard_Scan_Queue::run_now( $trigger );
		}

		Erdo_CRAGuard_Score_History::record();

		return $all_results;
	}
}
