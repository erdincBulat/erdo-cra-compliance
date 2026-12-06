<?php
/**
 * Check: shop prices are shown including taxes.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Price_Display
 *
 * Consumers must see the final selling price including VAT and all other
 * taxes (Directive 98/6/EC Art. 2(a) and 3; Directive 2005/29/EC Annex I).
 * Reads WooCommerce's tax display setting; applies only when WooCommerce
 * calculates taxes (a shop exempt from charging VAT has nothing to add).
 */
class Erdo_CRAGuard_Check_Price_Display extends Erdo_CRAGuard_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'consumer.price_display';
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
		return __( 'Prices are shown including VAT', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Consumers must see the total price they will pay, including VAT, wherever a price is shown — not only at checkout.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'Directive 98/6/EC Art. 2(a), 3; Directive 2011/83/EU Art. 6(1)(e)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Under WooCommerce → Settings → Tax, set "Display prices in the shop" to "Including tax" (and the same for cart and checkout).', 'erdo-cra-compliance' );
	}

	/**
	 * Only with WooCommerce calculating taxes.
	 *
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return bool
	 */
	public function applies( Erdo_CRAGuard_Site_Profile $profile ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return in_array( 'woocommerce', Erdo_CRAGuard_Environment::get_active_plugin_slugs(), true )
			&& 'yes' === get_option( 'woocommerce_calc_taxes' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$shop = (string) get_option( 'woocommerce_tax_display_shop', 'excl' );
		$cart = (string) get_option( 'woocommerce_tax_display_cart', 'excl' );

		$excl = array();
		if ( 'excl' === $shop ) {
			$excl[] = __( 'shop pages', 'erdo-cra-compliance' );
		}
		if ( 'excl' === $cart ) {
			$excl[] = __( 'cart and checkout', 'erdo-cra-compliance' );
		}

		if ( empty( $excl ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'Prices are displayed including tax.', 'erdo-cra-compliance' ) );
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					__( 'Prices are shown without VAT', 'erdo-cra-compliance' ),
					'',
					/* translators: %s: where */
					sprintf( __( 'WooCommerce shows prices excluding tax on: %s.', 'erdo-cra-compliance' ), implode( ', ', $excl ) ),
					array(
						'shop' => $shop,
						'cart' => $cart,
					)
				),
			)
		);
	}
}
