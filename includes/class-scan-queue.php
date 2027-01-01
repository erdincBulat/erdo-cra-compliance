<?php
/**
 * Background scan queue — runs checks in short steps.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Scan_Queue
 *
 * A full scan makes one or more HTTP requests per installed component,
 * which can exceed a host's PHP time limit if done in one request. The
 * queue keeps one job (option erdo_craguard_scan_job) with the checks
 * still pending and runs them in steps of at most a few seconds each,
 * scheduling the next step with WP-Cron until none are left.
 *
 * Only one step runs at a time (an atomic INSERT IGNORE lock), and only
 * one job exists at a time: starting a scan while one is running returns
 * the running job instead of starting a second.
 *
 * Checks that need many outbound requests spread them over several steps
 * (Erdo_CRAGuard_Check::prepare()) and only run once everything is cached.
 *
 * A check that kills the request (time limit, memory) is recorded as
 * `current` before it starts. The next step finds it there, retries it
 * once and then reports it as "not checked", so one bad check can neither
 * block the scan nor be mistaken for a pass. That next step is scheduled
 * before the check runs, because a killed request can't schedule anything.
 *
 * Sites without a working WP-Cron still finish: the admin screen polls
 * the job and runs steps itself (poll()) when cron makes no progress.
 *
 * When the job finishes, `erdo_craguard_scan_completed` fires once with
 * the aggregated result — that is what notifications listen to, so a scan
 * split into ten steps still sends one email.
 */
class Erdo_CRAGuard_Scan_Queue {

	const JOB_OPTION  = 'erdo_craguard_scan_job';
	const LOCK_OPTION = 'erdo_craguard_scan_lock';
	const STEP_HOOK   = 'erdo_craguard_scan_step';

	/**
	 * A running job not updated for this long is considered dead.
	 */
	const STALE_AFTER = 15 * MINUTE_IN_SECONDS;

	/**
	 * A step lock older than this is considered abandoned (crashed request).
	 */
	const LOCK_TTL = 2 * MINUTE_IN_SECONDS;

	/**
	 * Tries a check gets before it is given up as "not checked".
	 */
	const MAX_ATTEMPTS = 2;

	/**
	 * Seconds without progress after which an open admin screen takes over.
	 */
	const POLL_TAKEOVER = 5;

	/**
	 * Value of the lock this request holds, or null.
	 *
	 * @var string|null
	 */
	private static $lock = null;

	/**
	 * Start a background scan (or return the one already running).
	 *
	 * @param string $trigger What started it: manual, cron, cli, ability.
	 * @return array The job.
	 */
	public static function start( $trigger = 'manual' ) {
		$job = self::get_job();
		if ( $job && 'running' === $job['status'] && ! self::is_stale( $job ) ) {
			return $job;
		}

		$job = self::new_job( $trigger );
		Erdo_CRAGuard_Page_Sampler::forget();
		update_option( self::JOB_OPTION, $job, false );

		self::schedule_step();

		return $job;
	}

	/**
	 * Run a whole scan synchronously in this request (WP-CLI, tests).
	 *
	 * @param string $trigger What started it.
	 * @return array The finished job.
	 */
	public static function run_now( $trigger = 'cli' ) {
		$job = self::new_job( $trigger );
		Erdo_CRAGuard_Page_Sampler::forget();
		update_option( self::JOB_OPTION, $job, false );

		$guard = 0;
		do {
			$job = self::step( 20 );
			++$guard;
		} while ( $job && 'running' === $job['status'] && $guard < 1000 );

		return self::get_job();
	}

