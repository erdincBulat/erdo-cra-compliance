<?php
/**
 * Check: data subject requests are answered within a month.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Privacy_Requests
 *
 * Reads WordPress's own export/erasure requests (Tools → Export/Erase
 * Personal Data, post type user_request). A request the person has
 * confirmed must be answered within one month of receipt. Only counts are
 * stored — never the requesters' e-mail addresses.
 */
class Erdo_CRAGuard_Check_Privacy_Requests extends Erdo_CRAGuard_Check {

	const DEADLINE_DAYS = 30;
	const WARN_DAYS     = 21;

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.privacy_requests';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'gdpr';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Data export and erasure requests are answered in time', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'People can ask for a copy of their data or for its deletion. You must answer within one month of receiving the request.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 12(3), 15, 17', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Go to Tools → Export Personal Data and Tools → Erase Personal Data and complete the confirmed requests.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$requests = get_posts(
			array(
				'post_type'      => 'user_request',
				'post_status'    => 'request-confirmed',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one ids-only query per scan.
				'fields'         => 'ids',
			)
		);

		$overdue = 0;
		$soon    = 0;
		foreach ( $requests as $id ) {
			$age = ( time() - (int) get_post_time( 'U', true, $id ) ) / DAY_IN_SECONDS;
			if ( $age >= self::DEADLINE_DAYS ) {
				++$overdue;
			} elseif ( $age >= self::WARN_DAYS ) {
				++$soon;
			}
		}

		$findings = array();
		if ( $overdue > 0 ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_HIGH,
				sprintf(
					/* translators: %d: number of requests */
					_n( '%d confirmed privacy request is older than one month', '%d confirmed privacy requests are older than one month', $overdue, 'erdo-cra-compliance' ),
					$overdue
				),
				'overdue',
				__( 'The legal deadline for answering has passed.', 'erdo-cra-compliance' ),
				array( 'overdue' => $overdue )
			);
		}
		if ( $soon > 0 ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				sprintf(
					/* translators: %d: number of requests */
					_n( '%d confirmed privacy request is due within 10 days', '%d confirmed privacy requests are due within 10 days', $soon, 'erdo-cra-compliance' ),
					$soon
				),
				'due_soon',
				__( 'Answer it before one month has passed since it was received.', 'erdo-cra-compliance' ),
				array( 'due_soon' => $soon )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings )
				/* translators: %d: number of open requests */
				? sprintf( _n( '%d open request, within the deadline.', '%d open requests, all within the deadline.', count( $requests ), 'erdo-cra-compliance' ), count( $requests ) )
				: ''
		);
	}
}
