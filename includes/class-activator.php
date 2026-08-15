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
	 * Current DB schema version.
	 */
	const DB_VERSION = '1.0';

	/**
	 * Run all activation routines.
	 */
	public static function activate() {
		self::create_tables();
		self::set_default_options();
		self::schedule_cron_events();

		// Store schema version for future migration checks.
		update_option( 'erdo_craguard_db_version', self::DB_VERSION );

		// Flush rewrite rules so REST routes register cleanly.
		flush_rewrite_rules();
	}

	/**
	 * Create custom database tables using dbDelta().
	 */
	private static function create_tables() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'erdo_craguard_scan_results';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_type   VARCHAR(20)  NOT NULL,
			plugin_slug VARCHAR(200) NOT NULL,
			risk_level  VARCHAR(10)  NOT NULL DEFAULT 'unknown',
			findings    LONGTEXT,
			scanned_at  DATETIME     NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_type (scan_type),
			KEY plugin_slug (plugin_slug(100)),
			KEY scanned_at (scanned_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Write default settings if they don't exist yet.
	 */
	private static function set_default_options() {
		$defaults = array(
			'scan_frequency'    => 'daily',
			'active_frameworks' => array( 'cra', 'gdpr', 'nis2' ),
			'patchstack_key'    => '',
			'notify_email'      => get_option( 'admin_email' ),
			'notify_on_high'    => true,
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
