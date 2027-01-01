<?php
/**
 * OpenAI and OpenAI-compatible providers (Chat Completions).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Provider_Openai
 *
 *   POST {base}/chat/completions   Authorization: Bearer <key>
 *   { model, messages: [ {role: system}, {role: user} ], max_(completion_)tokens }
 *   → { choices: [ { message: { content } , finish_reason } ] }
 *   GET  {base}/models → { data: [ { id } ] }
 *
 * The compatible mode targets any service speaking this protocol —
 * OpenRouter, Mistral, a self-hosted Ollama or vLLM — at a base URL the
 * user enters, which matters to sites that want data to stay in the EU.
 * The model is never guessed: the user picks one (the model list helps).
 */
class Erdo_CRAGuard_Ai_Provider_Openai extends Erdo_CRAGuard_Ai_Provider {

	const API = 'https://api.openai.com/v1';

	/**
	 * Whether this is the OpenAI-compatible variant.
	 *
	 * @var bool
	 */
	private $compat;

	/**
	 * Set up.
	 *
	 * @param array $settings AI settings.
	 * @param bool  $compat   OpenAI-compatible endpoint mode.
	 */
	public function __construct( array $settings, $compat = false ) {
		parent::__construct( $settings );
		$this->compat = (bool) $compat;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return $this->compat ? 'openai_compat' : 'openai';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return $this->compat ? __( 'OpenAI-compatible endpoint', 'erdo-cra-compliance' ) : 'OpenAI';
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe_destination() {
		if ( $this->compat ) {
			/* translators: %s: host name */
			return sprintf( __( 'The service at %s, operated by whoever runs that endpoint. Check its data policy.', 'erdo-cra-compliance' ), (string) wp_parse_url( $this->base(), PHP_URL_HOST ) );
		}
		return __( 'OpenAI, api.openai.com (United States). See openai.com/policies for how API data is handled.', 'erdo-cra-compliance' );
	}

	/**
	 * API base URL without trailing slash.
	 *
	 * @return string
	 */
	private function base() {
		return $this->compat ? untrailingslashit( (string) $this->settings['base_url'] ) : self::API;
	}

	/**
	 * Secret name of the key.
	 *
	 * @return string
	 */
	private function key_name() {
		return $this->compat ? 'ai_openai_compat_key' : 'ai_openai_key';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_ready() {
		if ( $this->compat && '' === $this->base() ) {
			return __( 'No endpoint URL is set.', 'erdo-cra-compliance' );
		}
		if ( ! $this->compat && ! Erdo_CRAGuard_Secrets::has( $this->key_name() ) ) {
			return __( 'No OpenAI API key is set.', 'erdo-cra-compliance' );
		}
		if ( '' === $this->model() ) {
			return __( 'No model is selected.', 'erdo-cra-compliance' );
		}
		return true;
	}

	/**
	 * Request headers (local endpoints such as Ollama may need no key).
	 *
	 * @return array
	 */
	private function headers() {
		$headers = array( 'Content-Type' => 'application/json' );
		$key     = Erdo_CRAGuard_Secrets::get( $this->key_name() );
		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		return $headers;
	}

	/**
	 * Generate text.
	 *
	 * @param string $system     System instruction.
	 * @param string $user       User message.
	 * @param int    $max_tokens Output limit.
	 * @return array|WP_Error { text, model, truncated }
	 */
	public function generate( $system, $user, $max_tokens ) {
		$request = array(
			'model'    => $this->model(),
			'messages' => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
		);
		// OpenAI's current models take max_completion_tokens; compatible servers commonly take max_tokens,
		// and small local models reject a limit larger than their context, so those get no extra room.
		if ( $this->compat ) {
			$request['max_tokens'] = (int) $max_tokens;
		} else {
			$request['max_completion_tokens'] = (int) $max_tokens + self::THINKING_ROOM;
		}

		$response = wp_remote_post(
			$this->base() . '/chat/completions',
			array(
				'timeout' => $this->timeout(),
				'headers' => $this->headers(),
				'body'    => wp_json_encode( $request ),
			)
		);

		$body = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$choice = isset( $body['choices'][0] ) ? $body['choices'][0] : array();
		$text   = isset( $choice['message']['content'] ) ? (string) $choice['message']['content'] : '';
		if ( isset( $choice['finish_reason'] ) && 'content_filter' === $choice['finish_reason'] ) {
			return new WP_Error( 'erdo_craguard_ai_refusal', __( 'The model declined this request.', 'erdo-cra-compliance' ) );
		}
		if ( '' === trim( $text ) ) {
			return self::empty_answer( isset( $choice['finish_reason'] ) && 'length' === $choice['finish_reason'] );
		}

		return array(
			'text'      => $text,
			'model'     => isset( $body['model'] ) ? (string) $body['model'] : $this->model(),
			'truncated' => isset( $choice['finish_reason'] ) && 'length' === $choice['finish_reason'],
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_models() {
		$response = wp_remote_get(
			$this->base() . '/models',
			array(
				'timeout' => 15,
				'headers' => $this->headers(),
			)
		);
		$body     = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$ids = array_values( array_filter( array_map( 'strval', wp_list_pluck( isset( $body['data'] ) ? (array) $body['data'] : array(), 'id' ) ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Error message from { error: { message } }.
	 *
	 * @param array $body Decoded body.
	 * @return string
	 */
	public function error_text( array $body ) {
		return isset( $body['error']['message'] ) ? sanitize_text_field( (string) $body['error']['message'] ) : '';
	}
}
