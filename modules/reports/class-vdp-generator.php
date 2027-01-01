<?php
/**
 * Vulnerability disclosure policy template.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Vdp_Generator
 *
 * A short coordinated vulnerability disclosure policy to edit and publish
 * (for software makers: CRA Annex I Part II(5) and (6); Art. 14, which v1
 * cited, is about reporting to authorities). Response times are
 * placeholders: promising times nobody checked would be worse than none.
 */
class Erdo_CRAGuard_Vdp_Generator {

	/**
	 * Generate the policy.
	 *
	 * @return string Plain text.
	 */
	public function generate() {
		$name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$email = sanitize_email( get_option( 'admin_email' ) );
		$cra   = Erdo_CRAGuard_Site_Profile::current()->has_framework( 'cra' );

		$lines = array(
			__( 'VULNERABILITY DISCLOSURE POLICY', 'erdo-cra-compliance' ),
			$name,
			/* translators: %s: date */
			sprintf( __( 'Last updated: %s', 'erdo-cra-compliance' ), wp_date( get_option( 'date_format' ) ) ),
			'',
			'1. ' . __( 'Scope', 'erdo-cra-compliance' ),
			/* translators: %s: site URL */
			sprintf( __( 'This policy covers the website %s.', 'erdo-cra-compliance' ), home_url( '/' ) ),
			$cra ? __( 'It also covers our software products: [LIST YOUR PLUGINS, THEMES OR APPS].', 'erdo-cra-compliance' ) : '',
			__( 'Services run by others, denial-of-service tests and social engineering are out of scope.', 'erdo-cra-compliance' ),
			'',
			'2. ' . __( 'How to report a vulnerability', 'erdo-cra-compliance' ),
			/* translators: %s: e-mail address */
			sprintf( __( 'Write to %s. Please describe the problem, the affected page or version, and how to reproduce it.', 'erdo-cra-compliance' ), $email ),
			__( 'Do not include personal data of other people. You may report anonymously.', 'erdo-cra-compliance' ),
			'',
			'3. ' . __( 'What we do', 'erdo-cra-compliance' ),
			__( 'We confirm your report within [NUMBER] working days and tell you what we found.', 'erdo-cra-compliance' ),
			__( 'We fix confirmed vulnerabilities without undue delay and keep you informed.', 'erdo-cra-compliance' ),
			__( 'Once a fix is available, we publish what was fixed and which versions are affected.', 'erdo-cra-compliance' ),
			'',
			'4. ' . __( 'What we ask of you', 'erdo-cra-compliance' ),
			__( 'Give us [NUMBER] days to fix the problem before you publish details.', 'erdo-cra-compliance' ),
			__( 'Only access the data you need to show the problem, and do not change or delete anything.', 'erdo-cra-compliance' ),
			'',
			'5. ' . __( 'Good faith', 'erdo-cra-compliance' ),
			__( 'We will not take legal action against people who follow this policy in good faith.', 'erdo-cra-compliance' ),
			'',
			'[' . __( 'Template. Fill in the placeholders and only keep promises you can meet.', 'erdo-cra-compliance' ) . ']',
		);

		return implode( "\n", $lines ) . "\n";
	}
}
