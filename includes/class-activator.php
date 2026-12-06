<?php
/**
 * Plugin activation handler.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Activator
 *
 * Runs on plugin activation: creates DB table, sets default options,
 * schedules cron events. Safe to call on multisite (per-blog).
 */
class Erdo_CRAGuard_Activator {

	/**
	 * Run all activation routines.
	 */
	public static function activate() {
		require_once ERDO_CRAGUARD_PATH . 'includes/class-schema.php';
		Erdo_CRAGuard_Schema::install();
		self::set_default_options();
		self::schedule_cron_events();

		// Flush rewrite rules so REST routes register cleanly.
		flush_rewrite_rules();
	}

	/**
	 * Write default settings if they don't exist yet.
	 */
	private static function set_default_options() {
		$defaults = array(
			'scan_frequency'      => 'daily',
			'active_frameworks'   => array( 'cra', 'gdpr', 'nis2' ),
			'patchstack_key'      => '',
			'notify_email'        => get_option( 'admin_email' ),
			'notify_on_high'      => true,
			'use_wpvulnerability' => true,
		);

		// add_option is a no-op if the option already exists — safe on re-activation.
		add_option( 'erdo_craguard_settings', $defaults );
	}

	/**
	 * Schedule wp_cron events based on saved frequency setting.
	 */
	private static function schedule_cron_events() {
		$settings  = get_option( 'erdo_craguard_settings', array() );
		$frequency = isset( $settings['scan_frequency'] ) ? $settings['scan_frequency'] : 'daily';

		// Guard: only schedule if not already queued.
		if ( 'daily' === $frequency || 'weekly' === $frequency ) {
			$hook = 'daily' === $frequency
				? 'erdo_craguard_daily_scan'
				: 'erdo_craguard_weekly_scan';

			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time(), $frequency, $hook );
			}
		}
	}
}
