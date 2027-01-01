<?php
/**
 * Scheduled scans.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scan_Scheduler
 *
 * Callback for the daily and weekly cron events. Starting a scan while one
 * is running returns the running one, so late or repeated events are safe.
 */
class Erdo_CRAGuard_Scan_Scheduler {

	/**
	 * Start a background scan.
	 * Hooked to: erdo_craguard_daily_scan, erdo_craguard_weekly_scan
	 */
	public function run() {
		Erdo_CRAGuard_Scan_Queue::start( 'cron' );
	}
}
