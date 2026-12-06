<?php
/**
 * Email notifications for new serious findings.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Notifier
 *
 * Version 1 had "notify by email" settings but never sent anything. This listens
 * to erdo_craguard_scan_completed (fired once per finished scan by
 * Erdo_CRAGuard_Scan_Queue) and sends one email per scan listing findings
 * that newly opened (first seen, or came back after being resolved) with
 * critical or high severity. A finding
 * that stays open is not re-sent on every scan, and dismissed findings
 * never trigger mail.
 */
class Erdo_CRAGuard_Notifier {

	/**
	 * Severities that trigger an email.
	 *
	 * @var string[]
	 */
	const SEVERITIES = array( 'critical', 'high' );

	/**
	 * Handle a completed scan.
	 *
	 * @param array $summary { job_id, trigger, checks, new_findings }.
	 * @return bool Whether an email was sent.
	 */
	public static function on_scan_completed( $summary ) {
		if ( empty( $summary['new_findings'] ) || ! is_array( $summary['new_findings'] ) ) {
			return false;
		}

		$settings = get_option( 'erdo_craguard_settings', array() );
		if ( empty( $settings['notify_on_high'] ) ) {
			return false;
		}

		$to = isset( $settings['notify_email'] ) ? sanitize_email( $settings['notify_email'] ) : '';
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return false;
		}

		$store    = new Erdo_CRAGuard_Findings_Store();
		$findings = array_filter(
			$store->query(
				array(
					'ids'    => $summary['new_findings'],
					'status' => array( Erdo_CRAGuard_Findings_Store::STATUS_OPEN ),
				)
			),
			function ( $row ) {
				return in_array( $row['severity'], self::SEVERITIES, true );
			}
		);

		if ( empty( $findings ) ) {
			return false;
		}

		/**
		 * Filter the findings an email is about to be sent for. Return an
		 * empty array to suppress the email.
		 *
		 * @param array[] $findings Finding rows.
		 */
		$findings = (array) apply_filters( 'erdo_craguard_notification_findings', array_values( $findings ) );
		if ( empty( $findings ) ) {
			return false;
		}

		return wp_mail( $to, self::subject( $findings ), self::body( $findings ) );
	}

	/**
	 * Email subject.
	 *
	 * @param array[] $findings Finding rows.
	 * @return string
	 */
	private static function subject( array $findings ) {
		return sprintf(
			/* translators: 1: site name, 2: number of findings */
			_n( '[%1$s] %2$d new serious compliance finding', '[%1$s] %2$d new serious compliance findings', count( $findings ), 'erdo-cra-compliance' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			count( $findings )
		);
	}

	/**
	 * Plain-text email body.
	 *
	 * @param array[] $findings Finding rows.
	 * @return string
	 */
	private static function body( array $findings ) {
		$lines   = array();
		$lines[] = sprintf(
			/* translators: %s: site URL */
			__( 'The latest compliance scan of %s found new issues that need attention:', 'erdo-cra-compliance' ),
			home_url()
		);
		$lines[] = '';

		foreach ( $findings as $finding ) {
			$check   = Erdo_CRAGuard_Check_Registry::get( $finding['check_id'] );
			$lines[] = '[' . strtoupper( Erdo_CRAGuard_Finding::severity_label( $finding['severity'] ) ) . '] ' . $finding['title'];
			if ( '' !== (string) $finding['details'] ) {
				$lines[] = '  ' . $finding['details'];
			}
			if ( $check && '' !== $check->get_fix() ) {
				/* translators: %s: how to fix */
				$lines[] = '  ' . sprintf( __( 'How to fix: %s', 'erdo-cra-compliance' ), $check->get_fix() );
			}
			$lines[] = '';
		}

		$lines[] = sprintf(
			/* translators: %s: admin URL */
			__( 'Review all findings: %s', 'erdo-cra-compliance' ),
			admin_url( 'admin.php?page=' . Erdo_CRAGuard_Admin_Menu::MENU_SLUG )
		);
		$lines[] = '';
		$lines[] = __( 'You receive this because email notifications are enabled in the Erdo EU Compliance settings. Each finding is reported once, when it first appears.', 'erdo-cra-compliance' );

		return implode( "\n", $lines );
	}
}
