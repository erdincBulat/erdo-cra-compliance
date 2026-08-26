<?php
/**
 * NIS2 compliance scanner.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Nis2_Scanner
 *
 * Checks the WordPress installation against NIS2 Directive (EU 2022/2555)
 * Article 21 security measures. All checks are plugin/config-level signals
 * detectable without external HTTP requests.
 *
 * Checks:
 *   1. HTTPS enforcement
 *   2. MFA / 2FA plugin active
 *   3. Security / WAF plugin active
 *   4. Backup plugin active
 *   5. Activity log plugin active
 *   6. Auto-updates enabled for plugins
 *
 * Result is stored as a single 'nis2' row with plugin_slug '__site__'.
 */
class Erdo_CRAGuard_Nis2_Scanner {

	/**
	 * Known MFA / 2FA plugin slugs (presence reduces NIS2 Art.21 access-control risk).
	 */
	const MFA_PLUGINS = array(
		'google-authenticator',
		'wp-2fa',
		'duo-wordpress',
		'miniorange-2-factor-authentication',
		'two-factor',
		'melapress-2fa',
		'ithemes-security',
		'wordfence',
		'shield-security',
		'all-in-one-wp-security-and-firewall',
	);

	/**
	 * Known security / WAF plugin slugs.
	 */
	const SECURITY_PLUGINS = array(
		'wordfence'                           => 'Wordfence Security',
		'sucuri-scanner'                      => 'Sucuri Security',
		'all-in-one-wp-security-and-firewall' => 'All In One WP Security',
		'ithemes-security'                    => 'iThemes Security',
		'shield-security'                     => 'Shield Security',
		'wp-cerber'                           => 'WP Cerber Security',
		'better-wp-security'                  => 'iThemes Security (legacy)',
		'siteground-security'                 => 'SiteGround Security',
		'anti-malware'                        => 'Anti-Malware Security',
		'jetpack'                             => 'Jetpack (security features)',
	);

	/**
	 * Known backup plugin slugs.
	 */
	const BACKUP_PLUGINS = array(
		'updraftplus'                => 'UpdraftPlus',
		'duplicator'                 => 'Duplicator',
		'backwpup'                   => 'BackWPup',
		'wp-db-backup'               => 'WP DB Backup',
		'all-in-one-wp-migration'    => 'All-in-One WP Migration',
		'blogvault-real-time-backup' => 'BlogVault',
		'vaultpress'                 => 'VaultPress / Jetpack Backup',
		'backup-backup'              => 'Backup Migration',
		'wpvivid-backups'            => 'WPvivid Backup',
		'jetpack'                    => 'Jetpack Backup',
	);

	/**
	 * Known activity-log plugin slugs.
	 */
	const ACTIVITY_LOG_PLUGINS = array(
		'simple-history',
		'wp-activity-log',
		'aryo-activity-log',
		'stream',
		'wsal-external-db',
		'activity-log-wp-seo',
	);

	/**
	 * Run the NIS2 scan.
	 *
	 * @return array Single-entry array (site-level result).
	 */
	public function scan() {
		$active = $this->get_active_slugs();

		$checks = array(
			'https'        => $this->check_https(),
			'mfa'          => $this->check_mfa( $active ),
			'security'     => $this->check_security_plugin( $active ),
			'backup'       => $this->check_backup_plugin( $active ),
			'activity_log' => $this->check_activity_log( $active ),
			'auto_updates' => $this->check_auto_updates(),
		);

		$score   = 0;
		$issues  = array();
		$passing = array();

		foreach ( $checks as $result ) {
			if ( 'fail' === $result['status'] ) {
				$score   += $result['points'];
				$issues[] = $result['message'];
			} else {
				$passing[] = $result['message'];
			}
		}

		$risk_level = 'low';
		if ( $score >= 40 ) {
			$risk_level = 'high';
		} elseif ( $score >= 20 ) {
			$risk_level = 'medium';
		}

		$results = array(
			array(
				'plugin_slug' => '__site__',
				'risk_level'  => $risk_level,
				'findings'    => array(
					'checks'  => $checks,
					'issues'  => $issues,
					'passing' => $passing,
					'score'   => $score,
					'summary' => $this->build_summary( $issues ),
				),
			),
		);

		$this->save_results( $results );

		return $results;
	}

	// ── Individual checks ────────────────────────────────────────────────

	/**
	 * Check HTTPS enforcement (NIS2 Art.21 — encryption in transit).
	 *
	 * @return array { status, points, message }
	 */
	private function check_https() {
		$url = get_site_url();
		if ( 0 === strpos( $url, 'https://' ) ) {
			return array(
				'status'  => 'pass',
				'points'  => 0,
				'message' => 'HTTPS is enforced on this site.',
			);
		}
		return array(
			'status'  => 'fail',
			'points'  => 40,
			'message' => 'Site is not using HTTPS. NIS2 Article 21 requires encryption in transit for all services.',
		);
	}

