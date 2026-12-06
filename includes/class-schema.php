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
 */
class Erdo_CRAGuard_Schema {

	const VERSION = '2.1';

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
		$legacy          = $wpdb->prefix . 'erdo_craguard_scan_results';
		$findings        = self::findings_table();

		$sql = array();

		$sql[] = "CREATE TABLE {$legacy} (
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

		update_option( self::VERSION_OPTION, self::VERSION );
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
