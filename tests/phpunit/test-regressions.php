<?php
/**
 * Problems found in the v2 code review, each with the situation that caused it.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Regressions_Test
 */
class Erdo_CRAGuard_Regressions_Test extends Erdo_CRAGuard_Test_Case {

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
	 * Result with one finding per subject.
	 *
	 * @param array $findings subject => severity.
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private static function findings( array $findings ) {
		$out = array();
		foreach ( $findings as $subject => $severity ) {
			$out[] = new Erdo_CRAGuard_Finding( $severity, "About $subject", $subject );
		}
		return Erdo_CRAGuard_Check_Result::with_findings( $out );
	}

	/**
	 * A sampled page.
	 *
	 * @param string $html Page body.
	 * @return array
	 */
	private static function page( $html ) {
		return array(
			'url'  => 'https://example.test/',
			'kind' => 'home',
			'scan' => Erdo_CRAGuard_Html_Scan::scan( $html ),
		);
	}

	/**
	 * Result of a check for a site whose pages all look like this.
	 *
	 * @param Erdo_CRAGuard_Check $check Check.
	 * @param string              $html  Page body.
	 * @return Erdo_CRAGuard_Check_Result
	 */
	private function check_page( $check, $html ) {
		Erdo_CRAGuard_Page_Sampler::forget();
		Erdo_CRAGuard_Loopback::reset();
		$this->http(
			function () use ( $html ) {
				return '<!doctype html><html lang="en"><body>' . $html . '</body></html>';
			}
		);
		return $check->run();
	}

	// ── Scan queue ────────────────────────────────────────────────────────────

	/** The step that continues after a crash is scheduled before the check that may crash. */
	public function test_scan_continues_after_a_killed_request() {
		$scheduled = null;
		$this->only(
			array(
				$this->check(
					'security.a',
					function () use ( &$scheduled ) {
						$scheduled = wp_next_scheduled( Erdo_CRAGuard_Scan_Queue::STEP_HOOK );
						return Erdo_CRAGuard_Check_Result::pass();
					}
				),
			)
		);
		Erdo_CRAGuard_Scan_Queue::start();
		$this->assertSame( 'completed', Erdo_CRAGuard_Scan_Queue::step()['status'] );
		$this->assertGreaterThan( time() + Erdo_CRAGuard_Scan_Queue::LOCK_TTL, $scheduled );
		$this->assertFalse( wp_next_scheduled( Erdo_CRAGuard_Scan_Queue::STEP_HOOK ), 'Nothing is left to do.' );
	}

	/** A refused step restores the follow-up event (seen on MariaDB: a parallel WP-Cron request had dropped it). */
	public function test_refused_step_makes_sure_the_scan_goes_on() {
		$this->only( array( $this->check( 'security.a', array( 'Erdo_CRAGuard_Check_Result', 'pass' ) ) ) );
		Erdo_CRAGuard_Scan_Queue::start();
		add_option( Erdo_CRAGuard_Scan_Queue::LOCK_OPTION, time() . '|other', '', false );
		wp_clear_scheduled_hook( Erdo_CRAGuard_Scan_Queue::STEP_HOOK );
		$this->assertNull( Erdo_CRAGuard_Scan_Queue::step() );
		$this->assertGreaterThan( time() + Erdo_CRAGuard_Scan_Queue::LOCK_TTL, wp_next_scheduled( Erdo_CRAGuard_Scan_Queue::STEP_HOOK ) );
	}

