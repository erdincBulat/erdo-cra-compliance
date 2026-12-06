<?php
/**
 * Check: a security / firewall plugin is active.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Security_Plugin
 *
 * This plugin does not replace a firewall; it only checks that one is in
 * place. A server-level or CDN firewall is just as good, so a missing
 * plugin is low severity and can be dismissed with a reason.
 */
class Erdo_CRAGuard_Check_Security_Plugin extends Erdo_CRAGuard_Check {

	/**
	 * Known security / firewall plugins: WordPress.org slug (or folder) => label.
	 * v1 used several wrong slugs (shield-security, siteground-security,
	 * anti-malware, ithemes-security) that never matched a real install.
	 *
	 * @var array
	 */
	const PLUGINS = array(
		'wordfence'                           => 'Wordfence Security',
		'better-wp-security'                  => 'Solid Security',
		'ithemes-security-pro'                => 'Solid Security Pro',
		'sucuri-scanner'                      => 'Sucuri Security',
		'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
		'wp-simple-firewall'                  => 'Shield Security',
		'sg-security'                         => 'SiteGround Security',
		'defender-security'                   => 'Defender Security',
		'malcare-security'                    => 'MalCare Security',
		'ninjafirewall'                       => 'NinjaFirewall',
		'secupress'                           => 'SecuPress',
		'gotmls'                              => 'Anti-Malware Security',
		'wp-cerber'                           => 'WP Cerber Security',
		'patchstack'                          => 'Patchstack',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.security_plugin';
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
		return __( 'A firewall or security monitoring tool is in place', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A web application firewall blocks known attacks and brute-force logins, and security monitoring alerts you when files change unexpectedly.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(b); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install a security plugin such as Wordfence, Solid Security or Patchstack — or, if your host or CDN already provides a firewall, dismiss this finding and note that as the reason.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$found = Erdo_CRAGuard_Environment::find_active_plugin( self::PLUGINS );

		if ( $found ) {
			return Erdo_CRAGuard_Check_Result::pass(
				/* translators: %s: plugin name */
				sprintf( __( 'Security plugin active: %s.', 'erdo-cra-compliance' ), $found['label'] )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'No security or firewall plugin detected', 'erdo-cra-compliance' ),
					'',
					__( 'No known security plugin is active. A firewall at the server or CDN level (for example Cloudflare) also satisfies this.', 'erdo-cra-compliance' )
				),
			)
		);
	}
}
