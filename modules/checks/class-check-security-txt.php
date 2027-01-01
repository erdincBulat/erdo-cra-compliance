<?php
/**
 * Check: a valid security.txt tells researchers how to report vulnerabilities.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Security_Txt
 *
 * Software makers need a contact point for vulnerability reports and a
 * coordinated vulnerability disclosure policy (CRA Annex I Part II(5),(6),
 * Art. 13(17)). /.well-known/security.txt (RFC 9116) is the standard way
 * to publish both; it must contain at least one Contact and exactly one
 * Expires field, and must not be expired.
 *
 * Severity follows the calendar: low before 11 December 2027 (when the
 * requirement starts to apply), high afterwards.
 */
class Erdo_CRAGuard_Check_Security_Txt extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'cra.security_txt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'cra';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'A vulnerability reporting contact is published (security.txt)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Researchers who find a vulnerability in your software need to know where to report it. A security.txt file with a contact and a disclosure policy is the standard way to tell them.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'CRA Art. 13(17), Annex I Part II(5)–(6); RFC 9116', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Generate a security.txt and a vulnerability disclosure policy under EU Compliance → Documents and publish the policy at /security-policy, or publish /.well-known/security.txt yourself with Contact, Expires (less than a year ahead) and Policy fields.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$response = Erdo_CRAGuard_Loopback::request( '.well-known/security.txt', array( 'redirection' => 3 ) );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message */
			return Erdo_CRAGuard_Check_Result::not_checked( sprintf( __( 'security.txt could not be requested: %s', 'erdo-cra-compliance' ), $response->get_error_message() ) );
		}

		$severity = $this->severity();
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$body     = (string) wp_remote_retrieve_body( $response );
		$ctype    = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );

		if ( 200 !== $code || false !== strpos( $ctype, 'html' ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						$severity,
						__( 'No security.txt is published', 'erdo-cra-compliance' ),
						'missing',
						/* translators: %s: URL */
						sprintf( __( '%s was not found.', 'erdo-cra-compliance' ), home_url( '/.well-known/security.txt' ) )
					),
				)
			);
		}

		$fields = self::parse( $body );
		$issues = array();
		if ( empty( $fields['contact'] ) ) {
			$issues[] = __( 'no Contact field', 'erdo-cra-compliance' );
		}
		if ( empty( $fields['expires'] ) ) {
			$issues[] = __( 'no Expires field', 'erdo-cra-compliance' );
		} else {
			$expires = strtotime( $fields['expires'][0] );
			if ( false === $expires ) {
				$issues[] = __( 'the Expires date cannot be read', 'erdo-cra-compliance' );
			} elseif ( $expires < time() ) {
				/* translators: %s: date */
				$issues[] = sprintf( __( 'it expired on %s', 'erdo-cra-compliance' ), gmdate( 'Y-m-d', $expires ) );
			}
		}
		if ( empty( $fields['policy'] ) ) {
			$issues[] = __( 'no Policy link to a disclosure policy (recommended)', 'erdo-cra-compliance' );
		}

		if ( empty( $issues ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'security.txt is published with a contact, a valid expiry date and a disclosure policy.', 'erdo-cra-compliance' ) );
		}

		$only_policy = 1 === count( $issues ) && empty( $fields['policy'] );

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					$only_policy ? Erdo_CRAGuard_Finding::SEVERITY_LOW : $severity,
					__( 'security.txt is incomplete', 'erdo-cra-compliance' ),
					'invalid',
					/* translators: %s: list of problems */
					sprintf( __( 'Problems: %s.', 'erdo-cra-compliance' ), implode( '; ', $issues ) ),
					array( 'fields' => array_keys( $fields ) )
				),
			)
		);
	}

	/**
	 * Low before the CRA's full application date, high afterwards.
	 *
	 * @return string
	 */
	private function severity() {
		$milestone = Erdo_CRAGuard_Regulatory_Calendar::get( 'cra_full_application' );
		return $milestone && time() >= Erdo_CRAGuard_Regulatory_Calendar::timestamp( $milestone )
			? Erdo_CRAGuard_Finding::SEVERITY_HIGH
			: Erdo_CRAGuard_Finding::SEVERITY_LOW;
	}

	/**
	 * Parse "Field: value" lines (RFC 9116 §2.5), ignoring comments.
	 *
	 * @param string $body File content.
	 * @return array lower-case field => string[] values
	 */
	private static function parse( $body ) {
		$fields = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $name, $value )            = array_map( 'trim', explode( ':', $line, 2 ) );
			$fields[ strtolower( $name ) ][] = $value;
		}
		return $fields;
	}
}
