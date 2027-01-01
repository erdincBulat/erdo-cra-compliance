<?php
/**
 * Runs AI features with consent, preview, limits and caching.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Service
 *
 * The only way plugin code reaches an AI provider. Before anything is
 * sent:
 *   1. AI must be enabled and consented to for the configured provider
 *      (Erdo_CRAGuard_Ai_Settings), and the provider must be ready.
 *   2. The caller must be an administrator (manage_options) — or WP-CLI.
 *   3. The prompt is built from minimal inputs and redacted
 *      (Erdo_CRAGuard_Ai_Prompts, Erdo_CRAGuard_Ai_Redactor); preview()
 *      returns exactly that text without sending it.
 *   4. A daily request limit applies; identical requests are answered
 *      from a 7-day cache and do not count.
 * Every result carries a notice that it is an AI draft, not legal advice.
 */
class Erdo_CRAGuard_Ai_Service {

	const USAGE_OPTION   = 'erdo_craguard_ai_usage';
	const SUMMARY_OPTION = 'erdo_craguard_ai_summary';
	const CACHE_TTL      = 7 * DAY_IN_SECONDS;

	/**
	 * Why AI cannot be used right now, or true.
	 *
	 * @return true|string
	 */
	public static function availability() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return __( 'AI features are turned off. An administrator can turn them on in the plugin settings.', 'erdo-cra-compliance' );
		}
		if ( ! Erdo_CRAGuard_Ai_Settings::has_consent( $settings ) ) {
			return __( 'Confirm in the AI settings what will be sent to the selected provider before using AI features.', 'erdo-cra-compliance' );
		}
		$provider = Erdo_CRAGuard_Ai_Settings::provider();
		if ( ! $provider ) {
			return __( 'No AI provider is selected.', 'erdo-cra-compliance' );
		}
		return $provider->is_ready();
	}

	/**
	 * Show what would be sent, without sending it.
	 *
	 * @param string $feature Feature id.
	 * @param array  $args    Feature arguments.
	 * @return array|WP_Error { provider, destination, model, system, user, max_tokens }
	 */
	public static function preview( $feature, array $args ) {
		$allowed = self::check_caller();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$prompt = Erdo_CRAGuard_Ai_Prompts::build( $feature, $args );
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}

		$provider = Erdo_CRAGuard_Ai_Settings::provider();
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		return array(
			'provider'    => $provider ? $provider->get_label() : '',
			'destination' => $provider ? $provider->describe_destination() : '',
			'model'       => $settings['model'],
			'system'      => $prompt['system'],
			'user'        => $prompt['user'],
			'max_tokens'  => $prompt['max_tokens'],
		);
	}

	/**
	 * Run a feature.
	 *
	 * @param string $feature Feature id.
	 * @param array  $args    Feature arguments.
	 * @return array|WP_Error { text, notice, provider, model, cached, truncated, generated_at }
	 */
	public static function run( $feature, array $args ) {
		$allowed = self::check_caller();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$available = self::availability();
		if ( true !== $available ) {
			return new WP_Error( 'erdo_craguard_ai_unavailable', $available, array( 'status' => 409 ) );
		}

		$prompt = Erdo_CRAGuard_Ai_Prompts::build( $feature, $args );
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}

		$provider  = Erdo_CRAGuard_Ai_Settings::provider();
		$settings  = Erdo_CRAGuard_Ai_Settings::get();
		$cache_key = 'erdo_craguard_aic_' . md5( wp_json_encode( array( $provider->get_id(), $settings['model'], $settings['base_url'], $prompt ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['text'] ) ) {
			$cached['cached'] = true;
			if ( 'summary' === $feature ) {
				self::store_summary( $cached );
			}
			return $cached;
		}

		$limit = self::consume_quota( (int) $settings['daily_limit'] );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}

		$result = $provider->generate( $prompt['system'], $prompt['user'], $prompt['max_tokens'] );
		if ( is_wp_error( $result ) ) {
			// A request the provider rejected or never received does not count against the limit.
			self::release_quota();
			return $result;
		}

		$out = array(
			'text'         => self::clean( $result['text'] ),
			'notice'       => self::notice( $provider->get_label(), $result['model'] ),
			'provider'     => $provider->get_label(),
			'model'        => $result['model'],
			'cached'       => false,
			'truncated'    => ! empty( $result['truncated'] ),
			'generated_at' => time(),
		);

		set_transient( $cache_key, $out, self::CACHE_TTL );

		if ( 'summary' === $feature ) {
			self::store_summary( $out );
		}

		/**
		 * Fires after an AI feature produced a result (not for cache hits).
		 *
		 * @param string $feature Feature id.
		 * @param array  $out     Result.
		 */
		do_action( 'erdo_craguard_ai_generated', $feature, $out );

		return $out;
	}

	/**
	 * Keep a summary for the report, with the results it describes.
	 *
	 * @param array $summary Result of run().
	 */
	private static function store_summary( array $summary ) {
		$summary['results'] = self::results_fingerprint();
		update_option( self::SUMMARY_OPTION, $summary, false );
	}

	/**
	 * The stored summary.
	 *
	 * @return array|null { text, notice, generated_at, is_current: bool, … } — is_current is false
	 *                    once the findings or scores differ from those it describes.
	 */
	public static function get_summary() {
		$summary = get_option( self::SUMMARY_OPTION );
		if ( ! is_array( $summary ) || empty( $summary['text'] ) ) {
			return null;
		}
		$summary['is_current'] = isset( $summary['results'] ) && self::results_fingerprint() === $summary['results'];
		return $summary;
	}

	/**
	 * Identifies the current open findings and scores.
	 *
	 * @return string
	 */
	private static function results_fingerprint() {
		$scores = Erdo_CRAGuard_Scorer::calculate();
		$rows   = ( new Erdo_CRAGuard_Findings_Store() )->query( array( 'framework' => array_keys( $scores['frameworks'] ) ) );
		return md5( wp_json_encode( array( wp_list_pluck( $scores['frameworks'], 'score' ), wp_list_pluck( $rows, 'severity', 'id' ) ) ) );
	}

	/**
	 * Requests used today and the limit.
	 *
	 * @return array { used, limit, date }
	 */
	public static function usage() {
		$settings = Erdo_CRAGuard_Ai_Settings::get();
		$usage    = get_option( self::USAGE_OPTION, array() );
		$today    = gmdate( 'Y-m-d' );
		return array(
			'used'  => ( is_array( $usage ) && isset( $usage['date'] ) && $today === $usage['date'] ) ? (int) $usage['count'] : 0,
			'limit' => (int) $settings['daily_limit'],
			'date'  => $today,
		);
	}

	/**
	 * Only administrators (or WP-CLI) may send data to an AI provider.
	 *
	 * @return true|WP_Error
	 */
	private static function check_caller() {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'manage_options' ) ) {
			return true;
		}
		return new WP_Error( 'erdo_craguard_ai_forbidden', __( 'Only administrators can use the AI features.', 'erdo-cra-compliance' ), array( 'status' => 403 ) );
	}

	/**
	 * Count one request against today's limit.
	 *
	 * @param int $limit Daily limit.
	 * @return true|WP_Error
	 */
	private static function consume_quota( $limit ) {
		$usage = self::usage();
		if ( $usage['used'] >= $limit ) {
			return new WP_Error(
				'erdo_craguard_ai_limit',
				/* translators: %d: daily limit */
				sprintf( __( 'The daily limit of %d AI requests has been reached. It resets at midnight (UTC) and can be changed in the AI settings.', 'erdo-cra-compliance' ), $limit ),
				array( 'status' => 429 )
			);
		}
		update_option(
			self::USAGE_OPTION,
			array(
				'date'  => $usage['date'],
				'count' => $usage['used'] + 1,
			),
			false
		);
		return true;
	}

	/**
	 * Give back one request (after a failed call).
	 */
	private static function release_quota() {
		$usage = self::usage();
		update_option(
			self::USAGE_OPTION,
			array(
				'date'  => $usage['date'],
				'count' => max( 0, $usage['used'] - 1 ),
			),
			false
		);
	}

	/**
	 * Normalise line endings and trim. The text is kept as written (it may
	 * legitimately mention markup such as "<html lang>"); it is plain text
	 * and must be escaped wherever it is output.
	 *
	 * @param string $text Model output.
	 * @return string
	 */
	private static function clean( $text ) {
		return trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
	}

	/**
	 * Draft notice shown with every AI result.
	 *
	 * @param string $provider Provider label.
	 * @param string $model    Model id.
	 * @return string
	 */
	private static function notice( $provider, $model ) {
		return sprintf(
			/* translators: 1: provider, 2: model, 3: date */
			__( 'AI-generated draft (%1$s, %2$s, %3$s). Not legal advice — review and adapt it before you use it.', 'erdo-cra-compliance' ),
			$provider,
			$model,
			wp_date( get_option( 'date_format', 'Y-m-d' ) )
		);
	}
}
