<?php
/**
 * Check: the server runs a PHP version that still gets security fixes.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Php_Version
 *
 * Uses wp_check_php_version() — the same WordPress.org "Serve Happy" data
 * that powers the PHP notice in the WordPress dashboard — so the verdict
 * matches what WordPress itself tells the admin.
 */
class Erdo_CRAGuard_Check_Php_Version extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.php_version';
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
		return __( 'PHP still receives security updates', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'PHP versions past their end of life no longer get security fixes, so vulnerabilities found in them stay open for good.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(e); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Ask your host to switch the site to a supported PHP version (most hosting panels let you do this yourself). Test the site afterwards.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		if ( ! function_exists( 'wp_check_php_version' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		$info = wp_check_php_version();
		if ( ! is_array( $info ) || ! isset( $info['is_secure'] ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'WordPress.org could not be reached to check the PHP version.', 'erdo-cra-compliance' ) );
		}

		$recommended = isset( $info['recommended_version'] ) ? (string) $info['recommended_version'] : '';
		$evidence    = array(
			'php'          => PHP_VERSION,
			'recommended'  => $recommended,
			'is_secure'    => (bool) $info['is_secure'],
			'is_supported' => ! empty( $info['is_supported'] ),
		);

		if ( empty( $info['is_supported'] ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_HIGH,
						/* translators: %s: PHP version */
						sprintf( __( 'PHP %s is no longer supported by WordPress', 'erdo-cra-compliance' ), PHP_VERSION ),
						'',
						/* translators: %s: recommended PHP version */
						sprintf( __( 'It receives no security fixes and future WordPress updates will not run on it. Recommended: PHP %s or newer.', 'erdo-cra-compliance' ), $recommended ),
						$evidence
					),
				)
			);
		}

		if ( empty( $info['is_secure'] ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_HIGH,
						/* translators: %s: PHP version */
						sprintf( __( 'PHP %s no longer receives security updates', 'erdo-cra-compliance' ), PHP_VERSION ),
						'',
						/* translators: %s: recommended PHP version */
						sprintf( __( 'This PHP version has reached its end of life. Recommended: PHP %s or newer.', 'erdo-cra-compliance' ), $recommended ),
						$evidence
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::pass(
			/* translators: %s: PHP version */
			sprintf( __( 'PHP %s still receives security updates.', 'erdo-cra-compliance' ), PHP_VERSION )
		);
	}
}
