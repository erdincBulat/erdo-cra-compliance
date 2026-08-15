<?php
/**
 * Custom capabilities management.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Capabilities
 *
 * Registers plugin-specific capabilities on relevant roles.
 * Capabilities are added once on activation and removed on uninstall.
 */
class Erdo_CRAGuard_Capabilities {

	/**
	 * All capabilities introduced by this plugin.
	 *
	 * @var array<string, array<string>>  capability => roles that receive it
	 */
	private static $capabilities = array(
		'erdo_craguard_view_dashboard'  => array( 'administrator', 'editor' ),
		'erdo_craguard_run_scan'        => array( 'administrator' ),
		'erdo_craguard_manage_settings' => array( 'administrator' ),
		'erdo_craguard_export_reports'  => array( 'administrator' ),
		'erdo_craguard_view_technical'  => array( 'administrator' ),
	);

	/**
	 * Add capabilities to roles (idempotent — safe to call multiple times).
	 */
	public function register() {
		foreach ( self::$capabilities as $cap => $roles ) {
			foreach ( $roles as $role_name ) {
				$role = get_role( $role_name );
				if ( $role && ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Remove all plugin capabilities from all roles.
	 * Called from uninstall.php.
	 */
	public static function remove_all() {
		global $wp_roles;

		foreach ( array_keys( self::$capabilities ) as $cap ) {
			foreach ( $wp_roles->roles as $role_name => $role_data ) {
				$role = get_role( $role_name );
				if ( $role ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}
}
