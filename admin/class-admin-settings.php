<?php
/**
 * Settings API implementation — all plugin options.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Admin_Settings
 *
 * Registers settings, sections, and fields via the WordPress Settings API.
 * All settings are stored in a single array option: erdo_craguard_settings.
 */
class Erdo_CRAGuard_Admin_Settings {

	const OPTION_KEY   = 'erdo_craguard_settings';
	const OPTION_GROUP = 'erdo_craguard_settings_group';
	const PAGE_SLUG    = 'erdo-craguard-settings';

	/**
	 * Register settings with WordPress.
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->get_defaults(),
			)
		);

		$this->register_general_section();
		$this->register_api_section();
		$this->register_notifications_section();

		/**
		 * Fires after the built-in settings sections are registered, so
		 * extensions can add sections and fields to the settings page.
		 * Store values under the same option array and keep them through
		 * the erdo_craguard_sanitize_settings filter.
		 *
		 * @param string $page_slug  Settings page slug for add_settings_section().
		 * @param string $option_key Option array name for field inputs.
		 */
		do_action( 'erdo_craguard_settings_sections', self::PAGE_SLUG, self::OPTION_KEY );
	}

	// ── Sections ─────────────────────────────────────────────────────────────

	/**
	 * Register the "General" settings section and its fields.
	 */
	private function register_general_section() {
		add_settings_section(
			'erdo_craguard_general',
			'General',
			'__return_false',
			self::PAGE_SLUG
		);

		add_settings_field(
			'scan_frequency',
			'Scan Frequency',
			array( $this, 'field_scan_frequency' ),
			self::PAGE_SLUG,
			'erdo_craguard_general',
			array( 'label_for' => 'erdo_craguard_scan_frequency' )
		);

		add_settings_field(
			'active_frameworks',
			'Active Compliance Frameworks',
			array( $this, 'field_active_frameworks' ),
			self::PAGE_SLUG,
			'erdo_craguard_general'
		);
	}

	/**
	 * Register the "API Integrations" settings section and its fields.
	 */
	private function register_api_section() {
		add_settings_section(
			'erdo_craguard_api',
			'API Integrations',
			function () {
				echo '<p>Connect third-party services to enhance compliance scanning.</p>';
			},
			self::PAGE_SLUG
		);

		add_settings_field(
			'use_wpvulnerability',
			__( 'Vulnerability database', 'erdo-cra-compliance' ),
			array( $this, 'field_use_wpvulnerability' ),
			self::PAGE_SLUG,
			'erdo_craguard_api',
			array( 'label_for' => 'erdo_craguard_use_wpvulnerability' )
		);

		add_settings_field(
			'patchstack_key',
			'Patchstack API Key',
			array( $this, 'field_patchstack_key' ),
			self::PAGE_SLUG,
			'erdo_craguard_api',
			array( 'label_for' => 'erdo_craguard_patchstack_key' )
		);
	}

	/**
	 * Register the "Notifications" settings section and its fields.
	 */
	private function register_notifications_section() {
		add_settings_section(
			'erdo_craguard_notifications',
			'Notifications',
			'__return_false',
			self::PAGE_SLUG
		);

		add_settings_field(
			'notify_email',
			'Notification Email',
			array( $this, 'field_notify_email' ),
			self::PAGE_SLUG,
			'erdo_craguard_notifications',
			array( 'label_for' => 'erdo_craguard_notify_email' )
		);

		add_settings_field(
			'notify_on_high',
			'Email on HIGH Risk',
			array( $this, 'field_notify_on_high' ),
			self::PAGE_SLUG,
			'erdo_craguard_notifications',
			array( 'label_for' => 'erdo_craguard_notify_on_high' )
		);
	}

	// ── Field renderers ───────────────────────────────────────────────────────

	/**
	 * Render the scan frequency select field.
	 */
	public function field_scan_frequency() {
		$opts  = $this->get_option( 'scan_frequency', 'daily' );
		$items = array(
			'daily'  => 'Daily',
			'weekly' => 'Weekly',
			'manual' => 'Manual only',
		);
		echo '<select id="erdo_craguard_scan_frequency" name="' . esc_attr( self::OPTION_KEY ) . '[scan_frequency]">';
		foreach ( $items as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $opts, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">How often to automatically run compliance scans.</p>';
	}

	/**
	 * Render the active compliance frameworks checkbox group.
	 */
	public function field_active_frameworks() {
		$saved      = $this->get_option( 'active_frameworks', array( 'cra', 'gdpr', 'nis2' ) );
		$frameworks = array(
			'cra'  => 'EU Cyber Resilience Act (CRA)',
			'gdpr' => 'General Data Protection Regulation (GDPR)',
			'nis2' => 'Network and Information Security Directive 2 (NIS2)',
		);
		foreach ( $frameworks as $key => $label ) {
			printf(
				'<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="%s[active_frameworks][]" value="%s"%s> %s</label>',
				esc_attr( self::OPTION_KEY ),
				esc_attr( $key ),
				checked( in_array( $key, (array) $saved, true ), true, false ),
				esc_html( $label )
			);
		}
	}

	/**
	 * Render the WPVulnerability opt-out checkbox.
	 */
	public function field_use_wpvulnerability() {
		$value = $this->get_option( 'use_wpvulnerability', true );
		printf(
			'<input type="checkbox" id="erdo_craguard_use_wpvulnerability" name="%s[use_wpvulnerability]" value="1"%s> ',
			esc_attr( self::OPTION_KEY ),
			checked( (bool) $value, true, false )
		);
		echo '<label for="erdo_craguard_use_wpvulnerability">' . esc_html__( 'Check plugins and themes against the free WPVulnerability database', 'erdo-cra-compliance' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Only plugin and theme slugs are sent to wpvulnerability.net — no site address or personal data. Results are cached for 12 hours. If a Patchstack key is set, Patchstack is used first.', 'erdo-cra-compliance' ) . '</p>';
	}

	/**
	 * Render the masked Patchstack API key field and its test-connection button.
	 */
	public function field_patchstack_key() {
		if ( Erdo_CRAGuard_Secrets::is_constant( 'patchstack_key' ) ) {
			echo '<p class="description">' . esc_html__( 'Set in wp-config.php (ERDO_CRAGUARD_PATCHSTACK_KEY).', 'erdo-cra-compliance' ) . '</p>';
		} else {
			$stored = $this->get_option( 'patchstack_key', '' );
			// Never echo the key; show a placeholder when one is stored and still decryptable.
			$display = Erdo_CRAGuard_Secrets::has( 'patchstack_key' ) ? str_repeat( '•', 20 ) : '';
			printf(
				'<input type="password" id="erdo_craguard_patchstack_key" name="%s[patchstack_key]" value="%s" class="regular-text" autocomplete="new-password">',
				esc_attr( self::OPTION_KEY ),
				esc_attr( $display )
			);
			echo '<p class="description">' . esc_html__( 'Your Patchstack Threat Intelligence API key, stored encrypted. Clear the field and save to remove it.', 'erdo-cra-compliance' ) . ' <a href="https://patchstack.com/for-hosts/" target="_blank" rel="noopener">' . esc_html__( 'Get a key →', 'erdo-cra-compliance' ) . '</a></p>';
			if ( '' !== $stored && '' === $display ) {
				echo '<p class="description" style="color:#b32d2e;">' . esc_html__( 'The stored key can no longer be decrypted (the site\'s security salts have changed). Please enter it again.', 'erdo-cra-compliance' ) . '</p>';
			}
		}

		// Test connection button.
		echo '<button type="button" class="button erdo-craguard-test-patchstack" style="margin-top:8px;">Test Connection</button>';
		echo '<span class="erdo-craguard-test-result" style="margin-left:10px;display:none;"></span>';
	}

	/**
	 * Render the notification email field.
	 */
	public function field_notify_email() {
		$value = $this->get_option( 'notify_email', get_option( 'admin_email' ) );
		printf(
			'<input type="email" id="erdo_craguard_notify_email" name="%s[notify_email]" value="%s" class="regular-text">',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $value )
		);
		echo '<p class="description">Receive an email when a HIGH risk vulnerability is detected.</p>';
	}

	/**
	 * Render the "email on HIGH risk" checkbox field.
	 */
	public function field_notify_on_high() {
		$value = $this->get_option( 'notify_on_high', true );
		printf(
			'<input type="checkbox" id="erdo_craguard_notify_on_high" name="%s[notify_on_high]" value="1"%s>',
			esc_attr( self::OPTION_KEY ),
			checked( $value, true, false )
		);
		echo '<label for="erdo_craguard_notify_on_high"> Send email when HIGH risk is detected</label>';
	}

	// ── Sanitization ──────────────────────────────────────────────────────────

	/**
	 * Sanitize and validate all settings before saving.
	 *
	 * @param  array $input Raw POST data.
	 * @return array        Sanitized values.
	 */
	public function sanitize_settings( $input ) {
		$output     = $this->get_defaults();
		$allowed    = array( 'daily', 'weekly', 'manual' );
		$fw_allowed = array( 'cra', 'gdpr', 'nis2' );

		if ( ! empty( $input['scan_frequency'] ) && in_array( $input['scan_frequency'], $allowed, true ) ) {
			$output['scan_frequency'] = $input['scan_frequency'];
		}

		if ( ! empty( $input['active_frameworks'] ) && is_array( $input['active_frameworks'] ) ) {
			$output['active_frameworks'] = array_values(
				array_intersect( array_map( 'sanitize_key', $input['active_frameworks'] ), $fw_allowed )
			);
		}

		// Masked placeholder = unchanged; empty = remove; an already-encrypted value
		// (internal update_option call) is kept as is; anything else is a new key.
		$raw_key = isset( $input['patchstack_key'] ) ? trim( (string) $input['patchstack_key'] ) : '';
		if ( false !== strpos( $raw_key, '•' ) ) {
			$output['patchstack_key'] = $this->get_option( 'patchstack_key', '' );
		} elseif ( 0 === strpos( $raw_key, Erdo_CRAGuard_Secrets::PREFIX ) ) {
			$output['patchstack_key'] = $raw_key;
		} else {
			$output['patchstack_key'] = Erdo_CRAGuard_Secrets::encrypt( sanitize_text_field( $raw_key ) );
		}

		if ( ! empty( $input['notify_email'] ) ) {
			$output['notify_email'] = sanitize_email( $input['notify_email'] );
		}

		$output['notify_on_high'] = ! empty( $input['notify_on_high'] );

		$output['use_wpvulnerability'] = ! empty( $input['use_wpvulnerability'] );

		// Reschedule cron if frequency changed.
		$this->maybe_reschedule_cron( $output['scan_frequency'] );

		/**
		 * Filter sanitized settings before they are saved. Extensions that
		 * add settings fields copy their (sanitized) keys from $input here;
		 * without it, unknown keys are dropped.
		 *
		 * @param array $output   Sanitized settings.
		 * @param array $input    Raw submitted settings.
		 * @param array $previous Settings before this save.
		 */
		return (array) apply_filters( 'erdo_craguard_sanitize_settings', $output, (array) $input, (array) get_option( self::OPTION_KEY, array() ) );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Get a single setting value.
	 *
	 * @param  string $key      Setting key.
	 * @param  mixed  $fallback Fallback value.
	 * @return mixed
	 */
	private function get_option( $key, $fallback = null ) {
		$settings = get_option( self::OPTION_KEY, array() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Return default settings array.
	 *
	 * @return array
	 */
	private function get_defaults() {
		return array(
			'scan_frequency'      => 'daily',
			'active_frameworks'   => array( 'cra', 'gdpr', 'nis2' ),
			'patchstack_key'      => '',
			'notify_email'        => get_option( 'admin_email' ),
			'notify_on_high'      => true,
			'use_wpvulnerability' => true,
		);
	}

	/**
	 * Reschedule cron when frequency setting changes.
	 *
	 * @param string $new_frequency New frequency value.
	 */
	private function maybe_reschedule_cron( $new_frequency ) {
		$new_hook = 'daily' === $new_frequency
			? 'erdo_craguard_daily_scan'
			: 'erdo_craguard_weekly_scan';

		// Frequency unchanged and event already scheduled — nothing to do.
		$saved = $this->get_option( 'scan_frequency', '' );
		if ( $saved === $new_frequency && 'manual' !== $new_frequency && wp_next_scheduled( $new_hook ) ) {
			return;
		}

		wp_clear_scheduled_hook( 'erdo_craguard_daily_scan' );
		wp_clear_scheduled_hook( 'erdo_craguard_weekly_scan' );

		if ( 'manual' === $new_frequency ) {
			return;
		}

		wp_schedule_event( time(), $new_frequency, $new_hook );
	}
}
