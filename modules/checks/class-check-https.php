<?php
/**
 * Check: the site is served over HTTPS.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Https
 */
class Erdo_CRAGuard_Check_Https extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.https';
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
		return __( 'Site is served over HTTPS', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Without HTTPS, passwords, form submissions and cookies travel unencrypted and can be read or altered on the way.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 32(1)(a); NIS2 Art. 21(2)(h)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install a TLS certificate (most hosts offer a free one), then set both "WordPress Address" and "Site Address" under Settings → General to https://.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$urls = array(
			'home'    => home_url(),
			'siteurl' => site_url(),
		);

		$insecure = array();
		foreach ( $urls as $key => $url ) {
			if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				$insecure[ $key ] = $url;
			}
		}

		if ( empty( $insecure ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'Both the site address and the WordPress address use HTTPS.', 'erdo-cra-compliance' ) );
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_HIGH,
					__( 'The site is not configured for HTTPS', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %s: comma-separated list of URLs */
						__( 'These addresses use plain HTTP: %s', 'erdo-cra-compliance' ),
						implode( ', ', array_unique( $insecure ) )
					),
					array( 'insecure_urls' => $insecure )
				),
			)
		);
	}
}
