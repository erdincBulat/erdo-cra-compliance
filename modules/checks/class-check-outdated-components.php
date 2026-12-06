<?php
/**
 * Check: plugins and themes run their latest versions.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Outdated_Components
 *
 * Reads WordPress's own update data (update_plugins / update_themes site
 * transients). wp_update_plugins() and wp_update_themes() refresh them
 * from WordPress.org and throttle themselves, so calling them here adds no
 * traffic beyond what WordPress does anyway. Only components that
 * WordPress.org (or a plugin's own updater hooked into the same data)
 * knows an update for are reported. Updates that fix a known
 * vulnerability are reported more severely by the known-vulnerabilities
 * check; this one is about staying current.
 */
class Erdo_CRAGuard_Check_Outdated_Components extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.outdated_components';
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
		return __( 'Plugins and themes are up to date', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Updates often contain security fixes that are not announced as such. Running old versions makes the site easier to attack and harder to update later.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(e); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Go to Dashboard → Updates and update the listed plugins and themes. Delete the ones you do not use.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$plugin_updates = $this->updates( 'update_plugins', 'wp_update_plugins' );
		$theme_updates  = $this->updates( 'update_themes', 'wp_update_themes' );

		if ( null === $plugin_updates && null === $theme_updates ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'WordPress.org could not be reached to check for plugin and theme updates.', 'erdo-cra-compliance' ) );
		}

		$findings = array();

		foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) {
			if ( isset( $plugin_updates[ $plugin['file'] ] ) ) {
				$findings[] = $this->outdated( 'plugin', $plugin, $plugin_updates[ $plugin['file'] ] );
			}
		}
		foreach ( Erdo_CRAGuard_Environment::get_installed_themes() as $theme ) {
			if ( isset( $theme_updates[ $theme['slug'] ] ) ) {
				$findings[] = $this->outdated( 'theme', $theme, $theme_updates[ $theme['slug'] ] );
			}
		}

		$findings = array_values( array_filter( $findings ) );

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'All plugins and themes run their latest available versions.', 'erdo-cra-compliance' ) : ''
		);
	}

	/**
	 * Available updates from a core transient, refreshing it if needed.
	 *
	 * @param string $transient Site transient name.
	 * @param string $refresh   Core function that refreshes it.
	 * @return array|null key => update data, or null if unavailable.
	 */
	private function updates( $transient, $refresh ) {
		$data = get_site_transient( $transient );
		if ( ( ! is_object( $data ) || empty( $data->last_checked ) ) && function_exists( $refresh ) ) {
			$refresh();
			$data = get_site_transient( $transient );
		}
		if ( ! is_object( $data ) || empty( $data->last_checked ) ) {
			return null;
		}
		return isset( $data->response ) && is_array( $data->response ) ? $data->response : array();
	}

	/**
	 * Finding for one outdated component, or null if the offer is not newer.
	 *
	 * @param string       $type      'plugin' or 'theme'.
	 * @param array        $component Installed component.
	 * @param object|array $offer     Update offer (object for plugins, array for themes).
	 * @return Erdo_CRAGuard_Finding|null
	 */
	private function outdated( $type, array $component, $offer ) {
		$offer   = (array) $offer;
		$version = isset( $offer['new_version'] ) ? (string) $offer['new_version'] : '';
		if ( '' === $version || version_compare( $version, $component['version'], '<=' ) ) {
			return null;
		}

		$details = sprintf(
			/* translators: 1: installed version, 2: available version */
			__( 'Installed: %1$s. Available: %2$s.', 'erdo-cra-compliance' ),
			$component['version'],
			$version
		);
		if ( ! $component['active'] ) {
			$details .= ' ' . __( 'The component is inactive: delete it if you no longer need it.', 'erdo-cra-compliance' );
		}

		return $this->finding(
			Erdo_CRAGuard_Finding::SEVERITY_LOW,
			sprintf(
				/* translators: 1: component name, 2: version */
				__( '%1$s can be updated to %2$s', 'erdo-cra-compliance' ),
				$component['name'],
				$version
			),
			$type . ':' . $component['slug'],
			$details,
			array(
				'type'      => $type,
				'slug'      => $component['slug'],
				'installed' => $component['version'],
				'available' => $version,
				'active'    => $component['active'],
			)
		);
	}
}
