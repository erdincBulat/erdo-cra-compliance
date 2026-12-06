<?php
/**
 * Verified regulatory dates — the single source for every date shown.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Regulatory_Calendar
 *
 * Every date here is checked against the regulation's text on EUR-Lex
 * before it is added; the source is recorded next to it. v1 hard-coded
 * dates in several templates and got some wrong (an Article 14 date of
 * "June 2026", a "VDP becomes mandatory on 11 September 2026" claim, and
 * "monthly updates" for incidents — none of which the CRA says).
 *
 * CRA — Regulation (EU) 2024/2847, OJ L 2024/2847 of 20.11.2024:
 *   Art. 71(1)  entry into force on the 20th day after publication → 10 Dec 2024
 *   Art. 71(2)  applies from 11 Dec 2027; Art. 14 from 11 Sep 2026;
 *               Chapter IV (Art. 35–51) from 11 Jun 2026
 *   Art. 69(3)  Art. 14 also covers products placed on the market before 11 Dec 2027
 *   Art. 14(2)/(4)  24 h early warning, 72 h notification; final report 14 days
 *               after a fix is available (exploited vulnerability) or one month
 *               after the incident notification (severe incident)
 *   Annex I Part II(5)  coordinated vulnerability disclosure policy — an
 *               essential requirement, so it applies from 11 Dec 2027
 *   Art. 13(8)  support period of at least five years
 *   Art. 64(2)  fines up to EUR 15 000 000 or 2.5 % of worldwide turnover
 */
class Erdo_CRAGuard_Regulatory_Calendar {

	/**
	 * Milestones, oldest first.
	 *
	 * @return array[] { id, framework, date (Y-m-d), title, article, obligation, who }
	 */
	public static function get_milestones() {
		$milestones = array(
			array(
				'id'         => 'cra_entry_into_force',
				'framework'  => 'cra',
				'date'       => '2024-12-10',
				'title'      => __( 'CRA enters into force', 'erdo-cra-compliance' ),
				'article'    => __( 'CRA Art. 71(1)', 'erdo-cra-compliance' ),
				'obligation' => __( 'The Cyber Resilience Act becomes law. Its obligations apply later, in stages.', 'erdo-cra-compliance' ),
				'who'        => __( 'Manufacturers of software and connected products', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'cra_notified_bodies',
				'framework'  => 'cra',
				'date'       => '2026-06-11',
				'title'      => __( 'Conformity assessment bodies', 'erdo-cra-compliance' ),
				'article'    => __( 'CRA Art. 35–51 (Chapter IV)', 'erdo-cra-compliance' ),
				'obligation' => __( 'Rules for notifying the bodies that will certify important and critical products start to apply. No new duty for website owners.', 'erdo-cra-compliance' ),
				'who'        => __( 'Member States and conformity assessment bodies', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'cra_reporting',
				'framework'  => 'cra',
				'date'       => '2026-09-11',
				'title'      => __( 'Vulnerability and incident reporting', 'erdo-cra-compliance' ),
				'article'    => __( 'CRA Art. 14', 'erdo-cra-compliance' ),
				'obligation' => __( 'Manufacturers must report actively exploited vulnerabilities and severe incidents in their products to ENISA and the national CSIRT: early warning within 24 hours, notification within 72 hours, final report 14 days after a fix is available (vulnerabilities) or one month after the notification (incidents). Applies to products already on the market too.', 'erdo-cra-compliance' ),
				'who'        => __( 'Manufacturers (e.g. plugin and theme vendors)', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'cra_full_application',
				'framework'  => 'cra',
				'date'       => '2027-12-11',
				'title'      => __( 'Full CRA application', 'erdo-cra-compliance' ),
				'article'    => __( 'CRA Art. 71(2), Annex I', 'erdo-cra-compliance' ),
				'obligation' => __( 'All remaining obligations apply to products placed on the market from this date: essential cybersecurity requirements, a coordinated vulnerability disclosure policy, an SBOM, security updates for a support period of at least five years, conformity assessment and CE marking. Fines up to EUR 15 million or 2.5% of worldwide turnover.', 'erdo-cra-compliance' ),
				'who'        => __( 'Manufacturers, importers and distributors', 'erdo-cra-compliance' ),
			),
		);

		/**
		 * Filter regulatory milestones (extensions add other frameworks' dates).
		 *
		 * @param array[] $milestones Milestones.
		 */
		$milestones = (array) apply_filters( 'erdo_craguard_regulatory_milestones', $milestones );

		usort(
			$milestones,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);

		return $milestones;
	}

	/**
	 * One milestone by id.
	 *
	 * @param string $id Milestone id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::get_milestones() as $milestone ) {
			if ( $id === $milestone['id'] ) {
				return $milestone;
			}
		}
		return null;
	}

	/**
	 * Timestamp (UTC midnight) of a milestone date.
	 *
	 * @param array $milestone Milestone.
	 * @return int
	 */
	public static function timestamp( array $milestone ) {
		return (int) strtotime( $milestone['date'] . ' 00:00:00 UTC' );
	}

	/**
	 * Localised display date of a milestone.
	 *
	 * @param array $milestone Milestone.
	 * @return string
	 */
	public static function display_date( array $milestone ) {
		return wp_date( get_option( 'date_format', 'F j, Y' ), self::timestamp( $milestone ), new DateTimeZone( 'UTC' ) );
	}
}
