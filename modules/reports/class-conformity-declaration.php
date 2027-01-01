<?php
/**
 * EU declaration of conformity template (CRA).
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Conformity_Declaration
 *
 * The eight points of CRA Annex V, in order, for a software product. v1
 * declared the website itself and mixed in GDPR and NIS2, which have no
 * declaration of conformity. English on purpose: the manufacturer must
 * provide it in the languages each Member State requires (Art. 28(2)).
 */
class Erdo_CRAGuard_Conformity_Declaration {

	/**
	 * Generate the template.
	 *
	 * @return string Plain text.
	 */
	public function generate() {
		$products = $this->products();

		$lines = array(
			'EU DECLARATION OF CONFORMITY',
			'(Regulation (EU) 2024/2847, Cyber Resilience Act, Article 28 and Annex V)',
			'',
			'TEMPLATE. Sign it only after you have completed the conformity assessment and',
			'the technical documentation (Article 31, Annex VII). One declaration per product.',
			'',
			'1. Product with digital elements',
			'   Name and type:          ' . ( $products ? $products[0] : '[PRODUCT NAME, TYPE]' ),
			'   Unique identification:  [VERSION, RELEASE OR BATCH]',
			'',
			'2. Manufacturer or authorised representative',
			'   Name:                   [COMPANY OR PERSON]',
			'   Address:                [POSTAL ADDRESS]',
			'',
			'3. This declaration of conformity is issued under the sole responsibility of the',
			'   manufacturer.',
			'',
			'4. Object of the declaration',
			'   [DESCRIPTION THAT ALLOWS THE PRODUCT TO BE TRACED]',
			'',
			'5. The object of the declaration described above is in conformity with the',
			'   relevant Union harmonisation legislation:',
			'   Regulation (EU) 2024/2847 (Cyber Resilience Act)',
			'   [OTHER LEGISLATION, IF ANY]',
			'',
			'6. Harmonised standards, common specifications or cybersecurity certification used',
			'   [REFERENCES, OR "NONE"]',
			'',
			'7. Conformity assessment',
			'   Procedure:              [E.G. INTERNAL CONTROL, MODULE A (ANNEX VIII)]',
			'   Notified body:          [NAME, NUMBER AND CERTIFICATE, OR "NOT APPLICABLE"]',
			'',
			'8. Signed for and on behalf of: [MANUFACTURER]',
			'   Place and date of issue:',
			'   Name, function:',
			'   Signature:',
		);

		if ( count( $products ) > 1 ) {
			$lines[] = '';
			$lines[] = 'Your other products need their own declaration: ' . implode( ', ', array_slice( $products, 1 ) ) . '.';
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Names of the user's own products chosen in Setup.
	 *
	 * @return string[]
	 */
	private function products() {
		$chosen = (array) get_option( 'erdo_craguard_products', array() );
		$names  = array();
		foreach ( Erdo_CRAGuard_Environment::get_installed_plugins() as $plugin ) {
			if ( in_array( 'plugin:' . $plugin['slug'], $chosen, true ) ) {
				$names[] = $plugin['name'] . ', WordPress plugin';
			}
		}
		foreach ( Erdo_CRAGuard_Environment::get_installed_themes() as $theme ) {
			if ( in_array( 'theme:' . $theme['slug'], $chosen, true ) ) {
				$names[] = $theme['name'] . ', WordPress theme';
			}
		}
		return $names;
	}
}
