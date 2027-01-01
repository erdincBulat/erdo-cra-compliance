<?php
/**
 * Check: no installed component has a known vulnerability.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Known_Vulnerabilities
 *
 * Looks up every installed plugin and theme (active or not) in a
 * vulnerability database. One finding per advisory, so each can be tracked
 * and dismissed separately. WordPress core is covered by the core-update
 * check instead: core advisories carry no version ranges, and the fix is
 * always "update WordPress".
 *
 * Sources (Erdo_CRAGuard_Vuln_Source::available_sources()): Patchstack
 * first when a key is configured, else the keyless WPVulnerability
 * database; if the first source is unusable (bad key, rate limit) the next
 * one takes over.
 *
 * Severity: actively exploited → critical; otherwise by CVSS when the
 * source provides it; without a score, high — an unpatched advisory for
 * the exact installed version is serious until shown otherwise. Inactive
 * components are one step lower.
 */
class Erdo_CRAGuard_Check_Known_Vulnerabilities extends Erdo_CRAGuard_Check {

	/**
	 * Last fatal/total-failure message from scan_with().
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.known_vulnerabilities';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'security';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'No known vulnerabilities in plugins or themes', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Publicly known vulnerabilities are what automated attacks scan for. Installed versions with a known vulnerability should be updated or removed as soon as possible.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 32; NIS2 Art. 21(2)(e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Update the affected component to the fixed version. If no fix exists yet, deactivate and delete it or replace it, and check whether your firewall has a virtual patch.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$sources = Erdo_CRAGuard_Vuln_Source::available_sources();
		if ( empty( $sources ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'No vulnerability database is enabled. Turn on WPVulnerability or add a Patchstack API key in the settings.', 'erdo-cra-compliance' ) );
		}

		$components = self::components();

		$notes = array();
		foreach ( $sources as $source ) {
			$outcome = $this->scan_with( $source, $components );
			if ( null !== $outcome ) {
				$outcome['note'] = implode( ' ', $notes );
				return $this->to_result( $outcome, count( $components ) );
			}
			$notes[] = sprintf(
				/* translators: 1: source name, 2: error message */
				__( '%1$s was not usable (%2$s).', 'erdo-cra-compliance' ),
				$source->get_label(),
				$this->last_error
			);
		}

		return Erdo_CRAGuard_Check_Result::not_checked( implode( ' ', $notes ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param float $deadline microtime( true ) after which to stop.
	 * @return bool
	 */
	public function prepare( $deadline ) {
		$components = self::components();
		foreach ( Erdo_CRAGuard_Vuln_Source::available_sources() as $source ) {
			if ( ! $source->warm( $components, $deadline ) ) {
				return false;
			}
			if ( ! $source->is_down() ) {
				return true;
			}
			// run() will fall back to the next source, so prepare that one too.
		}
		return true;
	}

	/**
	 * Installed plugins and themes.
	 *
	 * @return array[]
	 */
	private static function components() {
		$components = array();
		foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) {
			$components[] = array_merge( $plugin, array( 'type' => 'plugin' ) );
		}
		foreach ( Erdo_CRAGuard_Environment::get_installed_themes() as $theme ) {
			$components[] = array_merge( $theme, array( 'type' => 'theme' ) );
		}
		return $components;
	}

	/**
	 * Look up every component with one source.
	 *
	 * @param Erdo_CRAGuard_Vuln_Source $source     Source.
	 * @param array[]                   $components Components.
	 * @return array|null { findings, failed, keep, source, note } or null if the source was unusable.
	 */
	private function scan_with( Erdo_CRAGuard_Vuln_Source $source, array $components ) {
		$findings = array();
		$failed   = array();
		$keep     = array();

		foreach ( $components as $component ) {
			$lookup = $source->lookup( $component['type'], $component['slug'], $component['version'] );

			if ( 'fatal' === $lookup['status'] ) {
				$this->last_error = $lookup['message'];
				return null;
			}
			if ( 'ok' !== $lookup['status'] ) {
				$failed[] = $component['name'];
				$keep[]   = $component['type'] . ':' . $component['slug'] . ':*';
				continue;
			}
			foreach ( $lookup['vulns'] as $vuln ) {
				$findings[] = $this->vuln_finding( $component, $vuln );
			}
		}

		if ( ! empty( $components ) && count( $failed ) === count( $components ) ) {
			$this->last_error = __( 'no component could be looked up', 'erdo-cra-compliance' );
			return null;
		}

		return array(
			'findings' => $findings,
			'failed'   => $failed,
			'keep'     => $keep,
			'source'   => $source->get_label(),
			'note'     => '',
		);
	}

	/**
	 * Turn a scan outcome into a check result.
	 *
	 * @param array $outcome Outcome from scan_with().
	 * @param int   $total   Number of components.
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private function to_result( array $outcome, $total ) {
		$findings = $outcome['findings'];

		if ( ! empty( $outcome['failed'] ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_INFO,
				__( 'Some components could not be checked for vulnerabilities', 'erdo-cra-compliance' ),
				'__lookup_errors__',
				sprintf(
					/* translators: %s: component names */
					__( 'The lookup failed for: %s. They will be checked again on the next scan.', 'erdo-cra-compliance' ),
					implode( ', ', $outcome['failed'] )
				),
				array( 'components' => $outcome['failed'] )
			);
		}

		$note = trim(
			$outcome['note'] . ' ' . sprintf(
				/* translators: 1: number of plugins and themes, 2: database name */
				_n( '%1$d plugin or theme checked against %2$s.', '%1$d plugins and themes checked against %2$s.', $total, 'erdo-cra-compliance' ),
				$total,
				$outcome['source']
			)
		);

		return Erdo_CRAGuard_Check_Result::with_findings( $findings, $note )->keep( $outcome['keep'] );
	}

	/**
	 * Finding for one advisory.
	 *
	 * @param array $component Component data.
	 * @param array $vuln      Normalised advisory.
	 * @return Erdo_CRAGuard_Finding
	 */
	private function vuln_finding( array $component, array $vuln ) {
		$severity = self::severity( $vuln );
		if ( ! $component['active'] ) {
			$severity = Erdo_CRAGuard_Finding::lower_severity( $severity );
		}

		$fix = '' !== (string) $vuln['fixed_in']
			/* translators: %s: version number */
			? sprintf( __( 'Fixed in version %s — update now.', 'erdo-cra-compliance' ), $vuln['fixed_in'] )
			: __( 'No fixed version is available yet.', 'erdo-cra-compliance' );

		$details = sprintf(
			/* translators: 1: advisory summary or title, 2: installed version, 3: fix sentence */
			__( '%1$s Installed version: %2$s. %3$s', 'erdo-cra-compliance' ),
			rtrim( ! empty( $vuln['summary'] ) ? $vuln['summary'] : $vuln['title'], '.' ) . '.',
			$component['version'],
			$fix
		);
		if ( ! $component['active'] ) {
			$details .= ' ' . __( 'The component is inactive: delete it if you no longer need it.', 'erdo-cra-compliance' );
		}

		return $this->finding(
			$severity,
			$vuln['title'],
			// Hash the advisory id: WPVulnerability ids are 64-char hashes and the subject column holds 127.
			$component['type'] . ':' . $component['slug'] . ':' . $vuln['source'] . '-' . substr( md5( (string) $vuln['id'] ), 0, 12 ),
			$details,
			array(
				'component' => array(
					'type'    => $component['type'],
					'slug'    => $component['slug'],
					'name'    => $component['name'],
					'version' => $component['version'],
					'active'  => $component['active'],
				),
				'advisory'  => $vuln,
				'source'    => $vuln['source'],
			)
		);
	}

	/**
	 * Severity of an advisory for an active component.
	 *
	 * @param array $vuln Normalised advisory.
	 * @return string
	 */
	private static function severity( array $vuln ) {
		if ( $vuln['is_exploited'] ) {
			return Erdo_CRAGuard_Finding::SEVERITY_CRITICAL;
		}
		if ( null === $vuln['cvss'] ) {
			return Erdo_CRAGuard_Finding::SEVERITY_HIGH;
		}
		if ( $vuln['cvss'] >= 9.0 ) {
			return Erdo_CRAGuard_Finding::SEVERITY_CRITICAL;
		}
		if ( $vuln['cvss'] >= 7.0 ) {
			return Erdo_CRAGuard_Finding::SEVERITY_HIGH;
		}
		if ( $vuln['cvss'] >= 4.0 ) {
			return Erdo_CRAGuard_Finding::SEVERITY_MEDIUM;
		}
		return Erdo_CRAGuard_Finding::SEVERITY_LOW;
	}
}
