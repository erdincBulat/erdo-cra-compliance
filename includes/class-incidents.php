<?php
/**
 * Tracks reportable security incidents and their legal deadlines.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Incidents
 *
 * The user opens an incident; nothing is created automatically. v1 started
 * a countdown for every vulnerable plugin on the site, which was wrong: the
 * CRA duty is the manufacturer's, and only for actively exploited
 * vulnerabilities or severe incidents in its own product.
 *
 * Deadlines (UTC timestamps, counted from becoming aware):
 *   CRA Art. 14(2) exploited vulnerability: 24 h, 72 h, final report
 *                  14 days after a fix is available
 *   CRA Art. 14(4) severe incident: 24 h, 72 h, final report one month
 *                  after the 72 h notification was submitted
 *   NIS2 Art. 23(4) significant incident: 24 h, 72 h, final report one
 *                  month after the 72 h notification was submitted
 */
class Erdo_CRAGuard_Incidents {

	const OPTION = 'erdo_craguard_incidents';
	const STAGES = array( 'early_warning', 'notification', 'final_report' );
	const KINDS  = array( 'cra_vulnerability', 'cra_incident', 'nis2_incident' );

	/**
	 * All incidents, newest first.
	 *
	 * @return array[] id => incident.
	 */
	public static function get_all() {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		uasort(
			$all,
			function ( $a, $b ) {
				return $b['aware_at'] - $a['aware_at'];
			}
		);
		return $all;
	}

	/**
	 * Kinds that make sense for a profile, id => label.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return array
	 */
	public static function kinds_for( Erdo_CRAGuard_Site_Profile $profile ) {
		$labels = self::kind_labels();
		if ( ! $profile->has_framework( 'cra' ) ) {
			unset( $labels['cra_vulnerability'], $labels['cra_incident'] );
		}
		if ( ! $profile->has_framework( 'nis2' ) ) {
			unset( $labels['nis2_incident'] );
		}
		return $labels;
	}

	/**
	 * Labels of all kinds.
	 *
	 * @return array
	 */
	public static function kind_labels() {
		return array(
			'cra_vulnerability' => __( 'CRA: exploited vulnerability in my software', 'erdo-cra-compliance' ),
			'cra_incident'      => __( 'CRA: severe incident affecting my software', 'erdo-cra-compliance' ),
			'nis2_incident'     => __( 'NIS2: significant incident in my organisation', 'erdo-cra-compliance' ),
		);
	}

	/**
	 * Open an incident.
	 *
	 * @param string $title    What happened, in short.
	 * @param string $kind     One of self::KINDS.
	 * @param int    $aware_at Timestamp of becoming aware.
	 * @return string|false New id, or false if the input is invalid.
	 */
	public static function add( $title, $kind, $aware_at ) {
		$title = trim( sanitize_text_field( $title ) );
		if ( '' === $title || ! in_array( $kind, self::KINDS, true ) || $aware_at <= 0 || $aware_at > time() + MINUTE_IN_SECONDS ) {
			return false;
		}
		$all        = self::get_all();
		$id         = wp_generate_uuid4();
		$all[ $id ] = array(
			'title'    => $title,
			'kind'     => $kind,
			'aware_at' => (int) $aware_at,
			'fix_at'   => null,
			'done'     => array(),
		);
		update_option( self::OPTION, $all, false );
		return $id;
	}

	/**
	 * Record that a report was submitted, or undo it.
	 *
	 * @param string $id    Incident id.
	 * @param string $stage One of self::STAGES, or 'fix' for "a fix is available".
	 * @param bool   $done  Done or not.
	 * @return bool
	 */
	public static function mark( $id, $stage, $done = true ) {
		$all = self::get_all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		if ( 'fix' === $stage ) {
			$all[ $id ]['fix_at'] = $done ? time() : null;
		} elseif ( in_array( $stage, self::STAGES, true ) ) {
			if ( $done ) {
				$all[ $id ]['done'][ $stage ] = time();
			} else {
				unset( $all[ $id ]['done'][ $stage ] );
			}
		} else {
			return false;
		}
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Delete an incident.
	 *
	 * @param string $id Incident id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$all = self::get_all();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Stages of an incident with due dates.
	 *
	 * @param array $incident Incident.
	 * @return array[] stage => { label, due: int|null, done_at: int|null, state: done|overdue|due|waiting, hint }
	 */
	public static function stages( array $incident ) {
		$aware = (int) $incident['aware_at'];
		$done  = isset( $incident['done'] ) ? (array) $incident['done'] : array();

		if ( 'cra_vulnerability' === $incident['kind'] ) {
			$final_due  = ! empty( $incident['fix_at'] ) ? (int) $incident['fix_at'] + 14 * DAY_IN_SECONDS : null;
			$final_hint = __( '14 days after a fix is available', 'erdo-cra-compliance' );
		} else {
			$final_due  = ! empty( $done['notification'] ) ? (int) strtotime( '+1 month', (int) $done['notification'] ) : null;
			$final_hint = __( 'One month after the 72-hour notification', 'erdo-cra-compliance' );
		}

		$stages = array(
			'early_warning' => array(
				'label' => __( 'Early warning', 'erdo-cra-compliance' ),
				'due'   => $aware + DAY_IN_SECONDS,
				'hint'  => __( 'Within 24 hours', 'erdo-cra-compliance' ),
			),
			'notification'  => array(
				'label' => __( 'Notification', 'erdo-cra-compliance' ),
				'due'   => $aware + 3 * DAY_IN_SECONDS,
				'hint'  => __( 'Within 72 hours', 'erdo-cra-compliance' ),
			),
			'final_report'  => array(
				'label' => __( 'Final report', 'erdo-cra-compliance' ),
				'due'   => $final_due,
				'hint'  => $final_hint,
			),
		);

		foreach ( $stages as $key => $stage ) {
			$at = isset( $done[ $key ] ) ? (int) $done[ $key ] : null;

			$stages[ $key ]['done_at'] = $at;
			if ( $at ) {
				$stages[ $key ]['state'] = 'done';
			} elseif ( null === $stage['due'] ) {
				$stages[ $key ]['state'] = 'waiting';
			} else {
				$stages[ $key ]['state'] = time() > $stage['due'] ? 'overdue' : 'due';
			}
		}

		return $stages;
	}

	/**
	 * Number of overdue stages over all incidents.
	 *
	 * @return int
	 */
	public static function count_overdue() {
		$count = 0;
		foreach ( self::get_all() as $incident ) {
			foreach ( self::stages( $incident ) as $stage ) {
				$count += 'overdue' === $stage['state'] ? 1 : 0;
			}
		}
		return $count;
	}
}
