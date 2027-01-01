<?php
/**
 * Database schema install and upgrades.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Schema
 *
 * Activation hooks don't run when WordPress updates a plugin in place, so
 * the schema is also checked on every load (one cached option read) and
 * upgraded when the stored version is behind.
 *
 * Schema history:
 *   1.0 — {prefix}erdo_craguard_scan_results (v1 snapshot table)
 *   2.0 — adds {prefix}erdo_craguard_findings. v1 rows are point-in-time
 *         snapshots that every scan deletes and rewrites, and carry no user
 *         state (no dismissals), so nothing needs converting: the first v2
 *         scan creates the findings. The v1 table stays until the v2 admin
 *         screens replace its last readers, then a later version drops it.
 *   2.1 — no table change; re-encrypts API keys v1 stored as base64
 *         (Erdo_CRAGuard_Secrets::migrate_legacy(), idempotent).
 *   2.2 — drops the v1 table, the options only v1 scanners used and v1's PDF
 *         reports in the public uploads folder. They held scan snapshots;
 *         nothing the user entered is removed.
 */
class Erdo_CRAGuard_Schema {

	const VERSION = '2.2';

	const VERSION_OPTION = 'erdo_craguard_db_version';

	/**
	 * Upgrade if the stored schema version is behind.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) !== self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Create or update all tables (dbDelta is idempotent).
	 */
	public static function install() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$findings        = self::findings_table();

		$sql = array();

		// check_id (64) + subject (127) = 191 chars, the utf8mb4 index limit.
		$sql[] = "CREATE TABLE {$findings} (
			id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			check_id         VARCHAR(64)  NOT NULL,
			framework        VARCHAR(32)  NOT NULL,
			subject          VARCHAR(127) NOT NULL DEFAULT '',
			severity         VARCHAR(10)  NOT NULL,
			status           VARCHAR(20)  NOT NULL DEFAULT 'open',
			title            TEXT         NOT NULL,
			details          TEXT,
			evidence         LONGTEXT,
			first_seen       DATETIME     NOT NULL,
			last_seen        DATETIME     NOT NULL,
			resolved_at      DATETIME     DEFAULT NULL,
			dismissed_reason TEXT,
			PRIMARY KEY  (id),
			UNIQUE KEY check_subject (check_id,subject),
			KEY framework_status (framework,status),
			KEY status_severity (status,severity)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		if ( ! class_exists( 'Erdo_CRAGuard_Secrets' ) ) {
			require_once ERDO_CRAGUARD_PATH . 'includes/class-secrets.php';
		}
		Erdo_CRAGuard_Secrets::migrate_legacy();
		self::drop_v1();

		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Remove what only the v1 scanners used.
	 */
	private static function drop_v1() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder -- removing this plugin's own v1 table.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'erdo_craguard_scan_results' ) );

		foreach ( array( 'last_scan_at', 'last_cron_scan_at', 'last_scan_job', 'last_scan_results', 'last_patchstack_scan_at', 'patchstack_vuln_count', 'score_history' ) as $option ) {
			delete_option( 'erdo_craguard_' . $option );
		}
		delete_transient( 'erdo_craguard_scan_running' );
		delete_transient( 'erdo_craguard_frontend_scripts' );

		// v1 wrote each report to a public folder under a guessable name; v2 writes none.
		$uploads = wp_upload_dir( null, false );
		foreach ( (array) glob( trailingslashit( $uploads['basedir'] ) . 'erdo-craguard/cra-compliance-report-*.pdf' ) as $file ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Findings table name.
	 *
	 * @return string
	 */
	public static function findings_table() {
		global $wpdb;
		return $wpdb->prefix . 'erdo_craguard_findings';
	}
}
