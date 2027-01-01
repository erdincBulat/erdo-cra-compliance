<?php
/**
 * Site profile — which compliance frameworks apply to this site, and why.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Site_Profile
 *
 * Built from the setup wizard's answers (option erdo_craguard_profile).
 * Until the wizard is completed, answers are guessed from what is
 * installed (a shop plugin means online sales to consumers, an AI plugin
 * means AI use), every guess is marked as assumed, and frameworks that
 * cannot be guessed (NIS2, CRA) stay off. The v1 "active_frameworks"
 * setting is no longer used: it switched CRA and NIS2 on for every site,
 * which was misleading.
 *
 * Applicability rules (verified against the legal texts):
 *   security  always
 *   gdpr      established in the EU or offering to / monitoring people in the EU (GDPR Art. 3)
 *   consumer  sells online to consumers in the EU (Directive 2011/83/EU)
 *   eaa       e-commerce or another listed consumer service (banking, e-books,
 *             telecoms, passenger transport, access to audiovisual media;
 *             EAA Art. 2(2)), unless a microenterprise:
 *             < 10 persons and turnover or balance sheet ≤ EUR 2 m (EAA Art. 2, 3(23), 4(5))
 *   ai_act    uses an AI chatbot or publishes AI-generated content (AI Act Art. 50)
 *   nis2      sector in NIS2 Annex I/II and at least medium-sized:
 *             ≥ 50 persons or turnover and balance sheet > EUR 10 m (NIS2 Art. 2(1))
 *             — an estimate; national transposition and Art. 2(2) can widen it
 *   cra       distributes software (plugins, themes, apps) commercially (CRA Art. 2, 3(13))
 */
class Erdo_CRAGuard_Site_Profile {

	const OPTION = 'erdo_craguard_profile';

	/**
	 * Wizard questions: key => allowed values (first = default).
	 *
	 * @var array
	 */
	const QUESTIONS = array(
		'eu_presence'          => array( 'yes', 'no' ),
		'sells_online'         => array( 'none', 'consumers', 'business' ),
		'eaa_service'          => array( 'no', 'yes' ),
		'employees'            => array( 'lt10', '10_49', '50_249', '250plus' ),
		'turnover'             => array( 'le2m', '2_10m', '10_50m', 'gt50m' ),
		'nis2_sector'          => array( 'none', 'digital_infrastructure', 'ict_services', 'digital_providers', 'other_annex' ),
		'distributes_software' => array( 'no', 'yes' ),
		'ai_chatbot'           => array( 'no', 'yes' ),
		'ai_content'           => array( 'no', 'yes' ),
	);

	/**
	 * Shop plugins that imply online sales to consumers when no answer exists.
	 *
	 * @var string[]
	 */
	const SHOP_PLUGINS = array( 'woocommerce', 'easy-digital-downloads', 'wp-e-commerce', 'surecart', 'wp-simple-pay', 'lemonsqueezy' );

	/**
	 * Answers.
	 *
	 * @var array
	 */
	private $answers;

	/**
	 * Which answers are guesses (key => true).
	 *
	 * @var array
	 */
	private $assumed;

	/**
	 * Whether the wizard was completed.
	 *
	 * @var bool
	 */
	private $completed;

	/**
	 * Per-framework applicability: id => { applies: bool, reason: string }.
	 *
	 * @var array
	 */
	private $applicability;

	/**
	 * Build a profile from answers.
	 *
	 * @param array $answers   Wizard answers (missing keys use defaults).
	 * @param bool  $completed Whether the wizard was completed.
	 * @param array $assumed   Keys whose values are guesses.
	 */
	public function __construct( array $answers, $completed = true, array $assumed = array() ) {
		$this->answers   = self::normalize( $answers );
		$this->completed = (bool) $completed;
		$this->assumed   = $assumed;

		$this->applicability = $this->derive();

		/**
		 * Filter framework applicability.
		 *
		 * @param array                      $applicability id => { applies, reason }.
		 * @param Erdo_CRAGuard_Site_Profile $profile       Profile.
		 */
		$this->applicability = (array) apply_filters( 'erdo_craguard_framework_applicability', $this->applicability, $this );
	}

