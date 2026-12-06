<?php
/**
 * Google Gemini provider (Generative Language API).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Provider_Gemini
 *
 *   POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent
 *   x-goog-api-key: <key>
 *   { systemInstruction: { parts: [ { text } ] }, contents: [ { role: user, parts: [ { text } ] } ],
 *     generationConfig: { maxOutputTokens } }
 *   → { candidates: [ { content: { parts: [ { text } ] }, finishReason } ] }
 *   GET .../v1beta/models → { models: [ { name: "models/…", supportedGenerationMethods } ] }
 *
 * The model is never guessed: the user picks one from the model list.
 */
class Erdo_CRAGuard_Ai_Provider_Gemini extends Erdo_CRAGuard_Ai_Provider {

	const API = 'https://generativelanguage.googleapis.com/v1beta';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return 'Google Gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe_destination() {
		return __( 'Google, generativelanguage.googleapis.com. Note that on Google\'s free tier, prompts may be used to improve Google\'s products; see ai.google.dev/gemini-api/terms.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_ready() {
		if ( ! Erdo_CRAGuard_Secrets::has( 'ai_gemini_key' ) ) {
			return __( 'No Gemini API key is set.', 'erdo-cra-compliance' );
		}
		if ( '' === $this->model() ) {
			return __( 'No model is selected.', 'erdo-cra-compliance' );
		}
		return true;
	}

	/**
	 * Request headers.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'x-goog-api-key' => Erdo_CRAGuard_Secrets::get( 'ai_gemini_key' ),
			'Content-Type'   => 'application/json',
		);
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
		$model    = preg_replace( '#^models/#', '', $this->model() );
		$response = wp_remote_post(
			self::API . '/models/' . rawurlencode( $model ) . ':generateContent',
			array(
				'timeout' => $this->timeout(),
				'headers' => $this->headers(),
				'body'    => wp_json_encode(
					array(
						'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
						'contents'          => array(
							array(
								'role'  => 'user',
								'parts' => array( array( 'text' => $user ) ),
							),
						),
						'generationConfig'  => array( 'maxOutputTokens' => (int) $max_tokens ),
					)
				),
			)
		);

		$body = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$candidate = isset( $body['candidates'][0] ) ? $body['candidates'][0] : array();
		$finish    = isset( $candidate['finishReason'] ) ? (string) $candidate['finishReason'] : '';
		if ( in_array( $finish, array( 'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII' ), true ) || ! empty( $body['promptFeedback']['blockReason'] ) ) {
			return new WP_Error( 'erdo_craguard_ai_refusal', __( 'The model declined this request.', 'erdo-cra-compliance' ) );
		}

		$text = '';
		foreach ( isset( $candidate['content']['parts'] ) ? (array) $candidate['content']['parts'] : array() as $part ) {
			if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		if ( '' === trim( $text ) ) {
			return new WP_Error( 'erdo_craguard_ai_empty', __( 'The model returned no text.', 'erdo-cra-compliance' ) );
		}

		return array(
			'text'      => $text,
			'model'     => $model,
			'truncated' => 'MAX_TOKENS' === $finish,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_models() {
		$response = wp_remote_get(
			self::API . '/models?pageSize=200',
			array(
				'timeout' => 15,
				'headers' => $this->headers(),
			)
		);
		$body     = $this->decode( $response, array( $this, 'error_text' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$ids = array();
		foreach ( isset( $body['models'] ) ? (array) $body['models'] : array() as $model ) {
			if ( isset( $model['name'] ) && in_array( 'generateContent', isset( $model['supportedGenerationMethods'] ) ? (array) $model['supportedGenerationMethods'] : array(), true ) ) {
				$ids[] = preg_replace( '#^models/#', '', (string) $model['name'] );
			}
		}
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
