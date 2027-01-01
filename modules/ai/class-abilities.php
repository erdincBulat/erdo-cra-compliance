<?php
/**
 * WordPress Abilities API integration (WordPress 6.9+).
 *
 * @package Erdo_CRAGuard
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Abilities
 *
 * Lets AI agents and automation tools read this site's compliance status,
 * list findings, start a scan and fetch the SBOM, each behind the same
 * capability as the matching admin screen.
 *
 * No-op on WordPress < 6.9: the hooks never fire there. Core refuses a
 * category without a description, and then every ability in it — v1 left it
 * out, so none of its abilities were ever registered.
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
				'label'       => __( 'EU Compliance', 'erdo-cra-compliance' ),
				'description' => __( 'Check this site against EU rules: security, GDPR, accessibility, consumer law, AI Act, NIS2 and CRA.', 'erdo-cra-compliance' ),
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
		$this->register_get_findings();
		$this->register_run_scan();
		$this->register_get_sbom();
	}

	/**
	 * Meta for an ability.
	 *
	 * @param bool $read_only Whether it changes nothing.
	 * @return array
	 */
	private static function meta( $read_only ) {
		return array(
			'annotations'  => array(
				'readonly'    => $read_only,
				'destructive' => false,
				'idempotent'  => $read_only,
			),
			'show_in_rest' => true,
		);
	}

	/**
	 * Read-only ability: readiness scores and open finding counts.
	 */
	private function register_get_compliance_status() {
		wp_register_ability(
			'erdo-cra-compliance/get-compliance-status',
			array(
				'label'               => __( 'Get EU compliance status', 'erdo-cra-compliance' ),
				'description'         => __( 'Returns the readiness score, open findings by severity and the number of unverified checks for every EU framework that applies to this site, from the latest scan. Does not run a new scan.', 'erdo-cra-compliance' ),
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'score'      => array(
							'type'        => array( 'integer', 'null' ),
							'description' => 'Mean readiness score 0-100 of the applicable frameworks, or null if nothing has been checked yet.',
						),
						'last_scan'  => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'UTC date and time of the last scan, or null.',
						),
						'frameworks' => array(
							'type'        => 'object',
							'description' => 'Keyed by framework id: label, score, not_checked, and open findings by severity.',
						),
					),
				),
				'execute_callback'    => array( 'Erdo_CRAGuard_Score_History', 'get_current_status' ),
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_view_dashboard' );
				},
				'meta'                => self::meta( true ),
			)
		);
	}

	/**
	 * Read-only ability: open findings with how to fix them.
	 */
	private function register_get_findings() {
		wp_register_ability(
			'erdo-cra-compliance/get-findings',
			array(
				'label'               => __( 'List EU compliance findings', 'erdo-cra-compliance' ),
				'description'         => __( 'Returns the open findings of the latest scan, most severe first, each with its legal reference and how to fix it.', 'erdo-cra-compliance' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'framework' => array(
							'type'        => 'string',
							'description' => 'Only this framework.',
							'enum'        => array_keys( Erdo_CRAGuard_Check_Registry::get_frameworks() ),
						),
						'limit'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total'    => array( 'type' => 'integer' ),
						'findings' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_findings' ),
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_view_dashboard' );
				},
				'meta'                => self::meta( true ),
			)
		);
	}

	/**
	 * Open findings for an agent. Evidence stays out: it can contain user names.
	 *
	 * @param array $input { framework, limit }.
	 * @return array
	 */
	public static function get_findings( $input = array() ) {
		$input      = (array) $input;
		$applicable = Erdo_CRAGuard_Site_Profile::current()->get_frameworks();
		$frameworks = isset( $input['framework'] ) ? array_intersect( $applicable, array( $input['framework'] ) ) : $applicable;
		$limit      = isset( $input['limit'] ) ? max( 1, min( 100, (int) $input['limit'] ) ) : 20;

		if ( empty( $frameworks ) ) {
			return array(
				'total'    => 0,
				'findings' => array(),
			);
		}

		$rows = ( new Erdo_CRAGuard_Findings_Store() )->query( array( 'framework' => $frameworks ) );
		$out  = array();
		foreach ( array_slice( $rows, 0, $limit ) as $row ) {
			$check = Erdo_CRAGuard_Check_Registry::get( $row['check_id'] );
			$out[] = array(
				'id'         => $row['id'],
				'framework'  => $row['framework'],
				'severity'   => $row['severity'],
				'title'      => $row['title'],
				'details'    => (string) $row['details'],
				'reference'  => $check ? $check->get_reference() : '',
				'how_to_fix' => $check ? $check->get_fix() : '',
				'first_seen' => $row['first_seen'],
			);
		}

		return array(
			'total'    => count( $rows ),
			'findings' => $out,
		);
	}

	/**
	 * Write ability: start a scan in the background.
	 */
	private function register_run_scan() {
		wp_register_ability(
			'erdo-cra-compliance/run-scan',
			array(
				'label'               => __( 'Run an EU compliance scan', 'erdo-cra-compliance' ),
				'description'         => __( 'Starts a scan in the background, or returns the one already running. Read the results with get-compliance-status once it has finished, usually within a minute or two.', 'erdo-cra-compliance' ),
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'status'  => array( 'type' => 'string' ),
						'done'    => array( 'type' => 'integer' ),
						'total'   => array( 'type' => 'integer' ),
						'percent' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => function () {
					Erdo_CRAGuard_Scan_Queue::start( 'ability' );
					return Erdo_CRAGuard_Scan_Queue::get_progress();
				},
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_run_scan' );
				},
				'meta'                => self::meta( false ),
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
				'label'               => __( 'Get the software bill of materials', 'erdo-cra-compliance' ),
				'description'         => __( 'Returns a CycloneDX JSON software bill of materials covering WordPress core, active plugins and the active theme.', 'erdo-cra-compliance' ),
				'category'            => self::CATEGORY,
				'output_schema'       => array(
					'type'        => 'object',
					'description' => 'CycloneDX SBOM document.',
				),
				'execute_callback'    => function () {
					$generator = new Erdo_CRAGuard_Sbom_Generator();
					return $generator->generate();
				},
				'permission_callback' => function () {
					return current_user_can( 'erdo_craguard_view_technical' );
				},
				'meta'                => self::meta( true ),
			)
		);
	}
}