	/**
	 * Profile for the current site.
	 *
	 * @return self
	 */
	public static function current() {
		$stored = get_option( self::OPTION );

		if ( is_array( $stored ) && ! empty( $stored['completed'] ) && isset( $stored['answers'] ) ) {
			return new self( (array) $stored['answers'], true );
		}

		$guess = self::guess();
		return new self( $guess['answers'], false, $guess['assumed'] );
	}

	/**
	 * Save wizard answers.
	 *
	 * @param array $answers Raw answers.
	 * @return self The new profile.
	 */
	public static function save( array $answers ) {
		$answers = self::normalize( $answers );
		update_option(
			self::OPTION,
			array(
				'completed'  => true,
				'answers'    => $answers,
				'updated_at' => time(),
			),
			false
		);
		return new self( $answers, true );
	}

	/**
	 * Answers guessed from the installation, used before the wizard is done.
	 *
	 * @return array { answers, assumed }
	 */
	public static function guess() {
		$active  = Erdo_CRAGuard_Environment::get_active_plugin_slugs();
		$answers = array( 'eu_presence' => 'yes' );
		$assumed = array( 'eu_presence' => true );

		if ( array_intersect( self::SHOP_PLUGINS, $active ) ) {
			$answers['sells_online'] = 'consumers';
			$assumed['sells_online'] = true;
		}

		$ai = Erdo_CRAGuard_Ai_Catalog::detect();
		if ( ! empty( $ai['chatbot'] ) ) {
			$answers['ai_chatbot'] = 'yes';
			$assumed['ai_chatbot'] = true;
		}
		if ( ! empty( $ai['content'] ) ) {
			$answers['ai_content'] = 'yes';
			$assumed['ai_content'] = true;
		}

		return array(
			'answers' => $answers,
			'assumed' => $assumed,
		);
	}

	/**
	 * Fill defaults and drop unknown keys/values.
	 *
	 * @param array $answers Raw answers.
	 * @return array
	 */
	public static function normalize( array $answers ) {
		$out = array();
		foreach ( self::QUESTIONS as $key => $allowed ) {
			$value       = isset( $answers[ $key ] ) ? sanitize_key( (string) $answers[ $key ] ) : '';
			$out[ $key ] = in_array( $value, $allowed, true ) ? $value : $allowed[0];
		}
		return $out;
	}

