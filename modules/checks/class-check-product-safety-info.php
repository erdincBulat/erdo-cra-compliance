<?php
/**
 * Check: product offers name the manufacturer and its contact details (GPSR).
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Product_Safety_Info
 *
 * Since 13 December 2024 every online offer of a consumer product must
 * "clearly and visibly indicate" the manufacturer's name, postal and
 * electronic address, the EU responsible person if the manufacturer is
 * outside the EU, product identification and any safety warnings
 * (Regulation (EU) 2023/988 Art. 19).
 *
 * The check reads one product page as a visitor sees it. It can tell that
 * nothing about a manufacturer is shown; it cannot tell whether what is
 * shown is complete or correct, and its pass note says so.
 */
class Erdo_CRAGuard_Check_Product_Safety_Info extends Erdo_CRAGuard_Check {

	const MAKER = '/manufacturer|responsible person|hersteller|verantwortliche person|fabricant|personne responsable|fabricante|persona responsable|fabbricante|produttore|persona responsabile|fabrikant|verantwoordelijke persoon|producent|osoba odpowiedzialna|pessoa respons[aá]vel|tillverkare|valmistaja|v[yý]robce|gy[aá]rt[oó]|produc[aă]tor|κατασκευαστ/iu';

	const EMAIL = '/[a-z0-9._%+-]+\s?(@|\(at\)|\[at\])\s?[a-z0-9.-]+\.[a-z]{2,}/iu';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'consumer.product_safety_info';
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
		return __( 'Product pages name the manufacturer', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Every online offer of a consumer product must show who made it and how to reach them, the responsible person in the EU if the maker is outside it, and any safety warnings.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'General Product Safety Regulation (EU) 2023/988 Art. 19', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Add the manufacturer\'s name, postal address and e-mail or website to every product page, plus the EU responsible person for makers outside the EU and the safety warnings from the packaging. Product attributes, a product tab or a GPSR plugin all work.', 'erdo-cra-compliance' );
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
		$product = null;
		foreach ( Erdo_CRAGuard_Page_Sampler::get_scanned() as $page ) {
			if ( 'product' === $page['kind'] ) {
				$product = $page;
				break;
			}
		}
		if ( null === $product ) {
			$reason = Erdo_CRAGuard_Page_Sampler::failure_reason();
			return Erdo_CRAGuard_Check_Result::not_checked( null !== $reason ? $reason : __( 'No product page could be loaded.', 'erdo-cra-compliance' ) );
		}

		$text     = $product['scan']['text'];
		$evidence = array( 'pages' => array( $product['url'] ) );

		if ( ! preg_match( self::MAKER, $text, $match, PREG_OFFSET_CAPTURE ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
						__( 'No manufacturer details were found on a product page', 'erdo-cra-compliance' ),
						'',
						/* translators: %s: product page URL */
						sprintf( __( 'One product page was checked as a sample: %s. If it is missing there, check your other products too.', 'erdo-cra-compliance' ), $product['url'] ),
						$evidence
					),
				)
			);
		}

		// The contact details belong next to the name; an address in the footer is the shop's own.
		$nearby = Erdo_CRAGuard_Html_Scan::cut( substr( $text, $match[0][1] ), 600 );
		if ( ! preg_match( self::EMAIL, $nearby ) && ! preg_match( '/https?:\/\/|www\./i', $nearby ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_LOW,
						__( 'A manufacturer is named, but no e-mail or web address was found next to it', 'erdo-cra-compliance' ),
						'',
						/* translators: %s: product page URL */
						sprintf( __( 'The offer must show a postal and an electronic address. Checked page: %s.', 'erdo-cra-compliance' ), $product['url'] ),
						$evidence
					),
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::pass(
			/* translators: %s: product page URL */
			sprintf( __( 'The sampled product page names a manufacturer with contact details: %s. Whether they are complete and correct for every product was not checked.', 'erdo-cra-compliance' ), $product['url'] )
		);
	}
}
