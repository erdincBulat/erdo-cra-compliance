<?php
/**
 * Check: shops selling goods show the EU harmonised notice on the legal guarantee.
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Guarantee_Notice
 *
 * Since 27 September 2026 traders selling goods at a distance must remind
 * consumers of the legal guarantee of conformity "in a prominent manner,
 * using the harmonised notice" (Directive 2011/83/EU Art. 6(1)(l) and 22a,
 * as amended by Directive (EU) 2024/825). Design and content are fixed by
 * Implementing Regulation (EU) 2025/1960, Annex I.
 *
 * The notice is an image, so it is recognised by its alt text or file name
 * on the sampled pages. Own wording about the guarantee is reported
 * separately, because it does not replace the official notice. Checkout
 * pages can't be sampled (they need a basket); the finding says so.
 */
class Erdo_CRAGuard_Check_Guarantee_Notice extends Erdo_CRAGuard_Check {

	/**
	 * Alt texts / file names of the notice.
	 */
	const NOTICE = '/harmoni[sz]ed[-_ ]?notice|legal[-_ ]guarantee|guarantee[-_ ]of[-_ ]conformity|gew(ä|ae)hrleistung|garantie[-_ ]l(é|e)gale|garant(í|i)a[-_ ]legal|garanzia[-_ ]legale|wettelijke[-_ ]garantie|gwarancj\w*[-_ ]prawn|r(ę|e)kojmi|garantia[-_ ]legal/iu';

	/**
	 * Own wording about the guarantee in page text.
	 */
	const TEXT = '/legal guarantee|guarantee of conformity|gesetzliche\w* (gewährleistung|mängelhaftung)|garantie légale|garantía legal|garanzia legale|wettelijke garantie|rękojmi|garantia legal/iu';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'consumer.guarantee_notice';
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
		return __( 'The EU legal guarantee notice is shown', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Since 27 September 2026, shops selling goods to consumers must show the official EU notice about the two-year legal guarantee before the purchase. Its design and text are fixed by law; your own wording does not replace it.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'Directive 2011/83/EU Art. 6(1)(l) and 22a (Directive (EU) 2024/825); Implementing Regulation (EU) 2025/1960', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Take the official notice in your shop\'s language from Implementing Regulation (EU) 2025/1960 and show it unchanged on product pages or at checkout, where buyers see it before they order. Give the image a descriptive alt text such as "Legal guarantee of conformity".', 'erdo-cra-compliance' );
	}

	/**
	 * Only for WooCommerce shops that sell physical goods.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return bool
	 */
	public function applies( Erdo_CRAGuard_Site_Profile $profile ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return Erdo_CRAGuard_Environment::sells_goods();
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

		$mentioned = '';
		foreach ( $pages as $page ) {
			foreach ( $page['scan']['images'] as $image ) {
				$file = rawurldecode( wp_basename( (string) wp_parse_url( (string) $image['src'], PHP_URL_PATH ) ) );
				if ( preg_match( self::NOTICE, (string) $image['alt'] . ' ' . $file ) ) {
					return Erdo_CRAGuard_Check_Result::pass(
						/* translators: %s: page URL */
						sprintf( __( 'An image that looks like the legal guarantee notice was found on %s. Check that it is the official, unchanged version.', 'erdo-cra-compliance' ), $page['url'] )
					);
				}
			}
			if ( '' === $mentioned && preg_match( self::TEXT, $page['scan']['text'] ) ) {
				$mentioned = $page['url'];
			}
		}

		$evidence = array( 'pages' => wp_list_pluck( $pages, 'url' ) );

		if ( '' !== $mentioned ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_LOW,
						__( 'The legal guarantee is mentioned, but the official EU notice was not recognised', 'erdo-cra-compliance' ),
						'',
						/* translators: %s: page URL */
						sprintf( __( '%s mentions the guarantee in your own words. The law requires the official notice in its fixed design. If you show it at checkout, dismiss this finding with that reason.', 'erdo-cra-compliance' ), $mentioned ),
						$evidence
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'The EU legal guarantee notice was not found', 'erdo-cra-compliance' ),
					'',
					__( 'The notice was not recognised on the sampled shop and product pages. The checkout could not be checked because it needs a basket: if you show the notice there, dismiss this finding with that reason.', 'erdo-cra-compliance' ),
					$evidence
				),
			)
		);
	}
}
