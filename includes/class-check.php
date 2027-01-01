<?php
/**
 * Base class for every compliance check.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check
 *
 * One check = one class. A check belongs to exactly one framework, decides
 * whether it applies to the current site profile, and returns an
 * Erdo_CRAGuard_Check_Result from run(). Static per-check text (why it
 * matters, legal reference, how to fix) lives here, so it is rendered in
 * the viewer's language; per-finding text is stored with the finding.
 *
 * Third-party extensions add checks through the
 * `erdo_craguard_check_classes` filter (see Erdo_CRAGuard_Check_Registry).
 */
abstract class Erdo_CRAGuard_Check {

	/**
	 * Stable, unique id: "{framework}.{name}", e.g. "security.https".
	 * Max 64 characters; never change it once released (findings key on it).
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Framework id this check belongs to (see Erdo_CRAGuard_Check_Registry::get_frameworks()).
	 *
	 * @return string
	 */
	abstract public function get_framework();

	/**
	 * Short translated title of the check, e.g. "Site is served over HTTPS".
	 *
	 * @return string
	 */
	abstract public function get_title();

	/**
	 * Why this matters, in plain language.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * Execute the check.
	 *
	 * @return Erdo_CRAGuard_Check_Result
	 */
	abstract public function run();

	/**
	 * Slow groundwork to finish before run(), such as caching one remote
	 * lookup per installed plugin. The scan queue calls this again in later
	 * steps until it returns true, so a check never has to fit more requests
	 * into one PHP request than the server's time limit allows. Make at least
	 * one unit of progress per call, then stop once the deadline has passed.
	 *
	 * @param float $deadline microtime( true ) after which to stop.
	 * @return bool True when the check is ready to run.
	 */
	public function prepare( $deadline ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- default implementation; subclasses use it.
		return true;
	}

	/**
	 * Legal reference, e.g. "NIS2 Art. 21(2)(h)". Empty if none.
	 *
	 * @return string
	 */
	public function get_reference() {
		return '';
	}

	/**
	 * How to fix a failing result, in plain language.
	 *
	 * @return string
	 */
	public function get_fix() {
		return '';
	}

	/**
	 * Whether the check applies to this site. Framework-level applicability
	 * is handled by the engine; override this for finer conditions
	 * (e.g. only when WooCommerce is active).
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Site profile.
	 * @return bool
	 */
	public function applies( Erdo_CRAGuard_Site_Profile $profile ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- default implementation; subclasses use it.
		return true;
	}

	/**
	 * Convenience factory for findings of this check.
	 *
	 * @param string $severity Severity constant from Erdo_CRAGuard_Finding.
	 * @param string $title    Short summary.
	 * @param string $subject  Subject key ('' for site-wide).
	 * @param string $details  Longer explanation.
	 * @param array  $evidence Evidence.
	 * @return Erdo_CRAGuard_Finding
	 */
	protected function finding( $severity, $title, $subject = '', $details = '', array $evidence = array() ) {
		return new Erdo_CRAGuard_Finding( $severity, $title, $subject, $details, $evidence );
	}
}
