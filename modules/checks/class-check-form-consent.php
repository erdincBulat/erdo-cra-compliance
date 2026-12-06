<?php
/**
 * Check: forms that collect personal data link to the privacy policy.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Form_Consent
 *
 * Looks at the forms on the sampled pages (home, pages that contain a
 * form shortcode or block, …) as a visitor sees them. A form that asks
 * for personal data (e-mail, name, phone or free text) should link to the
 * privacy policy or carry a consent checkbox. Search forms are ignored.
 * When no page can be loaded, active form plugins are listed for manual
 * review instead.
 */
class Erdo_CRAGuard_Check_Form_Consent extends Erdo_CRAGuard_Check {

	/**
	 * Form plugins: slug => label.
	 *
	 * @var array
	 */
	const FORM_PLUGINS = array(
		'contact-form-7'   => 'Contact Form 7',
		'wpforms-lite'     => 'WPForms Lite',
		'wpforms'          => 'WPForms',
		'ninja-forms'      => 'Ninja Forms',
		'gravityforms'     => 'Gravity Forms',
		'formidable'       => 'Formidable Forms',
		'fluentform'       => 'Fluent Forms',
		'ws-form'          => 'WS Form',
		'happyforms'       => 'HappyForms',
		'forminator'       => 'Forminator',
		'everest-forms'    => 'Everest Forms',
		'elementor-pro'    => 'Elementor Pro forms',
		'mailchimp-for-wp' => 'MC4WP: Mailchimp for WordPress',
		'woocommerce'      => 'WooCommerce checkout',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.form_consent';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'gdpr';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Forms inform users before collecting their data', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Contact, newsletter and checkout forms collect personal data. People must be informed (usually with a link to the privacy policy) and, for marketing, give separate consent.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 6, 7 and 13', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Add a privacy-policy notice to each form, and an unticked opt-in checkbox for newsletters or marketing.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$pages = Erdo_CRAGuard_Page_Sampler::get_scanned();
		if ( empty( $pages ) ) {
			return $this->plugin_fallback();
		}

		$findings = array();
		$checked  = 0;
		foreach ( $pages as $page ) {
			foreach ( $page['scan']['forms'] as $form ) {
				if ( ! self::collects_personal_data( $form['fields'] ) ) {
					continue;
				}
				++$checked;
				if ( $form['has_privacy_link'] || $form['has_checkbox'] || self::mentions_privacy( $form['text'] ) ) {
					continue;
				}
				$path       = (string) wp_parse_url( $page['url'], PHP_URL_PATH );
				$findings[] = $this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					/* translators: %s: page URL */
					sprintf( __( 'A form on %s collects personal data without a privacy notice', 'erdo-cra-compliance' ), $page['url'] ),
					'page:' . ( '' !== $path ? $path : '/' ),
					__( 'The form asks for personal data but neither links to the privacy policy nor has a consent checkbox.', 'erdo-cra-compliance' ),
					array(
						'url'    => $page['url'],
						'fields' => array_values( array_unique( $form['fields'] ) ),
					)
				);
				break; // One finding per page is enough to act on.
			}
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			$findings,
			empty( $findings )
				? ( $checked
					/* translators: %d: number of forms */
					? sprintf( _n( '%d form checked; it informs users about data processing.', '%d forms checked; all inform users about data processing.', $checked, 'erdo-cra-compliance' ), $checked )
					: __( 'No forms collecting personal data were found on the sampled pages.', 'erdo-cra-compliance' ) )
				: ''
		);
	}

	/**
	 * Whether the form's fields collect personal data.
	 *
	 * @param string[] $fields Field types.
	 * @return bool
	 */
	private static function collects_personal_data( array $fields ) {
		$personal = array_intersect( $fields, array( 'email', 'text', 'tel', 'textarea', 'number', 'date', 'file' ) );
		$search   = array_diff( $fields, array( 'search' ) );
		return ! empty( $personal ) && ! empty( $search );
	}

	/**
	 * Whether the form's own text refers to privacy/data protection.
	 *
	 * @param string $text Text inside the form.
	 * @return bool
	 */
	private static function mentions_privacy( $text ) {
		return (bool) preg_match( '/privacy|data protection|datenschutz|confidentialit|privacidad|privacy|gizlilik|kvkk|prywatno|ochrana osobn|adatvédel/iu', (string) $text );
	}

	/**
	 * Manual-review note based on installed form plugins.
	 *
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private function plugin_fallback() {
		$active = Erdo_CRAGuard_Environment::get_active_plugin_slugs();
		$forms  = array_values( array_intersect_key( self::FORM_PLUGINS, array_flip( $active ) ) );

		if ( empty( $forms ) ) {
			$reason = Erdo_CRAGuard_Page_Sampler::failure_reason();
			return Erdo_CRAGuard_Check_Result::not_checked( null !== $reason ? $reason : __( 'No public page could be loaded.', 'erdo-cra-compliance' ) );
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_INFO,
					__( 'Review your forms for privacy notices', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %s: plugin names */
						__( 'The pages could not be loaded to check them. Forms from %s collect personal data: check that each one links to your privacy policy.', 'erdo-cra-compliance' ),
						implode( ', ', $forms )
					),
					array( 'plugins' => $forms )
				),
			)
		);
	}
}
