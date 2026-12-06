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
 * Thin adapter over Erdo_CRAGuard_Patchstack_Service, which talks to the API.
 */
class Erdo_CRAGuard_Vuln_Source_Patchstack extends Erdo_CRAGuard_Vuln_Source {

	/**
	 * API client.
	 *
	 * @var Erdo_CRAGuard_Patchstack_Service
	 */
	private $service;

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
			$status = in_array( (int) $lookup['code'], array( 401, 403, 429 ), true ) ? 'fatal' : 'error';
			return self::result( $status, array(), $lookup['message'] );
		}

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
}
