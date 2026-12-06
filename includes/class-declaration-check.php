<?php
/**
 * Base class for checks built on self-declared measures.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Declaration_Check
 *
 * Reads Erdo_CRAGuard_Attestations for one framework: every applicable
 * measure that has not been declared on the Setup screen becomes a
 * finding. Passing results always say they are self-declared — the plugin
 * cannot verify organisational measures.
 */
abstract class Erdo_CRAGuard_Declaration_Check extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Put the missing measures in place, then tick them under EU Compliance → Setup.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$items = Erdo_CRAGuard_Attestations::for_framework( $this->get_framework(), Erdo_CRAGuard_Site_Profile::current() );
		if ( empty( $items ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'No measures to declare for your answers.', 'erdo-cra-compliance' ) );
		}

		$findings = array();
		foreach ( $items as $key => $def ) {
			if ( Erdo_CRAGuard_Attestations::is_declared( $key ) ) {
				continue;
			}
			$severity   = isset( $def[3] ) && in_array( $def[3], Erdo_CRAGuard_Finding::SEVERITIES, true ) ? $def[3] : Erdo_CRAGuard_Finding::SEVERITY_LOW;
			$findings[] = $this->finding(
				$severity,
				/* translators: %s: measure */
				sprintf( __( 'Not declared: %s', 'erdo-cra-compliance' ), $def[1] ),
				$key,
				/* translators: %s: legal reference */
				sprintf( __( 'Required by %s. Tick it on the Setup screen once it is in place.', 'erdo-cra-compliance' ), $def[2] ),
				array( 'reference' => $def[2] )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings )
				/* translators: %d: number of measures */
				? sprintf( _n( '%d measure declared as in place (self-declared, not verified).', 'All %d measures declared as in place (self-declared, not verified).', count( $items ), 'erdo-cra-compliance' ), count( $items ) )
				: ''
		);
	}
}
