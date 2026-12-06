<?php
/**
 * Check: legal information pages an online shop needs.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Shop_Legal_Pages
 *
 * Findings by subject:
 *   imprint     provider information (name, address, e-mail, register, VAT ID)
 *               — Directive 2000/31/EC Art. 5; a dedicated page is required
 *               by law in DE/AT, common practice elsewhere            — medium
 *   withdrawal  withdrawal / returns policy — Directive 2011/83/EU Art. 6(1)(h) — medium
 *   terms       terms and conditions — low (the information may also be
 *               given at checkout)
 *   odr         outdated link to the EU ODR platform, which closed on
 *               20 July 2025 (Regulation (EU) 2024/3228)                — low
 *
 * Pages are found through WooCommerce's page settings and by title
 * (common names in EU languages).
 */
class Erdo_CRAGuard_Check_Shop_Legal_Pages extends Erdo_CRAGuard_Check {

	const IMPRINT    = '/impressum|imprint|legal notice|legal information|mentions l[eé]gales|aviso legal|note legali|colofon|informacje prawne|k[uü]nye|yasal bilgi|tiedot palveluntarjoajasta|kolofon/iu';
	const WITHDRAWAL = '/withdraw|refund|\breturns?\b|widerruf|r[uü]ckgabe|r[eé]tractation|\bretours?\b|desistimiento|devoluci|recesso|\bresi?\b|herroep|odst[aą]pienie|\bzwrot|devolu[cç]|[aå]ngerr[aä]tt|fortrydelse|\biade\b|cayma/iu';
	const TERMS      = '/terms|conditions|agb|gesch[aä]ftsbedingungen|cgv|conditions g[eé]n[eé]rales|t[eé]rminos|condizioni|voorwaarden|regulamin|termos|villkor|vilk[aå]r|s[oö]zle[sş]me|[sş]artlar/iu';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'consumer.legal_pages';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'consumer';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Shop legal information is published', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Online sellers must tell consumers who they are and how to contact them, explain the right of withdrawal before the purchase, and keep that information easy to find.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'Directive 2000/31/EC Art. 5; Directive 2011/83/EU Art. 6; Regulation (EU) 2024/3228', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Publish a legal notice / imprint, a withdrawal and returns policy and your terms, link them in the footer, and set them under WooCommerce → Settings → Advanced. Remove any link to the EU ODR platform (ec.europa.eu/consumers/odr), which no longer exists.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$titles = $this->published_page_titles();

		$terms  = $this->woo_page( 'woocommerce_terms_page_id' );
		$refund = $this->woo_page( 'woocommerce_refund_returns_page_id' );

		$findings = array();

		if ( ! $this->any_title( $titles, self::IMPRINT ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'No legal notice / imprint page was found', 'erdo-cra-compliance' ),
				'imprint',
				__( 'Consumers must find your company name, postal address, e-mail address and, where applicable, trade register and VAT number easily.', 'erdo-cra-compliance' )
			);
		}

		if ( ! $refund && ! $this->any_title( $titles, self::WITHDRAWAL ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
				__( 'No withdrawal or returns policy was found', 'erdo-cra-compliance' ),
				'withdrawal',
				__( 'Consumers must be told about the 14-day right of withdrawal, how to use it and who pays for returns before they buy.', 'erdo-cra-compliance' )
			);
		}

		if ( ! $terms && ! $this->any_title( $titles, self::TERMS ) ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_LOW,
				__( 'No terms and conditions page was found', 'erdo-cra-compliance' ),
				'terms',
				__( 'Terms are not always mandatory, but they are the usual place for the information consumers must get before buying.', 'erdo-cra-compliance' )
			);
		}

		if ( $this->links_to_odr() ) {
			$findings[] = $this->finding(
				Erdo_CRAGuard_Finding::SEVERITY_LOW,
				__( 'The site still links to the closed EU ODR platform', 'erdo-cra-compliance' ),
				'odr',
				__( 'The EU online dispute resolution platform was shut down on 20 July 2025 and the duty to link to it ended. Remove the link and the related text.', 'erdo-cra-compliance' )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings ) ? __( 'Legal notice, withdrawal policy and terms were found, and there is no outdated ODR link.', 'erdo-cra-compliance' ) : ''
		);
	}

	/**
	 * Whether a WooCommerce page setting points at a published page.
	 *
	 * @param string $option Option name.
	 * @return bool
	 */
	private function woo_page( $option ) {
		$id = (int) get_option( $option );
		return $id > 0 && 'publish' === get_post_status( $id );
	}

	/**
	 * Titles of published pages.
	 *
	 * @return string[]
	 */
	private function published_page_titles() {
		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one ids-only query per scan.
				'fields'         => 'ids',
			)
		);
		return array_map( 'get_the_title', $ids );
	}

	/**
	 * Whether any title matches.
	 *
	 * @param string[] $titles  Titles.
	 * @param string   $pattern Regex.
	 * @return bool
	 */
	private function any_title( array $titles, $pattern ) {
		foreach ( $titles as $title ) {
			if ( preg_match( $pattern, $title ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a sampled page or a published page links to the ODR platform.
	 *
	 * @return bool
	 */
	private function links_to_odr() {
		foreach ( Erdo_CRAGuard_Page_Sampler::get_scanned() as $page ) {
			foreach ( $page['scan']['links'] as $link ) {
				if ( false !== stripos( $link['href'], 'ec.europa.eu/consumers/odr' ) ) {
					return true;
				}
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s LIMIT 1",
				'%' . $wpdb->esc_like( 'ec.europa.eu/consumers/odr' ) . '%'
			)
		);
		return null !== $found;
	}
}
