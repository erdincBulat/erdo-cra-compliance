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

// ── 1. Drop custom DB table ──────────────────────────────────────────────────
$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}erdo_craguard_scan_results`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// ── 2. Delete all plugin options ─────────────────────────────────────────────
$erdo_craguard_options = array(
	'erdo_craguard_settings',
	'erdo_craguard_db_version',
	'erdo_craguard_score_history',
);
foreach ( $erdo_craguard_options as $erdo_craguard_option ) {
	delete_option( $erdo_craguard_option );
}

// ── 3. Delete transients ──────────────────────────────────────────────────────
$erdo_craguard_transients = array(
	'erdo_craguard_scan_cache',
	'erdo_craguard_patchstack_cache',
);
foreach ( $erdo_craguard_transients as $erdo_craguard_transient ) {
	delete_transient( $erdo_craguard_transient );
}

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
