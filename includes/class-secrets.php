<?php
/**
 * Encrypted storage for API keys.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Secrets
 *
 * Version 1 stored API keys base64-encoded, which anyone with database read access
 * (a backup, an SQL dump, another plugin) could reverse. Keys are now
 * encrypted with libsodium's secretbox (XSalsa20-Poly1305) under a key
 * derived from this site's WordPress salts. WordPress ships the
 * sodium_compat polyfill, so this works even without ext-sodium.
 *
 * A key can also be defined as a constant in wp-config.php (for example
 * ERDO_CRAGUARD_PATCHSTACK_KEY); a constant always wins and is never stored.
 *
 * If the salts change, stored keys can no longer be decrypted: get() then
 * returns '' and the settings screen asks for the key again.
 */
class Erdo_CRAGuard_Secrets {

	const PREFIX = 'erdo1:';

	/**
	 * Known secrets: name => wp-config constant.
	 *
	 * @var array<string, string>
	 */
	const CONSTANTS = array(
		'patchstack_key'       => 'ERDO_CRAGUARD_PATCHSTACK_KEY',
		'ai_anthropic_key'     => 'ERDO_CRAGUARD_ANTHROPIC_KEY',
		'ai_openai_key'        => 'ERDO_CRAGUARD_OPENAI_KEY',
		'ai_gemini_key'        => 'ERDO_CRAGUARD_GEMINI_KEY',
		'ai_openai_compat_key' => 'ERDO_CRAGUARD_OPENAI_COMPAT_KEY',
	);

	/**
	 * Option each secret is stored in (default: erdo_craguard_settings).
	 *
	 * @var array<string, string>
	 */
	const OPTIONS = array(
		'ai_anthropic_key'     => 'erdo_craguard_ai',
		'ai_openai_key'        => 'erdo_craguard_ai',
		'ai_gemini_key'        => 'erdo_craguard_ai',
		'ai_openai_compat_key' => 'erdo_craguard_ai',
	);

	/**
	 * Read a secret: constant first, then the encrypted settings value.
	 *
	 * @param string $name Secret name (settings key).
	 * @return string Plain-text secret, or '' if none / undecryptable.
	 */
	public static function get( $name ) {
		$constant = self::constant_value( $name );
		if ( '' !== $constant ) {
			return $constant;
		}

		$option   = isset( self::OPTIONS[ $name ] ) ? self::OPTIONS[ $name ] : 'erdo_craguard_settings';
		$settings = get_option( $option, array() );
		$stored   = is_array( $settings ) && isset( $settings[ $name ] ) ? (string) $settings[ $name ] : '';

		return self::decrypt( $stored );
	}

	/**
	 * Whether a secret is configured (constant or stored).
	 *
	 * @param string $name Secret name.
	 * @return bool
	 */
	public static function has( $name ) {
		return '' !== self::get( $name );
	}

	/**
	 * Whether the secret comes from a wp-config.php constant.
	 *
	 * @param string $name Secret name.
	 * @return bool
	 */
	public static function is_constant( $name ) {
		return '' !== self::constant_value( $name );
	}

	/**
	 * Encrypt a plain-text secret for storage.
	 *
	 * @param string $plain Plain text.
	 * @return string Stored form ('' for an empty input).
	 */
	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}

		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );

		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding ciphertext for storage, not obfuscation.
	}

	/**
	 * Decrypt a stored secret. Values saved by v1 (plain base64) are still
	 * read, and are re-encrypted by migrate_legacy().
	 *
	 * @param string $stored Stored form.
	 * @return string Plain text, or '' on failure.
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}

		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			$legacy = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reading v1's base64-stored value once, to migrate it.
			return false === $legacy ? '' : sanitize_text_field( $legacy );
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding stored ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}

		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \Throwable $e ) {
			return '';
		}

		return false === $plain ? '' : $plain;
	}

	/**
	 * Re-encrypt secrets that v1 stored as base64. Runs once per schema upgrade.
	 */
	public static function migrate_legacy() {
		$settings = get_option( 'erdo_craguard_settings', array() );
		if ( ! is_array( $settings ) ) {
			return;
		}

		$changed = false;
		foreach ( array_keys( self::CONSTANTS ) as $name ) {
			$stored = isset( $settings[ $name ] ) ? (string) $settings[ $name ] : '';
			if ( '' === $stored || 0 === strpos( $stored, self::PREFIX ) ) {
				continue;
			}
			$settings[ $name ] = self::encrypt( self::decrypt( $stored ) );
			$changed           = true;
		}

		if ( $changed ) {
			update_option( 'erdo_craguard_settings', $settings );
		}
	}

	/**
	 * Encryption key derived from the site's salts.
	 *
	 * @return string 32-byte key.
	 */
	private static function key() {
		return sodium_crypto_generichash(
			'erdo_craguard_secrets|' . wp_salt( 'secure_auth' ),
			'',
			SODIUM_CRYPTO_SECRETBOX_KEYBYTES
		);
	}

	/**
	 * Value of the secret's wp-config constant, or ''.
	 *
	 * @param string $name Secret name.
	 * @return string
	 */
	private static function constant_value( $name ) {
		if ( ! isset( self::CONSTANTS[ $name ] ) || ! defined( self::CONSTANTS[ $name ] ) ) {
			return '';
		}
		return trim( (string) constant( self::CONSTANTS[ $name ] ) );
	}
}