	/**
	 * Run pending checks until the time budget is spent. Hooked to the
	 * erdo_craguard_scan_step cron event; safe to call concurrently.
	 *
	 * @param int|null $budget Seconds to spend; null = derived from max_execution_time, 0 = run one check.
	 * @return array|null The job after this step, or null if there is none / the lock is taken.
	 */
	public static function step( $budget = null ) {
		$job = self::get_job();
		if ( ! $job || 'running' !== $job['status'] ) {
			return $job;
		}

		if ( ! self::acquire_lock() ) {
			// WP-Cron keeps all events in one option. A cron request that started just before the
			// other step writes its older copy back and so drops the follow-up that step scheduled.
			if ( ! wp_next_scheduled( self::STEP_HOOK ) ) {
				self::schedule_event( self::LOCK_TTL + 30 );
			}
			return null;
		}

		try {
			// Another request may have moved the job on before the lock was ours.
			wp_cache_delete( self::JOB_OPTION, 'options' );
			$job = self::get_job();
			if ( ! $job || 'running' !== $job['status'] ) {
				return $job;
			}

			// If this request is killed, this event picks the scan up again.
			self::schedule_event( self::LOCK_TTL + 30 );

			$budget = null === $budget ? self::time_budget() : (int) $budget;
			$start  = microtime( true );
			$engine = new Erdo_CRAGuard_Scan_Engine();

			while ( ! empty( $job['pending'] ) ) {
				$check_id = $job['pending'][0];
				$attempt  = isset( $job['current']['id'] ) && $check_id === $job['current']['id'] ? (int) $job['current']['attempt'] + 1 : 1;

				if ( $attempt > self::MAX_ATTEMPTS ) {
					$summary = $engine->give_up( $check_id );
				} else {
					$job['current']    = array(
						'id'      => $check_id,
						'attempt' => $attempt,
					);
					$job['updated_at'] = time();
					update_option( self::JOB_OPTION, $job, false );
					// The lock must outlive the check, however long earlier ones took.
					if ( ! self::renew_lock() ) {
						return null;
					}

					if ( ! $engine->prepare( $check_id, $start + $budget ) ) {
						$job['current']    = null; // Progress, not a crash.
						$job['updated_at'] = time();
						update_option( self::JOB_OPTION, $job, false );
						break;
					}

					$summary = $engine->run( array( $check_id ) );
				}

				// Took so long that another request has taken over: its job is the current one.
				if ( ! self::renew_lock() ) {
					return null;
				}

				array_shift( $job['pending'] );
				$job['current'] = null;

				$job['checks']       = array_merge( $job['checks'], $summary['checks'] );
				$job['new_findings'] = array_values( array_unique( array_merge( $job['new_findings'], $summary['new_findings'] ) ) );
				$job['done'][]       = $check_id;
				$job['updated_at']   = time();
				update_option( self::JOB_OPTION, $job, false );

				if ( ( microtime( true ) - $start ) >= $budget ) {
					break;
				}
			}

			if ( empty( $job['pending'] ) ) {
				$job['status']      = 'completed';
				$job['finished_at'] = time();
				update_option( self::JOB_OPTION, $job, false );
				wp_clear_scheduled_hook( self::STEP_HOOK );
				Erdo_CRAGuard_Page_Sampler::forget();

				/**
				 * Fires once when a queued scan has run every check.
				 *
				 * @param array $summary { job_id, trigger, checks, new_findings }.
				 */
				do_action(
					'erdo_craguard_scan_completed',
					array(
						'job_id'       => $job['id'],
						'trigger'      => $job['trigger'],
						'checks'       => $job['checks'],
						'new_findings' => $job['new_findings'],
					)
				);
			} else {
				self::schedule_step();
			}
		} finally {
			self::release_lock();
		}

		return $job;
	}

	/**
	 * Progress for an open admin screen, running a step here when WP-Cron is
	 * disabled or has not moved the job for a few seconds.
	 *
	 * @return array See get_progress().
	 */
	public static function poll() {
		$job = self::get_job();
		if ( $job && 'running' === $job['status'] ) {
			$no_cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
			if ( $no_cron || ( time() - (int) $job['updated_at'] ) >= self::POLL_TAKEOVER ) {
				self::step( 5 );
			}
		}
		return self::get_progress();
	}

	/**
	 * Current job, or null.
	 *
	 * @return array|null
	 */
	public static function get_job() {
		$job = get_option( self::JOB_OPTION );
		return is_array( $job ) && isset( $job['id'] ) ? $job : null;
	}

