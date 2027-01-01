<?php
/**
 * Base class: clean plugin data before every test, HTTP answers on demand.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Test_Case
 */
abstract class Erdo_CRAGuard_Test_Case extends PHPUnit\Framework\TestCase {

	/**
	 * URLs requested during the test.
	 *
	 * @var string[]
	 */
	protected $requests = array();

	/**
	 * Filters to remove afterwards: [ hook, callback, priority ].
	 *
	 * @var array[]
	 */
	private $filters = array();

	/**
	 * Remove everything the plugin stored.
	 */
	protected function setUp(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Erdo_CRAGuard_Schema::findings_table() ) );
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%erdo_craguard_%'" ) as $name ) {
			if ( ! in_array( $name, array( 'erdo_craguard_settings', Erdo_CRAGuard_Schema::VERSION_OPTION ), true ) ) {
				delete_option( $name );
			}
		}
		wp_cache_flush();
		wp_set_current_user( 0 );
		Erdo_CRAGuard_Page_Sampler::reset();
		Erdo_CRAGuard_Loopback::reset();
		Erdo_CRAGuard_Check_Registry::reset();
		$this->requests = array();
	}

	/**
	 * Remove filters added by the test.
	 */
	protected function tearDown(): void {
		foreach ( $this->filters as $filter ) {
			remove_filter( ...$filter );
		}
		$this->filters = array();
		Erdo_CRAGuard_Check_Registry::reset();
	}

	/**
	 * Add a filter for this test only.
	 *
	 * @param string   $hook     Hook.
	 * @param callable $callback Callback.
	 * @param int      $args     Argument count.
	 */
	protected function filter( $hook, $callback, $args = 1 ) {
		add_filter( $hook, $callback, 10, $args );
		$this->filters[] = array( $hook, $callback, 10 );
	}

	/**
	 * Answer HTTP requests.
	 *
	 * @param callable $answer Gets the URL; returns a body string, WP_Error or [ code, body ].
	 */
	protected function http( $answer ) {
		$this->filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$this->requests[] = $url;
				$reply            = $answer( $url );
				if ( is_wp_error( $reply ) ) {
					return $reply;
				}
				$reply = is_array( $reply ) ? $reply : array( 200, $reply );
				return array(
					'headers'  => array(),
					'body'     => $reply[1],
					'response' => array(
						'code'    => $reply[0],
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			3
		);
	}

	/**
	 * A check with a fixed behaviour.
	 *
	 * @param string   $id      Check id.
	 * @param callable $run     Returns the result.
	 * @param callable $prepare Gets the deadline; returns whether it is ready.
	 * @return Erdo_CRAGuard_Check
	 */
	protected function check( $id, $run, $prepare = null ) {
		return new Erdo_CRAGuard_Fake_Check( $id, $run, $prepare );
	}
}

/**
 * Class Erdo_CRAGuard_Fake_Check
 */
class Erdo_CRAGuard_Fake_Check extends Erdo_CRAGuard_Check {

	/**
	 * Id, run and prepare callbacks.
	 *
	 * @var array
	 */
	private $parts;

	/**
	 * Create the check.
	 *
	 * @param string        $id      Check id.
	 * @param callable      $run     Run callback.
	 * @param callable|null $prepare Prepare callback.
	 */
	public function __construct( $id, $run, $prepare ) {
		$this->parts = array( $id, $run, $prepare );
	}

	// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- plain overrides.
	public function get_id() {
		return $this->parts[0];
	}
	public function get_framework() {
		return strtok( $this->parts[0], '.' );
	}
	public function get_title() {
		return $this->parts[0];
	}
	public function get_description() {
		return '';
	}
	public function run() {
		return call_user_func( $this->parts[1] );
	}
	public function prepare( $deadline ) {
		return $this->parts[2] ? call_user_func( $this->parts[2], $deadline ) : true;
	}
	// phpcs:enable Squiz.Commenting.FunctionComment.Missing
}
