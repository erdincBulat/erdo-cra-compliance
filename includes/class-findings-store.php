<?php
/**
 * Persistence for findings and per-check run status.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Findings_Store
 *
 * Findings live in {prefix}erdo_craguard_findings, one row per
 * (check_id, subject). Statuses:
 *   open      — seen in the latest conclusive run of its check
 *   resolved  — its check ran conclusively and no longer reports it
 *   dismissed — the user dismissed it; stays dismissed while it recurs,
 *               unless it becomes more severe than it was when dismissed
 *
 * The last outcome of every check (pass / fail / not_checked /
 * not_applicable) is kept in the erdo_craguard_check_status option, so
 * "could not be checked" stays visible instead of looking like a pass.
 */
class Erdo_CRAGuard_Findings_Store {

	const STATUS_OPEN      = 'open';
	const STATUS_RESOLVED  = 'resolved';
	const STATUS_DISMISSED = 'dismissed';

	const CHECK_STATUS_OPTION = 'erdo_craguard_check_status';

	/**
	 * Reconcile stored findings with a conclusive check result.
	 *
	 * - New (check, subject) pairs are inserted as open.
	 * - Recurring ones get last_seen/severity/text refreshed; resolved ones reopen;
	 *   dismissed ones stay dismissed unless they became more severe.
	 * - Open ones the check no longer reports become resolved, except subjects
	 *   it could not verify this time (Erdo_CRAGuard_Check_Result::keep()).
	 *
	 * Inconclusive results (not checked / not applicable) must not be passed
	 * here: they leave earlier findings untouched.
	 *
	 * @param Erdo_CRAGuard_Check        $check  The check that ran.
	 * @param Erdo_CRAGuard_Check_Result $result Its conclusive result.
	 * @param string                     $now    MySQL datetime (UTC).
	 * @return int[] Ids of findings that are newly open (inserted or reopened) or became more severe.
	 */
	public function sync( Erdo_CRAGuard_Check $check, Erdo_CRAGuard_Check_Result $result, $now ) {
		global $wpdb;

		if ( ! $result->is_conclusive() ) {
			return array();
		}

		$table    = Erdo_CRAGuard_Schema::findings_table();
		$check_id = $check->get_id();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, subject, status, severity FROM %i WHERE check_id = %s', $table, $check_id ), // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
			ARRAY_A
		);

		$existing = array();
		foreach ( (array) $rows as $row ) {
			$existing[ $row['subject'] ] = $row;
		}

		$newly_open = array();
		$seen       = array();

		foreach ( $result->get_findings() as $finding ) {
			$subject = $finding->get_subject();
			if ( isset( $seen[ $subject ] ) ) {
				continue; // A check reported the same subject twice; keep the first.
			}
			$seen[ $subject ] = true;

			$data = array(
				'severity' => $finding->get_severity(),
				'title'    => $finding->get_title(),
				'details'  => $finding->get_details(),
				'evidence' => wp_json_encode( $finding->get_evidence() ),
			);

			if ( ! isset( $existing[ $subject ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$table,
					array_merge(
						$data,
						array(
							'check_id'   => $check_id,
							'framework'  => $check->get_framework(),
							'subject'    => $subject,
							'status'     => self::STATUS_OPEN,
							'first_seen' => $now,
							'last_seen'  => $now,
						)
					)
				);
				if ( $wpdb->insert_id ) {
					$newly_open[] = (int) $wpdb->insert_id;
				}
				continue;
			}

			$row               = $existing[ $subject ];
			$data['last_seen'] = $now;

			if ( self::STATUS_RESOLVED === $row['status'] ) {
				$data['status']      = self::STATUS_OPEN;
				$data['resolved_at'] = null;
				$newly_open[]        = (int) $row['id'];
			} elseif ( Erdo_CRAGuard_Finding::severity_rank( $data['severity'] ) < Erdo_CRAGuard_Finding::severity_rank( $row['severity'] ) ) {
				// The user judged (or was told about) something less serious.
				$data['status']           = self::STATUS_OPEN;
				$data['dismissed_reason'] = null;
				$newly_open[]             = (int) $row['id'];
			} elseif ( self::STATUS_DISMISSED === $row['status'] ) {
				unset( $data['severity'] ); // Remember the severity it was dismissed at.
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ) );
		}

		// Anything open that this run did not report is resolved.
		foreach ( $existing as $subject => $row ) {
			if ( isset( $seen[ $subject ] ) || self::STATUS_OPEN !== $row['status'] || $result->is_unverified( (string) $subject ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'status'      => self::STATUS_RESOLVED,
					'resolved_at' => $now,
				),
				array( 'id' => (int) $row['id'] )
			);
		}