	/** A step works on the stored job, not on what this request read earlier. */
	public function test_step_reads_the_job_again_once_it_has_the_lock() {
		global $wpdb;
		$ran = 0;
		$this->only(
			array(
				$this->check(
					'security.a',
					function () use ( &$ran ) {
						++$ran;
						return Erdo_CRAGuard_Check_Result::pass();
					}
				),
			)
		);
		$job            = Erdo_CRAGuard_Scan_Queue::start();
		$job['status']  = 'completed';
		$job['pending'] = array();
		// Another request: changes the database, not this request's cache.
		$wpdb->update( $wpdb->options, array( 'option_value' => serialize( $job ) ), array( 'option_name' => Erdo_CRAGuard_Scan_Queue::JOB_OPTION ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$this->assertSame( 'running', Erdo_CRAGuard_Scan_Queue::get_job()['status'], 'This request still has the old job.' );

		$this->assertSame( 'completed', Erdo_CRAGuard_Scan_Queue::step()['status'] );
		$this->assertSame( 0, $ran );
		$this->assertSame( array(), Erdo_CRAGuard_Score_History::get_history(), 'The scan is not completed twice.' );
	}

	/** A step that lost its lock neither overwrites the job nor frees the new lock. */
	public function test_step_that_was_overtaken_stops() {
		global $wpdb;
		$this->only(
			array(
				$this->check(
					'security.slow',
					function () use ( $wpdb ) {
						$wpdb->update( $wpdb->options, array( 'option_value' => time() . '|other' ), array( 'option_name' => Erdo_CRAGuard_Scan_Queue::LOCK_OPTION ) );
						return Erdo_CRAGuard_Check_Result::pass();
					}
				),
			)
		);
		Erdo_CRAGuard_Scan_Queue::start();
		$this->assertNull( Erdo_CRAGuard_Scan_Queue::step() );
		$this->assertSame( array( 'security.slow' ), Erdo_CRAGuard_Scan_Queue::get_job()['pending'] );
		$this->assertStringEndsWith( '|other', (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Erdo_CRAGuard_Scan_Queue::LOCK_OPTION ) ) );
	}

	// ── Findings ──────────────────────────────────────────────────────────────

	/** What one lookup of many could not verify stays open. */
	public function test_failed_lookup_does_not_resolve() {
		$result = self::findings(
			array(
				'plugin:a:1' => 'high',
				'plugin:b:1' => 'high',
				'exact'      => 'low',
			)
		);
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
		$result = Erdo_CRAGuard_Check_Result::pass()->keep( array( 'plugin:a:*', 'exact' ) );
		$this->assertSame( array(), $engine->run()['new_findings'] );
		$this->assertEqualsCanonicalizing( array( 'plugin:a:1', 'exact' ), wp_list_pluck( ( new Erdo_CRAGuard_Findings_Store() )->query(), 'subject' ) );
	}

	/** The real vulnerability check names the components whose lookup failed. */
	public function test_vulnerability_check_keeps_unverified_components() {
		$plugin = Erdo_CRAGuard_Environment::get_installed_plugins()[0]['slug'];
		$this->http(
			function ( $url ) use ( $plugin ) {
				return false !== strpos( $url, "/plugin/$plugin/" ) ? new WP_Error( 'timeout', 'Timed out' ) : '{"error":0,"data":{"vulnerability":[]}}';
			}
		);
		$result = ( new Erdo_CRAGuard_Check_Known_Vulnerabilities() )->run();
		$this->assertTrue( $result->is_conclusive() );
		$this->assertTrue( $result->is_unverified( "plugin:$plugin:wpvulnerability-abc" ) );
		$theme = Erdo_CRAGuard_Environment::get_installed_themes()[0]['slug'];
		$this->assertFalse( $result->is_unverified( "theme:$theme:wpvulnerability-abc" ) );
	}

	/** A dismissal covers the problem as it was, not a worse one. */
	public function test_dismissed_finding_reopens_when_it_gets_worse() {
		$severity = 'medium';
		$this->only(
			array(
				$this->check(
					'security.a',
					function () use ( &$severity ) {
						return self::findings( array( 's' => $severity ) );
					}
				),
			)
		);
		$engine = new Erdo_CRAGuard_Scan_Engine();
		$store  = new Erdo_CRAGuard_Findings_Store();
		$engine->run();
		$store->set_status( $store->query()[0]['id'], 'dismissed', 'Known' );

		$severity = 'low';
		$this->assertCount( 0, $engine->run()['new_findings'] );
		$severity = 'medium';
		$this->assertCount( 0, $engine->run()['new_findings'], 'Back to the severity it was dismissed at.' );
		$severity = 'critical';
		$this->assertCount( 1, $engine->run()['new_findings'] );
		$this->assertSame( 'critical', $store->query()[0]['severity'] );
		$this->assertCount( 0, $engine->run()['new_findings'], 'Reported once.' );
	}

	/** Findings of a check that no longer applies are resolved. */
	public function test_findings_of_an_inapplicable_check_are_resolved() {
		$result = self::findings( array( 's' => 'high' ) );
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
		$result = Erdo_CRAGuard_Check_Result::not_applicable();
		$engine->run();
		$this->assertCount( 0, ( new Erdo_CRAGuard_Findings_Store() )->query() );
	}

	// ── Vulnerability sources ─────────────────────────────────────────────────

	/** With an invalid Patchstack key, the fallback's lookups are spread over steps too. */
	public function test_fallback_source_is_prepared() {
		$this->filter(
			'erdo_craguard_vuln_sources',
			function () {
				return array(
					new Erdo_CRAGuard_Vuln_Source_Patchstack( new Erdo_CRAGuard_Patchstack_Service( 'bogus' ) ),
					new Erdo_CRAGuard_Vuln_Source_Wpvulnerability(),
				);
			}
		);
		$this->http(
			function ( $url ) {
				return false !== strpos( $url, 'patchstack.com' ) ? array( 403, '{}' ) : '{"error":0,"data":{"vulnerability":[]}}';
			}
		);
		$check  = new Erdo_CRAGuard_Check_Known_Vulnerabilities();
		$rounds = 0;
		do {
			++$rounds;
			$before = count( $this->requests );
			$ready  = $check->prepare( 0 );
			$this->assertLessThanOrEqual( 2, count( $this->requests ) - $before );
		} while ( ! $ready && $rounds < 50 );
		$this->assertTrue( $ready );

		$prepared = count( $this->requests );
		$this->assertSame( 'pass', $check->run()->get_status() );
		$this->assertCount( $prepared, $this->requests, 'Everything was fetched before run().' );
		$this->assertCount( 1, preg_grep( '/patchstack\.com/', $this->requests ), 'One refused request is enough.' );
	}

	/** A Patchstack outage costs three requests. */
	public function test_patchstack_outage() {
		$this->http(
			function () {
				return new WP_Error( 'timeout', 'Timed out' );
			}
		);
		$source     = new Erdo_CRAGuard_Vuln_Source_Patchstack( new Erdo_CRAGuard_Patchstack_Service( 'key' ) );
		$components = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$components[] = array(
				'type'    => 'plugin',
				'slug'    => "fake-$i",
				'version' => '1.0',
			);
		}
		$this->assertTrue( $source->warm( $components, PHP_INT_MAX ) );
		$this->assertTrue( $source->is_down() );
		$this->assertCount( 3, $this->requests );
	}

