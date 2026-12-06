<?php
/**
 * Check: third-party tracking services run behind a consent tool.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Third_Party_Consent
 *
 * Loads the sampled public pages as a first-time visitor who has not
 * consented (Erdo_CRAGuard_Page_Sampler) and looks for third-party
 * services in scripts, iframes, stylesheets and images
 * (Erdo_CRAGuard_Service_Catalog). A consent tool being installed is not
 * enough: services must not load until consent is given, so a service
 * whose tag is not neutralised (type="text/plain", data-src, …) counts as
 * loaded before consent even when a consent tool is active.
 *
 * Payment providers needed for a purchase are excluded (they still need
 * disclosure — see gdpr.policy_disclosure). If the pages cannot be loaded,
 * the scripts captured on real front-end visits are used instead; if
 * neither is available the check reports "not checked".
 */
class Erdo_CRAGuard_Check_Third_Party_Consent extends Erdo_CRAGuard_Check {

	/**
	 * Consent management plugins: slug => label.
	 *
	 * @var array
	 */
	const CONSENT_PLUGINS = array(
		'complianz-gdpr'                          => 'Complianz',
		'complianz-gdpr-premium'                  => 'Complianz Premium',
		'cookie-law-info'                         => 'CookieYes',
		'cookiebot'                               => 'Cookiebot',
		'real-cookie-banner'                      => 'Real Cookie Banner',
		'real-cookie-banner-pro'                  => 'Real Cookie Banner Pro',
		'borlabs-cookie'                          => 'Borlabs Cookie',
		'cookie-notice'                           => 'Cookie Notice & Compliance',
		'gdpr-cookie-compliance'                  => 'GDPR Cookie Compliance',
		'gdpr-cookie-consent'                     => 'WP Cookie Consent',
		'iubenda-cookie-law-solution'             => 'iubenda',
		'uk-cookie-consent'                       => 'Termly',
		'wp-gdpr-compliance'                      => 'Cookie Information',
		'cookie-script-com'                       => 'Cookie-Script',
		'consent-magic'                           => 'ConsentMagic',
		'pressidium-cookie-consent'               => 'Pressidium Cookie Consent',
		'beautiful-and-responsive-cookie-consent' => 'Beautiful Cookie Consent Banner',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.third_party_consent';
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
		return __( 'Third-party services are loaded only with consent', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Analytics, advertising pixels, embedded videos and externally hosted fonts send visitor data (at least the IP address) to other companies. That needs prior consent or another legal basis.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'GDPR Art. 6(1)(a) and Art. 7; ePrivacy Directive Art. 5(3)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Install a consent management plugin (for example Complianz or CookieYes) and configure it to block these services until the visitor agrees. Host fonts locally instead of loading them from Google.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run() {
		$pages = Erdo_CRAGuard_Page_Sampler::get_scanned();

		if ( ! empty( $pages ) ) {
			$services = Erdo_CRAGuard_Service_Catalog::detect_on_pages( $pages );
			$tools    = Erdo_CRAGuard_Service_Catalog::consent_tools( $pages );
			$source   = 'pages';
		} else {
			$captured = get_transient( 'erdo_craguard_frontend_scripts' );
			if ( ! is_array( $captured ) || empty( $captured ) ) {
				$reason = Erdo_CRAGuard_Page_Sampler::failure_reason();
				return Erdo_CRAGuard_Check_Result::not_checked( null !== $reason ? $reason : __( 'No public page could be loaded.', 'erdo-cra-compliance' ) );
			}
			$services = $this->from_captured( $captured );
			$tools    = Erdo_CRAGuard_Service_Catalog::consent_tools( array() );
			$source   = 'captured';
		}

		$needs_consent = array_filter(
			$services,
			function ( $service ) {
				return $service['unblocked'] && ! in_array( $service['category'], Erdo_CRAGuard_Service_Catalog::NO_CONSENT_CATEGORIES, true );
			}
		);

		if ( empty( $needs_consent ) ) {
			return Erdo_CRAGuard_Check_Result::pass(
				empty( $services )
					? __( 'No third-party tracking or embedded services were found on the sampled pages.', 'erdo-cra-compliance' )
					: __( 'Third-party services on the sampled pages stay blocked until the visitor consents.', 'erdo-cra-compliance' )
			);
		}

		$labels   = implode( ', ', wp_list_pluck( $needs_consent, 'label' ) );
		$evidence = array(
			'services'      => array_values( $needs_consent ),
			'consent_tools' => $tools,
			'source'        => $source,
		);

		if ( empty( $tools ) ) {
			return Erdo_CRAGuard_Check_Result::with_findings(
				array(
					$this->finding(
						Erdo_CRAGuard_Finding::SEVERITY_HIGH,
						__( 'Third-party services load without a consent tool', 'erdo-cra-compliance' ),
						'',
						/* translators: %s: service names */
						sprintf( __( 'Your pages load %s for every visitor, and no consent management tool is active.', 'erdo-cra-compliance' ), $labels ),
						$evidence
					),
				)
			);
		}

		if ( 'captured' === $source ) {
			// Registered script URLs say nothing about whether the consent tool blocks them.
			return Erdo_CRAGuard_Check_Result::not_checked(
				sprintf(
					/* translators: 1: consent tool names, 2: service names */
					__( '%1$s is active and the site uses %2$s, but the pages could not be loaded to see whether these are blocked until consent.', 'erdo-cra-compliance' ),
					implode( ', ', $tools ),
					$labels
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_HIGH,
					__( 'Third-party services load before consent', 'erdo-cra-compliance' ),
					'before_consent',
					sprintf(
						/* translators: 1: consent tool names, 2: service names */
						__( '%1$s is active, but %2$s still load before the visitor has agreed. Configure the consent tool to block them until consent.', 'erdo-cra-compliance' ),
						implode( ', ', $tools ),
						$labels
					),
					$evidence
				),
			)
		);
	}

	/**
	 * Services from script URLs captured on real front-end visits.
	 *
	 * @param array $captured handle => src.
	 * @return array
	 */
	private function from_captured( array $captured ) {
		$services = Erdo_CRAGuard_Service_Catalog::services();
		$found    = array();
		foreach ( $captured as $src ) {
			$key = Erdo_CRAGuard_Service_Catalog::match( (string) $src );
			if ( null === $key || isset( $found[ $key ] ) ) {
				continue;
			}
			$found[ $key ] = array(
				'key'       => $key,
				'label'     => (string) $services[ $key ][0],
				'category'  => isset( $services[ $key ][3] ) ? (string) $services[ $key ][3] : '',
				'unblocked' => true, // Registered scripts: blocking state unknown, assume loaded.
				'pages'     => array(),
				'sample'    => esc_url_raw( (string) $src ),
			);
		}
		return $found;
	}
}
