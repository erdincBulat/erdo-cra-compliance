<?php
/**
 * Site profile — which compliance frameworks apply to this site.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Site_Profile
 *
 * Until the first-run applicability wizard exists, the profile is derived
 * from the legacy `active_frameworks` setting. The security baseline
 * applies to every site regardless of settings.
 */
class Erdo_CRAGuard_Site_Profile {

	/**
	 * Applicable framework ids.
	 *
	 * @var string[]
	 */
	private $frameworks;

	/**
	 * Build a profile.
	 *
	 * @param string[] $frameworks Applicable framework ids.
	 */
	public function __construct( array $frameworks ) {
		$this->frameworks = array_values( array_unique( array_map( 'strval', $frameworks ) ) );
	}

	/**
	 * Profile for the current site.
	 *
	 * @return self
	 */
	public static function current() {
		$settings = get_option( 'erdo_craguard_settings', array() );
		$legacy   = isset( $settings['active_frameworks'] ) && is_array( $settings['active_frameworks'] )
			? $settings['active_frameworks']
			: array( 'cra', 'gdpr', 'nis2' );

		$frameworks = array( 'security' );
		foreach ( array( 'gdpr', 'nis2', 'cra' ) as $framework ) {
			if ( in_array( $framework, $legacy, true ) ) {
				$frameworks[] = $framework;
			}
		}

		/**
		 * Filter the frameworks that apply to this site.
		 *
		 * @param string[] $frameworks Applicable framework ids.
		 */
		$frameworks = (array) apply_filters( 'erdo_craguard_applicable_frameworks', $frameworks );

		return new self( $frameworks );
	}

	/**
	 * Whether a framework applies.
	 *
	 * @param string $framework Framework id.
	 * @return bool
	 */
	public function has_framework( $framework ) {
		return in_array( $framework, $this->frameworks, true );
	}

	/**
	 * All applicable framework ids.
	 *
	 * @return string[]
	 */
	public function get_frameworks() {
		return $this->frameworks;
	}
}
