<?php
/**
 * Check: administrative activity is logged.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Activity_Log
 */
class Erdo_CRAGuard_Check_Activity_Log extends Erdo_CRAGuard_Check {

	/**
	 * Activity log plugins: slug => label. (v1 listed WP Activity Log as
	 * "wp-activity-log"; its real slug is wp-security-audit-log.)
	 *
	 * @var array
	 */
	const PLUGINS = array(
		'wp-security-audit-log' => 'WP Activity Log',
		'simple-history'        => 'Simple History',
		'aryo-activity-log'     => 'Activity Log',
		'stream'                => 'Stream',
		'wp-user-activity'      => 'WP User Activity',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'nis2.activity_log';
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
		return __( 'Administrative activity is logged', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A log of logins, user changes and plugin changes is what lets you detect an incident and work out what happened when reporting it.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(b) and Art. 23', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install an activity log plugin such as WP Activity Log or Simple History.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$found = Erdo_CRAGuard_Environment::find_active_plugin( self::PLUGINS );

		if ( $found ) {
			return Erdo_CRAGuard_Check_Result::pass(
				/* translators: %s: plugin name */
				sprintf( __( 'Activity log plugin active: %s.', 'erdo-cra-compliance' ), $found['label'] )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'No activity log plugin detected', 'erdo-cra-compliance' ),
					'',
					__( 'Logins and changes to users, plugins and settings are not being recorded.', 'erdo-cra-compliance' )
				),
			)
		);
	}
}
