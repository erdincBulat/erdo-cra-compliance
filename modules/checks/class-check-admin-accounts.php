<?php
/**
 * Check: administrator accounts are few and not guessable.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Admin_Accounts
 *
 * Only counts and user names are read; nothing is sent anywhere. Findings
 * name the affected login so the site owner knows which account to fix.
 */
class Erdo_CRAGuard_Check_Admin_Accounts extends Erdo_CRAGuard_Check {

	/**
	 * Above this many administrators, ask for a review.
	 */
	const MAX_ADMINS = 5;

	/**
	 * Login names that brute-force tools try first.
	 *
	 * @var string[]
	 */
	const GUESSABLE = array( 'admin', 'administrator', 'root', 'test', 'user', 'webmaster', 'wordpress' );

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'security.admin_accounts';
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
		return __( 'Administrator accounts are limited', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Every administrator account is a way in. Fewer accounts with non-obvious login names mean fewer targets for password-guessing attacks.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'NIS2 Art. 21(2)(i); GDPR Art. 32', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Create a new administrator with a non-obvious login name, log in with it, then delete the old account and assign its content to the new one. Give other people the lowest role that lets them do their work.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'ID', 'user_login' ),
			)
		);

		$findings = array();

		foreach ( $admins as $admin ) {
			if ( in_array( strtolower( $admin->user_login ), self::GUESSABLE, true ) ) {
				$findings[] = $this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					__( 'An administrator uses an easily guessed login name', 'erdo-cra-compliance' ),
					'login:' . (int) $admin->ID,
					__( 'Password-guessing attacks try names such as "admin" first, so only the password stands between an attacker and the site.', 'erdo-cra-compliance' ),
					// Names only in the evidence: editors, reports and AI prompts don't get it.
					array(
						'user_id'  => (int) $admin->ID,
						'accounts' => array( $admin->user_login ),
					)
				);
			}
		}

		if ( count( $admins ) > self::MAX_ADMINS ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_LOW,
				/* translators: %d: number of administrators */
				sprintf( __( '%d accounts have the Administrator role', 'erdo-cra-compliance' ), count( $admins ) ),
				'count',
				__( 'Check that each of them still needs full access; Editor or a custom role is enough for most people.', 'erdo-cra-compliance' ),
				array( 'admins' => count( $admins ) )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings )
				/* translators: %d: number of administrators */
				? sprintf( _n( '%d administrator account, with a non-obvious login.', '%d administrator accounts, all with non-obvious logins.', count( $admins ), 'erdo-cra-compliance' ), count( $admins ) )
				: ''
		);
	}
}
