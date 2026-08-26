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
	 * @param array $frameworks Subset of 'cra', 'gdpr', 'nis2' to scan.
	 * @return array Merged scan result entries from the scanners that ran.
	 */
	public static function run( array $frameworks ) {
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

		Erdo_CRAGuard_Score_History::record();

		return $all_results;
	}
}
