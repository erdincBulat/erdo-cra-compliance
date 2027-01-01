<?php
/**
 * Check: installed plugins are still maintained.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Plugin_Maintenance
 *
 * Uses public WordPress.org metadata for every installed plugin (active
 * and inactive — inactive plugin code is still reachable on disk):
 *   - closed on WordPress.org: high, critical when closed for a security issue
 *   - not updated for 2+ years: medium; 1+ year: low
 *   - not tested with the last 3 WordPress releases: low
 * Inactive plugins are one severity step lower (the fix is to delete them).
 * Plugins not listed on WordPress.org can't be assessed and are reported
 * as information, never as "fine".
 */
class Erdo_CRAGuard_Check_Plugin_Maintenance extends Erdo_CRAGuard_Check {

	const STALE_HIGH_DAYS = 730;
	const STALE_LOW_DAYS  = 365;
	const RELEASE_LAG     = 3;

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.plugin_maintenance';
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
		return __( 'Installed plugins are maintained', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Plugins that are closed or no longer updated do not receive security fixes. Even inactive plugins stay on disk and can be attacked.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 32; NIS2 Art. 21(2)(d) and (e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Replace closed or abandoned plugins with maintained alternatives, and delete plugins you no longer use.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$plugins = Erdo_CRAGuard_Environment::get_installed_plugins();
		if ( empty( $plugins ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'No plugins are installed.', 'erdo-cra-compliance' ) );
		}

		$findings   = array();
		$unlisted   = array();
		$errors     = array();
		$keep       = array();
		$current_wp = self::release_index( get_bloginfo( 'version' ) );

		foreach ( $plugins as $plugin ) {
			$info = Erdo_CRAGuard_Wporg_Client::get_plugin( $plugin['slug'] );

			if ( 'not_listed' === $info['status'] ) {
				$unlisted[] = $plugin['name'];
				continue;
			}
			if ( 'error' === $info['status'] ) {
				$errors[] = $plugin['name'];
				$keep[]   = $plugin['slug'];
				continue;
			}

			$finding = 'closed' === $info['status']
				? $this->assess_closed( $plugin, $info['data'] )
				: $this->assess_listed( $plugin, $info['data'], $current_wp );

			if ( $finding ) {
				$findings[] = $finding;
			}
		}

		if ( count( $errors ) === count( $plugins ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked(
				__( 'WordPress.org could not be reached, so plugin maintenance status is unknown. Check that the server can make outbound HTTPS requests.', 'erdo-cra-compliance' )
			);
		}

		if ( ! empty( $unlisted ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_INFO,
				sprintf(
					/* translators: %d: number of plugins */
					_n( '%d plugin is not on WordPress.org and could not be assessed', '%d plugins are not on WordPress.org and could not be assessed', count( $unlisted ), 'erdo-cra-compliance' ),
					count( $unlisted )
				),
				'__unlisted__',
				sprintf(
					/* translators: %s: comma-separated plugin names */
					__( 'Check with the vendor that these are still maintained: %s', 'erdo-cra-compliance' ),
					implode( ', ', $unlisted )
				),
				array( 'plugins' => $unlisted )
			);
		}

		if ( ! empty( $errors ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_INFO,
				__( 'Some plugins could not be looked up on WordPress.org', 'erdo-cra-compliance' ),
				'__lookup_errors__',
				sprintf(
					/* translators: %s: comma-separated plugin names */
					__( 'The lookup failed for: %s. They will be checked again on the next scan.', 'erdo-cra-compliance' ),
					implode( ', ', $errors )
				),
				array( 'plugins' => $errors )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			sprintf(
				/* translators: %d: number of plugins */
				_n( '%d plugin checked.', '%d plugins checked.', count( $plugins ), 'erdo-cra-compliance' ),
				count( $plugins )
			)
		)->keep( $keep );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param float $deadline microtime( true ) after which to stop.
	 * @return bool
	 */
	public function prepare( $deadline ) {
		return Erdo_CRAGuard_Wporg_Client::warm( wp_list_pluck( Erdo_CRAGuard_Environment::get_installed_plugins(), 'slug' ), $deadline );
	}

	/**
	 * Finding for a plugin closed on WordPress.org.
	 *
	 * @param array $plugin Installed plugin data.
	 * @param array $data   Closure data.
	 * @return Erdo_CRAGuard_Finding
	 */
	private function assess_closed( array $plugin, array $data ) {
		$security = 'security-issue' === $data['reason'];
		$severity = $security ? Erdo_CRAGuard_Finding::SEVERITY_CRITICAL : Erdo_CRAGuard_Finding::SEVERITY_HIGH;
		$reasons  = array(
			$security
				? __( 'Closed on WordPress.org because of a security issue.', 'erdo-cra-compliance' )
				: sprintf(
					/* translators: %s: closure reason, e.g. "Author Request" */
					__( 'Closed on WordPress.org (reason: %s). It no longer receives updates through WordPress.', 'erdo-cra-compliance' ),
					'' !== $data['reason_text'] ? $data['reason_text'] : __( 'not given', 'erdo-cra-compliance' )
				),
		);

		return $this->plugin_finding( $plugin, $severity, $reasons, $data );
	}

	/**
	 * Finding for a listed plugin, or null if it looks maintained.
	 *
	 * @param array $plugin     Installed plugin data.
	 * @param array $data       WordPress.org metadata.
	 * @param int   $current_wp Release index of the running WordPress.
	 * @return Erdo_CRAGuard_Finding|null
	 */
	private function assess_listed( array $plugin, array $data, $current_wp ) {
		$severity = null;
		$reasons  = array();

		$updated = ! empty( $data['last_updated'] ) ? strtotime( $data['last_updated'] ) : false;
		if ( $updated ) {
			$days = (int) floor( ( time() - $updated ) / DAY_IN_SECONDS );
			if ( $days >= self::STALE_HIGH_DAYS ) {
				$severity  = Erdo_CRAGuard_Finding::SEVERITY_MEDIUM;
				$reasons[] = sprintf(
					/* translators: %s: date */
					__( 'Not updated for more than 2 years (last update %s).', 'erdo-cra-compliance' ),
					gmdate( 'Y-m-d', $updated )
				);
			} elseif ( $days >= self::STALE_LOW_DAYS ) {
				$severity  = Erdo_CRAGuard_Finding::SEVERITY_LOW;
				$reasons[] = sprintf(
					/* translators: %s: date */
					__( 'Not updated for more than a year (last update %s).', 'erdo-cra-compliance' ),
					gmdate( 'Y-m-d', $updated )
				);
			}
		}

		$tested = ! empty( $data['tested'] ) ? self::release_index( $data['tested'] ) : 0;
		if ( $tested && $current_wp - $tested >= self::RELEASE_LAG ) {
			$severity  = $severity ? $severity : Erdo_CRAGuard_Finding::SEVERITY_LOW;
			$reasons[] = sprintf(
				/* translators: 1: WordPress version the plugin was tested with, 2: running WordPress version */
				__( 'Only tested up to WordPress %1$s; this site runs %2$s.', 'erdo-cra-compliance' ),
				$data['tested'],
				get_bloginfo( 'version' )
			);
		}

		if ( null === $severity ) {
			return null;
		}

		return $this->plugin_finding( $plugin, $severity, $reasons, $data );
	}

	/**
	 * Build the per-plugin finding, lowering severity for inactive plugins.
	 *
	 * @param array    $plugin   Installed plugin data.
	 * @param string   $severity Severity for an active plugin.
	 * @param string[] $reasons  Reasons.
	 * @param array    $data     Metadata to keep as evidence.
	 * @return Erdo_CRAGuard_Finding
	 */
	private function plugin_finding( array $plugin, $severity, array $reasons, array $data ) {
		if ( ! $plugin['active'] ) {
			$severity  = Erdo_CRAGuard_Finding::lower_severity( $severity );
			$reasons[] = __( 'The plugin is inactive: delete it if you no longer need it.', 'erdo-cra-compliance' );
		}

		return $this->finding(
			$severity,
			sprintf(
				/* translators: 1: plugin name, 2: plugin version */
				__( '%1$s %2$s may no longer be maintained', 'erdo-cra-compliance' ),
				$plugin['name'],
				$plugin['version']
			),
			$plugin['slug'],
			implode( ' ', $reasons ),
			array(
				'plugin'  => array(
					'slug'    => $plugin['slug'],
					'name'    => $plugin['name'],
					'version' => $plugin['version'],
					'active'  => $plugin['active'],
				),
				'reasons' => $reasons,
				'wporg'   => $data,
			)
		);
	}

	/**
	 * Comparable index of a WordPress major release: "7.1.5" → 71, "6.9" → 69.
	 * WordPress majors are X.Y with Y in 0–9, so consecutive majors differ by 1.
	 *
	 * @param string $version Version string.
	 * @return int
	 */
	public static function release_index( $version ) {
		$parts = explode( '.', (string) $version );
		return ( (int) $parts[0] ) * 10 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}
}
