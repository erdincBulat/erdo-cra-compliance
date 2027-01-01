<?php
/**
 * Check: login names cannot be listed by visitors.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_User_Enumeration
 *
 * Two default WordPress behaviours hand out user names to anyone:
 *   - /?author=1 redirects to /author/{user_nicename}/
 *   - /wp-json/wp/v2/users lists authors with their slugs
 * The slug is often the login name, which leaves only the password to
 * guess. Evidence records counts and statuses, never the names.
 */
class Erdo_CRAGuard_Check_User_Enumeration extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.user_enumeration';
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
		return __( 'User names are not publicly listed', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'If visitors can list user names, attackers only have to guess passwords. Author slugs are usually the login name.', 'erdo-cra-compliance' );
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
		return __( 'Use a security plugin option to block user enumeration (author scans and the REST users endpoint), and give authors a display name and slug that differ from their login.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$available = Erdo_CRAGuard_Loopback::available();
		if ( true !== $available ) {
			return Erdo_CRAGuard_Check_Result::not_checked( $available );
		}

		$findings = array();

		$author = Erdo_CRAGuard_Loopback::request( '?author=1' );
		if ( ! is_wp_error( $author ) ) {
			$code     = (int) wp_remote_retrieve_response_code( $author );
			$location = (string) wp_remote_retrieve_header( $author, 'location' );
			if ( $code >= 300 && $code < 400 && false !== strpos( $location, '/author/' ) ) {
				$findings[] = $this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'Author archives reveal user names', 'erdo-cra-compliance' ),
					'author_scan',
					__( 'Requesting /?author=1 redirects to an address containing the user\'s slug.', 'erdo-cra-compliance' ),
					array( 'status' => $code )
				);
			}
		}

		$rest = Erdo_CRAGuard_Loopback::request( 'wp-json/wp/v2/users' );
		if ( is_wp_error( $author ) && is_wp_error( $rest ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'Neither the author archive nor the REST users endpoint could be requested.', 'erdo-cra-compliance' ) );
		}
		if ( ! is_wp_error( $rest ) && 200 === (int) wp_remote_retrieve_response_code( $rest ) ) {
			$users = json_decode( (string) wp_remote_retrieve_body( $rest ), true );
			// The body is truncated at a few KB; a cut-off list still starts with an object holding "slug".
			$body = (string) wp_remote_retrieve_body( $rest );
			if ( ( is_array( $users ) && isset( $users[0]['slug'] ) ) || preg_match( '/^\s*\[\s*\{.*"slug"\s*:/s', $body ) ) {
				$findings[] = $this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'The REST API lists user names', 'erdo-cra-compliance' ),
					'rest_users',
					/* translators: %s: URL */
					sprintf( __( '%s returns users with their slugs to anyone.', 'erdo-cra-compliance' ), home_url( '/wp-json/wp/v2/users' ) ),
					array( 'listed' => is_array( $users ) ? count( $users ) : null )
				);
			}
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'Author scans and the REST users list do not reveal user names.', 'erdo-cra-compliance' ) : ''
		)->keep(
			array_keys(
				array_filter(
					array(
						'author_scan' => is_wp_error( $author ),
						'rest_users'  => is_wp_error( $rest ),
					)
				)
			)
		);
	}
}