		return $newly_open;
	}

	/**
	 * Resolve the open findings of a check that no longer applies to the site.
	 *
	 * @param string $check_id Check id.
	 * @param string $now      MySQL datetime (UTC).
	 */
	public function resolve_check( $check_id, $now ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Erdo_CRAGuard_Schema::findings_table(),
			array(
				'status'      => self::STATUS_RESOLVED,
				'resolved_at' => $now,
			),
			array(
				'check_id' => $check_id,
				'status'   => self::STATUS_OPEN,
			)
		);
	}

	/**
	 * Query findings.
	 *
	 * @param array $args {
	 *     Optional filters.
	 *     @type string[] $status     Statuses (default: open).
	 *     @type string[] $framework  Framework ids.
	 *     @type string   $check_id   One check id.
	 *     @type int[]    $ids        Finding ids.
	 * }
	 * @return array[] Rows with evidence decoded, most severe first.
	 */
	public function query( array $args = array() ) {
		global $wpdb;

		$table  = Erdo_CRAGuard_Schema::findings_table();
		$where  = array( '1=1' );
		$params = array( $table );

		$status = isset( $args['status'] ) ? (array) $args['status'] : array( self::STATUS_OPEN );
		if ( ! empty( $status ) ) {
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
			$params  = array_merge( $params, array_map( 'strval', $status ) );
		}

		if ( ! empty( $args['framework'] ) ) {
			$frameworks = (array) $args['framework'];
			$where[]    = 'framework IN (' . implode( ',', array_fill( 0, count( $frameworks ), '%s' ) ) . ')';
			$params     = array_merge( $params, array_map( 'strval', $frameworks ) );
		}

		if ( ! empty( $args['check_id'] ) ) {
			$where[]  = 'check_id = %s';
			$params[] = (string) $args['check_id'];
		}

		if ( ! empty( $args['ids'] ) ) {
			$ids     = array_map( 'absint', (array) $args['ids'] );
			$where[] = 'id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$params  = array_merge( $params, $ids );
		}

		$sql = 'SELECT * FROM %i WHERE ' . implode( ' AND ', $where )
			. " ORDER BY FIELD(severity, 'critical', 'high', 'medium', 'low', 'info'), framework, check_id, subject";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is built only from fixed fragments and placeholders; every value goes through prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		foreach ( (array) $rows as $i => $row ) {
			$decoded                = json_decode( (string) $row['evidence'], true );
			$rows[ $i ]['evidence'] = is_array( $decoded ) ? $decoded : array();
			$rows[ $i ]['id']       = (int) $row['id'];
		}

		return (array) $rows;
	}

	/**
	 * Number of open findings per framework and severity.
	 *
	 * @return array framework => { severity => count }.
	 */
	public function count_open() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT framework, severity, COUNT(*) AS total FROM %i WHERE status = %s GROUP BY framework, severity', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				Erdo_CRAGuard_Schema::findings_table(),
				self::STATUS_OPEN
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['framework'] ][ $row['severity'] ] = (int) $row['total'];
		}
		return $out;
	}

	/**
	 * Dismiss a finding (it stays dismissed while it recurs) or reopen it.
	 *
	 * @param int    $id     Finding id.
	 * @param string $status 'dismissed' or 'open'.
	 * @param string $reason Dismissal reason (ignored when reopening).
	 * @return bool Whether a row was changed.
	 */
	public function set_status( $id, $status, $reason = '' ) {
		global $wpdb;

		if ( ! in_array( $status, array( self::STATUS_DISMISSED, self::STATUS_OPEN ), true ) ) {
			return false;
		}

		$data = array(
			'status'           => $status,
			'dismissed_reason' => self::STATUS_DISMISSED === $status ? sanitize_textarea_field( $reason ) : null,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$changed = $wpdb->update( Erdo_CRAGuard_Schema::findings_table(), $data, array( 'id' => absint( $id ) ) );

		return (bool) $changed;
	}

	/**
	 * Record the outcome of check runs (merged with earlier outcomes).
	 *
	 * @param array $statuses check_id => { status, note, ran_at }.
	 */
	public function save_check_statuses( array $statuses ) {
		$all = array_merge( $this->get_check_statuses(), $statuses );
		update_option( self::CHECK_STATUS_OPTION, $all, false );
	}

	/**
	 * Last outcome of every check that has run.
	 *
	 * @return array check_id => { status, note, ran_at }.
	 */
	public function get_check_statuses() {
		$all = get_option( self::CHECK_STATUS_OPTION, array() );
		return is_array( $all ) ? $all : array();
	}
}
