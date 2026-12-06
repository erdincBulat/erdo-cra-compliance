<?php
/**
 * Check: accessibility information is published, and overlays are not relied on.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_A11y_Statement
 *
 * Two findings:
 *   statement  no page about accessibility was found                  — medium
 *   overlay    an accessibility overlay widget is used                — info
 *
 * The EAA requires service providers to explain how their service meets
 * the accessibility requirements (Art. 13(2) and Annex V), usually in an
 * accessibility statement. Overlay widgets change how the page looks for
 * the visitor who turns them on; they do not fix the underlying markup,
 * so they cannot make a site conform on their own.
 */
class Erdo_CRAGuard_Check_A11y_Statement extends Erdo_CRAGuard_Check {

	/**
	 * Words for "accessibility" in EU languages, matched in page titles and link text.
	 */
	const PATTERN = '/accessib|barrierefrei|barrierefreiheit|accesibilidad|toegankelijk|eri[sş]ilebilir|dost[eę]pno|p[rř][ií]stupnost|tillg[aä]nglighet|tilg[aæ]ngelighed|saavutettav|hozz[aá]f[eé]rhet|accesibilitat|pristupa[cč]n|dostopnost|ligip[aä][aä]setav|prieinamum|pieejam[iī]b|προσβασιμ|достъпност/iu';

	/**
	 * Overlay widget plugins (slugs verified on WordPress.org): slug => label.
	 *
	 * @var array
	 */
	const OVERLAY_PLUGINS = array(
		'accessibe'                    => 'accessiBe',
		'userway-accessibility-widget' => 'UserWay',
		'pojo-accessibility'           => 'Ally widget',
		'accessibility-onetap'         => 'OneTap',
		'equalweb'                     => 'EqualWeb',
		'accessibility-widget'         => 'AccessiYes',
		'sogo-accessibility'           => 'SOGO Accessibility',
	);

	/**
	 * Overlay scripts: URL fragment => label.
	 *
	 * @var array
	 */
	const OVERLAY_SCRIPTS = array(
		'acsbapp.com'      => 'accessiBe',
		'cdn.userway.org'  => 'UserWay',
		'cdn.equalweb.com' => 'EqualWeb',
		'audioeye.com'     => 'AudioEye',
		'maxaccess.io'     => 'Max Access',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'eaa.statement';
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
		return __( 'Accessibility information is published', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Service providers covered by the European Accessibility Act must tell customers how their service meets the accessibility requirements, usually in an accessibility statement linked from every page.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'EAA Art. 13(2), Annex V', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Publish an accessibility statement (what you checked, what is known not to work yet, and how to report a barrier) and link it in the footer. Fix the underlying issues instead of relying on an overlay widget.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$findings = array();
		$pages    = Erdo_CRAGuard_Page_Sampler::get_scanned();

		$statement = $this->find_statement_page();
		if ( null === $statement ) {
			foreach ( $pages as $page ) {
				foreach ( $page['scan']['links'] as $link ) {
					if ( preg_match( self::PATTERN, $link['name'] ) ) {
						$statement = $link['href'];
						break 2;
					}
				}
			}
		}

		if ( null === $statement ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'No accessibility statement was found', 'erdo-cra-compliance' ),
				'statement',
				__( 'No published page and no link on the sampled pages refers to accessibility.', 'erdo-cra-compliance' )
			);
		}

		$overlays = $this->find_overlays( $pages );
		if ( ! empty( $overlays ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_INFO,
				__( 'An accessibility overlay widget is used', 'erdo-cra-compliance' ),
				'overlay',
				sprintf(
					/* translators: %s: widget names */
					__( '%s is active. Overlays do not change the underlying page, so they do not make a site accessible by themselves — keep fixing the issues found by the other checks.', 'erdo-cra-compliance' ),
					implode( ', ', $overlays )
				),
				array( 'overlays' => $overlays )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			/* translators: %s: URL or page title */
			null !== $statement ? sprintf( __( 'Accessibility information found: %s', 'erdo-cra-compliance' ), $statement ) : ''
		);
	}

	/**
	 * Permalink of a published page whose title is about accessibility.
	 *
	 * @return string|null
	 */
	private function find_statement_page() {
		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one ids-only query per scan.
				'fields'         => 'ids',
				'has_password'   => false,
			)
		);
		foreach ( $ids as $id ) {
			if ( preg_match( self::PATTERN, get_the_title( $id ) ) ) {
				return (string) get_permalink( $id );
			}
		}
		return null;
	}

	/**
	 * Overlay widgets from active plugins or page scripts.
	 *
	 * @param array[] $pages Scanned pages.
	 * @return string[]
	 */
	private function find_overlays( array $pages ) {
		$found = array_values( array_intersect_key( self::OVERLAY_PLUGINS, array_flip( Erdo_CRAGuard_Environment::get_active_plugin_slugs() ) ) );
		foreach ( $pages as $page ) {
			foreach ( $page['scan']['scripts'] as $script ) {
				foreach ( self::OVERLAY_SCRIPTS as $fragment => $label ) {
					if ( false !== stripos( $script['src'], $fragment ) ) {
						$found[] = $label;
					}
				}
			}
		}
		return array_values( array_unique( $found ) );
	}
}
