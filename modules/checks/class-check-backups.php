<?php
/**
 * Check: the site has a backup solution.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Backups
 */
class Erdo_CRAGuard_Check_Backups extends Erdo_CRAGuard_Check {

	/**
	 * Backup plugins: slug => label. (v1 listed WPvivid as "wpvivid-backups";
	 * its real slug is wpvivid-backuprestore.)
	 *
	 * @var array
	 */
	const PLUGINS = array(
		'updraftplus'                => 'UpdraftPlus',
		'updraftplus-premium'        => 'UpdraftPlus Premium',
		'backwpup'                   => 'BackWPup',
		'duplicator'                 => 'Duplicator',
		'duplicator-pro'             => 'Duplicator Pro',
		'all-in-one-wp-migration'    => 'All-in-One WP Migration',
		'wpvivid-backuprestore'      => 'WPvivid Backup',
		'blogvault-real-time-backup' => 'BlogVault',
		'jetpack-backup'             => 'Jetpack VaultPress Backup',
		'vaultpress'                 => 'VaultPress',
		'backup-backup'              => 'Backup Migration',
		'boldgrid-backup'            => 'Total Upkeep',
		'wp-db-backup'               => 'WP-DB-Backup (database only)',
		'backupbuddy'                => 'Solid Backups',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'nis2.backups';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'nis2';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Backups are in place', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'After an attack or a failed update, a recent off-site backup is the fastest way to restore the service and the data.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(c); GDPR Art. 32(1)(c)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install a backup plugin that stores copies off-site — or, if your host backs up the site daily, dismiss this finding and note that as the reason.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$found = Erdo_CRAGuard_Environment::find_active_plugin( self::PLUGINS );

		if ( $found ) {
			return Erdo_CRAGuard_Check_Result::pass(
				/* translators: %s: plugin name */
				sprintf( __( 'Backup plugin active: %s.', 'erdo-cra-compliance' ), $found['label'] )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'No backup plugin detected', 'erdo-cra-compliance' ),
					'',
					__( 'No known backup plugin is active. Host-level backups also satisfy this if they are regular and stored off-site.', 'erdo-cra-compliance' )
				),
			)
		);
	}
}
