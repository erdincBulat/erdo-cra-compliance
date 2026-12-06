<?php
/**
 * Check: XML-RPC is not exposed unless needed.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Xmlrpc
 *
 * The xmlrpc.php endpoint accepts many password attempts in a single request
 * (system.multicall), which makes it a favourite brute-force target. It is
 * still needed by some tools (Jetpack, the old mobile apps), so a finding
 * here is low severity and can be dismissed with that reason.
 */
class Erdo_CRAGuard_Check_Xmlrpc extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.xmlrpc';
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
		return __( 'XML-RPC is disabled or protected', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'The XML-RPC endpoint lets attackers try hundreds of passwords in one request. Most sites no longer need it.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(i); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'If no app or service of yours uses XML-RPC, block xmlrpc.php in the server configuration or turn it off with a security plugin. If Jetpack or another tool needs it, dismiss this finding with that reason.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$response = Erdo_CRAGuard_Loopback::request( 'xmlrpc.php' );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			return Erdo_CRAGuard_Check_Result::not_checked( sprintf( __( 'xmlrpc.php could not be requested: %s', 'erdo-cra-compliance' ), $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		// When enabled, WordPress answers a GET with HTTP 405 and this exact sentence.
		if ( 405 === $code && false !== stripos( $body, 'XML-RPC server accepts POST requests only' ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_LOW,
						__( 'XML-RPC is publicly reachable', 'erdo-cra-compliance' ),
						'',
						/* translators: %s: URL */
						sprintf( __( '%s answers requests from anyone.', 'erdo-cra-compliance' ), home_url( '/xmlrpc.php' ) )
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::pass(
			/* translators: %d: HTTP status */
			sprintf( __( 'xmlrpc.php is blocked or disabled (HTTP %d).', 'erdo-cra-compliance' ), $code )
		);
	}
}
