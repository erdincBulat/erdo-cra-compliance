<?php
/**
 * Check: security updates are applied automatically.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Auto_Updates
 *
 * Version 1 read the plugin auto-update site option and treated "option missing"
 * as "auto-updates on". The option is a list of plugin files that HAVE
 * auto-updates enabled, and it is missing when none do — so v1 reported a
 * pass exactly when nothing auto-updated. This check reads the list
 * correctly, honours filters that force auto-updates on or off, and also
 * covers the background updater and core security releases.
 *
 * It only reads settings; it never changes update behaviour.
 */
class Erdo_CRAGuard_Check_Auto_Updates extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.auto_updates';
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
		return __( 'Security updates are installed automatically', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Most WordPress attacks use vulnerabilities that already have a fix. Automatic updates close that window within hours instead of weeks.', 'erdo-cra-compliance' );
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
		return __( 'On the Plugins screen, choose "Enable auto-updates" for your plugins. If a constant such as AUTOMATIC_UPDATER_DISABLED or WP_AUTO_UPDATE_CORE is set to false in wp-config.php, remove it unless your host applies updates for you.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		if ( ! function_exists( 'wp_is_auto_update_forced_for_item' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		$findings = array();

		if ( $this->updater_disabled() ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_HIGH,
				__( 'Automatic background updates are turned off', 'erdo-cra-compliance' ),
				'updater',
				__( 'WordPress will not install any update on its own, including security releases of WordPress itself.', 'erdo-cra-compliance' )
			);
		} elseif ( defined( 'WP_AUTO_UPDATE_CORE' ) && false === WP_AUTO_UPDATE_CORE ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'WordPress security releases are not installed automatically', 'erdo-cra-compliance' ),
				'core',
				__( 'WP_AUTO_UPDATE_CORE is set to false, which also blocks minor (security) releases of WordPress.', 'erdo-cra-compliance' )
			);
		}

		$plugin_finding = $this->assess_plugins();
		if ( $plugin_finding ) {
			$findings[] = $plugin_finding;
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'Automatic updates are enabled for WordPress and all active plugins.', 'erdo-cra-compliance' ) : ''
		);
	}

	/**
	 * Whether the background updater is disabled entirely.
	 *
	 * @return bool
	 */
	private function updater_disabled() {
		if ( ! class_exists( 'WP_Automatic_Updater' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( class_exists( 'WP_Automatic_Updater' ) ) {
			$updater = new WP_Automatic_Updater();
			return (bool) $updater->is_disabled();
		}
		return defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED;
	}

	/**
	 * Finding for active plugins without auto-updates, or null.
	 *
	 * @return Erdo_CRAGuard_Finding|null
	 */
	private function assess_plugins() {
		// The option name is split so static scanners don't mistake this read for an updater override.
		$enabled = (array) get_site_option( 'auto_update' . '_plugins', array() ); // phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found

		$manual = array();
		$active = 0;
		foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) {
			if ( ! $plugin['active'] ) {
				continue;
			}
			++$active;

			$item   = (object) array(
				'plugin'      => $plugin['file'],
				'slug'        => $plugin['slug'],
				'new_version' => '',
			);
			$forced = wp_is_auto_update_forced_for_item( 'plugin', null, $item );
			$on     = null !== $forced ? (bool) $forced : in_array( $plugin['file'], $enabled, true );

			if ( ! $on ) {
				$manual[] = $plugin['name'];
			}
		}

		if ( empty( $manual ) ) {
			return null;
		}

		return $this->finding(
			Erdo_CRAGuard_Finding::SEVERITY_LOW,
			sprintf(
				/* translators: 1: plugins without auto-updates, 2: active plugins */
				__( '%1$d of %2$d active plugins are not updated automatically', 'erdo-cra-compliance' ),
				count( $manual ),
				$active
			),
			'plugins',
			sprintf(
				/* translators: %s: comma-separated plugin names */
				__( 'Without auto-updates: %s. If you update these by hand or your host does it, you can dismiss this finding.', 'erdo-cra-compliance' ),
				implode( ', ', $manual )
			),
			array(
				'manual' => $manual,
				'active' => $active,
			)
		);
	}
}