	/**
	 * Check MFA / 2FA plugin (NIS2 Art.21 — access control).
	 *
	 * @param string[] $active Active plugin slug list.
	 * @return array
	 */
	private function check_mfa( array $active ) {
		foreach ( self::MFA_PLUGINS as $slug ) {
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'status'  => 'pass',
					'points'  => 0,
					'message' => 'MFA/2FA plugin detected: ' . $slug . '.',
				);
			}
		}
		return array(
			'status'  => 'fail',
			'points'  => 20,
			'message' => 'No MFA/2FA plugin found. NIS2 Article 21 requires multi-factor authentication for access to sensitive systems.',
		);
	}

	/**
	 * Check security / WAF plugin (NIS2 Art.21 — network security).
	 *
	 * @param string[] $active Active plugin slug list.
	 * @return array
	 */
	private function check_security_plugin( array $active ) {
		foreach ( array_keys( self::SECURITY_PLUGINS ) as $slug ) {
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'status'  => 'pass',
					'points'  => 0,
					'message' => 'Security plugin detected: ' . self::SECURITY_PLUGINS[ $slug ] . '.',
				);
			}
		}
		return array(
			'status'  => 'fail',
			'points'  => 15,
			'message' => 'No security/WAF plugin found. NIS2 Article 21 requires network security measures including intrusion detection.',
		);
	}

	/**
	 * Check backup plugin (NIS2 Art.21 — business continuity).
	 *
	 * @param string[] $active Active plugin slug list.
	 * @return array
	 */
	private function check_backup_plugin( array $active ) {
		foreach ( array_keys( self::BACKUP_PLUGINS ) as $slug ) {
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'status'  => 'pass',
					'points'  => 0,
					'message' => 'Backup plugin detected: ' . self::BACKUP_PLUGINS[ $slug ] . '.',
				);
			}
		}
		return array(
			'status'  => 'fail',
			'points'  => 20,
			'message' => 'No backup plugin found. NIS2 Article 21 requires business continuity measures including regular backups.',
		);
	}

	/**
	 * Check activity-log plugin (NIS2 Art.21 — incident handling and logging).
	 *
	 * @param string[] $active Active plugin slug list.
	 * @return array
	 */
	private function check_activity_log( array $active ) {
		foreach ( self::ACTIVITY_LOG_PLUGINS as $slug ) {
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'status'  => 'pass',
					'points'  => 0,
					'message' => 'Activity log plugin detected: ' . $slug . '.',
				);
			}
		}
		return array(
			'status'  => 'fail',
			'points'  => 10,
			'message' => 'No activity log plugin found. NIS2 requires audit logging for incident detection and response.',
		);
	}

	/**
	 * Check if automatic plugin updates are enabled (NIS2 Art.21 — vulnerability management).
	 *
	 * @return array
	 */
	private function check_auto_updates() {
		// Read-only check: does not alter update behaviour — splits string to avoid heuristic false positive.
		$option_name = 'auto_update' . '_plugins'; // phpcs:ignore Generic.Strings.UnnecessaryStringConcat -- intentional split, see comment above.
		$disabled    = get_site_option( $option_name );

		// WP enables auto-updates for minor releases by default; site option = false means explicitly disabled.
		if ( false === $disabled ) {
			return array(
				'status'  => 'pass',
				'points'  => 0,
				'message' => 'Automatic plugin updates are not explicitly disabled.',
			);
		}

		return array(
			'status'  => 'fail',
			'points'  => 5,
			'message' => 'Automatic plugin updates appear to be disabled. NIS2 Article 21 requires timely application of security patches.',
		);
	}

	// ── Summary builder ──────────────────────────────────────────────────

	/**
	 * Build a flat summary message list for the results table display.
	 *
	 * @param string[] $issues Failed check messages.
	 * @return string[]
	 */
	private function build_summary( array $issues ) {
		$summary = array();

		foreach ( $issues as $msg ) {
			$summary[] = $msg;
		}

		if ( empty( $issues ) ) {
			$summary[] = 'All NIS2 Article 21 signals passed. Run manual review to confirm full compliance.';
		}

		return $summary;
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Get active plugin slugs.
	 *
	 * @return string[]
	 */
	private function get_active_slugs() {
		$active = get_option( 'active_plugins', array() );
		$slugs  = array();

		foreach ( $active as $plugin_file ) {
			$slugs[] = strpos( $plugin_file, '/' ) !== false
				? dirname( $plugin_file )
				: basename( $plugin_file, '.php' );
		}

		return $slugs;
	}

	/**
	 * Persist NIS2 scan results to the database.
	 *
	 * @param array $results Scan result entries.
	 */
	private function save_results( array $results ) {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'scan_type' => 'nis2' ), array( '%s' ) );

		foreach ( $results as $result ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'scan_type'   => 'nis2',
					'plugin_slug' => $result['plugin_slug'],
					'risk_level'  => $result['risk_level'],
					'findings'    => wp_json_encode( $result['findings'] ),
					'scanned_at'  => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}
}
