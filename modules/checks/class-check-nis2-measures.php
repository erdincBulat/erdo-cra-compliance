<?php
/**
 * Check: Cybersecurity risk-management measures are in place (self-declared).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Nis2_Measures
 */
class Erdo_CRAGuard_Check_Nis2_Measures extends Erdo_CRAGuard_Declaration_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'nis2.measures';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'nis2';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Cybersecurity risk-management measures are in place', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'NIS2 requires essential and important entities to take technical, operational and organisational measures and to report significant incidents (early warning within 24 hours).', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 20, 21, 23', 'erdo-cra-compliance' );
	}
}
