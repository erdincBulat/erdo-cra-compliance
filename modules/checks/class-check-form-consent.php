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
 * For now this can only see that form plugins are active, not how each
 * form is built, so it reports a manual-review note (info) rather than a
 * deduction. v1 counted every form plugin as a medium risk.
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
		$active = Erdo_CRAGuard_Environment::get_active_plugin_slugs();
		$forms  = array_values( array_intersect_key( self::FORM_PLUGINS, array_flip( $active ) ) );

		if ( empty( $forms ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'No known form plugin is active.', 'erdo-cra-compliance' ) );
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_INFO,
					__( 'Review your forms for privacy notices', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %s: plugin names */
						__( 'Forms from %s collect personal data. Check that each one links to your privacy policy.', 'erdo-cra-compliance' ),
						implode( ', ', $forms )
					),
					array( 'plugins' => $forms )
				),
			)
		);
	}
}
