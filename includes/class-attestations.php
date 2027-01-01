<?php
/**
 * Self-declared measures that cannot be detected technically.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Attestations
 *
 * Some obligations are organisational (an incident response plan, staff
 * training, a contact at the national CSIRT). The site owner declares
 * them on the Setup screen; checks read the declarations and always label
 * the result as self-declared. Stored as key => timestamp of declaration.
 */
class Erdo_CRAGuard_Attestations {

	const OPTION = 'erdo_craguard_attestations';

	/**
	 * Declarable measures: key => [ framework, label, reference, severity if missing, required answer ].
	 *
	 * The optional fifth element names a profile answer that must be "yes"
	 * for the item to apply (e.g. only sites with a chatbot need the chatbot
	 * disclosure). NIS2 items follow Art. 21(2)(a)–(j); CRA items follow
	 * Art. 13–14 and Annex I Part II; AI Act items follow Art. 50.
	 *
	 * @return array
	 */
	public static function definitions() {
		$items = array(
			'nis2_risk_policy'         => array( 'nis2', __( 'Risk analysis and information security policy', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(a)', 'low' ),
			'nis2_incident_handling'   => array( 'nis2', __( 'Incident handling procedure, including who reports to the CSIRT within 24 hours', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(b), Art. 23', 'medium' ),
			'nis2_business_continuity' => array( 'nis2', __( 'Business continuity and crisis management (tested backup restore)', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(c)', 'low' ),
			'nis2_supply_chain'        => array( 'nis2', __( 'Supply chain security (vetted hosting, plugin and agency suppliers)', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(d)', 'low' ),
			'nis2_effectiveness'       => array( 'nis2', __( 'Regular review of how effective the security measures are', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(f)', 'low' ),
			'nis2_training'            => array( 'nis2', __( 'Cyber hygiene and security training for staff and management', 'erdo-cra-compliance' ), 'NIS2 Art. 20(2), 21(2)(g)', 'low' ),
			'nis2_cryptography'        => array( 'nis2', __( 'Policy on cryptography and encryption', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(h)', 'low' ),
			'nis2_access_control'      => array( 'nis2', __( 'Access control and asset management (who has which access, offboarding)', 'erdo-cra-compliance' ), 'NIS2 Art. 21(2)(i)', 'low' ),
			'cra_reporting_ready'      => array( 'cra', __( 'Ready to report actively exploited vulnerabilities to ENISA\'s Single Reporting Platform within 24 hours', 'erdo-cra-compliance' ), 'CRA Art. 14', 'medium' ),
			'cra_support_period'       => array( 'cra', __( 'Support period (at least five years of security updates) decided and published for each product', 'erdo-cra-compliance' ), 'CRA Art. 13(8)', 'low' ),
			'cra_security_updates'     => array( 'cra', __( 'Security fixes are released separately from feature updates where possible, and fixed vulnerabilities are disclosed', 'erdo-cra-compliance' ), 'CRA Annex I Part II(2), (4)', 'low' ),
			'cra_product_liability'    => array( 'cra', __( 'Product liability for your software is covered: insurance, contracts and keeping released versions secure', 'erdo-cra-compliance' ), 'Directive (EU) 2024/2853 Art. 2(1), 4(1)', 'low' ),
			'ai_chatbot_disclosed'     => array( 'ai_act', __( 'The chatbot tells people at the start that they are talking to an AI', 'erdo-cra-compliance' ), 'AI Act Art. 50(1)', 'medium', 'ai_chatbot' ),
			'ai_content_labelled'      => array( 'ai_act', __( 'AI-generated or manipulated images, audio and video are labelled as such, and AI-written texts on matters of public interest are labelled or editorially reviewed', 'erdo-cra-compliance' ), 'AI Act Art. 50(4)', 'medium', 'ai_content' ),
		);

		/**
		 * Filter declarable measures.
		 *
		 * @param array $items key => [ framework, label, reference ].
		 */
		return (array) apply_filters( 'erdo_craguard_attestation_definitions', $items );
	}

	/**
	 * Items of a framework that apply to a profile.
	 *
	 * @param string                     $framework Framework id.
	 * @param Erdo_CRAGuard_Site_Profile $profile   Profile.
	 * @return array key => definition
	 */
	public static function for_framework( $framework, Erdo_CRAGuard_Site_Profile $profile ) {
		$out = array();
		foreach ( self::definitions() as $key => $def ) {
			if ( ! is_array( $def ) || count( $def ) < 3 || $framework !== $def[0] ) {
				continue;
			}
			if ( ! empty( $def[4] ) && 'yes' !== $profile->get( $def[4] ) ) {
				continue;
			}
			$out[ $key ] = $def;
		}
		return $out;
	}

	/**
	 * Declared measures: key => timestamp.
	 *
	 * @return array
	 */
	public static function get_all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Whether a measure is declared.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_declared( $key ) {
		$all = self::get_all();
		return ! empty( $all[ $key ] );
	}

	/**
	 * Replace the declarations of the given frameworks' items; items of
	 * other frameworks are kept as they are.
	 *
	 * @param string[] $declared   Keys declared as in place.
	 * @param string[] $frameworks Frameworks whose items were on the form.
	 */
	public static function save( array $declared, array $frameworks ) {
		$current = self::get_all();
		$out     = $current;
		foreach ( self::definitions() as $key => $def ) {
			if ( ! in_array( $def[0], $frameworks, true ) ) {
				continue;
			}
			if ( in_array( $key, $declared, true ) ) {
				$out[ $key ] = ! empty( $current[ $key ] ) ? (int) $current[ $key ] : time();
			} else {
				unset( $out[ $key ] );
			}
		}
		update_option( self::OPTION, $out, false );
	}
}
