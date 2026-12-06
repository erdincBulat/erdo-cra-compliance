<?php
/**
 * WP-CLI commands: `wp erdo-craguard scan` and `wp erdo-craguard status`.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_CLI_Command
 *
 * Registered with WP_CLI::add_command() only when running under WP-CLI —
 * see Erdo_CRAGuard_Plugin::define_cli_hooks(). Lets agencies and CI
 * pipelines trigger a compliance scan without opening wp-admin.
 */
class Erdo_CRAGuard_CLI_Command {

	/**
	 * Run a compliance scan.
	 *
	 * ## OPTIONS
	 *
	 * [--frameworks=<frameworks>]
	 * : Comma-separated list of frameworks to scan.
	 * ---
	 * default: cra,gdpr,nis2
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard scan
	 *     wp erdo-craguard scan --frameworks=cra,gdpr
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function scan( $args, $assoc_args ) {
		$raw        = isset( $assoc_args['frameworks'] ) ? $assoc_args['frameworks'] : 'cra,gdpr,nis2';
		$requested  = array_map( 'trim', explode( ',', $raw ) );
		$frameworks = array_values( array_intersect( $requested, array( 'cra', 'gdpr', 'nis2' ) ) );

		if ( empty( $frameworks ) ) {
			WP_CLI::error( 'No valid frameworks given. Use a comma-separated list of: cra, gdpr, nis2.' );
			return;
		}

		WP_CLI::log( 'Scanning: ' . implode( ', ', $frameworks ) . '…' );

		$results = Erdo_CRAGuard_Scan_Runner::run( $frameworks, 'cli', false );

		$counts = array(
			'high'    => 0,
			'medium'  => 0,
			'low'     => 0,
			'unknown' => 0,
		);
		foreach ( $results as $result ) {
			$level = isset( $result['risk_level'] ) ? $result['risk_level'] : 'unknown';
			if ( isset( $counts[ $level ] ) ) {
				++$counts[ $level ];
			}
		}

		WP_CLI\Utils\format_items(
			'table',
			array(
				array(
					'total'   => count( $results ),
					'high'    => $counts['high'],
					'medium'  => $counts['medium'],
					'low'     => $counts['low'],
					'unknown' => $counts['unknown'],
				),
			),
			array( 'total', 'high', 'medium', 'low', 'unknown' )
		);

		if ( $counts['high'] > 0 ) {
			WP_CLI::warning( sprintf( '%d HIGH risk finding(s) — review the dashboard for details.', $counts['high'] ) );
		}

		WP_CLI::success( sprintf( 'Scan complete: %d finding(s) recorded.', count( $results ) ) );
	}

	/**
	 * Show the current compliance status without running a new scan.
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard status
	 *
	 * @param array $args       Positional arguments, unused — required by the WP-CLI command signature.
	 * @param array $assoc_args Associative arguments, unused — required by the WP-CLI command signature.
	 */
	public function status( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- required by the WP-CLI command signature.
		$status = Erdo_CRAGuard_Score_History::get_current_status();

		if ( ! $status['last_scan'] ) {
			WP_CLI::log( 'No scan has been run yet. Use `wp erdo-craguard scan` to run one.' );
			return;
		}

		WP_CLI::log( sprintf( 'Last scan: %s (%s ago)', $status['last_scan'], human_time_diff( strtotime( $status['last_scan'] ) ) ) );
		WP_CLI::log( sprintf( 'Compliance score: %d/100', $status['score'] ) );

		$rows_out = array();
		foreach ( $status['frameworks'] as $fw => $fw_counts ) {
			$rows_out[] = array(
				'framework' => strtoupper( $fw ),
				'high'      => $fw_counts['high'],
				'medium'    => $fw_counts['medium'],
				'low'       => $fw_counts['low'],
				'unknown'   => $fw_counts['unknown'],
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows_out, array( 'framework', 'high', 'medium', 'low', 'unknown' ) );
	}

	/**
	 * Show or set the site profile (which EU rules apply).
	 *
	 * ## OPTIONS
	 *
	 * [--<field>=<value>]
	 * : Set an answer, e.g. --sells_online=consumers. Questions: eu_presence,
	 * sells_online, employees, turnover, nis2_sector, distributes_software,
	 * ai_chatbot, ai_content. Setting any answer marks setup as completed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard profile
	 *     wp erdo-craguard profile --sells_online=consumers --employees=10_49
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Answers to set.
	 */
	public function profile( $args, $assoc_args ) {
		$updates = array_intersect_key( $assoc_args, Erdo_CRAGuard_Site_Profile::QUESTIONS );
		$unknown = array_diff_key( $assoc_args, Erdo_CRAGuard_Site_Profile::QUESTIONS );
		if ( ! empty( $unknown ) ) {
			WP_CLI::error( 'Unknown question(s): ' . implode( ', ', array_keys( $unknown ) ) );
		}

		$profile = Erdo_CRAGuard_Site_Profile::current();
		if ( ! empty( $updates ) ) {
			foreach ( $updates as $key => $value ) {
				if ( ! in_array( $value, Erdo_CRAGuard_Site_Profile::QUESTIONS[ $key ], true ) ) {
					WP_CLI::error( sprintf( '%s must be one of: %s', $key, implode( ', ', Erdo_CRAGuard_Site_Profile::QUESTIONS[ $key ] ) ) );
				}
			}
			$profile = Erdo_CRAGuard_Site_Profile::save( array_merge( $profile->get_answers(), $updates ) );
			WP_CLI::success( 'Profile saved.' );
		}

		WP_CLI::log( $profile->is_completed() ? 'Setup: completed' : 'Setup: not completed (guessed answers: ' . implode( ', ', $profile->get_assumed() ) . ')' );
		$rows = array();
		foreach ( $profile->get_answers() as $key => $value ) {
			$rows[] = array(
				'question' => $key,
				'answer'   => $value,
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'question', 'answer' ) );

		$rows = array();
		foreach ( $profile->get_applicability() as $fw => $row ) {
			$rows[] = array(
				'framework' => $fw,
				'applies'   => $row['applies'] ? 'yes' : 'no',
				'reason'    => $row['reason'],
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'framework', 'applies', 'reason' ) );
	}

	/**
	 * Use the optional AI features.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status | models | configure | preview | run
	 *
	 * [--feature=<feature>]
	 * : For preview/run: explain, assistant, draft, summary, translate.
	 *
	 * [--finding=<id>]
	 * : Finding id (explain).
	 *
	 * [--question=<text>]
	 * : Question (assistant).
	 *
	 * [--type=<type>]
	 * : Document type (draft): privacy_services, accessibility_statement, ai_transparency, vdp, incident_early_warning.
	 *
	 * [--text=<text>]
	 * : Text to translate, or the description for an incident draft.
	 *
	 * [--language=<language>]
	 * : Target language (translate).
	 *
	 * [--provider=<provider>]
	 * : configure: wp_core, anthropic, openai, gemini, openai_compat.
	 *
	 * [--model=<model>]
	 * : configure: model id.
	 *
	 * [--key=<key>]
	 * : configure: API key (stored encrypted). Prefer the ERDO_CRAGUARD_*_KEY constants in wp-config.php.
	 *
	 * [--base-url=<url>]
	 * : configure: OpenAI-compatible endpoint.
	 *
	 * [--enable]
	 * : configure: turn AI features on.
	 *
	 * [--consent]
	 * : configure: confirm that the data described in the settings may be sent to the provider.
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard ai status
	 *     wp erdo-craguard ai configure --provider=anthropic --enable --consent
	 *     wp erdo-craguard ai preview --feature=explain --finding=12
	 *     wp erdo-craguard ai run --feature=draft --type=accessibility_statement
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function ai( $args, $assoc_args ) {
		$action = isset( $args[0] ) ? $args[0] : 'status';

		if ( 'status' === $action ) {
			$settings  = Erdo_CRAGuard_Ai_Settings::get();
			$provider  = Erdo_CRAGuard_Ai_Settings::provider();
			$available = Erdo_CRAGuard_Ai_Service::availability();
			$usage     = Erdo_CRAGuard_Ai_Service::usage();
			WP_CLI::log( 'Enabled:   ' . ( $settings['enabled'] ? 'yes' : 'no' ) );
			WP_CLI::log( 'Provider:  ' . ( $provider ? $provider->get_label() : '-' ) . ( '' !== $settings['model'] ? ' / ' . $settings['model'] : '' ) );
			WP_CLI::log( 'Consent:   ' . ( Erdo_CRAGuard_Ai_Settings::has_consent( $settings ) ? 'given' : 'not given' ) );
			WP_CLI::log( 'Usage:     ' . $usage['used'] . ' / ' . $usage['limit'] . ' today' );
			WP_CLI::log( 'Status:    ' . ( true === $available ? 'ready' : $available ) );
			return;
		}

		if ( 'configure' === $action ) {
			$input = array_merge( Erdo_CRAGuard_Ai_Settings::get(), array( 'enabled' => ! empty( $assoc_args['enable'] ) || ! empty( Erdo_CRAGuard_Ai_Settings::get()['enabled'] ) ) );
			foreach ( array(
				'provider' => 'provider',
				'model'    => 'model',
				'base-url' => 'base_url',
				'key'      => 'api_key',
			) as $flag => $key ) {
				if ( isset( $assoc_args[ $flag ] ) ) {
					$input[ $key ] = $assoc_args[ $flag ];
				}
			}
			unset( $input['consent'] );
			if ( ! empty( $assoc_args['consent'] ) ) {
				$input['consent'] = true;
			} elseif ( Erdo_CRAGuard_Ai_Settings::has_consent() ) {
				$input['consent'] = Erdo_CRAGuard_Ai_Settings::get()['consent'];
			}
			Erdo_CRAGuard_Ai_Settings::save( $input );
			WP_CLI::success( 'AI settings saved.' );
			$this->ai( array( 'status' ), array() );
			return;
		}

		if ( 'models' === $action ) {
			$provider = Erdo_CRAGuard_Ai_Settings::provider();
			$models   = $provider ? $provider->list_models() : new WP_Error( 'none', 'No provider selected.' );
			if ( is_wp_error( $models ) ) {
				WP_CLI::error( $models->get_error_message() );
			}
			foreach ( $models as $model ) {
				WP_CLI::log( $model );
			}
			return;
		}

		if ( ! in_array( $action, array( 'preview', 'run' ), true ) ) {
			WP_CLI::error( 'Unknown action. Use status, models, configure, preview or run.' );
		}

		$feature = isset( $assoc_args['feature'] ) ? $assoc_args['feature'] : '';
		$fargs   = array_filter(
			array(
				'finding_id'  => isset( $assoc_args['finding'] ) ? (int) $assoc_args['finding'] : null,
				'question'    => isset( $assoc_args['question'] ) ? $assoc_args['question'] : null,
				'type'        => isset( $assoc_args['type'] ) ? $assoc_args['type'] : null,
				'text'        => isset( $assoc_args['text'] ) ? $assoc_args['text'] : null,
				'description' => isset( $assoc_args['text'] ) ? $assoc_args['text'] : null,
				'language'    => isset( $assoc_args['language'] ) ? $assoc_args['language'] : null,
			),
			function ( $v ) {
				return null !== $v;
			}
		);

		$result = 'preview' === $action
			? Erdo_CRAGuard_Ai_Service::preview( $feature, $fargs )
			: Erdo_CRAGuard_Ai_Service::run( $feature, $fargs );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		if ( 'preview' === $action ) {
			WP_CLI::log( '--- Recipient: ' . $result['destination'] );
			WP_CLI::log( '--- System instruction ---' );
			WP_CLI::log( $result['system'] );
			WP_CLI::log( '--- Message ---' );
			WP_CLI::log( $result['user'] );
			return;
		}

		WP_CLI::log( $result['text'] );
		WP_CLI::log( '' );
		WP_CLI::log( '[' . $result['notice'] . ( $result['cached'] ? ' Cached.' : '' ) . ( $result['truncated'] ? ' Output was cut off at the length limit.' : '' ) . ']' );
	}

	/**
	 * Run the v2 compliance checks and show each check's outcome.
	 *
	 * ## OPTIONS
	 *
	 * [--checks=<ids>]
	 * : Comma-separated check ids to run (default: all).
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard check
	 *     wp erdo-craguard check --checks=security.https,gdpr.privacy_policy
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function check( $args, $assoc_args ) {
		$ids = null;
		if ( ! empty( $assoc_args['checks'] ) ) {
			$ids     = array_filter( array_map( 'trim', explode( ',', $assoc_args['checks'] ) ) );
			$unknown = array_diff( $ids, array_keys( Erdo_CRAGuard_Check_Registry::get_checks() ) );
			if ( ! empty( $unknown ) ) {
				WP_CLI::error( 'Unknown check id(s): ' . implode( ', ', $unknown ) );
			}
		}

		if ( null === $ids ) {
			// Full scan through the queue, so completion hooks (notifications) fire once.
			$job     = Erdo_CRAGuard_Scan_Queue::run_now( 'cli' );
			$summary = array(
				'checks'       => $job['checks'],
				'new_findings' => $job['new_findings'],
			);
			if ( 'completed' !== $job['status'] ) {
				WP_CLI::warning( 'Another scan step was running; the scan will finish in the background.' );
			}
		} else {
			$engine  = new Erdo_CRAGuard_Scan_Engine();
			$summary = $engine->run( $ids );
		}

		$rows = array();
		foreach ( $summary['checks'] as $id => $outcome ) {
			$rows[] = array(
				'check'  => $id,
				'status' => $outcome['status'],
				'note'   => $outcome['note'],
			);
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'check', 'status', 'note' ) );

		if ( ! empty( $summary['new_findings'] ) ) {
			WP_CLI::log( sprintf( '%d new finding(s) opened.', count( $summary['new_findings'] ) ) );
		}
	}

	/**
	 * List stored findings.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<statuses>]
	 * : Comma-separated statuses: open, resolved, dismissed.
	 * ---
	 * default: open
	 * ---
	 *
	 * [--framework=<framework>]
	 * : Only findings of this framework.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard findings
	 *     wp erdo-craguard findings --status=open,dismissed --framework=gdpr
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function findings( $args, $assoc_args ) {
		$query = array( 'status' => array_map( 'trim', explode( ',', $assoc_args['status'] ?? 'open' ) ) );
		if ( ! empty( $assoc_args['framework'] ) ) {
			$query['framework'] = $assoc_args['framework'];
		}

		$store  = new Erdo_CRAGuard_Findings_Store();
		$format = $assoc_args['format'] ?? 'table';
		$fields = 'json' === $format
			? array( 'id', 'check_id', 'framework', 'subject', 'severity', 'status', 'title', 'details', 'evidence', 'first_seen', 'last_seen', 'resolved_at', 'dismissed_reason' )
			: array( 'id', 'severity', 'status', 'check_id', 'subject', 'title' );

		WP_CLI\Utils\format_items( $format, $store->query( $query ), $fields );
	}

	/**
	 * Dismiss a finding, or reopen a dismissed one.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Finding id.
	 *
	 * [--reason=<reason>]
	 * : Why it is dismissed.
	 *
	 * [--reopen]
	 * : Reopen instead of dismissing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard dismiss 12 --reason="Host runs daily off-site backups"
	 *     wp erdo-craguard dismiss 12 --reopen
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function dismiss( $args, $assoc_args ) {
		$store  = new Erdo_CRAGuard_Findings_Store();
		$reopen = ! empty( $assoc_args['reopen'] );
		$ok     = $store->set_status(
			absint( $args[0] ),
			$reopen ? Erdo_CRAGuard_Findings_Store::STATUS_OPEN : Erdo_CRAGuard_Findings_Store::STATUS_DISMISSED,
			$assoc_args['reason'] ?? ''
		);

		if ( ! $ok ) {
			WP_CLI::error( 'Finding not found or already in that state.' );
		}
		WP_CLI::success( $reopen ? 'Finding reopened.' : 'Finding dismissed.' );
	}

	/**
	 * Show the v2 readiness score per framework, with every deduction.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp erdo-craguard score
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function score( $args, $assoc_args ) {
		$score = Erdo_CRAGuard_Scorer::calculate();

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::line( wp_json_encode( $score, JSON_PRETTY_PRINT ) );
			return;
		}

		WP_CLI::log( 'Overall: ' . ( null === $score['overall'] ? 'n/a (run `wp erdo-craguard check`)' : $score['overall'] . '/100' ) );

		$rows       = array();
		$deductions = array();
		foreach ( $score['frameworks'] as $fw_id => $fw ) {
			$rows[] = array(
				'framework'   => $fw_id,
				'score'       => null === $fw['score'] ? 'n/a' : $fw['score'] . ( $fw['partial'] ? ' (partial)' : '' ),
				'checks'      => $fw['checks_total'],
				'passed'      => $fw['passed'],
				'failed'      => $fw['failed'],
				'not_checked' => $fw['not_checked'],
				'not_run'     => $fw['not_run'],
			);
			foreach ( $fw['deductions'] as $d ) {
				$deductions[] = array(
					'framework' => $fw_id,
					'points'    => '-' . $d['points'],
					'severity'  => $d['severity'],
					'finding'   => $d['title'],
				);
			}
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'framework', 'score', 'checks', 'passed', 'failed', 'not_checked', 'not_run' ) );

		if ( ! empty( $deductions ) ) {
			WP_CLI::log( 'Deductions:' );
			WP_CLI\Utils\format_items( 'table', $deductions, array( 'framework', 'points', 'severity', 'finding' ) );
		}
	}
}
