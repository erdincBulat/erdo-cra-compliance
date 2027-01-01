<?php
/**
 * Vulnerability lookups and page checks.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Checks_Test
 */
class Erdo_CRAGuard_Checks_Test extends Erdo_CRAGuard_Test_Case {

	/**
	 * Version ranges of WPVulnerability advisories.
	 *
	 * @return array[]
	 */
	public function ranges() {
		$lt = array(
			'max_version'  => '5.3.2',
			'max_operator' => 'lt',
		);
		return array(
			'below the fix'  => array( '5.3.1', $lt, true ),
			'the fix itself' => array( '5.3.2', $lt, false ),
			'above'          => array( '5.10', $lt, false ),
			'inside a range' => array(
				'2.5',
				array(
					'min_version'  => '2.0',
					'min_operator' => 'ge',
					'max_version'  => '3.0',
					'max_operator' => 'lt',
				),
				true,
			),
			'never fixed'    => array( '9.9', array( 'unfixed' => true ), true ),
			'no range given' => array( '1.0', array(), false ),
			'no version'     => array( '', $lt, false ),
		);
	}

	/**
	 * Test affects().
	 *
	 * @dataProvider ranges
	 *
	 * @param string $version  Installed version.
	 * @param array  $operator Range.
	 * @param bool   $expected Expected result.
	 */
	public function test_version_ranges( $version, array $operator, $expected ) {
		$this->assertSame( $expected, Erdo_CRAGuard_Vuln_Source_Wpvulnerability::affects( $version, $operator ) );
	}

	/**
	 * Plugins that don't exist.
	 *
	 * @param int $count How many.
	 * @return array[]
	 */
	private static function components( $count ) {
		$out = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$out[] = array(
				'type'    => 'plugin',
				'slug'    => "fake-$i",
				'version' => '1.0',
			);
		}
		return $out;
	}

	/** Lookups continue where the last step stopped, without repeating any. */
	public function test_warm_up_resumes() {
		$this->http(
			function () {
				return '{"error":0,"data":{"vulnerability":[]}}';
			}
		);
		$rounds = 0;
		do {
			++$rounds;
			$done = ( new Erdo_CRAGuard_Vuln_Source_Wpvulnerability() )->warm( self::components( 6 ), 0 );
		} while ( ! $done && $rounds < 20 );
		$this->assertTrue( $done );
		$this->assertCount( 6, array_unique( $this->requests ) );
		$this->assertCount( 6, $this->requests );
	}

	/** An outage costs three requests, not one per plugin, and is no "clean". */
	public function test_outage() {
		$this->http(
			function () {
				return new WP_Error( 'timeout', 'Timed out' );
			}
		);
		$source = new Erdo_CRAGuard_Vuln_Source_Wpvulnerability();
		$this->assertTrue( $source->warm( self::components( 40 ), 0 + PHP_INT_MAX ) );
		$this->assertCount( 3, $this->requests );
		$statuses = array();
		foreach ( self::components( 3 ) as $component ) {
			$statuses[] = $source->lookup( 'plugin', $component['slug'], '1.0' )['status'];
		}
		$this->assertSame( array( 'error', 'error', 'fatal' ), $statuses );
		$this->assertCount( 3, $this->requests, 'Failures are remembered for the rest of the scan.' );
	}

	/**
	 * Result of the withdrawal check for a home page.
	 *
	 * @param string $html Page body.
	 * @return string Status.
	 */
	private function withdrawal( $html ) {
		Erdo_CRAGuard_Page_Sampler::forget();
		Erdo_CRAGuard_Loopback::reset();
		$this->http(
			function () use ( &$html ) {
				return '<!doctype html><html lang="en"><body>' . $html . '</body></html>';
			}
		);
		return ( new Erdo_CRAGuard_Check_Withdrawal_Function() )->run()->get_status();
	}

	/** Labels of the withdrawal function. */
	public function test_withdrawal_function() {
		$this->assertSame( 'pass', $this->withdrawal( '<a href="/w">Withdraw from contract here</a>' ) );
	}

	/** German label. */
	public function test_withdrawal_function_german() {
		$this->assertSame( 'pass', $this->withdrawal( '<button>Vertrag widerrufen</button>' ) );
	}

	/** A page about the right of withdrawal is not the function. */
	public function test_withdrawal_information_is_not_enough() {
		$this->assertSame( 'fail', $this->withdrawal( '<a href="/w">Right of withdrawal</a>' ) );
	}

	/** No page, no verdict. */
	public function test_unreachable_site_is_not_checked() {
		$this->http(
			function () {
				return new WP_Error( 'refused', 'Connection refused' );
			}
		);
		$this->assertSame( 'not_checked', ( new Erdo_CRAGuard_Check_Withdrawal_Function() )->run()->get_status() );
		$this->assertSame( 'not_checked', ( new Erdo_CRAGuard_Check_Third_Party_Consent() )->run()->get_status() );
	}

	/** Scripts a consent tool blocked don't count as loaded. */
	public function test_blocked_scripts() {
		$scan = Erdo_CRAGuard_Html_Scan::scan( '<script src="https://a.example/x.js"></script><script type="text/plain" data-src="https://b.example/y.js"></script><img src="/a.png"><img src="/b.png" alt="">' );
		$this->assertSame( array( false, true ), array_map( 'boolval', wp_list_pluck( $scan['scripts'], 'blocked' ) ) );
		$this->assertSame( array( false, true ), array_map( 'boolval', wp_list_pluck( $scan['images'], 'has_alt' ) ) );
	}
}
