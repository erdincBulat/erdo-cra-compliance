<?php
/**
 * Transparent readiness score per framework.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scorer
 *
 * Every applicable framework starts at 100. Each open finding deducts
 * points by severity; one check can deduct at most CHECK_CAP so a single
 * problem with many subjects (e.g. 30 stale plugins) can't zero a
 * framework on its own. All low findings of a framework together deduct at
 * most 12 points and all medium ones at most 30, because every standard
 * WordPress has some: without these caps an ordinary site scored 8 out of
 * 100, which hid the one or two findings that mattered. Dismissed and
 * informational findings deduct nothing. Every deduction is returned, so
 * the UI can answer "why 62?".
 *
 * Checks that could not run deduct nothing but are counted, and a
 * framework with any of them is marked partial — the score never implies
 * that something unverified is fine.
 */
class Erdo_CRAGuard_Scorer {

	/**
	 * Points deducted per open finding, by severity.
	 *
	 * @var array<string, int>
	 */
	const PENALTIES = array(
		'critical' => 40,
		'high'     => 20,
		'medium'   => 10,
		'low'      => 4,
		'info'     => 0,
	);

	/**
	 * Maximum points one check can deduct.
	 */
	const CHECK_CAP = 40;

	/**
	 * Maximum points all findings of one severity can deduct per framework.
	 *
	 * @var array<string, int>
	 */
	const SEVERITY_CAPS = array(
		'medium' => 30,
		'low'    => 12,
	);

	/**
	 * Calculate scores from stored findings and check statuses.
	 *
	 * @param Erdo_CRAGuard_Findings_Store|null $store Store (injectable for tests).
	 * @return array {
	 *     @type int|null $overall    Mean of framework scores that have one, or null.
	 *     @type array    $frameworks framework_id => {
	 *         label, score (int|null), partial (bool), checks_total, passed, failed,
	 *         not_checked, not_run, deductions: [ { check_id, finding_id, title, severity, points } ]
	 *     }
	 * }
	 */
	public static function calculate( $store = null ) {
		$store    = $store instanceof Erdo_CRAGuard_Findings_Store ? $store : new Erdo_CRAGuard_Findings_Store();
		$profile  = Erdo_CRAGuard_Site_Profile::current();
		$checks   = Erdo_CRAGuard_Check_Registry::get_checks();
		$statuses = $store->get_check_statuses();

		$open_by_check = array();
		foreach ( $store->query( array( 'status' => array( Erdo_CRAGuard_Findings_Store::STATUS_OPEN ) ) ) as $row ) {
			$open_by_check[ $row['check_id'] ][] = $row;
		}

		$frameworks = array();
		foreach ( Erdo_CRAGuard_Check_Registry::get_frameworks() as $fw_id => $label ) {
			if ( ! $profile->has_framework( $fw_id ) ) {
				continue;
			}
			$frameworks[ $fw_id ] = array(
				'label'        => $label,
				'score'        => null,
				'partial'      => false,
				'checks_total' => 0,
				'passed'       => 0,
				'failed'       => 0,
				'not_checked'  => 0,
				'not_run'      => 0,
				'deductions'   => array(),
			);
		}

		foreach ( $checks as $check_id => $check ) {
			$fw_id = $check->get_framework();
			if ( ! isset( $frameworks[ $fw_id ] ) || ! $check->applies( $profile ) ) {
				continue;
			}

			$fw     = &$frameworks[ $fw_id ];
			$status = isset( $statuses[ $check_id ]['status'] ) ? $statuses[ $check_id ]['status'] : null;
			++$fw['checks_total'];

			if ( Erdo_CRAGuard_Check_Result::STATUS_PASS === $status ) {
				++$fw['passed'];
			} elseif ( Erdo_CRAGuard_Check_Result::STATUS_FAIL === $status ) {
				++$fw['failed'];
			} elseif ( Erdo_CRAGuard_Check_Result::STATUS_NOT_CHECKED === $status ) {
				++$fw['not_checked'];
			} else {
				++$fw['not_run']; // Never ran, or was not applicable when it last ran.
			}

			$fw['deductions'] = array_merge(
				$fw['deductions'],
				self::deductions_for_check( $check_id, isset( $open_by_check[ $check_id ] ) ? $open_by_check[ $check_id ] : array() )
			);

			unset( $fw );
		}

		$scores = array();
		foreach ( $frameworks as $fw_id => $fw ) {
			$conclusive = $fw['passed'] + $fw['failed'];
			if ( 0 === $conclusive ) {
				continue; // Nothing verified yet: no score rather than a fake 100.
			}

			$frameworks[ $fw_id ]['deductions'] = self::cap_severities( $fw['deductions'] );

			$fw       = $frameworks[ $fw_id ];
			$deducted = array_sum( wp_list_pluck( $fw['deductions'], 'points' ) );

			$frameworks[ $fw_id ]['score']   = max( 0, 100 - $deducted );
			$frameworks[ $fw_id ]['partial'] = ( $fw['not_checked'] + $fw['not_run'] ) > 0;
			$scores[]                        = $frameworks[ $fw_id ]['score'];
		}

		return array(
			'overall'    => empty( $scores ) ? null : (int) round( array_sum( $scores ) / count( $scores ) ),
			'frameworks' => $frameworks,
		);
	}

	/**
	 * The calculation in plain words, for the screens and the report.
	 *
	 * @return string
	 */
	public static function explain() {
		return sprintf(
			/* translators: 1-4: points per severity, 5: cap for medium findings, 6: cap for low findings */
			__( 'Each set of rules starts at 100. An open finding takes off %1$d points if critical, %2$d if high, %3$d if medium and %4$d if low. All medium findings together take off at most %5$d, all low ones at most %6$d. Checks that could not run take off nothing and are listed separately.', 'erdo-cra-compliance' ),
			self::PENALTIES['critical'],
			self::PENALTIES['high'],
			self::PENALTIES['medium'],
			self::PENALTIES['low'],
			self::SEVERITY_CAPS['medium'],
			self::SEVERITY_CAPS['low']
		);
	}

	/**
	 * Apply SEVERITY_CAPS to a framework's deductions.
	 *
	 * @param array[] $deductions Deductions.
	 * @return array[] Deductions that still count.
	 */
	private static function cap_severities( array $deductions ) {
		$left = self::SEVERITY_CAPS;
		$out  = array();
		foreach ( $deductions as $row ) {
			if ( isset( $left[ $row['severity'] ] ) ) {
				$row['points']             = min( $row['points'], $left[ $row['severity'] ] );
				$left[ $row['severity'] ] -= $row['points'];
			}
			if ( $row['points'] > 0 ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Deductions for one check's open findings, most severe first, capped.
	 *
	 * @param string $check_id Check id.
	 * @param array  $rows     Open finding rows for the check (already sorted by severity).
	 * @return array[]
	 */
	private static function deductions_for_check( $check_id, array $rows ) {
		$out       = array();
		$remaining = self::CHECK_CAP;

		foreach ( $rows as $row ) {
			$penalty = isset( self::PENALTIES[ $row['severity'] ] ) ? self::PENALTIES[ $row['severity'] ] : 0;
			$points  = min( $penalty, $remaining );
			if ( $points <= 0 ) {
				continue;
			}
			$remaining -= $points;
			$out[]      = array(
				'check_id'   => $check_id,
				'finding_id' => (int) $row['id'],
				'title'      => $row['title'],
				'severity'   => $row['severity'],
				'points'     => $points,
			);
		}

		return $out;
	}
}