	// ── Page checks ───────────────────────────────────────────────────────────

	/** Consent mode's own snippet contacts nobody. */
	public function test_consent_mode_is_not_analytics() {
		$snippet = '<script>function gtag(){dataLayer.push(arguments);}gtag("consent","default",{"analytics_storage":"denied"});</script>';
		$blocked = '<script type="text/plain" src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';
		$this->assertSame( array(), Erdo_CRAGuard_Service_Catalog::detect_on_pages( array( self::page( $snippet ) ) ) );
		$found = Erdo_CRAGuard_Service_Catalog::detect_on_pages( array( self::page( $snippet . $blocked ) ) );
		$this->assertFalse( $found['google-analytics']['unblocked'] );
		$found = Erdo_CRAGuard_Service_Catalog::detect_on_pages( array( self::page( '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' ) ) );
		$this->assertTrue( $found['google-analytics']['unblocked'] );
	}

	/** Pages and the finding each leads to: subject => severity. */
	public function consent_pages() {
		$analytics  = '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';
		$cookieyes  = '<script src="https://example.test/wp-content/plugins/cookie-law-info/lite/frontend/js/script.min.js"></script>';
		$cookiebot  = '<script src="https://consent.cookiebot.com/uc.js" data-blockingmode="auto"></script>';
		$manual     = '<script src="https://consent.cookiebot.com/uc.js"></script>';
		$fonts      = '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter">';
		$no_js      = '<noscript><img src="https://www.facebook.com/tr?id=1"></noscript>';
		$unverified = array( 'runtime_blocking' => 'info' );
		return array(
			'no tool'                       => array( $analytics, array( '' => 'high' ) ),
			'CookieYes blocks at runtime'   => array( $cookieyes . $analytics, $unverified ),
			'Cookiebot, automatic'          => array( $cookiebot . $analytics, $unverified ),
			'Cookiebot, manual markup'      => array( $manual . $analytics, array( 'before_consent' => 'high' ) ),
			'stylesheets are never blocked' => array( $cookieyes . $fonts . $analytics, $unverified + array( 'before_consent' => 'high' ) ),
			'pixel for browsers without JS' => array( $no_js, array() ),
		);
	}

