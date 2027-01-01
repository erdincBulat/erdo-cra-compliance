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
 *
 * Others (checked 2027-01-01 in the Publications Office text, CELEX in brackets):
 *   GDPR Art. 99(2) [32016R0679]; NIS2 Art. 41(1) [32022L2555];
 *   GPSR Art. 19 and 52 [32023R0988]; EAA Art. 2(2) [32019L0882];
 *   Directive (EU) 2024/825 Art. 4(1) [32024L0825] with Implementing
 *   Regulation (EU) 2025/1960 Art. 3 [32025R1960]; AI Act Art. 111(4) as
 *   added by Regulation (EU) 2026/1744 Art. 1(39) [32026R1744];
 *   Product Liability Directive Art. 2 [32024L2853].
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
				'id'         => 'gdpr_application',
				'framework'  => 'gdpr',
				'date'       => '2018-05-25',
				'title'      => __( 'GDPR applies', 'erdo-cra-compliance' ),
				'article'    => __( 'GDPR Art. 99(2)', 'erdo-cra-compliance' ),
				'obligation' => __( 'Personal data of people in the EU may only be processed with a legal basis, clear information and appropriate security.', 'erdo-cra-compliance' ),
				'who'        => __( 'Everyone who processes personal data of people in the EU', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'nis2_application',
				'framework'  => 'nis2',
				'date'       => '2024-10-18',
				'title'      => __( 'NIS2 measures apply', 'erdo-cra-compliance' ),
				'article'    => __( 'NIS2 Art. 41(1)', 'erdo-cra-compliance' ),
				'obligation' => __( 'National NIS2 laws should apply from this date: risk management measures and incident reporting. Several countries adopted theirs later, so check your national law.', 'erdo-cra-compliance' ),
				'who'        => __( 'Medium-sized and large organisations in the listed sectors', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'gpsr_application',
				'framework'  => 'consumer',
				'date'       => '2024-12-13',
				'title'      => __( 'Product safety information in online offers', 'erdo-cra-compliance' ),
				'article'    => __( 'Regulation (EU) 2023/988 Art. 19, 52', 'erdo-cra-compliance' ),
				'obligation' => __( 'Online offers of consumer products must show the manufacturer, its contact details, the EU responsible person where needed, and safety warnings.', 'erdo-cra-compliance' ),
				'who'        => __( 'Shops selling physical products to consumers', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'eaa_application',
				'framework'  => 'eaa',
				'date'       => '2025-06-28',
				'title'      => __( 'European Accessibility Act applies', 'erdo-cra-compliance' ),
				'article'    => __( 'Directive (EU) 2019/882 Art. 2(2), 31(2)', 'erdo-cra-compliance' ),
				'obligation' => __( 'Online shops and other listed consumer services must be accessible and explain how they meet the requirements. Microenterprises providing services are exempt.', 'erdo-cra-compliance' ),
				'who'        => __( 'Businesses offering e-commerce and other listed services to consumers', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'consumer_withdrawal',
				'framework'  => 'consumer',
				'date'       => '2026-06-19',
				'title'      => __( 'Online withdrawal function', 'erdo-cra-compliance' ),
				'article'    => __( 'Directive 2011/83/EU Art. 11a', 'erdo-cra-compliance' ),
				'obligation' => __( 'Contracts made online must offer a clearly labelled function to withdraw from them online.', 'erdo-cra-compliance' ),
				'who'        => __( 'Everyone who sells online to consumers', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'ai_transparency',
				'framework'  => 'ai_act',
				'date'       => '2026-08-02',
				'title'      => __( 'AI transparency duties apply', 'erdo-cra-compliance' ),
				'article'    => __( 'AI Act Art. 50, 113', 'erdo-cra-compliance' ),
				'obligation' => __( 'People must be told when they talk to an AI, and AI-generated or manipulated images, audio and video must be disclosed.', 'erdo-cra-compliance' ),
				'who'        => __( 'Providers and users of chatbots and AI-generated content', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'consumer_guarantee_notice',
				'framework'  => 'consumer',
				'date'       => '2026-09-27',
				'title'      => __( 'Legal guarantee notice and green claims', 'erdo-cra-compliance' ),
				'article'    => __( 'Directive (EU) 2024/825 Art. 4; Implementing Regulation (EU) 2025/1960', 'erdo-cra-compliance' ),
				'obligation' => __( 'Shops selling goods must show the official EU notice on the legal guarantee. General environmental claims such as "eco-friendly" need recognised proof.', 'erdo-cra-compliance' ),
				'who'        => __( 'Everyone who sells to consumers', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'ai_marking',
				'framework'  => 'ai_act',
				'date'       => '2026-12-02',
				'title'      => __( 'Older AI generators must mark their output', 'erdo-cra-compliance' ),
				'article'    => __( 'AI Act Art. 50(2), 111(4) (Regulation (EU) 2026/1744)', 'erdo-cra-compliance' ),
				'obligation' => __( 'Generative AI systems that were on the market before 2 August 2026 must mark what they generate in a machine-readable way from this date. This is a duty of the AI provider, not of websites that only publish the content.', 'erdo-cra-compliance' ),
				'who'        => __( 'Providers of generative AI systems', 'erdo-cra-compliance' ),
			),
			array(
				'id'         => 'product_liability',
				'framework'  => 'cra',
				'date'       => '2026-12-09',
				'title'      => __( 'New product liability rules cover software', 'erdo-cra-compliance' ),
				'article'    => __( 'Directive (EU) 2024/2853 Art. 2(1), 4(1)', 'erdo-cra-compliance' ),
				'obligation' => __( 'Software counts as a product: makers can be liable for damage caused by defects in versions placed on the market after this date. Free open-source software supplied outside a commercial activity is excluded. National laws implement the details.', 'erdo-cra-compliance' ),
				'who'        => __( 'Makers of commercial software', 'erdo-cra-compliance' ),
			),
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
	 * Milestones of the frameworks that apply to a profile.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return array[]
	 */
	public static function for_profile( Erdo_CRAGuard_Site_Profile $profile ) {
		return array_values(
			array_filter(
				self::get_milestones(),
				function ( $milestone ) use ( $profile ) {
					return $profile->has_framework( $milestone['framework'] );
				}
			)
		);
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
