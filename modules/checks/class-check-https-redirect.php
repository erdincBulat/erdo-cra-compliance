<?php
/**
 * Check: plain-HTTP requests are redirected to HTTPS.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Https_Redirect
 *
 * Only applies when the site is configured for HTTPS (security.https
 * covers sites that are not). If the server does not answer on plain
 * HTTP at all, there is nothing to redirect and the check passes.
 */
class Erdo_CRAGuard_Check_Https_Redirect extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.https_redirect';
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
		return __( 'HTTP visitors are redirected to HTTPS', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Visitors who type the address without https:// or follow an old link should land on the encrypted site, not on an unencrypted copy of it.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 32(1)(a)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Turn on "Force HTTPS" in your hosting panel or CDN, or add a permanent (301) redirect from http:// to https:// in the server configuration.', 'erdo-cra-compliance' );
	}

	/**
	 * Only for HTTPS sites.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return bool
	 */
	public function applies( Erdo_CRAGuard_Site_Profile $profile ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$response = Erdo_CRAGuard_Loopback::request( '', array( 'scheme' => 'http' ) );
		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			// cURL error 7 = connection refused: nothing listens on plain HTTP. Anything else (timeouts…) is unknown.
			if ( false !== stripos( $message, 'cURL error 7:' ) || false !== stripos( $message, 'Connection refused' ) ) {
				return Erdo_CRAGuard_Check_Result::pass( __( 'The server does not serve the site over plain HTTP.', 'erdo-cra-compliance' ) );
			}
			/* translators: %s: error message */
			return Erdo_CRAGuard_Check_Result::not_checked( sprintf( __( 'The http:// address could not be requested: %s', 'erdo-cra-compliance' ), $message ) );
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = (string) wp_remote_retrieve_header( $response, 'location' );

		if ( $code >= 300 && $code < 400 && 0 === stripos( $location, 'https://' ) ) {
			return Erdo_CRAGuard_Check_Result::pass(
				/* translators: %d: HTTP status */
				sprintf( __( 'http:// requests are redirected to https:// (HTTP %d).', 'erdo-cra-compliance' ), $code )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'The site is also reachable over unencrypted HTTP', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %d: HTTP status */
						__( 'A request to the http:// address returned HTTP %d instead of redirecting to https://.', 'erdo-cra-compliance' ),
						$code
					),
					array(
						'status'   => $code,
						'location' => esc_url_raw( $location ),
					)
				),
			)
		);
	}
}
