<?php
/**
 * WordPress Abilities API integration — exposes compliance data and the
 * scan action so AI agents (in-admin assistants, MCP adapters, etc.) can
 * discover and call them.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Abilities
 *
 * No-op on WordPress < 6.9: the wp_abilities_api_categories_init and
 * wp_abilities_api_init actions this class hooks into simply never fire
 * on older core, since the Abilities API itself doesn't exist there.
 */
class Erdo_CRAGuard_Abilities {

	/**
	 * Category slug abilities in this plugin are grouped under.
	 */
	const CATEGORY = 'erdo-cra-compliance';

	/**
	 * Register the ability category.
	 * Hooked to: wp_abilities_api_categories_init
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label' => 'Erdo CRA Compliance',
			)
		);
	}

	/**
	 * Register all abilities this plugin exposes.
	 * Hooked to: wp_abilities_api_init
	 */
	public function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$this->register_get_compliance_status();
		$this->register_run_scan();
		$this->register_get_sbom();
	}

	/**
	 * Read-only ability: current score and per-framework risk counts.
	 */
	private function register_get_compliance_status() {
		wp_register_ability(
			'erdo-cra-compliance/get-compliance-status',
			array(
				'label'               => 'Get EU Compliance Status',
				'description'         => 'Returns the current CRA/GDPR/NIS2 compliance score and per-framework HIGH/MEDIUM/LOW/UNKNOWN risk counts from the most recent scan. Does not run a new scan.',
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'score'      => array(
							'type'        => array( 'integer', 'null' ),
							'description' => 'Compliance score 0-100 (100 minus 10 per HIGH and 5 per MEDIUM finding), or null if no scan has run yet.',
						),
						'last_scan'  => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'MySQL datetime of the last scan, or null.',
						),
						'frameworks' => array(
							'type'        => 'object',
							'description' => 'Per-framework risk counts, keyed cra/gdpr/nis2, each an object with high/medium/low/unknown integer counts.',
						),
					),
				),
				'execute_callback'    => function () {
					return Erdo_CRAGuard_Score_History::get_current_status();
				},
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_view_dashboard' );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'   => true,
						'idempotent' => true,
					),
				),
			)
		);
	}

	/**
	 * Write ability: run a compliance scan.
	 */
	private function register_run_scan() {
		wp_register_ability(
			'erdo-cra-compliance/run-scan',
			array(
				'label'               => 'Run EU Compliance Scan',
				'description'         => 'Runs a CRA/GDPR/NIS2 compliance scan against installed plugins and site configuration, then returns the updated score and risk counts. Can take some time on sites with many plugins.',
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'frameworks' => array(
							'type'        => 'array',
							'description' => 'Frameworks to scan. Defaults to all three if omitted.',
							'items'       => array(
								'type' => 'string',
								'enum' => array( 'cra', 'gdpr', 'nis2' ),
							),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'findings_count' => array(
							'type'        => 'integer',
							'description' => 'Number of findings recorded by this scan.',
						),
						'score'          => array(
							'type'        => array( 'integer', 'null' ),
							'description' => 'Updated compliance score 0-100.',
						),
						'last_scan'      => array(
							'type' => array( 'string', 'null' ),
						),
						'frameworks'     => array(
							'type' => 'object',
						),
					),
				),
				'execute_callback'    => function ( $input ) {
					$requested  = isset( $input['frameworks'] ) && is_array( $input['frameworks'] )
						? $input['frameworks']
						: array( 'cra', 'gdpr', 'nis2' );
					$frameworks = array_values( array_intersect( $requested, array( 'cra', 'gdpr', 'nis2' ) ) );

					if ( empty( $frameworks ) ) {
						return new WP_Error( 'erdo_craguard_invalid_frameworks', 'No valid frameworks given. Use cra, gdpr, and/or nis2.' );
					}

					try {
						$results = Erdo_CRAGuard_Scan_Runner::run( $frameworks, 'ability' );
					} catch ( \Throwable $e ) {
						return new WP_Error( 'erdo_craguard_scan_failed', 'Scan failed: ' . $e->getMessage() );
					}

					$status = Erdo_CRAGuard_Score_History::get_current_status();

					return array_merge( array( 'findings_count' => count( $results ) ), $status );
				},
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_run_scan' );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * Read-only ability: current CycloneDX SBOM.
	 */
	private function register_get_sbom() {
		wp_register_ability(
			'erdo-cra-compliance/get-sbom',
			array(
				'label'               => 'Get Software Bill of Materials',
				'description'         => 'Returns a CycloneDX 1.5 JSON Software Bill of Materials covering WordPress core, active plugins, and the active theme.',
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'        => 'object',
					'description' => 'CycloneDX 1.5 SBOM document.',
				),
				'execute_callback'    => function () {
					$generator = new Erdo_CRAGuard_Sbom_Generator();
					return $generator->generate();
				},
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_view_technical' );
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'   => true,
						'idempotent' => true,
					),
				),
			)
		);
	}
}
