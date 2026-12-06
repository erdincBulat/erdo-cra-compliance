<?php
/**
 * Plugin uninstall handler — runs when plugin is deleted from WP admin.
 *
 * Removes: DB table, all options, transients, uploaded files, capabilities.
 *
 * @package Erdo_CRAGuard
 */

// WP sets this constant before running uninstall.php — abort if called directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// ── 1. Drop custom DB tables ─────────────────────────────────────────────────
$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}erdo_craguard_scan_results`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}erdo_craguard_findings`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// ── 2–3. Delete every plugin option and transient ────────────────────────────
// A fixed list kept missing options added later (checklist state, report
// marks, last-scan timestamps) and transients with per-plugin keys, so
// everything carrying the plugin prefix is removed instead.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'erdo_craguard_' ) . '%',
		$wpdb->esc_like( '_transient_erdo_craguard_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_erdo_craguard_' ) . '%'
	)
);
wp_cache_flush();

// ── 4. Remove uploaded files ──────────────────────────────────────────────────
$erdo_craguard_upload_dir = wp_upload_dir();
$erdo_craguard_plugin_dir = trailingslashit( $erdo_craguard_upload_dir['basedir'] ) . 'erdo-craguard';
if ( is_dir( $erdo_craguard_plugin_dir ) ) {
	erdo_craguard_uninstall_rmdir( $erdo_craguard_plugin_dir );
}

// ── 5. Remove custom capabilities ─────────────────────────────────────────────
if ( ! class_exists( 'Erdo_CRAGuard_Capabilities' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-capabilities.php';
}
Erdo_CRAGuard_Capabilities::remove_all();

// ── Helper: recursively delete a directory via WP_Filesystem ─────────────────

/**
 * Recursively delete a directory and its contents.
 *
 * @param string $dir Absolute path to the directory to remove.
 */
function erdo_craguard_uninstall_rmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = scandir( $dir );
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $path ) ) {
			erdo_craguard_uninstall_rmdir( $path );
		} else {
			wp_delete_file( $path );
		}
	}
	global $wp_filesystem;
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! $wp_filesystem ) {
		WP_Filesystem();
	}
	$wp_filesystem->rmdir( $dir );
}
