<?php
/**
 * WordPress core AI Client (WordPress 7.0+).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Provider_Wp_Core
 *
 * Uses wp_ai_client_prompt(): the site owner chooses the provider and
 * enters its key once under Settings → Connectors, and every plugin
 * reuses it. This plugin then never sees or stores a key. Which company
 * receives the text depends on that core setting, so the consent screen
 * says so.
 */
class Erdo_CRAGuard_Ai_Provider_Wp_Core extends Erdo_CRAGuard_Ai_Provider {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'wp_core';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return __( 'WordPress AI (Settings → Connectors)', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function describe_destination() {
		return __( 'The AI provider configured in WordPress under Settings → Connectors. Check that provider\'s data policy.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_ready() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return __( 'This WordPress version has no built-in AI client (WordPress 7.0 or newer is needed).', 'erdo-cra-compliance' );
		}
		if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
			return __( 'AI is disabled on this site (WP_AI_SUPPORT or the wp_supports_ai filter).', 'erdo-cra-compliance' );
		}
		try {
			$supported = wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			$supported = false;
		}
		return $supported ? true : __( 'No AI provider that can generate text is connected under Settings → Connectors.', 'erdo-cra-compliance' );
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
		$ready = $this->is_ready();
		if ( true !== $ready ) {
			return new WP_Error( 'erdo_craguard_ai_not_ready', $ready );
		}

		try {
			$builder = wp_ai_client_prompt( $user )
				->using_system_instruction( $system )
				->using_max_tokens( (int) $max_tokens );
			if ( '' !== $this->settings['model'] ) {
				$builder = $builder->using_model_preference( $this->settings['model'] );
			}
			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'erdo_craguard_ai_core', $e->getMessage() );
		}

		if ( is_wp_error( $text ) ) {
			return $text;
		}
		if ( '' === trim( (string) $text ) ) {
			return new WP_Error( 'erdo_craguard_ai_empty', __( 'The model returned no text.', 'erdo-cra-compliance' ) );
		}

		return array(
			'text'      => (string) $text,
			'model'     => '' !== $this->settings['model'] ? $this->settings['model'] : 'wp-core-default',
			'truncated' => false,
		);
	}
}
