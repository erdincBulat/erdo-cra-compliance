<?php
/**
 * Anthropic (Claude) provider via the Messages API.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Provider_Anthropic
 *
 * Raw HTTP through the WordPress HTTP API (the plugin supports PHP 7.4 and
 * may only make requests with wp_remote_*, so the official PHP SDK is not
 * bundled):
 *
 *   POST https://api.anthropic.com/v1/messages
 *   x-api-key, anthropic-version: 2026-10-21, content-type: application/json
 *   { model, max_tokens, system, messages: [ { role: user, content } ] }
 *   → { content: [ { type: text, text } ], stop_reason, usage }
 *
 * API version 2026-10-21 rejects temperature/top_p/top_k, so none are
 * sent. The default model is Claude Opus 5.5. For models that support
 * them, server-side refusal fallbacks are enabled (beta
 * server-side-fallback-2026-07-01, fallbacks: "default"), so a request a
 * safety classifier declines is retried on a fallback model instead of
 * failing. Other models get a plain request.
 */
class Erdo_CRAGuard_Ai_Provider_Anthropic extends Erdo_CRAGuard_Ai_Provider {

	const API         = 'https://api.anthropic.com/v1';
	const API_VERSION = '2026-10-21';

	/**
	 * Models that accept server-side refusal fallbacks.
	 *
	 * @var string[]
	 */
	const FALLBACK_MODELS = array( 'claude-opus-5-6', 'claude-opus-5-5', 'claude-opus-5', 'claude-fable-5-2', 'claude-fable-5-1', 'claude-sonnet-5-6', 'claude-sonnet-5-5' );

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'anthropic';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return 'Anthropic (Claude)';
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe_destination() {
		return __( 'Anthropic PBC, api.anthropic.com (United States). See anthropic.com/legal for how API data is handled.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function default_model() {
		return 'claude-opus-5-5';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_ready() {
		return Erdo_CRAGuard_Secrets::has( 'ai_anthropic_key' ) ? true : __( 'No Anthropic API key is set.', 'erdo-cra-compliance' );
	}

	/**
	 * Request headers.
	 *
	 * @param bool $beta Add the refusal-fallback beta header.
	 * @return array
	 */
	private function headers( $beta = false ) {
		$headers = array(
			'x-api-key'         => Erdo_CRAGuard_Secrets::get( 'ai_anthropic_key' ),
			'anthropic-version' => self::API_VERSION,
			'content-type'      => 'application/json',
		);
		if ( $beta ) {
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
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
		$model    = $this->model();
		$fallback = in_array( $model, self::FALLBACK_MODELS, true );
		$request  = array(
			'model'      => $model,
			'max_tokens' => (int) $max_tokens + self::THINKING_ROOM,
			'system'     => $system,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
		);
		if ( $fallback ) {
			$request['fallbacks'] = 'default';
		}

		$response = wp_remote_post(
			self::API . '/messages',
			array(
				'timeout' => $this->timeout(),
				'headers' => $this->headers( $fallback ),
				'body'    => wp_json_encode( $request ),
			)
		);

		$body = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		if ( isset( $body['stop_reason'] ) && 'refusal' === $body['stop_reason'] ) {
			return new WP_Error( 'erdo_craguard_ai_refusal', __( 'The model declined this request.', 'erdo-cra-compliance' ) );
		}

		$text = '';
		foreach ( isset( $body['content'] ) ? (array) $body['content'] : array() as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}

		if ( '' === trim( $text ) ) {
			return self::empty_answer( isset( $body['stop_reason'] ) && 'max_tokens' === $body['stop_reason'] );
		}

		return array(
			'text'      => $text,
			'model'     => isset( $body['model'] ) ? (string) $body['model'] : $model,
			'truncated' => isset( $body['stop_reason'] ) && 'max_tokens' === $body['stop_reason'],
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_models() {
		$response = wp_remote_get(
			self::API . '/models?limit=100',
			array(
				'timeout' => 15,
				'headers' => $this->headers(),
			)
		);
		$body     = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		return array_values( array_filter( array_map( 'strval', wp_list_pluck( isset( $body['data'] ) ? (array) $body['data'] : array(), 'id' ) ) ) );
	}

	/**
	 * Error message from an error body ({ type: error, error: { type, message } }).
	 *
	 * @param array $body Decoded body.
	 * @return string
	 */
	public function error_text( array $body ) {
		return isset( $body['error']['message'] ) ? sanitize_text_field( $body['error']['message'] ) : '';
	}
}
