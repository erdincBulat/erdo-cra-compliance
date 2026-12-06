<?php
/**
 * Base class for checks that read the sampled public pages.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Page_Check
 *
 * Subclasses implement inspect() for one page and return issue keys with
 * a count; this class runs it over every sampled page, reports "not
 * checked" when no page could be loaded, and turns the totals into one
 * finding per issue (listing the pages it appears on).
 */
abstract class Erdo_CRAGuard_Page_Check extends Erdo_CRAGuard_Check {

	/**
	 * Inspect one scanned page.
	 *
	 * @param array $page Page from Erdo_CRAGuard_Page_Sampler::get_scanned().
	 * @return array issue key => count (0 or missing = no issue).
	 */
	abstract protected function inspect( array $page );

	/**
	 * Describe an issue.
	 *
	 * @param string $issue Issue key.
	 * @param int    $count Total occurrences.
	 * @param int    $pages Number of pages affected.
	 * @return array [ severity, title, details ]
	 */
	abstract protected function describe( $issue, $count, $pages );

	/**
	 * Note when nothing was found.
	 *
	 * @param int $pages Number of pages checked.
	 * @return string
	 */
	protected function pass_note( $pages ) {
		/* translators: %d: number of pages */
		return sprintf( _n( '%d page checked; no problems found.', '%d pages checked; no problems found.', $pages, 'erdo-cra-compliance' ), $pages );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$pages = Erdo_CRAGuard_Page_Sampler::get_scanned();
		if ( empty( $pages ) ) {
			$reason = Erdo_CRAGuard_Page_Sampler::failure_reason();
			return Erdo_CRAGuard_Check_Result::not_checked( null !== $reason ? $reason : __( 'No public page could be loaded.', 'erdo-cra-compliance' ) );
		}

		$totals = array();
		foreach ( $pages as $page ) {
			foreach ( $this->inspect( $page ) as $issue => $count ) {
				if ( (int) $count <= 0 ) {
					continue;
				}
				if ( ! isset( $totals[ $issue ] ) ) {
					$totals[ $issue ] = array(
						'count' => 0,
						'pages' => array(),
					);
				}
				$totals[ $issue ]['count']  += (int) $count;
				$totals[ $issue ]['pages'][] = $page['url'];
			}
		}

		$findings = array();
		foreach ( $totals as $issue => $total ) {
			list( $severity, $title, $details ) = $this->describe( $issue, $total['count'], count( $total['pages'] ) );
			$findings[]                         = $this->finding(
				$severity,
				$title,
				$issue,
				/* translators: 1: issue details, 2: page URLs */
				sprintf( __( '%1$s Pages: %2$s', 'erdo-cra-compliance' ), $details, implode( ', ', $total['pages'] ) ),
				array(
					'count' => $total['count'],
					'pages' => $total['pages'],
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings( $findings, empty( $findings ) ? $this->pass_note( count( $pages ) ) : '' );
	}
}
