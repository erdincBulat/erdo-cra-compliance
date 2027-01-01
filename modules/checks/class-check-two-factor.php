<?php
/**
 * Check: administrators use two-factor authentication.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Two_Factor
 *
 * Version 1 passed as soon as any plugin that *can* do 2FA was active (including
 * Wordfence and other security suites where 2FA is opt-in per user). This
 * check counts administrators that have actually enrolled, for plugins
 * whose enrolment data is known; for other 2FA plugins it says enrolment
 * could not be verified instead of passing silently.
 */
class Erdo_CRAGuard_Check_Two_Factor extends Erdo_CRAGuard_Check {

	/**
	 * Plugins whose per-user enrolment can be verified: slug => [ label, method ].
	 *
	 * @var array
	 */
	const VERIFIABLE = array(
		'two-factor'               => array( 'Two Factor', 'meta_two_factor' ),
		'wp-2fa'                   => array( 'WP 2FA', 'meta_wp_2fa' ),
		'google-authenticator'     => array( 'Google Authenticator', 'meta_google_authenticator' ),
		'wordfence'                => array( 'Wordfence', 'wordfence' ),
		'wordfence-login-security' => array( 'Wordfence Login Security', 'wordfence' ),
	);

	/**
	 * Plugins that offer 2FA but whose enrolment we can't read yet: slug => label.
	 *
	 * @var array
	 */
	const UNVERIFIABLE = array(
		'miniorange-2-factor-authentication'  => 'miniOrange 2FA',
		'duo-wordpress'                       => 'Duo Two-Factor Authentication',
		'better-wp-security'                  => 'Solid Security',
		'ithemes-security-pro'                => 'Solid Security Pro',
		'wp-simple-firewall'                  => 'Shield Security',
		'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
		'defender-security'                   => 'Defender Security',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.two_factor';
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
		return __( 'Administrators use two-factor authentication', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'A stolen or guessed password is the most common way into a WordPress site. A second factor stops that even when the password leaks.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(j); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install a two-factor plugin (for example "Two Factor" or "WP 2FA") and have every administrator set it up on their profile page.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$active = Erdo_CRAGuard_Environment::get_active_plugin_slugs();
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'ID', 'user_login' ),
			)
		);

		$verifiable = array_intersect_key( self::VERIFIABLE, array_flip( $active ) );

		if ( ! empty( $verifiable ) ) {
			return $this->assess_enrolment( $verifiable, $admins );
		}

		$unverifiable = array_intersect_key( self::UNVERIFIABLE, array_flip( $active ) );
		if ( ! empty( $unverifiable ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_INFO,
						__( 'Two-factor enrolment could not be verified', 'erdo-cra-compliance' ),
						'unverifiable',
						sprintf(
							/* translators: %s: plugin names */
							__( '%s can provide two-factor login, but this scanner cannot yet read whether administrators have turned it on. Confirm it in that plugin\'s settings.', 'erdo-cra-compliance' ),
							implode( ', ', $unverifiable )
						),
						array( 'plugins' => array_values( $unverifiable ) )
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'No two-factor authentication plugin is active', 'erdo-cra-compliance' ),
					'missing',
					sprintf(
						/* translators: %d: number of administrators */
						_n( '%d administrator account is protected by a password only.', '%d administrator accounts are protected by a password only.', count( $admins ), 'erdo-cra-compliance' ),
						count( $admins )
					),
					array( 'admins' => count( $admins ) )
				),
			)
		);
	}

	/**
	 * Count enrolled administrators across verifiable plugins.
	 *
	 * @param array    $plugins Active verifiable plugins (slug => [label, method]).
	 * @param object[] $admins  Administrator rows (ID, user_login).
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private function assess_enrolment( array $plugins, array $admins ) {
		$methods = array_unique( wp_list_pluck( $plugins, 1 ) );
		$missing = array();

		foreach ( $admins as $admin ) {
			$enrolled = false;
			foreach ( $methods as $method ) {
				if ( $this->is_enrolled( (int) $admin->ID, $method ) ) {
					$enrolled = true;
					break;
				}
			}
			if ( ! $enrolled ) {
				$missing[] = $admin->user_login;
			}
		}

		if ( empty( $missing ) ) {
			return Erdo_CRAGuard_Check_Result::pass(
				sprintf(
					/* translators: %d: number of administrators */
					_n( '%d administrator has two-factor authentication enabled.', 'All %d administrators have two-factor authentication enabled.', count( $admins ), 'erdo-cra-compliance' ),
					count( $admins )
				)
			);
		}

		$severity = count( $missing ) === count( $admins )
			? Erdo_CRAGuard_Finding::SEVERITY_MEDIUM
			: Erdo_CRAGuard_Finding::SEVERITY_LOW;

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					$severity,
					sprintf(
						/* translators: 1: administrators without 2FA, 2: all administrators */
						__( '%1$d of %2$d administrators have not set up two-factor authentication', 'erdo-cra-compliance' ),
						count( $missing ),
						count( $admins )
					),
					'enrolment',
					sprintf(
						/* translators: %s: plugin names */
						__( '%s is active, but not every administrator has set it up on their profile page.', 'erdo-cra-compliance' ),
						implode( ', ', wp_list_pluck( $plugins, 0 ) )
					),
					// Names only in the evidence: editors, reports and AI prompts don't get it.
					array(
						'missing'  => count( $missing ),
						'admins'   => count( $admins ),
						'accounts' => $missing,
					)
				),
			)
		);
	}

	/**
	 * Whether a user has enrolled with a given plugin's 2FA.
	 *
	 * @param int    $user_id User id.
	 * @param string $method  Verification method key.
	 * @return bool
	 */
	private function is_enrolled( $user_id, $method ) {
		global $wpdb;

		switch ( $method ) {
			case 'meta_two_factor':
				$providers = get_user_meta( $user_id, '_two_factor_enabled_providers', true );
				return is_array( $providers ) && ! empty( $providers );

			case 'meta_wp_2fa':
				$methods = get_user_meta( $user_id, 'wp_2fa_enabled_methods', true );
				return ! empty( $methods );

			case 'meta_google_authenticator':
				return 'enabled' === get_user_meta( $user_id, 'googleauthenticator_enabled', true );

			case 'wordfence':
				$table = $wpdb->base_prefix . 'wfls_2fa_secrets';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
					return false;
				}
				return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', $table, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
		}

		return false;
	}
}
