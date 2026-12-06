<?php
/**
 * Check: page language, title, zoom and autoplay (basic WCAG items).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_A11y_Page_Basics
 *
 * Automated, page-level WCAG 2.1 checks:
 *   lang      <html lang> missing                       (WCAG 3.1.1, level A)
 *   title     <title> missing or empty                   (WCAG 2.4.2, level A)
 *   zoom      viewport blocks zooming                    (WCAG 1.4.4, level AA)
 *   autoplay  audio/video autoplays with sound           (WCAG 1.4.2, level A)
 * Automated checks find only part of the accessibility problems a site
 * can have; a manual review is still needed for conformance.
 */
class Erdo_CRAGuard_Check_A11y_Page_Basics extends Erdo_CRAGuard_Page_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'eaa.page_basics';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'eaa';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Pages declare their language and title and allow zooming', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Screen readers need the page language to pronounce text correctly and the title to tell pages apart; people with low vision need to zoom; unexpected sound stops screen-reader users from hearing anything else.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'EAA Annex I; EN 301 549 / WCAG 2.1 — 1.4.2, 1.4.4, 2.4.2, 3.1.1', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Most of these come from the theme: make sure it outputs language_attributes() on <html> and a document title, remove "user-scalable=no" and "maximum-scale" from the viewport tag, and do not autoplay media with sound.', 'erdo-cra-compliance' );
	}

	/**
	 * Inspect one scanned page.
	 *
	 * @param array $page Scanned page.
	 * @return array issue => count
	 */
	protected function inspect( array $page ) {
		$scan     = $page['scan'];
		$viewport = strtolower( (string) $scan['viewport'] );
		$zoom     = false !== strpos( str_replace( ' ', '', $viewport ), 'user-scalable=no' ) || false !== strpos( str_replace( ' ', '', $viewport ), 'user-scalable=0' );
		if ( preg_match( '/maximum-scale\s*=\s*([0-9.]+)/', $viewport, $m ) && (float) $m[1] < 2 ) {
			$zoom = true;
		}

		$autoplay = 0;
		foreach ( $scan['media'] as $media ) {
			if ( $media['autoplay'] && ( 'audio' === $media['tag'] || ! $media['muted'] ) ) {
				++$autoplay;
			}
		}

		return array(
			'lang'     => ( null === $scan['lang'] || '' === $scan['lang'] ) ? 1 : 0,
			'title'    => '' === $scan['title'] ? 1 : 0,
			'zoom'     => $zoom ? 1 : 0,
			'autoplay' => $autoplay,
		);
	}

	/**
	 * Describe an issue.
	 *
	 * @param string $issue Issue key.
	 * @param int    $count Occurrences.
	 * @param int    $pages Pages affected.
	 * @return array [ severity, title, details ]
	 */
	protected function describe( $issue, $count, $pages ) {
		switch ( $issue ) {
			case 'lang':
				return array( Erdo_CRAGuard_Finding::SEVERITY_MEDIUM, __( 'Pages do not declare their language', 'erdo-cra-compliance' ), __( 'The <html> element has no lang attribute.', 'erdo-cra-compliance' ) );
			case 'title':
				return array( Erdo_CRAGuard_Finding::SEVERITY_MEDIUM, __( 'Pages have no title', 'erdo-cra-compliance' ), __( 'The <title> element is missing or empty.', 'erdo-cra-compliance' ) );
			case 'zoom':
				return array( Erdo_CRAGuard_Finding::SEVERITY_MEDIUM, __( 'Zooming is blocked on mobile', 'erdo-cra-compliance' ), __( 'The viewport tag disables or limits zooming.', 'erdo-cra-compliance' ) );
			default:
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'Media plays automatically with sound', 'erdo-cra-compliance' ),
					/* translators: %d: number of media elements */
					sprintf( _n( '%d audio or video element autoplays without being muted.', '%d audio or video elements autoplay without being muted.', $count, 'erdo-cra-compliance' ), $count ),
				);
		}
	}
}
