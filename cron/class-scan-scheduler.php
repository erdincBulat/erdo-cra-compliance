<?php
/**
 * Cron-driven compliance scan scheduler.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scan_Scheduler
 *
 * Callbacks for wp_cron events. All methods are idempotent — safe to run
 * multiple times or if triggered late by the cron daemon.
 */
class Erdo_CRAGuard_Scan_Scheduler {

	/**
	 * Run the daily compliance scan.
	 * Hooked to: erdo_craguard_daily_scan
	 */
	public function run_daily_scan() {
		$this->run_scan( array( 'cra', 'gdpr', 'nis2' ) );
	}

	/**
	 * Run the weekly compliance scan.
	 * Hooked to: erdo_craguard_weekly_scan
	 */
	public function run_weekly_scan() {
		$this->run_scan( array( 'cra', 'gdpr', 'nis2' ) );
	}

	/**
	 * Execute a compliance scan for the given frameworks.
	 *
	 * @param array $frameworks Frameworks to scan: 'cra', 'gdpr', 'nis2'.
	 */
	private function run_scan( array $frameworks ) {
		if ( get_transient( 'erdo_craguard_scan_running' ) ) {
			return;
		}

		set_transient( 'erdo_craguard_scan_running', time(), 5 * MINUTE_IN_SECONDS );

		try {
			if ( in_array( 'cra', $frameworks, true ) ) {
				$cra_scanner = new Erdo_CRAGuard_Plugin_Scanner();
				$cra_scanner->scan();
			}

			if ( in_array( 'gdpr', $frameworks, true ) ) {
				$gdpr_scanner = new Erdo_CRAGuard_Gdpr_Scanner();
				$gdpr_scanner->scan();
			}

			if ( in_array( 'nis2', $frameworks, true ) ) {
				$nis2_scanner = new Erdo_CRAGuard_Nis2_Scanner();
				$nis2_scanner->scan();
			}

			update_option(
				'erdo_craguard_last_cron_scan_at',
				current_time( 'mysql' )
			);
		} finally {
			delete_transient( 'erdo_craguard_scan_running' );
		}
	}
}
