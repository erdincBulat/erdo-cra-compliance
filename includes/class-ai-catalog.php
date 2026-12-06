<?php
/**
 * Catalogue of plugins that add AI chatbots or AI content generation.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Catalog
 *
 * Every slug was checked against the WordPress.org plugin directory when
 * it was added (2026-12-06). A plugin may appear in both lists.
 */
class Erdo_CRAGuard_Ai_Catalog {

	/**
	 * Plugins that put an AI chatbot (or an AI-capable chat) on the site.
	 *
	 * @var array<string, string>
	 */
	const CHATBOTS = array(
		'ai-engine'                 => 'AI Engine',
		'chatbot'                   => 'WPBot',
		'gpt3-ai-content-generator' => 'AI Puffer',
		'mxchat-basic'              => 'MxChat',
		'chatbot-chatgpt'           => 'Kognetiks Chatbot',
		'tidio-live-chat'           => 'Tidio (Lyro AI)',
		'smartsupp-live-chat'       => 'Smartsupp',
		'chatway-live-chat'         => 'Chatway',
		'botsonic'                  => 'Botsonic',
	);

	/**
	 * Plugins that generate text or images for publishing.
	 *
	 * @var array<string, string>
	 */
	const CONTENT = array(
		'ai-engine'                    => 'AI Engine',
		'gpt3-ai-content-generator'    => 'AI Puffer',
		'mxchat-basic'                 => 'MxChat',
		'getgenie'                     => 'GetGenie',
		'bertha-ai-free'               => 'Bertha AI',
		'ai-assistant-by-10web'        => '10Web AI Assistant',
		'ai-content-writer'            => 'AI Content Writer',
		'writesonic'                   => 'Writesonic',
		'ai-copilot-content-generator' => 'AI Copilot',
		'ai-post-generator'            => 'AI Post Generator',
		'ai'                           => 'WordPress AI (experiments)',
	);

	/**
	 * Active AI plugins on this site.
	 *
	 * @return array { chatbot: array slug => label, content: array slug => label }
	 */
	public static function detect() {
		$active = array_flip( Erdo_CRAGuard_Environment::get_active_plugin_slugs() );

		/**
		 * Filter the AI plugin catalogue.
		 *
		 * @param array $catalogue { chatbot: slug => label, content: slug => label }.
		 */
		$catalogue = (array) apply_filters(
			'erdo_craguard_ai_catalog',
			array(
				'chatbot' => self::CHATBOTS,
				'content' => self::CONTENT,
			)
		);

		return array(
			'chatbot' => array_intersect_key( isset( $catalogue['chatbot'] ) ? (array) $catalogue['chatbot'] : array(), $active ),
			'content' => array_intersect_key( isset( $catalogue['content'] ) ? (array) $catalogue['content'] : array(), $active ),
		);
	}
}
