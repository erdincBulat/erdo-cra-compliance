<?php
/**
 * Removes personal data from text before it is sent to an AI provider.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Redactor
 *
 * The AI features only need finding texts and a description of the kind
 * of site — never personal data. Findings can still mention it (a login
 * name, an e-mail in a details string), and a question typed into the
 * assistant can contain anything, so every outgoing text passes through
 * here. Replaced with placeholders:
 *   - e-mail addresses                 → [email]
 *   - IPv4/IPv6 addresses              → [ip]
 *   - phone numbers (+… or 0… with separators) → [phone]
 *   - login names and display names of this site's users → [user]
 *   - this site's host name            → [site]
 * The preview shows the text after redaction, i.e. exactly what is sent.
 */
class Erdo_CRAGuard_Ai_Redactor {

	/**
	 * Per-request cache of user names to remove.
	 *
	 * @var string[]|null
	 */
	private static $names = null;

	/**
	 * Redact a text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function redact( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		$text = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text );
		$text = preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', $text );
		$text = preg_replace( '/\b(?:[0-9a-f]{1,4}:){3,7}[0-9a-f]{1,4}\b/i', '[ip]', $text );
		// International (+…) or national (0…) numbers with separators; dates and versions do not match.
		// The end may be followed by punctuation such as a full stop, but not by more digits.
		$text = preg_replace( '/(?<![\w.+])\+\d[\d \-()]{6,}\d(?![\w])/', '[phone]', $text );
		$text = preg_replace( '/(?<![\w.])\(?0\d{1,4}\)?[ \-\/]\d{2,4}(?:[ \-]\d{2,4}){1,3}(?![\w])/', '[phone]', $text );

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $host ) {
			// Also without "www.", as people write it.
			$text = str_ireplace( array( $host, preg_replace( '/^www\./i', '', $host ) ), '[site]', $text );
		}

		foreach ( self::user_names() as $name ) {
			$text = preg_replace( '/(?<![\p{L}\p{N}_])' . preg_quote( $name, '/' ) . '(?![\p{L}\p{N}_])/iu', '[user]', $text );
		}

		return $text;
	}

	/**
	 * Redact every string in a nested array.
	 *
	 * @param mixed $data Data.
	 * @return mixed
	 */
	public static function redact_deep( $data ) {
		if ( is_array( $data ) ) {
			return array_map( array( __CLASS__, 'redact_deep' ), $data );
		}
		return is_string( $data ) ? self::redact( $data ) : $data;
	}

	/**
	 * Login and display names of this site's users (3+ characters, longest first).
	 *
	 * @return string[]
	 */
	private static function user_names() {
		if ( null !== self::$names ) {
			return self::$names;
		}

		$users = get_users(
			array(
				'number' => 500,
				'fields' => array( 'user_login', 'display_name', 'user_nicename' ),
			)
		);

		$names = array();
		foreach ( $users as $user ) {
			foreach ( array( $user->user_login, $user->display_name, $user->user_nicename ) as $name ) {
				$name = trim( (string) $name );
				if ( mb_strlen( $name ) >= 3 ) {
					$names[ mb_strtolower( $name ) ] = $name;
				}
			}
		}

		$names = array_values( $names );
		usort(
			$names,
			function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);

		/**
		 * Filter the names removed from AI requests.
		 *
		 * @param string[] $names Names.
		 */
		self::$names = (array) apply_filters( 'erdo_craguard_ai_redact_names', $names );
		return self::$names;
	}

	/**
	 * Forget cached names.
	 */
	public static function reset() {
		self::$names = null;
	}
}
