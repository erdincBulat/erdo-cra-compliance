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

		$results = Erdo_CRAGuard_Scan_Runner::run( $frameworks );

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
}
