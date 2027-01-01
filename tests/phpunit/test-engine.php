<?php
/**
 * Findings, scores and the scan queue.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Engine_Test
 */
class Erdo_CRAGuard_Engine_Test extends Erdo_CRAGuard_Test_Case {

	/**
	 * Use only these checks.
	 *
	 * @param Erdo_CRAGuard_Check[] $checks Checks.
	 */
	private function only( array $checks ) {
		$this->filter(
			'erdo_craguard_check_classes',
			function () use ( $checks ) {
				return $checks;
			}
		);
		Erdo_CRAGuard_Check_Registry::reset();
	}

	/**
	 * Result with findings, severity => how many.
	 *
	 * @param array $counts Counts.
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private static function fail_with( array $counts ) {
		$findings = array();
		foreach ( $counts as $severity => $count ) {
			for ( $i = 0; $i < $count; $i++ ) {
				$findings[] = new Erdo_CRAGuard_Finding( $severity, "$severity $i", "$severity-$i" );
			}
		}
		return Erdo_CRAGuard_Check_Result::with_findings( $findings );
	}

	/** A finding opens, resolves when it is gone, reopens when it is back. */
	public function test_finding_lifecycle() {
		$present = true;
		$this->only(
			array(
				$this->check(
					'security.a',
					function () use ( &$present ) {
						return $present ? self::fail_with( array( 'high' => 1 ) ) : Erdo_CRAGuard_Check_Result::pass();
					}
				),
			)
		);
		$engine = new Erdo_CRAGuard_Scan_Engine();
		$store  = new Erdo_CRAGuard_Findings_Store();

		$this->assertCount( 1, $engine->run()['new_findings'] );
		$this->assertCount( 0, $engine->run()['new_findings'], 'A recurring finding is not new.' );
		$present = false;
		$engine->run();
		$this->assertCount( 0, $store->query() );
		$present = true;
		$this->assertCount( 1, $engine->run()['new_findings'], 'A finding that came back is new again.' );

		$id = $store->query()[0]['id'];
		$store->set_status( $id, 'dismissed', 'Known' );
		$this->assertCount( 0, $engine->run()['new_findings'] );
		$this->assertSame( 'Known', $store->query( array( 'status' => array( 'dismissed' ) ) )[0]['dismissed_reason'] );
	}

	/** What could not be checked neither passes nor resolves earlier findings. */
	public function test_not_checked_keeps_findings() {
		$result = self::fail_with( array( 'high' => 1 ) );
		$this->only(
			array(
				$this->check(
					'security.a',
					function () use ( &$result ) {
						return $result;
					}
				),
			)
		);
		$engine = new Erdo_CRAGuard_Scan_Engine();
		$engine->run();
		$result = Erdo_CRAGuard_Check_Result::not_checked( 'No connection' );
		$engine->run();
		$this->assertCount( 1, ( new Erdo_CRAGuard_Findings_Store() )->query() );
		$security = Erdo_CRAGuard_Scorer::calculate()['frameworks']['security'];
		$this->assertSame( 1, $security['not_checked'] );
		$this->assertNull( $security['score'], 'Nothing verified means no score, not 100.' );
	}

	/** Caps: 40 per check, 30 for all medium and 12 for all low findings. */
	public function test_score_caps() {
		$checks = array(
			$this->check(
				'security.high',
				function () {
					return self::fail_with( array( 'high' => 5 ) );
				}
			),
		);
		foreach ( range( 1, 5 ) as $i ) {
			$checks[] = $this->check(
				"security.minor$i",
				function () {
					return self::fail_with(
						array(
							'medium' => 1,
							'low'    => 2,
							'info'   => 3,
						)
					);
				}
			);
		}
		$this->only( $checks );
		( new Erdo_CRAGuard_Scan_Engine() )->run();
		$security = Erdo_CRAGuard_Scorer::calculate()['frameworks']['security'];
		$this->assertSame( 100 - 40 - 30 - 12, $security['score'] );
		$this->assertSame( 82, array_sum( wp_list_pluck( $security['deductions'], 'points' ) ), 'The listed deductions explain the score.' );
	}

	/** A check that crashes is reported as not checked; the scan goes on. */
	public function test_exception_does_not_stop_the_scan() {
		$this->only(
			array(
				$this->check(
					'security.broken',
					function () {
						throw new Error( 'boom' );
					}
				),
				$this->check( 'security.ok', array( 'Erdo_CRAGuard_Check_Result', 'pass' ) ),
			)
		);
		$job = Erdo_CRAGuard_Scan_Queue::run_now();
		$this->assertSame( 'completed', $job['status'] );
		$this->assertSame( 'not_checked', $job['checks']['security.broken']['status'] );
		$this->assertSame( 'pass', $job['checks']['security.ok']['status'] );
		$this->assertCount( 1, Erdo_CRAGuard_Score_History::get_history(), 'A finished scan adds one point to the trend.' );
	}

	/** A check that killed the request twice is given up instead of blocking the scan. */
	public function test_crash_guard() {
		$ran = 0;
		$this->only(
			array(
				$this->check(
					'security.killer',
					function () use ( &$ran ) {
						++$ran;
						return Erdo_CRAGuard_Check_Result::pass();
					}
				),
			)
		);
		Erdo_CRAGuard_Scan_Queue::start();
		$job               = Erdo_CRAGuard_Scan_Queue::get_job();
		$job['current']    = array(
			'id'      => 'security.killer',
			'attempt' => Erdo_CRAGuard_Scan_Queue::MAX_ATTEMPTS,
		);
		$job['updated_at'] = time() - 60;
		update_option( Erdo_CRAGuard_Scan_Queue::JOB_OPTION, $job );

		$this->assertSame( 'completed', Erdo_CRAGuard_Scan_Queue::poll()['status'] );
		$this->assertSame( 0, $ran );
		$this->assertSame( 'not_checked', Erdo_CRAGuard_Scan_Queue::get_job()['checks']['security.killer']['status'] );
	}

	/** Groundwork is spread over steps and does not count as a crash. */
	public function test_prepare_is_resumed() {
		$left = 5;
		$this->only(
			array(
				$this->check(
					'security.slow',
					array( 'Erdo_CRAGuard_Check_Result', 'pass' ),
					function () use ( &$left ) {
						return 0 === --$left;
					}
				),
			)
		);
		Erdo_CRAGuard_Scan_Queue::start();
		$steps = 0;
		do {
			$job = Erdo_CRAGuard_Scan_Queue::step( 0 );
			++$steps;
		} while ( 'running' === $job['status'] && $steps < 20 );
		$this->assertSame( 5, $steps );
		$this->assertSame( 'pass', $job['checks']['security.slow']['status'] );
	}

	/** Only one step runs at a time. */
	public function test_lock() {
		$this->only( array( $this->check( 'security.ok', array( 'Erdo_CRAGuard_Check_Result', 'pass' ) ) ) );
		Erdo_CRAGuard_Scan_Queue::start();
		add_option( Erdo_CRAGuard_Scan_Queue::LOCK_OPTION, time(), '', false );
		$this->assertNull( Erdo_CRAGuard_Scan_Queue::step() );
		update_option( Erdo_CRAGuard_Scan_Queue::LOCK_OPTION, time() - Erdo_CRAGuard_Scan_Queue::LOCK_TTL - 1 );
		$this->assertSame( 'completed', Erdo_CRAGuard_Scan_Queue::step()['status'], 'An abandoned lock is replaced.' );
	}
}
