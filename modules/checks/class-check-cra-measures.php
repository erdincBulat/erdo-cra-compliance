<?php
/**
 * Check: Vulnerability handling and reporting are organised (self-declared).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Cra_Measures
 */
class Erdo_CRAGuard_Check_Cra_Measures extends Erdo_CRAGuard_Declaration_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'cra.measures';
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
		return __( 'Vulnerability handling and reporting are organised', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Software makers must report actively exploited vulnerabilities and severe incidents (since 11 September 2026), provide security updates for the support period and handle vulnerabilities in a coordinated way.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'CRA Art. 13, 14; Annex I Part II', 'erdo-cra-compliance' );
	}
}