	/**
	 * Test the consent check.
	 *
	 * @dataProvider consent_pages
	 *
	 * @param string $html     Page.
	 * @param array  $expected subject => severity.
	 */
	public function test_consent_check( $html, array $expected ) {
		$findings = array();
		foreach ( $this->check_page( new Erdo_CRAGuard_Check_Third_Party_Consent(), $html )->get_findings() as $finding ) {
			$findings[ $finding->get_subject() ] = $finding->get_severity();
		}
		ksort( $findings );
		ksort( $expected );
		$this->assertSame( $expected, $findings );
	}

	/** Forms and the status of the form check. */
	public function forms() {
		return array(
			'quantity on a product' => array( '<form class="cart"><input type="number" name="quantity"><button>Buy</button></form>', 'pass' ),
			'old search form'       => array( '<form><input type="text" name="s"></form>', 'pass' ),
			'search role'           => array( '<form role="search"><input type="text" name="q"></form>', 'pass' ),
			'newsletter'            => array( '<form><input type="email" name="mail"></form>', 'fail' ),
			'contact form'          => array( '<form><input name="your-name"><textarea></textarea></form>', 'fail' ),
		);
	}

	/**
	 * Test the form check.
	 *
	 * @dataProvider forms
	 *
	 * @param string $html     Page.
	 * @param string $expected Status.
	 */
	public function test_form_check( $html, $expected ) {
		$this->assertSame( $expected, $this->check_page( new Erdo_CRAGuard_Check_Form_Consent(), $html )->get_status() );
	}

