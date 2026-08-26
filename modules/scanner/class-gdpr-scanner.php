<?php
/**
 * GDPR compliance scanner.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Gdpr_Scanner
 *
 * Inspects the site's installed/active plugins for GDPR risk signals:
 * - 3rd-party scripts that require user consent (Google Analytics, FB Pixel, etc.)
 * - Form plugins that collect personal data
 * - Presence/absence of a cookie consent mechanism
 *
 * Results are saved as a single 'gdpr' row in the scan_results table.
 */
class Erdo_CRAGuard_Gdpr_Scanner {

	/**
	 * Known 3rd-party CDN string patterns → service name.
	 * Matched against the `src` attribute of registered scripts.
	 */
	const THIRD_PARTY_PATTERNS = array(
		'google-analytics'    => array( 'google-analytics.com', 'googletagmanager.com' ),
		'google-fonts'        => array( 'fonts.googleapis.com', 'fonts.gstatic.com' ),
		'facebook-pixel'      => array( 'connect.facebook.net', 'facebook.com/tr' ),
		'hotjar'              => array( 'static.hotjar.com' ),
		'intercom'            => array( 'widget.intercom.io', 'js.intercom.io' ),
		'hubspot'             => array( 'js.hs-scripts.com', 'js.hubspot.com' ),
		'linkedin-insight'    => array( 'snap.licdn.com' ),
		'twitter-analytics'   => array( 'static.ads-twitter.com' ),
		'cloudflare-insights' => array( 'static.cloudflareinsights.com' ),
		'disqus'              => array( 'disqus.com/embed.js', 'disquscdn.com' ),
		'tiktok-pixel'        => array( 'analytics.tiktok.com' ),
		'crisp-chat'          => array( 'client.crisp.chat' ),
	);

	/**
	 * Known cookie-consent plugin slugs (presence reduces GDPR risk).
	 */
	const CONSENT_PLUGINS = array(
		'cookiebot',
		'cookie-notice',
		'gdpr-cookie-consent',
		'complianz-gdpr',
		'real-cookie-banner',
		'borlabs-cookie',
		'cookie-law-info',
		'wp-gdpr-compliance',
		'iubenda-cookie-law-solution',
		'uk-cookie-consent',
	);

	/**
	 * Known form-plugin slugs that collect personal data.
	 */
	const FORM_PLUGINS = array(
		'contact-form-7' => 'Contact Form 7',
		'wpforms-lite'   => 'WPForms Lite',
		'wpforms'        => 'WPForms Pro',
		'ninja-forms'    => 'Ninja Forms',
		'gravityforms'   => 'Gravity Forms',
		'formidable'     => 'Formidable Forms',
		'fluentform'     => 'Fluent Forms',
		'ws-form'        => 'WS Form',
		'happyforms'     => 'HappyForms',
		'forminator'     => 'Forminator',
		'woocommerce'    => 'WooCommerce (checkout form)',
	);

	/**
	 * Run the GDPR scan.
	 *
	 * @return array Scan results array (single site-level entry).
	 */
	public function scan() {
		$third_party = $this->detect_third_party_scripts();
		$forms       = $this->detect_form_plugins();
		$consent     = $this->detect_consent_plugin();
		$risk_level  = $this->assess_risk( $third_party, $forms, $consent );

		$results = array(
			array(
				'plugin_slug' => '__site__',
				'risk_level'  => $risk_level,
				'findings'    => array(
					'third_party_scripts' => array_values( $third_party ),
					'form_plugins'        => $forms,
					'consent_plugin'      => $consent,
					'summary'             => $this->build_summary( $third_party, $forms, $consent ),
				),
			),
		);

		$this->save_results( $results );

		return $results;
	}

	/**
	 * Scan registered scripts for known 3rd-party CDN patterns.
	 *
	 * Prefers the frontend-captured script list stored in the
	 * erdo_craguard_frontend_scripts transient (populated on real page loads via
	 * the public hook in class-erdo-craguard.php). Falls back to the current
	 * $wp_scripts registry, which in admin-AJAX context is often incomplete.
	 *
	 * @return array<string, array> service_key => { handle, src, service }
	 */
	private function detect_third_party_scripts() {
		// Prefer frontend-captured script sources (accurate, full list).
		$frontend_sources = get_transient( 'erdo_craguard_frontend_scripts' );

		if ( is_array( $frontend_sources ) && ! empty( $frontend_sources ) ) {
			$sources = $frontend_sources;
		} else {
			// Fallback: admin-context registry (best-effort, may miss frontend-only scripts).
			global $wp_scripts;
			$sources = array();
			if ( $wp_scripts instanceof WP_Scripts ) {
				foreach ( $wp_scripts->registered as $handle => $script ) {
					$src = is_string( $script->src ) ? $script->src : '';
					if ( '' !== $src ) {
						$sources[ $handle ] = $src;
					}
				}
			}
		}

		$found = array();

		foreach ( $sources as $handle => $src ) {
			foreach ( self::THIRD_PARTY_PATTERNS as $service => $patterns ) {
				foreach ( $patterns as $pattern ) {
					if ( false !== strpos( $src, $pattern ) ) {
						$found[ $service ] = array(
							'handle'  => $handle,
							'src'     => $src,
							'service' => $service,
						);
						break 2;
					}
				}
			}
		}

		return $found;
	}

