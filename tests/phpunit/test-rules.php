<?php
/**
 * Applicability, dates, incidents and documents.
 *
 * @package Erdo_CRAGuard
 */

/**
 * Class Erdo_CRAGuard_Rules_Test
 */
class Erdo_CRAGuard_Rules_Test extends Erdo_CRAGuard_Test_Case {

	/**
	 * Setup answers and the frameworks they lead to (besides security).
	 *
	 * @return array[]
	 */
	public function profiles() {
		return array(
			'EU blog'                => array( array(), array( 'gdpr' ) ),
			'no link to the EU'      => array( array( 'eu_presence' => 'no', 'sells_online' => 'consumers' ), array() ),
			'micro shop'             => array( array( 'sells_online' => 'consumers' ), array( 'gdpr', 'consumer' ) ),
			'small shop'             => array( array( 'sells_online' => 'consumers', 'employees' => '10_49' ), array( 'gdpr', 'consumer', 'eaa' ) ),
			'micro by staff only'    => array( array( 'sells_online' => 'consumers', 'turnover' => '2_10m' ), array( 'gdpr', 'consumer', 'eaa' ) ),
			'bank'                   => array( array( 'eaa_service' => 'yes', 'employees' => '250plus' ), array( 'gdpr', 'eaa' ) ),
			'B2B shop'               => array( array( 'sells_online' => 'business', 'employees' => '50_249' ), array( 'gdpr' ) ),
			'small host'             => array( array( 'nis2_sector' => 'ict_services' ), array( 'gdpr' ) ),
			'medium host'            => array( array( 'nis2_sector' => 'ict_services', 'employees' => '50_249' ), array( 'gdpr', 'nis2' ) ),
			'plugin maker'           => array( array( 'distributes_software' => 'yes' ), array( 'gdpr', 'cra' ) ),
			'chatbot'                => array( array( 'ai_chatbot' => 'yes' ), array( 'gdpr', 'ai_act' ) ),
			'unknown answers ignored' => array( array( 'sells_online' => 'everything' ), array( 'gdpr' ) ),
		);
	}

	/**
	 * Test the applicability rules.
	 *
	 * @dataProvider profiles
	 *
	 * @param array    $answers  Answers.
	 * @param string[] $expected Frameworks.
	 */
	public function test_applicability( array $answers, array $expected ) {
		$this->assertEqualsCanonicalizing( array_merge( array( 'security' ), $expected ), ( new Erdo_CRAGuard_Site_Profile( $answers ) )->get_frameworks() );
	}

	/** Every milestone is complete, valid and in order. */
	public function test_calendar() {
		$last = '';
		foreach ( Erdo_CRAGuard_Regulatory_Calendar::get_milestones() as $milestone ) {
			$this->assertSame( $milestone['date'], gmdate( 'Y-m-d', strtotime( $milestone['date'] ) ) );
			$this->assertGreaterThanOrEqual( $last, $milestone['date'] );
			$this->assertArrayHasKey( $milestone['framework'], Erdo_CRAGuard_Check_Registry::get_frameworks() );
			$this->assertNotSame( '', $milestone['article'] );
			$last = $milestone['date'];
		}
	}

	/** Deadlines of an exploited vulnerability (CRA Art. 14(2)). */
	public function test_cra_vulnerability_deadlines() {
		$aware = time() - 2 * DAY_IN_SECONDS;
		$id    = Erdo_CRAGuard_Incidents::add( 'Exploit', 'cra_vulnerability', $aware );
		$now   = Erdo_CRAGuard_Incidents::stages( Erdo_CRAGuard_Incidents::get_all()[ $id ] );
		$this->assertSame( array( 'overdue', 'due', 'waiting' ), array_values( wp_list_pluck( $now, 'state' ) ) );
		$this->assertSame( $aware + 72 * HOUR_IN_SECONDS, $now['notification']['due'] );
		$this->assertSame( 1, Erdo_CRAGuard_Incidents::count_overdue() );

		Erdo_CRAGuard_Incidents::mark( $id, 'fix' );
		Erdo_CRAGuard_Incidents::mark( $id, 'early_warning' );
		$now = Erdo_CRAGuard_Incidents::stages( Erdo_CRAGuard_Incidents::get_all()[ $id ] );
		$this->assertEqualsWithDelta( time() + 14 * DAY_IN_SECONDS, $now['final_report']['due'], 2 );
		$this->assertSame( 0, Erdo_CRAGuard_Incidents::count_overdue() );
	}

	/** The final report of an incident is due one month after the notification. */
	public function test_nis2_final_report() {
		$id = Erdo_CRAGuard_Incidents::add( 'Outage', 'nis2_incident', time() - HOUR_IN_SECONDS );
		$this->assertSame( 'waiting', Erdo_CRAGuard_Incidents::stages( Erdo_CRAGuard_Incidents::get_all()[ $id ] )['final_report']['state'] );
		Erdo_CRAGuard_Incidents::mark( $id, 'notification' );
		$this->assertEqualsWithDelta( strtotime( '+1 month' ), Erdo_CRAGuard_Incidents::stages( Erdo_CRAGuard_Incidents::get_all()[ $id ] )['final_report']['due'], 2 );
	}

	/** Invalid incidents are refused. */
	public function test_invalid_incidents() {
		$this->assertFalse( Erdo_CRAGuard_Incidents::add( ' ', 'cra_incident', time() ) );
		$this->assertFalse( Erdo_CRAGuard_Incidents::add( 'x', 'other', time() ) );
		$this->assertFalse( Erdo_CRAGuard_Incidents::add( 'x', 'cra_incident', time() + DAY_IN_SECONDS ) );
	}

	/** The PDF is created for a site with and without findings. */
	public function test_pdf() {
		$this->assertStringStartsWith( '%PDF-', ( new Erdo_CRAGuard_Pdf_Generator() )->generate() );
		( new Erdo_CRAGuard_Scan_Engine() )->run( array( 'security.admin_accounts', 'security.two_factor', 'security.hardening' ) );
		$this->assertStringStartsWith( '%PDF-', ( new Erdo_CRAGuard_Pdf_Generator() )->generate() );
	}

	/** The security.txt names no page that doesn't exist. */
	public function test_security_txt() {
		$text = ( new Erdo_CRAGuard_Security_Txt() )->generate();
		$this->assertStringContainsString( 'Contact: mailto:admin@example.test', $text );
		$this->assertStringNotContainsString( 'Policy:', $text );
		preg_match( '/Expires: (\S+)/', $text, $match );
		$this->assertLessThan( time() + YEAR_IN_SECONDS, strtotime( $match[1] ) );
	}

	/** Cells a spreadsheet would execute are defused. */
	public function test_csv_cells() {
		$this->assertSame( '"\'=HYPERLINK(""x"")"', Erdo_CRAGuard_Admin_Actions::csv_cell( '=HYPERLINK("x")' ) );
		$this->assertSame( '"plain"', Erdo_CRAGuard_Admin_Actions::csv_cell( 'plain' ) );
		$this->assertSame( '""', Erdo_CRAGuard_Admin_Actions::csv_cell( null ) );
	}
}