	/**
	 * Work out which frameworks apply.
	 *
	 * @return array id => { applies, reason }
	 */
	private function derive() {
		$a  = $this->answers;
		$eu = 'yes' === $a['eu_presence'];

		$micro  = 'lt10' === $a['employees'] && 'le2m' === $a['turnover'];
		$medium = in_array( $a['employees'], array( '50_249', '250plus' ), true ) || in_array( $a['turnover'], array( '10_50m', 'gt50m' ), true );
		$b2c    = 'consumers' === $a['sells_online'];
		$eaa    = $eu && ( $b2c || 'yes' === $a['eaa_service'] );

		$out = array(
			'security' => array(
				'applies' => true,
				'reason'  => __( 'Basic security applies to every site (GDPR Art. 32 and good practice).', 'erdo-cra-compliance' ),
			),
			'gdpr'     => array(
				'applies' => $eu,
				'reason'  => $eu
					? __( 'You are established in the EU or offer services to people in the EU.', 'erdo-cra-compliance' )
					: __( 'You said you neither operate in nor target the EU.', 'erdo-cra-compliance' ),
			),
			'consumer' => array(
				'applies' => $eu && $b2c,
				'reason'  => $eu && $b2c
					? __( 'You sell online to consumers in the EU.', 'erdo-cra-compliance' )
					: __( 'You do not sell online to consumers in the EU.', 'erdo-cra-compliance' ),
			),
			'eaa'      => array(
				'applies' => $eaa && ! $micro,
				'reason'  => ! $eaa
					? __( 'The European Accessibility Act covers online shops and some other consumer services; you do not provide one.', 'erdo-cra-compliance' )
					: ( $micro
						? __( 'Microenterprises (fewer than 10 people and at most EUR 2 million turnover) providing services are exempt (EAA Art. 4(5)). Accessibility is still recommended.', 'erdo-cra-compliance' )
						: __( 'You provide a service covered by the Act to consumers in the EU and are not a microenterprise.', 'erdo-cra-compliance' ) ),
			),
			'ai_act'   => array(
				'applies' => $eu && ( 'yes' === $a['ai_chatbot'] || 'yes' === $a['ai_content'] ),
				'reason'  => ( 'yes' === $a['ai_chatbot'] || 'yes' === $a['ai_content'] )
					? __( 'You use an AI chatbot or publish AI-generated content (AI Act Art. 50).', 'erdo-cra-compliance' )
					: __( 'You do not use AI chatbots or AI-generated content.', 'erdo-cra-compliance' ),
			),
			'nis2'     => array(
				'applies' => $eu && 'none' !== $a['nis2_sector'] && $medium,
				'reason'  => 'none' === $a['nis2_sector']
					? __( 'Your sector is not listed in NIS2 Annex I or II.', 'erdo-cra-compliance' )
					: ( $medium
						? __( 'Your sector is covered by NIS2 and you are at least a medium-sized enterprise. This is an estimate: check your national NIS2 law.', 'erdo-cra-compliance' )
						: __( 'Your sector is covered by NIS2, but small and micro enterprises are usually outside its scope (NIS2 Art. 2(1)). Check your national law.', 'erdo-cra-compliance' ) ),
			),
			'cra'      => array(
				'applies' => 'yes' === $a['distributes_software'],
				'reason'  => 'yes' === $a['distributes_software']
					? __( 'You distribute software (plugins, themes or apps), so CRA manufacturer duties apply to it.', 'erdo-cra-compliance' )
					: __( 'The CRA binds manufacturers of software and connected products, not ordinary website operators.', 'erdo-cra-compliance' ),
			),
		);

		if ( ! $this->completed ) {
			foreach ( array( 'nis2', 'cra' ) as $id ) {
				$out[ $id ]['reason'] = __( 'Answer the setup questions to find out whether this applies to you.', 'erdo-cra-compliance' );
			}
		}

		return $out;
	}

	/**
	 * Whether a framework applies.
	 *
	 * @param string $framework Framework id.
	 * @return bool
	 */
	public function has_framework( $framework ) {
		return ! empty( $this->applicability[ $framework ]['applies'] );
	}

	/**
	 * All applicable framework ids.
	 *
	 * @return string[]
	 */
	public function get_frameworks() {
		return array_keys(
			array_filter(
				$this->applicability,
				function ( $row ) {
					return ! empty( $row['applies'] );
				}
			)
		);
	}

	/**
	 * Applicability of every framework with the reason.
	 *
	 * @return array id => { applies, reason }
	 */
	public function get_applicability() {
		return $this->applicability;
	}

	/**
	 * One answer.
	 *
	 * @param string $key Question key.
	 * @return string
	 */
	public function get( $key ) {
		return isset( $this->answers[ $key ] ) ? $this->answers[ $key ] : '';
	}

	/**
	 * All answers.
	 *
	 * @return array
	 */
	public function get_answers() {
		return $this->answers;
	}

	/**
	 * Whether the setup wizard has been completed.
	 *
	 * @return bool
	 */
	public function is_completed() {
		return $this->completed;
	}

	/**
	 * Answer keys that are guesses.
	 *
	 * @return string[]
	 */
	public function get_assumed() {
		return array_keys( array_filter( $this->assumed ) );
	}
}