	/**
	 * Detect active form plugins that collect personal data.
	 *
	 * @return array[] Array of { slug, name, note }.
	 */
	private function detect_form_plugins() {
		$active = $this->get_active_slugs();
		$found  = array();

		foreach ( self::FORM_PLUGINS as $slug => $name ) {
			if ( in_array( $slug, $active, true ) ) {
				$found[] = array(
					'slug' => $slug,
					'name' => $name,
					'note' => 'Ensure forms include a GDPR-compliant consent checkbox and link to your privacy policy.',
				);
			}
		}

		return $found;
	}

	/**
	 * Detect whether a cookie consent plugin is active.
	 *
	 * @return array { detected bool, plugin string|null, note string }
	 */
	private function detect_consent_plugin() {
		$active = $this->get_active_slugs();

		foreach ( self::CONSENT_PLUGINS as $slug ) {
			if ( in_array( $slug, $active, true ) ) {
				return array(
					'detected' => true,
					'plugin'   => $slug,
					'note'     => 'Cookie consent mechanism detected.',
				);
			}
		}

		return array(
			'detected' => false,
			'plugin'   => null,
			'note'     => 'No cookie consent plugin detected. GDPR requires informed consent before setting non-essential cookies.',
		);
	}

	/**
	 * Compute an overall GDPR risk level from the three signals.
	 *
	 * @param array $third_party Detected 3rd-party scripts.
	 * @param array $forms       Detected form plugins.
	 * @param array $consent     Consent plugin detection result.
	 * @return string 'high'|'medium'|'low'
	 */
	private function assess_risk( array $third_party, array $forms, array $consent ) {
		$score = 0;

		// 3rd-party scripts without consent = critical gap.
		if ( ! empty( $third_party ) ) {
			$score += $consent['detected'] ? 10 : 40;
		}

		// No consent plugin at all is always a gap.
		if ( ! $consent['detected'] ) {
			$score += 20;
		}

		// Form plugins add modest risk (need checkbox verification).
		if ( ! empty( $forms ) ) {
			$score += 15;
		}

		if ( $score >= 40 ) {
			return 'high';
		}
		if ( $score >= 20 ) {
			return 'medium';
		}
		return 'low';
	}

	/**
	 * Build a list of human-readable summary messages.
	 *
	 * @param array $third_party Detected third-party script findings.
	 * @param array $forms       Detected form plugin findings.
	 * @param array $consent     Detected consent mechanism findings.
	 * @return string[] Summary message strings.
	 */
	private function build_summary( array $third_party, array $forms, array $consent ) {
		$messages = array();

		if ( ! empty( $third_party ) ) {
			$services   = implode( ', ', array_keys( $third_party ) );
			$messages[] = sprintf( 'Third-party services detected that may require consent: %s.', $services );
		}

		if ( ! $consent['detected'] ) {
			$messages[] = 'No cookie consent plugin found — add one before collecting analytics or marketing data.';
		}

		if ( ! empty( $forms ) ) {
			$names      = implode( ', ', array_column( $forms, 'name' ) );
			$messages[] = sprintf( 'Form plugin(s) active (%s) — verify GDPR consent checkboxes are enabled.', $names );
		}

		if ( empty( $messages ) ) {
			$messages[] = 'No major GDPR risk signals detected. Run a manual review to confirm.';
		}

		return $messages;
	}

	/**
	 * Get an array of active plugin slugs from the active_plugins option.
	 *
	 * @return string[]
	 */
	private function get_active_slugs() {
		$active = get_option( 'active_plugins', array() );
		$slugs  = array();

		foreach ( $active as $plugin_file ) {
			$slugs[] = strpos( $plugin_file, '/' ) !== false
				? dirname( $plugin_file )
				: basename( $plugin_file, '.php' );
		}

		return $slugs;
	}

	/**
	 * Persist GDPR scan results to the database.
	 *
	 * @param array $results Scan result entries.
	 */
	private function save_results( array $results ) {
		global $wpdb;

		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'scan_type' => 'gdpr' ), array( '%s' ) );

		foreach ( $results as $result ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'scan_type'   => 'gdpr',
					'plugin_slug' => $result['plugin_slug'],
					'risk_level'  => $result['risk_level'],
					'findings'    => wp_json_encode( $result['findings'] ),
					'scanned_at'  => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}
}
