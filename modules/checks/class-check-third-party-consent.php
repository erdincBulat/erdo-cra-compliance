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
 * Detection uses the script list captured on real front-end page loads
 * (see Erdo_CRAGuard_Plugin::capture_frontend_scripts()). v1 fell back to
 * the admin-side script registry when that capture was missing, which
 * misses almost every front-end tracker and so looked "clean"; this check
 * reports "not checked" instead. v1 also flagged every site without a
 * consent plugin, even sites that load no third-party services at all.
 */
class Erdo_CRAGuard_Check_Third_Party_Consent extends Erdo_CRAGuard_Check {

	/**
	 * Third-party services: key => [ label, [ URL fragments ] ].
	 *
	 * @var array
	 */
	const SERVICES = array(
		'google-analytics'    => array( 'Google Analytics / Tag Manager', array( 'google-analytics.com', 'googletagmanager.com' ) ),
		'google-fonts'        => array( 'Google Fonts', array( 'fonts.googleapis.com', 'fonts.gstatic.com' ) ),
		'google-maps'         => array( 'Google Maps', array( 'maps.googleapis.com', 'maps.google.com' ) ),
		'google-recaptcha'    => array( 'Google reCAPTCHA', array( 'google.com/recaptcha', '/recaptcha/api', 'recaptcha.net' ) ),
		'youtube'             => array( 'YouTube', array( 'youtube.com/iframe_api', 'youtube.com/embed', 'youtube-nocookie.com' ) ),
		'facebook-pixel'      => array( 'Meta (Facebook) Pixel', array( 'connect.facebook.net', 'facebook.com/tr' ) ),
		'hotjar'              => array( 'Hotjar', array( 'static.hotjar.com' ) ),
		'microsoft-clarity'   => array( 'Microsoft Clarity', array( 'clarity.ms' ) ),
		'intercom'            => array( 'Intercom', array( 'widget.intercom.io', 'js.intercom.io' ) ),
		'hubspot'             => array( 'HubSpot', array( 'js.hs-scripts.com', 'js.hubspot.com', 'js.hs-analytics.net' ) ),
		'linkedin-insight'    => array( 'LinkedIn Insight Tag', array( 'snap.licdn.com' ) ),
		'x-ads'               => array( 'X (Twitter) Ads', array( 'static.ads-twitter.com' ) ),
		'tiktok-pixel'        => array( 'TikTok Pixel', array( 'analytics.tiktok.com' ) ),
		'pinterest-tag'       => array( 'Pinterest Tag', array( 's.pinimg.com/ct' ) ),
		'cloudflare-insights' => array( 'Cloudflare Web Analytics', array( 'static.cloudflareinsights.com' ) ),
		'disqus'              => array( 'Disqus', array( 'disqus.com/embed.js', 'disquscdn.com' ) ),
		'crisp-chat'          => array( 'Crisp Chat', array( 'client.crisp.chat' ) ),
		'tawk'                => array( 'Tawk.to', array( 'embed.tawk.to' ) ),
		'stripe'              => array( 'Stripe.js', array( 'js.stripe.com' ) ),
		'paypal'              => array( 'PayPal', array( 'paypal.com/sdk' ) ),
	);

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
		$sources = get_transient( 'erdo_craguard_frontend_scripts' );

		if ( ! is_array( $sources ) || empty( $sources ) ) {
			return Erdo_CRAGuard_Check_Result::not_checked(
				__( 'No front-end page load has been recorded in the last 12 hours, so the scripts your visitors receive are unknown. Open the home page once in a browser, then scan again.', 'erdo-cra-compliance' )
			);
		}

		$services = $this->detect_services( $sources );
		$consent  = Erdo_CRAGuard_Environment::find_active_plugin( self::CONSENT_PLUGINS );

		if ( empty( $services ) ) {
			return Erdo_CRAGuard_Check_Result::pass( __( 'No known third-party tracking or embedding services were found in the scripts your pages load.', 'erdo-cra-compliance' ) );
		}

		$labels = wp_list_pluck( $services, 'label' );

		if ( $consent ) {
			return Erdo_CRAGuard_Check_Result::pass(
				sprintf(
					/* translators: 1: consent plugin name, 2: service names */
					__( 'Consent tool active (%1$s) for: %2$s. Make sure it blocks these services until consent is given.', 'erdo-cra-compliance' ),
					$consent['label'],
					implode( ', ', $labels )
				)
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_HIGH,
					__( 'Third-party services load without a consent tool', 'erdo-cra-compliance' ),
					'',
					sprintf(
						/* translators: %s: service names */
						__( 'Your pages load %s, and no consent management plugin is active.', 'erdo-cra-compliance' ),
						implode( ', ', $labels )
					),
					array( 'services' => array_values( $services ) )
				),
			)
		);
	}

	/**
	 * Match script URLs against the service catalogue.
	 *
	 * @param array $sources handle => src.
	 * @return array service key => { key, label, handle, src }.
	 */
	private function detect_services( array $sources ) {
		/**
		 * Filter the third-party service catalogue used for GDPR detection.
		 *
		 * @param array $services key => [ label, [ URL fragments ] ].
		 */
		$catalogue = (array) apply_filters( 'erdo_craguard_third_party_services', self::SERVICES );

		$found = array();
		foreach ( $sources as $handle => $src ) {
			$src = (string) $src;
			foreach ( $catalogue as $key => $service ) {
				if ( isset( $found[ $key ] ) || ! is_array( $service ) || ! isset( $service[1] ) ) {
					continue;
				}
				foreach ( (array) $service[1] as $fragment ) {
					if ( '' !== $fragment && false !== stripos( $src, $fragment ) ) {
						$found[ $key ] = array(
							'key'    => $key,
							'label'  => (string) $service[0],
							'handle' => (string) $handle,
							'src'    => esc_url_raw( $src ),
						);
						break;
					}
				}
			}
		}

		return $found;
	}
}
