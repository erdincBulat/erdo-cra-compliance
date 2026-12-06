<?php
/**
 * Runs registered checks and stores their results.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scan_Engine
 *
 * Runs all (or a subset of) registered checks against the current site
 * profile, reconciles findings, and records every check's outcome. Can be
 * called repeatedly with subsets, which is how the background queue splits
 * a long scan into steps.
 */
class Erdo_CRAGuard_Scan_Engine {

	const LAST_RUN_OPTION = 'erdo_craguard_engine_last_run';

	/**
	 * Findings store.
	 *
	 * @var Erdo_CRAGuard_Findings_Store
	 */
	private $store;

	/**
	 * Set up the engine.
	 *
	 * @param Erdo_CRAGuard_Findings_Store|null $store Store (injectable for tests).
	 */
	public function __construct( $store = null ) {
		$this->store = $store instanceof Erdo_CRAGuard_Findings_Store ? $store : new Erdo_CRAGuard_Findings_Store();
	}

	/**
	 * Run checks.
	 *
	 * @param string[]|null $check_ids Check ids to run; null runs all of them.
	 * @return array {
	 *     @type array $checks       check_id => { status, note, ran_at }.
	 *     @type int[] $new_findings Ids of findings that became open in this run.
	 * }
	 */
	public function run( $check_ids = null ) {
		$profile    = Erdo_CRAGuard_Site_Profile::current();
		$now        = current_time( 'mysql', true );
		$statuses   = array();
		$newly_open = array();

		foreach ( Erdo_CRAGuard_Check_Registry::get_checks() as $id => $check ) {
			if ( null !== $check_ids && ! in_array( $id, $check_ids, true ) ) {
				continue;
			}

			$result = $this->run_check( $check, $profile );

			if ( $result->is_conclusive() ) {
				$newly_open = array_merge( $newly_open, $this->store->sync( $check, $result, $now ) );
			}

			$statuses[ $id ] = array(
				'status' => $result->get_status(),
				'note'   => $result->get_note(),
				'ran_at' => $now,
			);
		}

		$this->store->save_check_statuses( $statuses );
		update_option( self::LAST_RUN_OPTION, $now, false );

		$summary = array(
			'checks'       => $statuses,
			'new_findings' => $newly_open,
		);

		/**
		 * Fires after a set of checks has run and findings were stored.
		 *
		 * @param array $summary { checks, new_findings }.
		 */
		do_action( 'erdo_craguard_checks_completed', $summary );

		return $summary;
	}

	/**
	 * Run a single check, converting applicability and crashes into results.
	 *
	 * @param Erdo_CRAGuard_Check        $check   Check.
	 * @param Erdo_CRAGuard_Site_Profile $profile Profile.
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private function run_check( Erdo_CRAGuard_Check $check, Erdo_CRAGuard_Site_Profile $profile ) {
		if ( ! $profile->has_framework( $check->get_framework() ) || ! $check->applies( $profile ) ) {
			return Erdo_CRAGuard_Check_Result::not_applicable();
		}

		try {
			$result = $check->run();
		} catch ( \Throwable $e ) {
			return Erdo_CRAGuard_Check_Result::not_checked(
				/* translators: %s: error message */
				sprintf( __( 'The check failed with an error: %s', 'erdo-cra-compliance' ), $e->getMessage() )
			);
		}

		if ( ! $result instanceof Erdo_CRAGuard_Check_Result ) {
			return Erdo_CRAGuard_Check_Result::not_checked( __( 'The check returned no result.', 'erdo-cra-compliance' ) );
		}

		return $result;
	}

	/**
	 * When the engine last ran (UTC MySQL datetime), or null.
	 *
	 * @return string|null
	 */
	public static function get_last_run() {
		$last = get_option( self::LAST_RUN_OPTION );
		return $last ? (string) $last : null;
	}
}
