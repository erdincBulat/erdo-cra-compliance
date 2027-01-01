<?php
/**
 * Base class for vulnerability databases.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Vuln_Source
 *
 * A source answers "which known vulnerabilities affect this plugin or
 * theme at this version?" and returns them in one normalised shape:
 *
 *   id           string   stable id within the source
 *   title        string   plain text (not HTML-encoded)
 *   summary      string   short description, may be ''
 *   fixed_in     string   first fixed version, '' if none/unknown
 *   url          string   advisory URL
 *   cvss         float|null
 *   cve          string[] CVE ids
 *   is_exploited bool     known exploitation in the wild (KEV / "active")
 *   source       string   source id
 *
 * lookup() status: ok | error (this component failed, others may work)
 * | fatal (the whole source is unusable right now: bad key, rate limit).
 */
abstract class Erdo_CRAGuard_Vuln_Source {

	/**
	 * Whether the last warm() stopped because the source is unusable.
	 *
	 * @var bool
	 */
	protected $down = false;

	/**
	 * Whether the last warm() found the source unusable, so that run() will
	 * fall back to the next one.
	 *
	 * @return bool
	 */
	public function is_down() {
		return $this->down;
	}

	/**
	 * Machine id, e.g. 'wpvulnerability'.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Whether the source is configured and enabled.
	 *
	 * @return bool
	 */
	abstract public function is_available();

	/**
	 * Vulnerabilities affecting one component.
	 *
	 * @param string $type    'plugin' or 'theme'.
	 * @param string $slug    Slug.
	 * @param string $version Installed version.
	 * @return array { status: ok|error|fatal, vulns: array[], message: string }
	 */
	abstract public function lookup( $type, $slug, $version );

	/**
	 * Cache lookups ahead of run() until a deadline. A site with many plugins
	 * needs more requests than one PHP request can make, so the scan queue
	 * calls this repeatedly, across steps, until it returns true.
	 *
	 * @param array[] $components { type, slug, version }.
	 * @param float   $deadline   microtime( true ) after which to stop.
	 * @return bool True when nothing is left to fetch.
	 */
	public function warm( array $components, $deadline ) {
		unset( $components, $deadline );
		return true;
	}

	/**
	 * Build a lookup result.
	 *
	 * @param string $status  Status.
	 * @param array  $vulns   Normalised vulnerabilities.
	 * @param string $message Message.
	 * @return array
	 */
	protected static function result( $status, array $vulns = array(), $message = '' ) {
		return array(
			'status'  => $status,
			'vulns'   => $vulns,
			'message' => (string) $message,
		);
	}

	/**
	 * Sources in priority order. Patchstack comes first when the user has
	 * configured a key for it; WPVulnerability is the keyless default.
	 *
	 * @return Erdo_CRAGuard_Vuln_Source[] Available sources only.
	 */
	public static function available_sources() {
		$sources = array(
			new Erdo_CRAGuard_Vuln_Source_Patchstack(),
			new Erdo_CRAGuard_Vuln_Source_Wpvulnerability(),
		);

		/**
		 * Filter the vulnerability sources, in priority order.
		 *
		 * @param Erdo_CRAGuard_Vuln_Source[] $sources Sources.
		 */
		$sources = (array) apply_filters( 'erdo_craguard_vuln_sources', $sources );

		return array_values(
			array_filter(
				$sources,
				function ( $source ) {
					return $source instanceof Erdo_CRAGuard_Vuln_Source && $source->is_available();
				}
			)
		);
	}
}
