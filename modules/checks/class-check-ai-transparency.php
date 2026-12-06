<?php
/**
 * Check: People know when they deal with AI (self-declared).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Check_Ai_Transparency
 */
class Erdo_CRAGuard_Check_Ai_Transparency extends Erdo_CRAGuard_Declaration_Check {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'ai_act.transparency';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_framework() {
		return 'ai_act';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'People know when they deal with AI', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Chatbots must make clear that people are talking to an AI, and AI-generated images, audio and video (and AI texts on matters of public interest) must be disclosed, since 2 August 2026.', 'erdo-cra-compliance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_reference() {
		return __( 'AI Act Art. 50', 'erdo-cra-compliance' );
	}
}
