<?php
/**
 * Check: no non-essential cookies are set before consent.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Cookies_Before_Consent
 *
 * Reads the Set-Cookie headers the server sends to a first-time visitor
 * on the sampled pages. Cookies set from JavaScript are not visible this
 * way (they are covered indirectly by the third-party services check).
 * Cookies known to be strictly necessary (security, load balancing,
 * language, an empty shop session) are listed as fine; any other cookie
 * is reported so the site owner can confirm it is necessary.
 */
class Erdo_CRAGuard_Check_Cookies_Before_Consent extends Erdo_CRAGuard_Check {

	/**
	 * Cookie name prefixes generally accepted as strictly necessary.
	 *
	 * @var string[]
	 */
	const NECESSARY_PREFIXES = array(
		'__cf_bm',
		'cf_clearance',
		'__cflb',
		'awsalb',
		'awselb',
		'wordpress_test_cookie',
		'wp-wpml_current_language',
		'wpml_browser_redirect_test',
		'pll_language',
		'woocommerce_',
		'wp_woocommerce_session_',
		'wc_',
		'cookielawinfo',
		'cookieyes-consent',
		'cmplz_',
		'borlabs-cookie',
		'real_cookie_banner',
		'euconsent',
		'cookieconsent',
		'sucuri_cloudproxy',
		'wordfence_verifiedhuman',
		'phpsessid',
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gdpr.cookies_before_consent';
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
		return __( 'No unnecessary cookies before consent', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Only cookies that are strictly necessary for the service the visitor asked for may be set without consent. Analytics, marketing and preference cookies must wait for consent.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'ePrivacy Directive Art. 5(3); GDPR Art. 6 and 7', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_fix() {
		return __( 'Find which plugin or server setting sets the listed cookies. If they are not strictly necessary, configure them to wait for consent (most consent tools can block them), or remove them.', 'erdo-cra-compliance' );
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

		$necessary = array();
		$other     = array();
		foreach ( $pages as $page ) {
			$cookies = isset( $page['headers']['set-cookie'] ) ? (array) $page['headers']['set-cookie'] : array();
			foreach ( $cookies as $cookie ) {
				$name = strtolower( trim( strtok( (string) $cookie, '=' ) ) );
				if ( '' === $name ) {
					continue;
				}
				if ( self::is_necessary( $name ) ) {
					$necessary[ $name ] = true;
				} else {
					$other[ $name ] = true;
				}
			}
		}

		if ( empty( $other ) ) {
			return Erdo_CRAGuard_Check_Result::pass(
				empty( $necessary )
					? __( 'The sampled pages set no cookies for first-time visitors.', 'erdo-cra-compliance' )
					/* translators: %s: cookie names */
					: sprintf( __( 'Only strictly necessary cookies are set before consent: %s.', 'erdo-cra-compliance' ), implode( ', ', array_keys( $necessary ) ) )
			);
		}

		return Erdo_CRAGuard_Check_Result::with_findings(
			array(
				$this->finding(
					Erdo_CRAGuard_Finding::SEVERITY_MEDIUM,
					sprintf(
						/* translators: %d: number of cookies */
						_n( '%d cookie is set before any consent', '%d cookies are set before any consent', count( $other ), 'erdo-cra-compliance' ),
						count( $other )
					),
					'',
					sprintf(
						/* translators: %s: cookie names */
						__( 'Set for first-time visitors: %s. Confirm each one is strictly necessary, or make it wait for consent.', 'erdo-cra-compliance' ),
						implode( ', ', array_keys( $other ) )
					),
					array(
						'cookies'   => array_keys( $other ),
						'necessary' => array_keys( $necessary ),
					)
				),
			)
		);
	}

	/**
	 * Whether a cookie name is on the strictly-necessary list.
	 *
	 * @param string $name Lower-case cookie name.
	 * @return bool
	 */
	private static function is_necessary( $name ) {
		/**
		 * Filter cookie name prefixes treated as strictly necessary.
		 *
		 * @param string[] $prefixes Lower-case prefixes.
		 */
		$prefixes = (array) apply_filters( 'erdo_craguard_necessary_cookie_prefixes', self::NECESSARY_PREFIXES );
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $name, strtolower( (string) $prefix ) ) ) {
				return true;
			}
		}
		return false;
	}
}
