<?php
/**
 * Plugin deactivation handler.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Deactivator
 *
 * Clears scheduled cron events and flushes transients on deactivation.
 * Does NOT delete options or DB tables — that happens in uninstall.php.
 */
class Erdo_CRAGuard_Deactivator {

	/**
	 * Run all deactivation routines.
	 */
	public static function deactivate() {
		self::clear_cron_events();
		self::flush_transients();

		flush_rewrite_rules();
	}

	/**
	 * Remove all scheduled cron hooks registered by this plugin.
	 */
	private static function clear_cron_events() {
		$hooks = array(
			'erdo_craguard_daily_scan',
			'erdo_craguard_weekly_scan',
			'erdo_craguard_scan_step',
		);

		foreach ( $hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Delete plugin-owned transients to free up the options table.
	 */
	private static function flush_transients() {
		delete_transient( 'erdo_craguard_scan_cache' );
		delete_transient( 'erdo_craguard_patchstack_cache' );
		delete_option( 'erdo_craguard_scan_lock' );
	}
}
