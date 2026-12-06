<?php
/**
 * Check: WordPress itself is up to date.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Core_Updates
 *
 * Uses WordPress's own update data (update_core site transient, refreshed
 * through wp_version_check() when missing), so no extra service is needed.
 * When the WPVulnerability database is enabled, the number of advisories
 * listed for the installed version is added as evidence and raises the
 * severity of a pending major update.
 *
 *   newer release in the same branch (x.y.Z — security/maintenance): high
 *   only a newer major release: medium if advisories are listed, else low
 */
class Erdo_CRAGuard_Check_Core_Updates extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.core_updates';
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
		return __( 'WordPress is up to date', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'WordPress security fixes ship as updates. An outdated core exposes every site that runs it to the vulnerabilities fixed since.', 'erdo-cra-compliance' );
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
		return __( 'Go to Dashboard → Updates and install the latest WordPress version (take a backup first).', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$installed = get_bloginfo( 'version' );
		$updates   = $this->get_core_updates();

		if ( null === $updates ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'WordPress.org could not be reached to check for WordPress updates.', 'erdo-cra-compliance' ) );
		}

		$latest_any    = '';
		$latest_branch = '';
		$branch        = self::branch( $installed );
		foreach ( $updates as $offer ) {
			if ( empty( $offer->current ) || ! isset( $offer->response ) || 'upgrade' !== $offer->response ) {
				continue;
			}
			$candidate = (string) $offer->current;
			if ( version_compare( $candidate, $installed, '<=' ) ) {
				continue;
			}
			if ( version_compare( $candidate, $latest_any, '>' ) ) {
				$latest_any = $candidate;
			}
			if ( self::branch( $candidate ) === $branch && version_compare( $candidate, $latest_branch, '>' ) ) {
				$latest_branch = $candidate;
			}
		}

		if ( '' === $latest_any ) {
			return Erdo_CRAGuard_Check_Result::pass(
				/* translators: %s: version */
				sprintf( __( 'WordPress %s is the latest version.', 'erdo-cra-compliance' ), $installed )
			);
		}

		$advisories = $this->advisories( $installed );
		$exploited  = 0;
		$cves       = array();
		foreach ( $advisories as $advisory ) {
			$exploited += $advisory['is_exploited'] ? 1 : 0;
			$cves       = array_merge( $cves, (array) $advisory['cve'] );
		}

		if ( '' !== $latest_branch ) {
			$severity = Erdo_CRAGuard_Finding::SEVERITY_HIGH;
			$target   = $latest_branch;
			$details  = sprintf(
				/* translators: 1: installed version, 2: available version */
				__( 'WordPress %1$s is installed; %2$s is a security and maintenance release for the same version and should be installed right away.', 'erdo-cra-compliance' ),
				$installed,
				$latest_branch
			);
		} else {
			$severity = empty( $advisories ) ? Erdo_CRAGuard_Finding::SEVERITY_LOW : Erdo_CRAGuard_Finding::SEVERITY_MEDIUM;
			$target   = $latest_any;
			$details  = sprintf(
				/* translators: 1: installed version, 2: available version */
				__( 'WordPress %1$s is installed; %2$s is available.', 'erdo-cra-compliance' ),
				$installed,
				$latest_any
			);
		}

		if ( $exploited > 0 ) {
			$severity = Erdo_CRAGuard_Finding::SEVERITY_CRITICAL;
		}

		if ( ! empty( $advisories ) ) {
			$details .= ' ' . sprintf(
				/* translators: %d: number of advisories */
				_n( 'The WPVulnerability database lists %d advisory for the installed version.', 'The WPVulnerability database lists %d advisories for the installed version.', count( $advisories ), 'erdo-cra-compliance' ),
				count( $advisories )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					$severity,
					/* translators: %s: version */
					sprintf( __( 'WordPress update available: %s', 'erdo-cra-compliance' ), $target ),
					'',
					$details,
					array(
						'installed'          => $installed,
						'latest'             => $latest_any,
						'latest_same_branch' => $latest_branch,
						'advisories'         => count( $advisories ),
						'exploited'          => $exploited,
						'advisory_cves'      => array_slice( array_values( array_unique( $cves ) ), 0, 50 ),
					)
				),
			)
		);
	}

	/**
	 * Core update offers, refreshing WordPress's own check when it is missing or old.
	 *
	 * @return object[]|null Offers, or null if no data could be obtained.
	 */
	private function get_core_updates() {
		$data = get_site_transient( 'update_core' );

		if ( ! is_object( $data ) || empty( $data->last_checked ) || ( time() - (int) $data->last_checked ) > DAY_IN_SECONDS ) {
			wp_version_check();
			$data = get_site_transient( 'update_core' );
		}

		if ( ! is_object( $data ) || ! isset( $data->updates ) || ! is_array( $data->updates ) ) {
			return null;
		}

		return $data->updates;
	}

	/**
	 * Advisories listed for the installed version, if the database is enabled.
	 *
	 * @param string $version Installed version.
	 * @return array[]
	 */
	private function advisories( $version ) {
		$source = new Erdo_CRAGuard_Vuln_Source_Wpvulnerability();
		if ( ! $source->is_available() ) {
			return array();
		}
		$list = $source->lookup_core( $version );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Major branch of a version: "7.1.3" → "7.1".
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private static function branch( $version ) {
		$parts = explode( '.', (string) $version );
		return $parts[0] . '.' . ( isset( $parts[1] ) ? $parts[1] : '0' );
	}
}
