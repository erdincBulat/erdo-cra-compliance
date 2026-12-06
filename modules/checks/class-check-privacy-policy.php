<?php
/**
 * Check: a privacy policy page is assigned and published.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Privacy_Policy
 */
class Erdo_CRAGuard_Check_Privacy_Policy extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.privacy_policy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'gdpr';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'A privacy policy is published', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Visitors must be told who processes their data, why, on what legal basis and for how long, at the moment the data is collected.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 12–14', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Go to Settings → Privacy, create or select your privacy policy page, and publish it.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$page_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( ! $page || 'trash' === $page->post_status ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
						__( 'No privacy policy page is assigned', 'erdo-cra-compliance' ),
						'',
						__( 'WordPress has no privacy policy page set under Settings → Privacy.', 'erdo-cra-compliance' )
					),
				)
			);
		}

		if ( 'publish' !== $page->post_status ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
						__( 'The privacy policy page is not published', 'erdo-cra-compliance' ),
						'',
						sprintf(
							/* translators: 1: page title, 2: post status */
							__( 'The page "%1$s" is assigned as the privacy policy but its status is "%2$s", so visitors cannot see it.', 'erdo-cra-compliance' ),
							get_the_title( $page ),
							$page->post_status
						),
						array(
							'page_id' => $page_id,
							'status'  => $page->post_status,
						)
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::pass(
			/* translators: %s: page title */
			sprintf( __( 'Privacy policy published: "%s".', 'erdo-cra-compliance' ), get_the_title( $page ) )
		);
	}
}
