<?php
/**
 * "AI assistant" section of the settings page.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Ai_Settings
 *
 * Added to the settings page through the plugin's own
 * erdo_craguard_settings_sections hook, saved as the separate
 * erdo_craguard_ai option. Before AI can be used, an administrator must
 * tick a consent box that states exactly what is sent and where.
 */
class Erdo_CRAGuard_Admin_Ai_Settings {

	const SECTION = 'erdo_craguard_ai';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'erdo_craguard_settings_sections', array( $this, 'add_section' ), 10, 2 );
	}

	/**
	 * Register the option, section and fields.
	 *
	 * @param string $page_slug Settings page slug.
	 */
	public function add_section( $page_slug ) {
		register_setting(
			Erdo_CRAGuard_Admin_Settings::OPTION_GROUP,
			Erdo_CRAGuard_Ai_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Erdo_CRAGuard_Ai_Settings', 'sanitize' ),
				'default'           => Erdo_CRAGuard_Ai_Settings::defaults(),
			)
		);

		add_settings_section(
			self::SECTION,
			__( 'AI assistant (optional)', 'erdo-cra-compliance' ),
			array( $this, 'section_intro' ),
			$page_slug
		);

		$fields = array(
			'enabled'     => __( 'AI features', 'erdo-cra-compliance' ),
			'provider'    => __( 'Provider', 'erdo-cra-compliance' ),
			'api_key'     => __( 'API key', 'erdo-cra-compliance' ),
			'base_url'    => __( 'Endpoint URL', 'erdo-cra-compliance' ),
			'model'       => __( 'Model', 'erdo-cra-compliance' ),
			'language'    => __( 'Answer language', 'erdo-cra-compliance' ),
			'daily_limit' => __( 'Daily request limit', 'erdo-cra-compliance' ),
			'consent'     => __( 'What is sent', 'erdo-cra-compliance' ),
		);
		foreach ( $fields as $key => $label ) {
			add_settings_field( 'erdo_craguard_ai_' . $key, $label, array( $this, 'field_' . $key ), $page_slug, self::SECTION, array( 'label_for' => 'erdo_craguard_ai_' . $key ) );
		}
	}

	/**
	 * Section introduction with the current status.
	 */
	public function section_intro() {
		$available = Erdo_CRAGuard_Ai_Service::availability();
		$usage     = Erdo_CRAGuard_Ai_Service::usage();
		echo '<p>' . esc_html__( 'Optional, off by default, and uses your own AI provider account: explanations of findings, a compliance assistant, document drafts, report summaries and translations. Everything it writes is a draft, not legal advice.', 'erdo-cra-compliance' ) . '</p>';
		if ( true === $available ) {
			/* translators: 1: requests used today, 2: daily limit */
			echo '<p><strong>' . esc_html( sprintf( __( 'Ready. %1$d of %2$d requests used today.', 'erdo-cra-compliance' ), $usage['used'], $usage['limit'] ) ) . '</strong></p>';
		} else {
			echo '<p><em>' . esc_html( $available ) . '</em></p>';
		}
	}

	/**
	 * Name attribute for a field.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private function name( $key ) {
		return Erdo_CRAGuard_Ai_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Enable checkbox.
	 */
	public function field_enabled() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		printf(
			'<label><input type="checkbox" id="erdo_craguard_ai_enabled" name="%s" value="1"%s> %s</label>',
			esc_attr( $this->name( 'enabled' ) ),
			checked( ! empty( $settings['enabled'] ), true, false ),
			esc_html__( 'Turn on AI features', 'erdo-cra-compliance' )
		);
	}

	/**
	 * Provider select.
	 */
	public function field_provider() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		$options  = array(
			'wp_core'       => __( 'WordPress AI (Settings → Connectors, WordPress 7.0+)', 'erdo-cra-compliance' ),
			'anthropic'     => 'Anthropic (Claude)',
			'openai'        => 'OpenAI',
			'gemini'        => 'Google Gemini',
			'openai_compat' => __( 'OpenAI-compatible endpoint (OpenRouter, Mistral, Ollama, …)', 'erdo-cra-compliance' ),
		);
		echo '<select id="erdo_craguard_ai_provider" name="' . esc_attr( $this->name( 'provider' ) ) . '">';
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $settings['provider'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		$provider = Erdo_CRAGuard_Ai_Settings::provider();
		if ( $provider ) {
			$ready = $provider->is_ready();
			echo '<p class="description">' . esc_html( true === $ready ? __( 'Provider is configured.', 'erdo-cra-compliance' ) : $ready ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Changing the provider withdraws the confirmation below; you will be asked again.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * API key for the selected provider (masked).
	 */
	public function field_api_key() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		$key_name = Erdo_CRAGuard_Ai_Settings::KEY_NAMES[ $settings['provider'] ];
		if ( '' === $key_name ) {
			echo '<p class="description">' . esc_html__( 'Not needed: WordPress AI uses the key entered under Settings → Connectors.', 'erdo-cra-compliance' ) . '</p>';
			return;
		}
		if ( Erdo_CRAGuard_Secrets::is_constant( $key_name ) ) {
			echo '<p class="description">' . esc_html__( 'Set in wp-config.php.', 'erdo-cra-compliance' ) . '</p>';
			return;
		}
		printf(
			'<input type="password" id="erdo_craguard_ai_api_key" name="%s" value="%s" class="regular-text" autocomplete="new-password">',
			esc_attr( $this->name( 'api_key' ) ),
			esc_attr( Erdo_CRAGuard_Secrets::has( $key_name ) ? str_repeat( '•', 20 ) : '' )
		);
		echo '<p class="description">' . esc_html__( 'Stored encrypted. Clear the field and save to remove it. Applies to the provider selected above.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Endpoint URL (OpenAI-compatible only).
	 */
	public function field_base_url() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		printf(
			'<input type="url" id="erdo_craguard_ai_base_url" name="%s" value="%s" class="regular-text" placeholder="https://openrouter.ai/api/v1">',
			esc_attr( $this->name( 'base_url' ) ),
			esc_attr( $settings['base_url'] )
		);
		echo '<p class="description">' . esc_html__( 'Only for an OpenAI-compatible endpoint — for example a self-hosted model that keeps data in the EU.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Model id.
	 */
	public function field_model() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		printf(
			'<input type="text" id="erdo_craguard_ai_model" name="%s" value="%s" class="regular-text" placeholder="%s">',
			esc_attr( $this->name( 'model' ) ),
			esc_attr( $settings['model'] ),
			esc_attr( 'anthropic' === $settings['provider'] ? 'claude-opus-5-5' : '' )
		);
		echo '<p class="description">' . esc_html__( 'Leave empty for the default (Claude: claude-opus-5-5; WordPress AI: the site\'s default). OpenAI, Gemini and compatible endpoints need a model; "wp erdo-craguard ai models" lists the ones your key can use.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Answer language.
	 */
	public function field_language() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		printf(
			'<input type="text" id="erdo_craguard_ai_language" name="%s" value="%s" class="small-text" placeholder="%s">',
			esc_attr( $this->name( 'language' ) ),
			esc_attr( $settings['language'] ),
			esc_attr( determine_locale() )
		);
		echo '<p class="description">' . esc_html__( 'A WordPress locale such as de_DE or tr_TR. Empty: your admin language.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Daily limit.
	 */
	public function field_daily_limit() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		printf(
			'<input type="number" min="1" max="1000" id="erdo_craguard_ai_daily_limit" name="%s" value="%d" class="small-text">',
			esc_attr( $this->name( 'daily_limit' ) ),
			(int) $settings['daily_limit']
		);
		echo '<p class="description">' . esc_html__( 'Protects your provider bill. Repeated identical requests are answered from a cache and do not count.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Consent checkbox with the exact data description.
	 */
	public function field_consent() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		$provider = Erdo_CRAGuard_Ai_Settings::provider();

		echo '<p>' . esc_html__( 'When you use an AI feature, the following is sent to the selected provider:', 'erdo-cra-compliance' ) . '</p><ul style="list-style:disc;margin-left:20px">';
		foreach ( array(
			__( 'the texts of the findings involved, and the descriptions of the checks', 'erdo-cra-compliance' ),
			__( 'your setup answers (what kind of site this is) and the readiness scores', 'erdo-cra-compliance' ),
			__( 'names of third-party services, AI plugins or your own products detected on the site (for document drafts)', 'erdo-cra-compliance' ),
			__( 'whatever you type into the assistant or ask to translate', 'erdo-cra-compliance' ),
		) as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'E-mail addresses, IP addresses, phone numbers, your users\' names and the site address are replaced with placeholders first. Posts, pages, comments, form submissions and user lists are never sent. Each feature can show the exact text before sending it.', 'erdo-cra-compliance' ) . '</p>';
		if ( $provider ) {
			/* translators: %s: provider and where data goes */
			echo '<p><strong>' . esc_html( sprintf( __( 'Recipient: %s', 'erdo-cra-compliance' ), $provider->describe_destination() ) ) . '</strong></p>';
		}

		// The recipient named above: consent counts only for that one.
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $this->name( 'consent_form' ) ), esc_attr( Erdo_CRAGuard_Ai_Settings::destination_key( $settings ) ) );
		printf(
			'<label><input type="checkbox" id="erdo_craguard_ai_consent" name="%s" value="1"%s> %s</label>',
			esc_attr( $this->name( 'consent' ) ),
			checked( Erdo_CRAGuard_Ai_Settings::has_consent( $settings ), true, false ),
			esc_html__( 'I understand and agree that this data is sent to the provider above when I use AI features.', 'erdo-cra-compliance' )
		);
		if ( Erdo_CRAGuard_Ai_Settings::has_consent( $settings ) ) {
			/* translators: %s: date */
			echo '<p class="description">' . esc_html( sprintf( __( 'Confirmed on %s.', 'erdo-cra-compliance' ), wp_date( get_option( 'date_format', 'Y-m-d' ), (int) $settings['consent']['time'] ) ) ) . '</p>';
		}
	}
}