	/**
	 * Progress of the current job for display / polling.
	 *
	 * @return array { status: idle|running|completed|stale, done: int, total: int, percent: int }
	 */
	public static function get_progress() {
		$job = self::get_job();
		if ( ! $job ) {
			return array(
				'status'  => 'idle',
				'done'    => 0,
				'total'   => 0,
				'percent' => 0,
			);
		}

		$total  = count( $job['done'] ) + count( $job['pending'] );
		$status = 'running' === $job['status'] && self::is_stale( $job ) ? 'stale' : $job['status'];

		return array(
			'status'  => $status,
			'done'    => count( $job['done'] ),
			'total'   => $total,
			'percent' => $total ? (int) floor( 100 * count( $job['done'] ) / $total ) : 100,
		);
	}

	/**
	 * Fresh job covering every registered check.
	 *
	 * @param string $trigger Trigger.
	 * @return array
	 */
	private static function new_job( $trigger ) {
		return array(
			'id'           => wp_generate_uuid4(),
			'status'       => 'running',
			'trigger'      => sanitize_key( $trigger ),
			'pending'      => array_keys( Erdo_CRAGuard_Check_Registry::get_checks() ),
			'current'      => null,
			'done'         => array(),
			'checks'       => array(),
			'new_findings' => array(),
			'started_at'   => time(),
			'updated_at'   => time(),
			'finished_at'  => null,
		);
	}

	/**
	 * Queue the next step and nudge WP-Cron.
	 */
	private static function schedule_step() {
		self::schedule_event( 0 );
		if ( ! wp_doing_cron() && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Schedule the step event, replacing the one already scheduled.
	 *
	 * @param int $delay Seconds from now.
	 */
	private static function schedule_event( $delay ) {
		wp_clear_scheduled_hook( self::STEP_HOOK );
		wp_schedule_single_event( time() + $delay, self::STEP_HOOK );
	}

	/**
	 * Whether a running job has stopped making progress.
	 *
	 * @param array $job Job.
	 * @return bool
	 */
	private static function is_stale( array $job ) {
		return ( time() - (int) $job['updated_at'] ) > self::STALE_AFTER;
	}

	/**
	 * Seconds a step may spend: well under the PHP time limit.
	 *
	 * @return int
	 */
	private static function time_budget() {
		$limit = (int) ini_get( 'max_execution_time' );
		$limit = $limit > 0 ? $limit : 60;
		return (int) max( 5, min( 20, $limit - 10 ) );
	}

	/**
	 * Take the step lock. Plain SQL as in WP_Upgrader::create_lock():
	 * add_option() updates an existing row (ON DUPLICATE KEY UPDATE), so two
	 * requests could both "create" it. A lock left by a killed request is
	 * removed only if it is still the same one.
	 *
	 * @return bool
	 */
	private static function acquire_lock() {
		global $wpdb;

		if ( self::insert_lock() ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a cached lock would be useless.
		$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( null === $current ) {
			return self::insert_lock();
		}
		if ( time() - (int) $current <= self::LOCK_TTL ) {
			return false;
		}

		self::delete_lock( $current );
		return self::insert_lock();
	}

	/**
	 * Create the lock row if there is none.
	 *
	 * @return bool Whether this request created it.
	 */
	private static function insert_lock() {
		global $wpdb;

		$value = time() . '|' . wp_generate_uuid4();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$created = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, $value ) );

		self::$lock = $created ? $value : null;
		return (bool) $created;
	}

	/**
	 * Restart the lock's clock.
	 *
	 * @return bool False if another request has taken the lock over.
	 */
	private static function renew_lock() {
		global $wpdb;

		$value = time() . '|' . wp_generate_uuid4();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$renewed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::LOCK_OPTION, (string) self::$lock ) );

		self::$lock = $renewed ? $value : null;
		return (bool) $renewed;
	}

	/**
	 * Delete the lock if it still has this value.
	 *
	 * @param string $value Lock value.
	 */
	private static function delete_lock( $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, $value ) );
	}

	/**
	 * Release the step lock, unless another request holds it by now.
	 */
	private static function release_lock() {
		if ( null !== self::$lock ) {
			self::delete_lock( self::$lock );
			self::$lock = null;
		}
	}
}
