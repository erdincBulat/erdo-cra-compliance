<?php
/**
 * Check: images, links, buttons and form fields have accessible names.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_A11y_Content
 *
 * Automated checks for missing text alternatives and names:
 *   img_alt   <img> without an alt attribute (alt="" for decorative images is fine)  WCAG 1.1.1 (A)
 *   link_name link with no text, image alt or aria-label                            WCAG 2.4.4 / 4.1.2 (A)
 *   button    button with no text or label                                          WCAG 4.1.2 (A)
 *   label     form field with no label, aria-label, title or placeholder            WCAG 1.3.1 / 3.3.2 (A)
 *   headings  page without a main heading, or heading levels skipped                WCAG 1.3.1 (A, best practice)
 * Tracking pixels (recognised third-party images) are ignored.
 */
class Erdo_CRAGuard_Check_A11y_Content extends Erdo_CRAGuard_Page_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'eaa.content_names';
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
		return __( 'Images, links, buttons and fields have text alternatives', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Screen-reader users only hear what is written: an image without alt text, an icon link without a label or an unlabeled form field leaves them guessing.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'EAA Annex I; EN 301 549 / WCAG 2.1 — 1.1.1, 1.3.1, 2.4.4, 3.3.2, 4.1.2', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Add alt text to meaningful images in the Media Library (use an empty alt for decorative ones), give icon-only links and buttons an aria-label, connect every form field to a visible label, and use one H1 per page with headings in order.', 'erdo-cra-compliance' );
	}

	/**
	 * Inspect one scanned page.
	 *
	 * @param array $page Scanned page.
	 * @return array issue => count
	 */
	protected function inspect( array $page ) {
		$scan = $page['scan'];

		$no_alt = 0;
		foreach ( $scan['images'] as $img ) {
			if ( ! $img['has_alt'] && null === Erdo_CRAGuard_Service_Catalog::match( $img['src'] ) ) {
				++$no_alt;
			}
		}

		$no_name = 0;
		foreach ( $scan['links'] as $link ) {
			if ( '' === $link['name'] && '' !== $link['href'] ) {
				++$no_name;
			}
		}

		$no_button = 0;
		foreach ( $scan['buttons'] as $button ) {
			if ( '' === trim( $button['name'] ) ) {
				++$no_button;
			}
		}

		$no_label = 0;
		foreach ( $scan['fields'] as $field ) {
			if ( ! $field['labelled'] ) {
				++$no_label;
			}
		}

		$heading_issue = 0;
		$levels        = wp_list_pluck( $scan['headings'], 'level' );
		if ( ! in_array( 1, $levels, true ) ) {
			$heading_issue = 1;
		} else {
			$previous = 0;
			foreach ( $levels as $level ) {
				if ( $previous && $level > $previous + 1 ) {
					$heading_issue = 1;
					break;
				}
				$previous = $level;
			}
		}

		return array(
			'img_alt'   => $no_alt,
			'link_name' => $no_name,
			'button'    => $no_button,
			'label'     => $no_label,
			'headings'  => $heading_issue,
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
			case 'img_alt':
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					/* translators: %d: count */
					sprintf( _n( '%d image has no alt attribute', '%d images have no alt attribute', $count, 'erdo-cra-compliance' ), $count ),
					__( 'Images without an alt attribute are announced by file name or skipped.', 'erdo-cra-compliance' ),
				);
			case 'link_name':
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					/* translators: %d: count */
					sprintf( _n( '%d link has no accessible name', '%d links have no accessible name', $count, 'erdo-cra-compliance' ), $count ),
					__( 'These links contain no text, image alt text or aria-label (often icon or logo links).', 'erdo-cra-compliance' ),
				);
			case 'button':
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					/* translators: %d: count */
					sprintf( _n( '%d button has no accessible name', '%d buttons have no accessible name', $count, 'erdo-cra-compliance' ), $count ),
					__( 'These buttons have no text or label (often icon buttons such as menu toggles).', 'erdo-cra-compliance' ),
				);
			case 'label':
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					/* translators: %d: count */
					sprintf( _n( '%d form field has no label', '%d form fields have no label', $count, 'erdo-cra-compliance' ), $count ),
					__( 'These fields have no label, aria-label, title or placeholder.', 'erdo-cra-compliance' ),
				);
			default:
				return array(
					Erdo_CRAGuard_Finding::SEVERITY_LOW,
					/* translators: %d: number of pages */
					sprintf( _n( '%d page has a confusing heading structure', '%d pages have a confusing heading structure', $pages, 'erdo-cra-compliance' ), $pages ),
					__( 'There is no main (H1) heading, or heading levels are skipped (for example H2 followed by H4).', 'erdo-cra-compliance' ),
				);
		}
	}
}
