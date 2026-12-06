<?php
/**
 * Check: browser security headers are sent.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Security_Headers
 *
 * Looks at the headers of the home page as an anonymous visitor gets it.
 * Missing protections are reported together as one finding; HSTS only
 * matters (and is only checked) on HTTPS sites.
 */
class Erdo_CRAGuard_Check_Security_Headers extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.security_headers';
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
		return __( 'Browser security headers are set', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Security headers tell browsers to refuse common attacks: loading the site in a hidden frame (clickjacking), guessing file types, or falling back to unencrypted HTTP.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 25 and 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Add the missing headers in your server configuration, CDN or a security plugin. Start with X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN and Referrer-Policy: strict-origin-when-cross-origin; add Strict-Transport-Security once HTTPS works everywhere.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$response = Erdo_CRAGuard_Loopback::request( '', array( 'redirection' => 3 ) );
		$raw      = wp_remote_retrieve_headers( $response );
		$headers  = array_change_key_case( is_object( $raw ) && method_exists( $raw, 'getAll' ) ? $raw->getAll() : (array) $raw, CASE_LOWER );
		$csp      = isset( $headers['content-security-policy'] ) ? strtolower( implode( ' ', (array) $headers['content-security-policy'] ) ) : '';
		$https    = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );

		$missing = array();

		$nosniff = isset( $headers['x-content-type-options'] ) ? strtolower( implode( ',', (array) $headers['x-content-type-options'] ) ) : '';
		if ( false === strpos( $nosniff, 'nosniff' ) ) {
			$missing['x-content-type-options'] = 'X-Content-Type-Options: nosniff';
		}
		if ( ! isset( $headers['x-frame-options'] ) && false === strpos( $csp, 'frame-ancestors' ) ) {
			$missing['x-frame-options'] = 'X-Frame-Options (or CSP frame-ancestors)';
		}
		if ( ! isset( $headers['referrer-policy'] ) ) {
			$missing['referrer-policy'] = 'Referrer-Policy';
		}
		if ( $https && ! isset( $headers['strict-transport-security'] ) ) {
			$missing['strict-transport-security'] = 'Strict-Transport-Security';
		}

		$present = array_values( array_intersect( array_keys( $headers ), array( 'content-security-policy', 'permissions-policy', 'strict-transport-security', 'x-frame-options', 'x-content-type-options', 'referrer-policy' ) ) );

		if ( empty( $missing ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'The home page sends the essential security headers.', 'erdo-cra-compliance' ) );
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					sprintf(
						/* translators: %d: number of headers */
						_n( '%d recommended security header is missing', '%d recommended security headers are missing', count( $missing ), 'erdo-cra-compliance' ),
						count( $missing )
					),
					'',
					sprintf(
						/* translators: %s: header names */
						__( 'Missing on the home page: %s.', 'erdo-cra-compliance' ),
						implode( ', ', $missing )
					),
					array(
						'missing' => array_keys( $missing ),
						'present' => $present,
					)
				),
			)
		);
	}
}
