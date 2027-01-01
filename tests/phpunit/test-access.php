<?php
/**
 * Permissions, privacy and upgrades.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Access_Test
 */
class Erdo_CRAGuard_Access_Test extends Erdo_CRAGuard_Test_Case {

	/**
	 * Call a REST route.
	 *
	 * @param string $method Method.
	 * @param string $route  Route below the namespace.
	 * @param array  $params Parameters.
	 * @return WP_REST_Response
	 */
	private function rest( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/erdo-craguard/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * User id with a role.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private static function user( $role ) {
		$user = get_user_by( 'login', "test-$role" );
		return $user ? $user->ID : wp_insert_user(
			array(
				'user_login' => "test-$role",
				'user_email' => "$role@example.test",
				'user_pass'  => 'x',
				'role'       => $role,
			)
		);
	}

	/** No route answers visitors or subscribers. */
	public function test_every_route_is_closed() {
		$routes = array_filter(
			array_keys( rest_get_server()->get_routes() ),
			function ( $route ) {
				return 0 === strpos( $route, '/erdo-craguard/v1/' );
			}
		);
		$this->assertGreaterThan( 8, count( $routes ) );
		foreach ( array( 0, self::user( 'subscriber' ) ) as $user ) {
			wp_set_current_user( $user );
			foreach ( $routes as $route ) {
				foreach ( rest_get_server()->get_routes()[ $route ] as $handler ) {
					$this->assertFalse( call_user_func( $handler['permission_callback'], new WP_REST_Request() ), $route );
				}
			}
		}
	}

	/** Editors may read but not scan, dismiss or see technical documents. */
	public function test_editor() {
		wp_set_current_user( self::user( 'editor' ) );
		$this->assertSame( 200, $this->rest( 'GET', '/status' )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', '/scan' )->get_status() );
		$this->assertSame( 403, $this->rest( 'GET', '/document/sbom' )->get_status() );
		$this->assertSame( 403, $this->rest( 'POST', '/findings/status', array( 'ids' => array( 1 ), 'status' => 'open' ) )->get_status() );
	}

	/** Dismissing needs a reason. */
	public function test_dismissal_needs_a_reason() {
		wp_set_current_user( 1 );
		( new Erdo_CRAGuard_Scan_Engine() )->run( array( 'security.two_factor' ) );
		$id = $this->rest( 'GET', '/findings' )->get_data()[0]['id'];
		$this->assertSame( 400, $this->rest( 'POST', '/findings/status', array( 'ids' => array( $id ), 'status' => 'dismissed' ) )->get_status() );
		$this->assertSame( array( 'changed' => 1 ), $this->rest( 'POST', '/findings/status', array( 'ids' => array( $id ), 'status' => 'dismissed', 'reason' => 'Done by the host' ) )->get_data() );
	}

	/** Abilities are registered and guarded (v1's never were: no category description). */
	public function test_abilities() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'WordPress older than 6.9.' );
		}
		foreach ( array( 'get-compliance-status', 'get-findings', 'run-scan', 'get-sbom' ) as $name ) {
			$ability = wp_get_ability( 'erdo-cra-compliance/' . $name );
			$this->assertNotNull( $ability, $name );
			wp_set_current_user( 0 );
			$this->assertWPError( $ability->execute() );
		}
		wp_set_current_user( 1 );
		$this->assertIsArray( wp_get_ability( 'erdo-cra-compliance/get-findings' )->execute() );
	}

	/** Nothing personal reaches an AI provider. */
	public function test_redaction() {
		Erdo_CRAGuard_Ai_Redactor::reset();
		$text = Erdo_CRAGuard_Ai_Redactor::redact( 'Ask admin (admin@example.test, +49 30 1234567) at https://example.test from 192.168.1.20 about version 5.3.2' );
		foreach ( array( 'admin', 'example.test', '1234567', '192.168' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
		}
		$this->assertStringContainsString( '5.3.2', $text );
	}

	/** AI stays off until it is switched on, even for administrators. */
	public function test_ai_is_off_by_default() {
		wp_set_current_user( 1 );
		$this->assertSame( 409, $this->rest( 'POST', '/ai/run', array( 'feature' => 'summary' ) )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	/** An update from 1.0.1 keeps settings, encrypts the key and drops the old table. */
	public function test_upgrade_from_v1() {
		global $wpdb;
		$table = $wpdb->prefix . 'erdo_craguard_scan_results';
		$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i (id INTEGER PRIMARY KEY, scan_type VARCHAR(20))', $table ) );
		update_option( 'erdo_craguard_score_history', array( array( 't' => 1, 'score' => 85 ) ) );
		update_option(
			'erdo_craguard_settings',
			array(
				'scan_frequency'    => 'weekly',
				'active_frameworks' => array( 'cra' ),
				'patchstack_key'    => base64_encode( 'my-secret-key' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- v1 format.
				'notify_email'      => 'me@example.test',
			)
		);
		update_option( Erdo_CRAGuard_Schema::VERSION_OPTION, '1.0' );

		Erdo_CRAGuard_Schema::maybe_upgrade();

		$settings = get_option( 'erdo_craguard_settings' );
		$this->assertSame( 'weekly', $settings['scan_frequency'] );
		$this->assertSame( 'me@example.test', $settings['notify_email'] );
		$this->assertStringStartsWith( Erdo_CRAGuard_Secrets::PREFIX, $settings['patchstack_key'] );
		$this->assertSame( 'my-secret-key', Erdo_CRAGuard_Secrets::get( 'patchstack_key' ) );
		$this->assertFalse( get_option( 'erdo_craguard_score_history' ) );

		$wpdb->suppress_errors( true );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) );
		$wpdb->suppress_errors( false );

		delete_option( 'erdo_craguard_settings' );
	}

	/**
	 * Assert a WP_Error.
	 *
	 * @param mixed $value Value.
	 */
	private function assertWPError( $value ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit style.
		$this->assertInstanceOf( 'WP_Error', $value );
	}
}
