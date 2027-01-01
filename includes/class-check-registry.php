<?php
/**
 * Registry of all compliance checks and frameworks.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Registry
 *
 * Single source of truth for which checks exist. Extensions (including a
 * future Pro add-on) register more through two filters:
 *
 *   erdo_craguard_check_classes — list of Erdo_CRAGuard_Check subclass
 *                                 names or instances
 *   erdo_craguard_frameworks    — framework id => label map
 */
class Erdo_CRAGuard_Check_Registry {

	/**
	 * Built-in check classes, in display order.
	 *
	 * @var string[]
	 */
	const CORE_CHECKS = array(
		// Security baseline (applies to every site).
		'Erdo_CRAGuard_Check_Https',
		'Erdo_CRAGuard_Check_Https_Redirect',
		'Erdo_CRAGuard_Check_Core_Updates',
		'Erdo_CRAGuard_Check_Known_Vulnerabilities',
		'Erdo_CRAGuard_Check_Outdated_Components',
		'Erdo_CRAGuard_Check_Plugin_Maintenance',
		'Erdo_CRAGuard_Check_Php_Version',
		'Erdo_CRAGuard_Check_Auto_Updates',
		'Erdo_CRAGuard_Check_Two_Factor',
		'Erdo_CRAGuard_Check_Admin_Accounts',
		'Erdo_CRAGuard_Check_Security_Plugin',
		'Erdo_CRAGuard_Check_Hardening',
		// Security, as seen from outside (loopback requests).
		'Erdo_CRAGuard_Check_Security_Headers',
		'Erdo_CRAGuard_Check_Exposed_Files',
		'Erdo_CRAGuard_Check_Xmlrpc',
		'Erdo_CRAGuard_Check_User_Enumeration',
		// GDPR.
		'Erdo_CRAGuard_Check_Privacy_Policy',
		'Erdo_CRAGuard_Check_Policy_Disclosure',
		'Erdo_CRAGuard_Check_Third_Party_Consent',
		'Erdo_CRAGuard_Check_Cookies_Before_Consent',
		'Erdo_CRAGuard_Check_Form_Consent',
		'Erdo_CRAGuard_Check_Privacy_Requests',
		// Accessibility (EAA).
		'Erdo_CRAGuard_Check_A11y_Page_Basics',
		'Erdo_CRAGuard_Check_A11y_Content',
		'Erdo_CRAGuard_Check_A11y_Statement',
		// Consumer law / e-commerce.
		'Erdo_CRAGuard_Check_Withdrawal_Function',
		'Erdo_CRAGuard_Check_Guarantee_Notice',
		'Erdo_CRAGuard_Check_Product_Safety_Info',
		'Erdo_CRAGuard_Check_Shop_Legal_Pages',
		'Erdo_CRAGuard_Check_Price_Display',
		// AI Act.
		'Erdo_CRAGuard_Check_Ai_Transparency',
		// NIS2.
		'Erdo_CRAGuard_Check_Backups',
		'Erdo_CRAGuard_Check_Activity_Log',
		'Erdo_CRAGuard_Check_Nis2_Measures',
		// CRA (software makers).
		'Erdo_CRAGuard_Check_Security_Txt',
		'Erdo_CRAGuard_Check_Product_Dependencies',
		'Erdo_CRAGuard_Check_Cra_Measures',
	);

	/**
	 * Per-request cache of instantiated checks, keyed by id.
	 *
	 * @var Erdo_CRAGuard_Check[]|null
	 */
	private static $checks = null;

	/**
	 * All registered checks, keyed by check id.
	 *
	 * @return Erdo_CRAGuard_Check[]
	 */
	public static function get_checks() {
		if ( null !== self::$checks ) {
			return self::$checks;
		}

		/**
		 * Filter the list of compliance check classes.
		 *
		 * Each entry is a class name or an instance of a subclass of
		 * Erdo_CRAGuard_Check. Entries with duplicate ids are ignored
		 * (first one wins), as are entries that are not checks.
		 *
		 * @param array $classes Check class names or instances.
		 */
		$entries = (array) apply_filters( 'erdo_craguard_check_classes', self::CORE_CHECKS );

		self::$checks = array();
		foreach ( $entries as $entry ) {
			$check = is_string( $entry ) && class_exists( $entry ) ? new $entry() : $entry;
			if ( ! $check instanceof Erdo_CRAGuard_Check ) {
				continue;
			}
			$id = $check->get_id();
			if ( '' === $id || strlen( $id ) > 64 || isset( self::$checks[ $id ] ) ) {
				continue;
			}
			self::$checks[ $id ] = $check;
		}

		return self::$checks;
	}

	/**
	 * One check by id.
	 *
	 * @param string $id Check id.
	 * @return Erdo_CRAGuard_Check|null
	 */
	public static function get( $id ) {
		$checks = self::get_checks();
		return isset( $checks[ $id ] ) ? $checks[ $id ] : null;
	}

	/**
	 * Known frameworks, id => translated label, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function get_frameworks() {
		$frameworks = array(
			'security' => __( 'Security & Vulnerabilities', 'erdo-cra-compliance' ),
			'gdpr'     => __( 'GDPR / Privacy', 'erdo-cra-compliance' ),
			'eaa'      => __( 'Accessibility (EAA)', 'erdo-cra-compliance' ),
			'consumer' => __( 'Consumer Law / E-commerce', 'erdo-cra-compliance' ),
			'ai_act'   => __( 'AI Act Transparency', 'erdo-cra-compliance' ),
			'nis2'     => __( 'NIS2', 'erdo-cra-compliance' ),
			'cra'      => __( 'CRA (Software Makers)', 'erdo-cra-compliance' ),
		);

		/**
		 * Filter the known compliance frameworks.
		 *
		 * @param array<string, string> $frameworks Framework id => label.
		 */
		return (array) apply_filters( 'erdo_craguard_frameworks', $frameworks );
	}

	/**
	 * Forget cached instances (tests, or after filters change mid-request).
	 */
	public static function reset() {
		self::$checks = null;
	}
}
