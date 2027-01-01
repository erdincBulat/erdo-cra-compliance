<?php
/**
 * Patchstack as a vulnerability source (when the user configured a key).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Vuln_Source_Patchstack
 *
 * Thin adapter over Erdo_CRAGuard_Patchstack_Service, which talks to the API
 * and remembers answers and, briefly, failures.
 */
class Erdo_CRAGuard_Vuln_Source_Patchstack extends Erdo_CRAGuard_Vuln_Source {

	/**
	 * API client.
	 *
	 * @var Erdo_CRAGuard_Patchstack_Service
	 */
	private $service;

	/**
	 * Failed lookups in a row after which the service counts as down.
	 */
	const MAX_FAILURES = 3;

	/**
	 * Consecutive failed lookups (fresh or remembered).
	 *
	 * @var int
	 */
	private $failures_in_a_row = 0;

	/**
	 * Set up the client.
	 *
	 * @param Erdo_CRAGuard_Patchstack_Service|null $service Client (injectable).
	 */
	public function __construct( $service = null ) {
		$this->service = $service instanceof Erdo_CRAGuard_Patchstack_Service ? $service : new Erdo_CRAGuard_Patchstack_Service();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'patchstack';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return 'Patchstack';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available() {
		return $this->service->has_api_key();
	}

	/**
	 * Vulnerabilities affecting one component.
	 *
	 * @param string $type    'plugin' or 'theme'.
	 * @param string $slug    Slug.
	 * @param string $version Installed version.
	 * @return array { status: ok|error|fatal, vulns: array[], message: string }
	 */
	public function lookup( $type, $slug, $version ) {
		$lookup = $this->service->lookup( $type, $slug, $version );

		if ( 'ok' !== $lookup['status'] ) {
			++$this->failures_in_a_row;
			$fatal = in_array( (int) $lookup['code'], array( 401, 403, 429 ), true ) || $this->failures_in_a_row >= self::MAX_FAILURES;
			return self::result( $fatal ? 'fatal' : 'error', array(), $lookup['message'] );
		}
		$this->failures_in_a_row = 0;

		$vulns = array();
		foreach ( $lookup['vulns'] as $vuln ) {
			$vulns[] = array(
				'id'           => (string) $vuln['id'],
				'title'        => $vuln['title'],
				'summary'      => '',
				'fixed_in'     => $vuln['fixed_in'],
				'url'          => $vuln['url'],
				'cvss'         => $vuln['cvss'],
				'cve'          => $vuln['cve'],
				'is_exploited' => $vuln['is_exploited'],
				'source'       => 'patchstack',
			);
		}

		return self::result( 'ok', $vulns );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array[] $components { type, slug, version }.
	 * @param float   $deadline   microtime( true ) after which to stop.
	 * @return bool
	 */
	public function warm( array $components, $deadline ) {
		$this->failures_in_a_row = 0;
		$this->down              = false;
		foreach ( $components as $component ) {
			$known  = $this->service->is_cached( $component['type'], $component['slug'], $component['version'] );
			$lookup = $this->lookup( $component['type'], $component['slug'], $component['version'] );
			if ( 'fatal' === $lookup['status'] ) {
				$this->down = true;
				break;
			}
			if ( ! $known && microtime( true ) >= $deadline ) {
				return false;
			}
		}
		$this->failures_in_a_row = 0;
		return true;
	}
}
