<?php
/**
 * Check: online contracts can be withdrawn with a "withdraw from contract" function.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Withdrawal_Function
 *
 * Since 19 June 2026 traders selling to consumers through a website must
 * offer a withdrawal function labelled "withdraw from contract here" (or
 * an unambiguous equivalent), prominently displayed and available
 * throughout the withdrawal period (Directive 2011/83/EU Art. 11a, inserted
 * by Directive (EU) 2023/2673, applicable from 19 June 2026 per its
 * Art. 2(1)).
 *
 * The check looks for a link or button with such a label on the sampled
 * public pages (home, shop, My Account). It cannot see functions that
 * only appear after login; dismiss the finding with that reason if so.
 */
class Erdo_CRAGuard_Check_Withdrawal_Function extends Erdo_CRAGuard_Check {

	/**
	 * Label phrases in EU languages. Only phrases that name the action on the
	 * contract count — a link to a "right of withdrawal" information page is
	 * not the withdrawal function.
	 */
	const PATTERN = '/withdraw from (the |this |your )?contract|cancel (the |this |your )?contract|vertrag (hier )?widerrufen|widerrufsbutton|widerrufsfunktion|se r[eé]tracter du contrat|desistir del contrato|recedere dal contratto|(overeenkomst|contract) (hier )?herroepen|odst[aą]pi[cćeę] od umowy|resolver o contrato|[aå]ngra (k[oö]pet|avtalet)|fortryd (aftalen|k[oø]bet)|peruuta sopimus|odstoupit od smlouvy|s[oö]zle[sş]meden cay/iu';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'consumer.withdrawal_function';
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
		return __( 'Customers can withdraw from contracts online', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Since 19 June 2026, online shops must offer a clearly labelled "withdraw from contract here" function that lets consumers cancel within the withdrawal period as easily as they bought.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'Directive 2011/83/EU Art. 11a (inserted by Directive (EU) 2023/2673)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Add a link labelled "Withdraw from contract here" (in your shop\'s language) in the footer or My Account area. It must open a form asking for the name, the order and an e-mail address, then a "Confirm withdrawal" step, and send an acknowledgement by e-mail.', 'erdo-cra-compliance' );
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

		foreach ( $pages as $page ) {
			foreach ( array_merge( $page['scan']['links'], $page['scan']['buttons'] ) as $control ) {
				if ( preg_match( self::PATTERN, (string) $control['name'] ) ) {
					return Erdo_CRAGuard_Check_Result::pass(
						/* translators: 1: label, 2: page URL */
						sprintf( __( 'Withdrawal function found: "%1$s" on %2$s.', 'erdo-cra-compliance' ), trim( $control['name'] ), $page['url'] )
					);
				}
			}
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_HIGH,
					__( 'No "withdraw from contract" function was found', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %d: number of pages */
						_n( 'No link or button with a withdrawal label was found on the %d page checked. If yours only appears after login, dismiss this finding with that reason.', 'No link or button with a withdrawal label was found on the %d pages checked. If yours only appears after login, dismiss this finding with that reason.', count( $pages ), 'erdo-cra-compliance' ),
						count( $pages )
					),
					array( 'pages' => wp_list_pluck( $pages, 'url' ) )
				),
			)
		);
	}
}