	/** A front page that contains a form is still the home page. */
	public function test_front_page_with_a_form_is_home() {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Welcome',
				'post_content' => '[contact-form-7 id="1"]',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );
		$this->http(
			function () {
				return '<html lang="en"><body>x</body></html>';
			}
		);
		$kinds = wp_list_pluck( Erdo_CRAGuard_Page_Sampler::get_pages(), 'kind', 'url' );
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
		wp_delete_post( $id, true );
		$this->assertSame( 'home', $kinds['https://example.test/'] );
	}

	/** Text is never cut inside a character: wpdb would not store it. */
	public function test_cut_keeps_characters_whole() {
		$this->assertSame( 'ab', Erdo_CRAGuard_Html_Scan::cut( 'ab', 2 ) );
		$this->assertSame( 'a', Erdo_CRAGuard_Html_Scan::cut( 'aü', 2 ) );
		$this->assertSame( 'aü', Erdo_CRAGuard_Html_Scan::cut( 'aüb', 3 ) );
		$this->assertSame( '', Erdo_CRAGuard_Html_Scan::cut( '😀', 3 ) );
		$scan = Erdo_CRAGuard_Html_Scan::scan( '<script>' . str_repeat( 'a', 2047 ) . 'ü</script>' );
		$this->assertSame( 1, preg_match( '//u', $scan['scripts'][0]['text'] ) );
	}

	// ── Privacy ───────────────────────────────────────────────────────────────

	/** Login names are only for people who may see technical data. */
	public function test_login_names_stay_out_of_findings() {
		( new Erdo_CRAGuard_Scan_Engine() )->run( array( 'security.admin_accounts' ) );
		$row = ( new Erdo_CRAGuard_Findings_Store() )->query( array( 'check_id' => 'security.admin_accounts' ) )[0];
		$this->assertSame( array( 'admin' ), $row['evidence']['accounts'] );

		$method = new ReflectionMethod( 'Erdo_CRAGuard_Check_Two_Factor', 'assess_enrolment' );
		$method->setAccessible( true );
		$admin   = (object) array(
			'ID'         => 1,
			'user_login' => 'secret-login',
		);
		$finding = $method->invoke( new Erdo_CRAGuard_Check_Two_Factor(), array( 'two-factor' => array( 'Two Factor', 'meta_two_factor' ) ), array( $admin ) )->get_findings()[0];
		$this->assertStringNotContainsString( 'secret-login', $finding->get_title() . $finding->get_details() );
		$this->assertSame( array( 'secret-login' ), $finding->get_evidence()['accounts'] );

		$editor = get_user_by( 'login', 'test-editor' );
		$editor = $editor ? $editor->ID : wp_insert_user(
			array(
				'user_login' => 'test-editor',
				'user_email' => 'editor@example.test',
				'user_pass'  => 'x',
				'role'       => 'editor',
			)
		);
		foreach ( array( 1 => true, $editor => false ) as $user => $visible ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_set_current_user( $user );
			$finding = $row;
			ob_start();
			require dirname( __DIR__, 2 ) . '/admin/partials/finding-detail.php';
			$this->assertSame( $visible, false !== strpos( ob_get_clean(), 'Accounts: admin' ) );
		}
	}

	/** The update from v1 removes the reports it left in the public uploads folder. */
	public function test_upgrade_removes_public_reports() {
		$dir = wp_upload_dir()['basedir'] . '/erdo-craguard';
		wp_mkdir_p( $dir );
		file_put_contents( "$dir/cra-compliance-report-2026-09-01-120000.pdf", 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( "$dir/other.txt", 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		update_option( Erdo_CRAGuard_Schema::VERSION_OPTION, '1.0' );
		Erdo_CRAGuard_Schema::maybe_upgrade();
		$left = array_values( array_diff( scandir( $dir ), array( '.', '..' ) ) );
		unlink( "$dir/other.txt" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->assertSame( array( 'other.txt' ), $left );
	}

	/** The domain is removed with and without "www.". */
	public function test_redaction_without_www() {
		$this->filter(
			'home_url',
			function () {
				return 'https://www.shop.test';
			}
		);
		$this->assertSame( 'Why do [site] and https://[site]/cart fail?', Erdo_CRAGuard_Ai_Redactor::redact( 'Why do shop.test and https://www.shop.test/cart fail?' ) );
	}

	// ── AI ────────────────────────────────────────────────────────────────────

	/**
	 * Submit the AI settings form as the screen would show it now.
	 *
	 * @param array $changes Fields the user changes.
	 */
	private static function submit_ai_form( array $changes ) {
		$now = Erdo_CRAGuard_Ai_Settings::get();
		$key = Erdo_CRAGuard_Ai_Settings::KEY_NAMES[ $now['provider'] ];
		Erdo_CRAGuard_Ai_Settings::save(
			array_filter(
				array_merge(
					array(
						'enabled'      => '1',
						'provider'     => $now['provider'],
						'base_url'     => $now['base_url'],
						'api_key'      => '' !== $key && Erdo_CRAGuard_Secrets::has( $key ) ? str_repeat( '•', 20 ) : '',
						'consent_form' => Erdo_CRAGuard_Ai_Settings::destination_key( $now ),
						'consent'      => Erdo_CRAGuard_Ai_Settings::has_consent() ? '1' : null,
					),
					$changes
				),
				function ( $value ) {
					return null !== $value;
				}
			)
		);
	}

	/** Consent is for the recipient that was shown; a new one must be confirmed again. */
	public function test_consent_does_not_move_to_another_provider() {
		self::submit_ai_form( array( 'provider' => 'anthropic', 'api_key' => 'key-a' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::submit_ai_form( array( 'consent' => '1' ) );
		$this->assertTrue( Erdo_CRAGuard_Ai_Settings::has_consent() );
		self::submit_ai_form( array() );
		$this->assertTrue( Erdo_CRAGuard_Ai_Settings::has_consent(), 'Saving without changes keeps it.' );

		self::submit_ai_form( array( 'provider' => 'openai_compat' ) );
		$this->assertFalse( Erdo_CRAGuard_Ai_Settings::has_consent() );
		self::submit_ai_form( array( 'base_url' => 'https://a.test/v1' ) );
		self::submit_ai_form( array( 'consent' => '1' ) );
		$this->assertTrue( Erdo_CRAGuard_Ai_Settings::has_consent() );
		self::submit_ai_form( array( 'base_url' => 'https://b.test/v1' ) );
		$this->assertFalse( Erdo_CRAGuard_Ai_Settings::has_consent(), 'Another endpoint is another recipient.' );
	}

	/** Switching back to a provider keeps its key; emptying the field removes it. */
	public function test_switching_providers_keeps_keys() {
		self::submit_ai_form( array( 'provider' => 'anthropic', 'api_key' => 'key-a' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::submit_ai_form( array( 'provider' => 'openai' ) );
		$this->assertFalse( Erdo_CRAGuard_Secrets::has( 'ai_openai_key' ) );
		self::submit_ai_form( array( 'provider' => 'anthropic' ) );
		$this->assertSame( 'key-a', Erdo_CRAGuard_Secrets::get( 'ai_anthropic_key' ) );
		self::submit_ai_form( array( 'api_key' => '' ) );
		$this->assertFalse( Erdo_CRAGuard_Secrets::has( 'ai_anthropic_key' ) );
	}

	/** The model gets room to think, and the report only prints a summary that still fits the results. */
	public function test_ai_summary() {
		wp_set_current_user( 1 );
		$this->only(
			array(
				$this->check(
					'security.a',
					function () {
						return self::findings( array( 's' => 'high' ) );
					}
				),
			)
		);
		( new Erdo_CRAGuard_Scan_Engine() )->run();
		Erdo_CRAGuard_Ai_Settings::save( array( 'enabled' => 1, 'provider' => 'anthropic', 'api_key' => 'k', 'consent' => 1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		set_site_transient( 'available_translations', array( 'de_DE' => array( 'english_name' => 'German' ) ) ); // No request to WordPress.org.
		$limit = 0;
		$this->filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$limit ) {
				if ( false === strpos( $url, 'api.anthropic.com' ) ) {
					return $pre;
				}
				$limit = json_decode( $args['body'], true )['max_tokens'];
				return array(
					'headers'  => array(),
					'body'     => '{"model":"m","stop_reason":"end_turn","content":[{"type":"thinking","thinking":""},{"type":"text","text":"All is well."}]}',
					'response' => array(
						'code'    => 200,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			3
		);
		$result = Erdo_CRAGuard_Ai_Service::run( 'summary', array() );
		$this->assertSame( 'All is well.', $result['text'] );
		$this->assertSame( 1500 + Erdo_CRAGuard_Ai_Provider::THINKING_ROOM, $limit );
		$this->assertTrue( Erdo_CRAGuard_Ai_Service::get_summary()['is_current'] );

		$store = new Erdo_CRAGuard_Findings_Store();
		$store->set_status( $store->query()[0]['id'], 'dismissed', 'Known' );
		$this->assertFalse( Erdo_CRAGuard_Ai_Service::get_summary()['is_current'] );
	}
}
