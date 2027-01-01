<?php
/**
 * Base class for AI text-generation providers.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Provider
 *
 * Providers only turn a system instruction and a user message into text.
 * Everything about what may be sent (consent, redaction, limits, caching)
 * lives in Erdo_CRAGuard_Ai_Service, so a provider never sees data that
 * the service has not prepared and shown in the preview.
 */
abstract class Erdo_CRAGuard_Ai_Provider {

	/**
	 * Tokens added to a request's output limit for the model's own thinking.
	 * Current models think before they answer and that counts towards the
	 * limit; without room for it the answer is cut off or empty. The prompts
	 * state how long the answer should be.
	 */
	const THINKING_ROOM = 8000;

	/**
	 * AI settings.
	 *
	 * @var array
	 */
	protected $settings;

	/**
	 * Set up.
	 *
	 * @param array $settings AI settings (Erdo_CRAGuard_Ai_Settings::get()).
	 */
	public function __construct( array $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Where the text goes, for the consent screen and the preview
	 * (company, host, and where to read its data policy).
	 *
	 * @return string
	 */
	abstract public function describe_destination();

	/**
	 * Whether the provider has what it needs (key, model, endpoint).
	 *
	 * @return true|string True, or what is missing.
	 */
	abstract public function is_ready();

	/**
	 * Generate text.
	 *
	 * @param string $system     System instruction.
	 * @param string $user       User message.
	 * @param int    $max_tokens Output limit.
	 * @return array|WP_Error { text, model }
	 */
	abstract public function generate( $system, $user, $max_tokens );

	/**
	 * Models the key can use.
	 *
	 * @return string[]|WP_Error Model ids.
	 */
	public function list_models() {
		return new WP_Error( 'erdo_craguard_ai_no_models', __( 'This provider does not list models.', 'erdo-cra-compliance' ) );
	}

	/**
	 * Configured model, or the provider default.
	 *
	 * @return string
	 */
	protected function model() {
		return '' !== $this->settings['model'] ? $this->settings['model'] : $this->default_model();
	}

	/**
	 * Default model ('' when the user must choose).
	 *
	 * @return string
	 */
	protected function default_model() {
		return '';
	}

	/**
	 * HTTP timeout for generation requests.
	 *
	 * @return int
	 */
	protected function timeout() {
		/**
		 * Filter the AI request timeout in seconds.
		 *
		 * @param int $timeout Default 120.
		 */
		return (int) apply_filters( 'erdo_craguard_ai_timeout', 120 );
	}

	/**
	 * Error for an answer without text.
	 *
	 * @param bool $truncated Whether the output limit was reached.
	 * @return WP_Error
	 */
	protected static function empty_answer( $truncated ) {
		return new WP_Error(
			'erdo_craguard_ai_empty',
			$truncated
				? __( 'The model reached the length limit before it wrote an answer. Try again or choose another model.', 'erdo-cra-compliance' )
				: __( 'The model returned no text.', 'erdo-cra-compliance' )
		);
	}

	/**
	 * Decode a JSON response, turning HTTP and API errors into WP_Error.
	 *
	 * @param array|WP_Error $response   wp_remote_* response.
	 * @param callable       $error_text Extracts an error message from a decoded body.
	 * @return array|WP_Error Decoded body.
	 */
	protected function decode( $response, callable $error_text ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'erdo_craguard_ai_http', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $body ) ? (string) call_user_func( $error_text, $body ) : '';
			return new WP_Error(
				'erdo_craguard_ai_status_' . $code,
				sprintf(
					/* translators: 1: provider, 2: HTTP status, 3: message */
					__( '%1$s returned HTTP %2$d. %3$s', 'erdo-cra-compliance' ),
					$this->get_label(),
					$code,
					'' !== $message ? $message : self::status_hint( $code )
				),
				array( 'status' => $code )
			);
		}

		if ( ! is_array( $body ) ) {
			/* translators: %s: provider */
			return new WP_Error( 'erdo_craguard_ai_body', sprintf( __( '%s returned an unreadable response.', 'erdo-cra-compliance' ), $this->get_label() ) );
		}

		return $body;
	}

	/**
	 * Generic explanation of an HTTP status.
	 *
	 * @param int $code Status.
	 * @return string
	 */
	protected static function status_hint( $code ) {
		switch ( $code ) {
			case 401:
			case 403:
				return __( 'The API key was rejected.', 'erdo-cra-compliance' );
			case 404:
				return __( 'The model or endpoint was not found.', 'erdo-cra-compliance' );
			case 429:
				return __( 'Rate limit or spending limit reached; try again later.', 'erdo-cra-compliance' );
		}
		return $code >= 500 ? __( 'The service is having problems; try again later.', 'erdo-cra-compliance' ) : '';
	}
}
