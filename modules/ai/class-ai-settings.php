<?php
/**
 * AI settings: provider, model, keys and the user's consent.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Settings
 *
 * Stored in its own option (erdo_craguard_ai) so the main settings'
 * sanitizer never touches it. AI is off by default and only runs after
 * an administrator has (1) enabled it and (2) confirmed what is sent to
 * which provider. Changing the provider withdraws that consent.
 */
class Erdo_CRAGuard_Ai_Settings {

	const OPTION = 'erdo_craguard_ai';

	/**
	 * Provider id => secret name holding its API key ('' = no key needed).
	 *
	 * @var array<string, string>
	 */
	const KEY_NAMES = array(
		'wp_core'       => '',
		'anthropic'     => 'ai_anthropic_key',
		'openai'        => 'ai_openai_key',
		'gemini'        => 'ai_gemini_key',
		'openai_compat' => 'ai_openai_compat_key',
	);

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'     => false,
			'provider'    => function_exists( 'wp_ai_client_prompt' ) ? 'wp_core' : 'anthropic',
			'model'       => '',
			'base_url'    => '',
			'language'    => '',
			'daily_limit' => 50,
			'consent'     => array(),
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Save settings (WP-CLI, tests). The settings form goes through
	 * register_setting() with sanitize() instead.
	 *
	 * @param array $input Raw values (see sanitize()).
	 * @return array Saved settings.
	 */
	public static function save( array $input ) {
		$out = self::sanitize( $input );
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/**
	 * Sanitize submitted AI settings. Keys are encrypted; consent is kept
	 * only while the provider (and endpoint) stays the same.
	 *
	 * Accepts form input (api_key, consent checkbox, and consent_form with the
	 * recipient the checkbox was shown for) and, unchanged, values
	 * that are already sanitized (encrypted keys, a consent record) so that
	 * internal update_option() calls are safe.
	 *
	 * @param mixed $input Raw values: enabled, provider, model, base_url, language, daily_limit, api_key, consent.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();
		$out     = $current;

		$out['enabled']  = ! empty( $input['enabled'] );
		$provider        = isset( $input['provider'] ) ? sanitize_key( $input['provider'] ) : $current['provider'];
		$out['provider'] = isset( self::KEY_NAMES[ $provider ] ) ? $provider : $current['provider'];

		if ( isset( $input['model'] ) ) {
			$out['model'] = preg_replace( '/[^A-Za-z0-9._:\/@-]/', '', (string) $input['model'] );
		}
		if ( isset( $input['base_url'] ) ) {
			$out['base_url'] = esc_url_raw( trim( (string) $input['base_url'] ), array( 'https', 'http' ) );
		}
		if ( isset( $input['language'] ) ) {
			$out['language'] = preg_replace( '/[^A-Za-z_-]/', '', (string) $input['language'] );
		}
		if ( isset( $input['daily_limit'] ) ) {
			$out['daily_limit'] = max( 1, min( 1000, absint( $input['daily_limit'] ) ) );
		}

		// Encrypted keys passed through unchanged (internal updates).
		foreach ( array_filter( self::KEY_NAMES ) as $key_name ) {
			if ( isset( $input[ $key_name ] ) && 0 === strpos( (string) $input[ $key_name ], Erdo_CRAGuard_Secrets::PREFIX ) ) {
				$out[ $key_name ] = (string) $input[ $key_name ];
			}
		}

		// Form key field for the selected provider: masked = unchanged, empty = remove, else encrypt.
		$key_name = self::KEY_NAMES[ $out['provider'] ];
		if ( '' !== $key_name && array_key_exists( 'api_key', $input ) ) {
			$raw = trim( (string) $input['api_key'] );
			// The field shows the previous provider's key, so after a change "empty" does not mean "remove".
			$untouched = '' === $raw && $out['provider'] !== $current['provider'];
			if ( ! $untouched && false === strpos( $raw, '•' ) ) {
				$out[ $key_name ] = '' === $raw ? '' : Erdo_CRAGuard_Secrets::encrypt( sanitize_text_field( $raw ) );
			}
		}

		$destination = self::destination_key( $out );
		if ( isset( $input['consent'] ) && is_array( $input['consent'] ) ) {
			// Already-sanitized record: keep it only if it still matches.
			$out['consent'] = isset( $input['consent']['destination'] ) && $destination === $input['consent']['destination'] ? $input['consent'] : array();
		} elseif ( isset( $input['consent_form'] ) && ( empty( $input['consent'] ) || $destination !== $input['consent_form'] ) ) {
			// The box was unticked, or it was shown for another recipient than the one now selected.
			$out['consent'] = array();
			if ( ! empty( $input['consent'] ) && function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'erdo_craguard_ai_recipient', __( 'The AI provider has changed. Check below who receives the data, then confirm again.', 'erdo-cra-compliance' ), 'warning' );
			}
		} elseif ( ! empty( $input['consent'] ) ) {
			$out['consent'] = array(
				'destination' => $destination,
				'user_id'     => get_current_user_id(),
				'time'        => time(),
			);
		} elseif ( empty( $current['consent']['destination'] ) || $current['consent']['destination'] !== $destination ) {
			$out['consent'] = array();
		}

		return $out;
	}

	/**
	 * Whether consent was given for the configured provider/endpoint.
	 *
	 * @param array|null $settings Settings (default: current).
	 * @return bool
	 */
	public static function has_consent( $settings = null ) {
		$settings = null === $settings ? self::get() : $settings;
		return ! empty( $settings['consent']['destination'] ) && self::destination_key( $settings ) === $settings['consent']['destination'];
	}

	/**
	 * Identifier of where data goes: provider plus custom endpoint.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function destination_key( array $settings ) {
		return $settings['provider'] . ( 'openai_compat' === $settings['provider'] ? '|' . $settings['base_url'] : '' );
	}

	/**
	 * Provider instance for the configured (or given) provider id.
	 *
	 * @param string|null $id Provider id.
	 * @return Erdo_CRAGuard_Ai_Provider|null
	 */
	public static function provider( $id = null ) {
		$settings = self::get();
		$id       = null === $id ? $settings['provider'] : $id;

		switch ( $id ) {
			case 'wp_core':
				$provider = new Erdo_CRAGuard_Ai_Provider_Wp_Core( $settings );
				break;
			case 'anthropic':
				$provider = new Erdo_CRAGuard_Ai_Provider_Anthropic( $settings );
				break;
			case 'openai':
			case 'openai_compat':
				$provider = new Erdo_CRAGuard_Ai_Provider_Openai( $settings, 'openai_compat' === $id );
				break;
			case 'gemini':
				$provider = new Erdo_CRAGuard_Ai_Provider_Gemini( $settings );
				break;
			default:
				$provider = null;
		}

		/**
		 * Filter the AI provider (add-ons can supply their own).
		 *
		 * @param Erdo_CRAGuard_Ai_Provider|null $provider Provider.
		 * @param string                          $id       Provider id.
		 * @param array                           $settings AI settings.
		 */
		$provider = apply_filters( 'erdo_craguard_ai_provider', $provider, $id, $settings );

		return $provider instanceof Erdo_CRAGuard_Ai_Provider ? $provider : null;
	}

	/**
	 * Output language name for prompts ("English", "Deutsch", …).
	 *
	 * @return string
	 */
	public static function language_name() {
		$settings = self::get();
		$locale   = '' !== $settings['language'] ? $settings['language'] : determine_locale();

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$translations = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();

		if ( isset( $translations[ $locale ]['english_name'] ) ) {
			return $translations[ $locale ]['english_name'];
		}
		return 0 === strpos( $locale, 'en' ) ? 'English' : $locale;
	}
}
