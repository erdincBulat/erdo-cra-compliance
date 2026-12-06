<?php
/**
 * Check: basic wp-config hardening.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Hardening
 *
 * Reads constants only; one finding per issue so each can be dismissed:
 *   debug_display  WP_DEBUG with WP_DEBUG_DISPLAY on prints PHP errors
 *                  (paths, queries) to visitors                      — medium
 *   file_edit      the built-in plugin/theme code editor is enabled,
 *                  so a stolen admin login can run any PHP           — low
 */
class Erdo_CRAGuard_Check_Hardening extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.hardening';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'security';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'WordPress configuration is hardened', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A few wp-config.php settings decide whether errors leak internal details to visitors and whether a stolen admin login can directly change PHP code.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 25 and 32; NIS2 Art. 21(2)(e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'In wp-config.php set define( \'WP_DEBUG_DISPLAY\', false ); on live sites, and add define( \'DISALLOW_FILE_EDIT\', true ); to turn off the code editor.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$findings = array();

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'PHP errors are shown to visitors', 'erdo-cra-compliance' ),
				'debug_display',
				__( 'WP_DEBUG is on and WP_DEBUG_DISPLAY is not turned off, so errors, file paths and sometimes database details appear on public pages.', 'erdo-cra-compliance' )
			);
		}

		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			if ( ! defined( 'DISALLOW_FILE_MODS' ) || ! DISALLOW_FILE_MODS ) {
				$findings[] = $this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'The plugin and theme code editor is enabled', 'erdo-cra-compliance' ),
					'file_edit',
					__( 'Anyone who gets into an administrator account can edit PHP files from the dashboard and take over the server.', 'erdo-cra-compliance' )
				);
			}
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'Debug output is hidden and the code editor is disabled.', 'erdo-cra-compliance' ) : ''
		);
	}
}
