<?php
/**
 * Builds the prompts for each AI feature.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Ai_Prompts
 *
 * Features: explain (one finding), assistant (question about the scan
 * results), draft (privacy_services, accessibility_statement,
 * ai_transparency, vdp, incident_early_warning), summary (executive
 * summary of the scan) and translate.
 *
 * Inputs are limited to what each feature needs: finding and check texts,
 * framework scores, the setup answers (what kind of site this is) and
 * names of detected third-party services or plugins. Never post or page
 * content, user lists, form submissions or the site's contact details —
 * documents use placeholders such as [COMPANY NAME] instead. Everything
 * passes through Erdo_CRAGuard_Ai_Redactor before it is returned.
 */
class Erdo_CRAGuard_Ai_Prompts {

	const FEATURES = array( 'explain', 'assistant', 'draft', 'summary', 'translate' );

	const DRAFT_TYPES = array( 'privacy_services', 'accessibility_statement', 'ai_transparency', 'vdp', 'incident_early_warning' );

	/**
	 * Build a prompt.
	 *
	 * @param string $feature Feature id.
	 * @param array  $args    Feature arguments.
	 * @return array|WP_Error { system, user, max_tokens }
	 */
	public static function build( $feature, array $args ) {
		switch ( $feature ) {
			case 'explain':
				$prompt = self::explain( $args );
				break;
			case 'assistant':
				$prompt = self::assistant( $args );
				break;
			case 'draft':
				$prompt = self::draft( $args );
				break;
			case 'summary':
				$prompt = self::summary();
				break;
			case 'translate':
				$prompt = self::translate( $args );
				break;
			default:
				/* translators: %s: feature id */
				return new WP_Error( 'erdo_craguard_ai_feature', sprintf( __( 'Unknown AI feature: %s', 'erdo-cra-compliance' ), $feature ) );
		}

		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}

		$prompt['system'] = Erdo_CRAGuard_Ai_Redactor::redact( $prompt['system'] );
		$prompt['user']   = Erdo_CRAGuard_Ai_Redactor::redact( $prompt['user'] );
		return $prompt;
	}

	/**
	 * Shared system instruction.
	 *
	 * @param string $task Feature-specific instructions.
	 * @return string
	 */
	private static function system( $task ) {
		$language = Erdo_CRAGuard_Ai_Settings::language_name();
		return implode(
			"\n\n",
			array(
				'You are the compliance assistant inside a WordPress plugin that checks a website against EU rules: GDPR and ePrivacy, the European Accessibility Act (EAA), EU consumer law, the AI Act, NIS2 and the Cyber Resilience Act (CRA). Your reader is the site owner, who is usually not a lawyer or a developer.',
				'Rules: Base your answer only on the information provided and on well-established EU law; do not invent facts about the site, and say so when something cannot be known from the information given. You are not a lawyer: never declare the site legally compliant or non-compliant; explain what a rule requires and what to check or change. Personal data has been replaced with placeholders such as [email], [user], [ip] and [site]; keep every placeholder exactly as written and never guess what it stands for.',
				$task,
				sprintf( 'Write in %s. Use plain text with short paragraphs and simple numbered or bulleted lists. No tables, no HTML.', $language ),
			)
		);
	}

	/**
	 * What kind of site this is (setup answers and applicable frameworks).
	 *
	 * @return string
	 */
	private static function site_context() {
		$profile = Erdo_CRAGuard_Site_Profile::current();
		$labels  = Erdo_CRAGuard_Check_Registry::get_frameworks();
		$lines   = array( 'Site profile' . ( $profile->is_completed() ? '' : ' (partly guessed, setup not completed)' ) . ':' );
		foreach ( $profile->get_answers() as $key => $value ) {
			$lines[] = '- ' . $key . ': ' . $value;
		}
		$applies = array();
		foreach ( $profile->get_applicability() as $fw => $row ) {
			if ( $row['applies'] ) {
				$applies[] = isset( $labels[ $fw ] ) ? $labels[ $fw ] : $fw;
			}
		}
		$lines[] = 'Rules that apply: ' . implode( ', ', $applies ) . '.';
		return implode( "\n", $lines );
	}

	/**
	 * One-line summaries of open findings, most severe first.
	 *
	 * @param int           $limit      Max findings.
	 * @param string[]|null $frameworks Restrict to these frameworks.
	 * @return string
	 */
	private static function findings_list( $limit, $frameworks = null ) {
		$store = new Erdo_CRAGuard_Findings_Store();
		$query = array( 'status' => array( Erdo_CRAGuard_Findings_Store::STATUS_OPEN ) );
		if ( null !== $frameworks ) {
			$query['framework'] = $frameworks;
		}
		$rows = array_slice( $store->query( $query ), 0, $limit );
		if ( empty( $rows ) ) {
			return 'Open findings: none.';
		}
		$lines = array( 'Open findings (severity | area | finding):' );
		foreach ( $rows as $row ) {
			$lines[] = '- ' . $row['severity'] . ' | ' . $row['framework'] . ' | ' . $row['title'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Framework scores.
	 *
	 * @return string
	 */
	private static function scores() {
		$score = Erdo_CRAGuard_Scorer::calculate();
		$lines = array( 'Readiness scores (0-100, from automated checks): overall ' . ( null === $score['overall'] ? 'n/a' : $score['overall'] ) );
		foreach ( $score['frameworks'] as $fw ) {
			$lines[] = '- ' . $fw['label'] . ': ' . ( null === $fw['score'] ? 'n/a' : $fw['score'] . ( $fw['partial'] ? ' (some checks could not run)' : '' ) );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Explain one finding.
	 *
	 * @param array $args { finding_id }.
	 * @return array|WP_Error
	 */
	private static function explain( array $args ) {
		$id    = isset( $args['finding_id'] ) ? absint( $args['finding_id'] ) : 0;
		$store = new Erdo_CRAGuard_Findings_Store();
		$rows  = $id ? $store->query(
			array(
				'ids'    => array( $id ),
				'status' => array(),
			)
		) : array();
		if ( empty( $rows ) ) {
			return new WP_Error( 'erdo_craguard_ai_finding', __( 'Finding not found.', 'erdo-cra-compliance' ) );
		}
		$row   = $rows[0];
		$check = Erdo_CRAGuard_Check_Registry::get( $row['check_id'] );

		$user = implode(
			"\n",
			array(
				'Finding (severity ' . $row['severity'] . '): ' . $row['title'],
				'Details: ' . $row['details'],
				$check ? 'Check: ' . $check->get_title() : '',
				$check ? 'Why it matters: ' . $check->get_description() : '',
				$check && '' !== $check->get_reference() ? 'Legal reference: ' . $check->get_reference() : '',
				$check && '' !== $check->get_fix() ? 'Standard fix: ' . $check->get_fix() : '',
				'',
				self::site_context(),
			)
		);

		return array(
			'system'     => self::system( 'Task: explain one finding of the automated scan. In at most 250 words: (1) what was found, in plain words; (2) why it matters, citing the legal reference provided; (3) how to fix it in WordPress, as numbered steps; (4) if the finding could be a false positive, how to verify it. Do not repeat the finding text verbatim.' ),
			'user'       => $user,
			'max_tokens' => 1500,
		);
	}

	/**
	 * Answer a question about the scan results.
	 *
	 * @param array $args { question, history: [ { role: user|assistant, text } ] }.
	 * @return array|WP_Error
	 */
	private static function assistant( array $args ) {
		$question = isset( $args['question'] ) ? trim( wp_strip_all_tags( (string) $args['question'] ) ) : '';
		if ( '' === $question ) {
			return new WP_Error( 'erdo_craguard_ai_question', __( 'Ask a question first.', 'erdo-cra-compliance' ) );
		}
		$question = mb_substr( $question, 0, 2000 );

		$history = array();
		foreach ( array_slice( isset( $args['history'] ) ? (array) $args['history'] : array(), -6 ) as $turn ) {
			if ( isset( $turn['role'], $turn['text'] ) && in_array( $turn['role'], array( 'user', 'assistant' ), true ) ) {
				$history[] = ( 'user' === $turn['role'] ? 'Site owner: ' : 'Assistant: ' ) . mb_substr( wp_strip_all_tags( (string) $turn['text'] ), 0, 2000 );
			}
		}

		$user = implode(
			"\n\n",
			array_filter(
				array(
					self::site_context(),
					self::scores(),
					self::findings_list( 60 ),
					empty( $history ) ? '' : "Earlier in this conversation:\n" . implode( "\n", $history ),
					'Question: ' . $question,
				)
			)
		);

		return array(
			'system'     => self::system( 'Task: answer the site owner\'s question using the scan results provided. Keep it under 300 words. When asked what to do first, prioritise by severity and by rules already in force. If the question is outside EU website compliance, say briefly that you can only help with that.' ),
			'user'       => $user,
			'max_tokens' => 2000,
		);
	}

	/**
	 * Executive summary for reports.
	 *
	 * @return array
	 */
	private static function summary() {
		return array(
			'system'     => self::system( 'Task: write an executive summary of this automated compliance scan for a report the site owner can give to management or a client. At most 200 words: overall picture, the three most important actions, and one sentence noting that automated checks do not cover everything.' ),
			'user'       => implode( "\n\n", array( self::site_context(), self::scores(), self::findings_list( 25 ) ) ),
			'max_tokens' => 1500,
		);
	}

	/**
	 * Translate a text (report or draft).
	 *
	 * @param array $args { text, language }.
	 * @return array|WP_Error
	 */
	private static function translate( array $args ) {
		$text     = isset( $args['text'] ) ? (string) $args['text'] : '';
		$language = isset( $args['language'] ) ? sanitize_text_field( (string) $args['language'] ) : '';
		if ( '' === trim( $text ) || '' === $language ) {
			return new WP_Error( 'erdo_craguard_ai_translate', __( 'Text and target language are required.', 'erdo-cra-compliance' ) );
		}
		if ( mb_strlen( $text ) > 20000 ) {
			return new WP_Error( 'erdo_craguard_ai_translate', __( 'The text is too long to translate in one request (20,000 characters at most).', 'erdo-cra-compliance' ) );
		}

		return array(
			'system'     => sprintf( 'Translate the text the user sends into %s. Keep the meaning, structure, line breaks, list markers, placeholders in square brackets and legal references (article numbers, regulation names) exactly. Output only the translation.', $language ),
			'user'       => $text,
			'max_tokens' => 8000,
		);
	}

	/**
	 * Draft a document.
	 *
	 * @param array $args { type, …type-specific fields }.
	 * @return array|WP_Error
	 */
	private static function draft( array $args ) {
		$type = isset( $args['type'] ) ? sanitize_key( $args['type'] ) : '';
		if ( ! in_array( $type, self::DRAFT_TYPES, true ) ) {
			return new WP_Error( 'erdo_craguard_ai_draft', __( 'Unknown document type.', 'erdo-cra-compliance' ) );
		}

		$placeholders = 'Use placeholders in square brackets for anything you do not know, such as [COMPANY NAME], [ADDRESS], [CONTACT EMAIL], [DATE]. Mark statements the owner must verify with [VERIFY].';

		switch ( $type ) {
			case 'privacy_services':
				$services = self::detected_services();
				if ( empty( $services ) ) {
					return new WP_Error( 'erdo_craguard_ai_draft', __( 'No third-party services were detected on the site, so there is nothing to describe.', 'erdo-cra-compliance' ) );
				}
				$task = 'Task: draft privacy-policy sections (GDPR Art. 13) for each third-party service the site loads. For each: who provides it (the provider\'s legal entity serving EU users, if well known), purpose, categories of data (e.g. IP address, device data, cookies), legal basis (consent under Art. 6(1)(a) GDPR and Art. 5(3) of the ePrivacy Directive where the service needs consent; otherwise the appropriate basis), transfers outside the EU and the safeguard (e.g. EU-US Data Privacy Framework) where applicable, how long data is kept if publicly documented, and where to find the provider\'s privacy policy. ' . $placeholders;
				$user = self::site_context() . "\n\nServices detected on the site (category in brackets):\n" . implode( "\n", $services );
				break;

			case 'accessibility_statement':
				$task = 'Task: draft an accessibility statement for this website, as expected under the European Accessibility Act (Art. 13 and Annex V) and following the structure of the EU model accessibility statement: commitment, compliance status with EN 301 549 / WCAG 2.1 AA (say "partially compliant" if issues are listed), known non-accessible content (based only on the findings listed), how the statement was prepared (automated basic checks by this plugin plus [manual review details]), feedback and contact ([CONTACT EMAIL]), and the enforcement procedure ([NATIONAL MARKET SURVEILLANCE AUTHORITY]). ' . $placeholders;
				$user = self::site_context() . "\n\n" . self::findings_list( 30, array( 'eaa' ) );
				break;

			case 'ai_transparency':
				$ai   = Erdo_CRAGuard_Ai_Catalog::detect();
				$task = 'Task: draft the AI transparency texts this site needs under AI Act Art. 50: (1) if a chatbot is used, a short message shown at the start of every chat telling people they are talking to an AI, plus a sentence for the privacy policy; (2) if AI-generated content is published, a labelling policy explaining how AI-generated or manipulated images, audio and video are marked, and when AI-written texts are labelled or editorially reviewed. Keep each text short and friendly. ' . $placeholders;
				$user = self::site_context() . "\n\nAI chatbot plugins detected: " . ( empty( $ai['chatbot'] ) ? 'none' : implode( ', ', $ai['chatbot'] ) ) . "\nAI content plugins detected: " . ( empty( $ai['content'] ) ? 'none' : implode( ', ', $ai['content'] ) );
				break;

			case 'vdp':
				$products = array_map( array( __CLASS__, 'product_name' ), (array) get_option( Erdo_CRAGuard_Admin_Setup::PRODUCTS_OPTION, array() ) );
				$task     = 'Task: draft a coordinated vulnerability disclosure policy for a software maker, as required by CRA Annex I Part II (5)-(6): scope (the products listed), how to report ([SECURITY CONTACT EMAIL] and /.well-known/security.txt), what information to include, response times (acknowledge within [X] days), how reporters are kept informed and credited, a good-faith safe-harbour statement, and that actively exploited vulnerabilities are reported to ENISA and the national CSIRT under CRA Art. 14. ' . $placeholders;
				$user     = self::site_context() . "\n\nProducts: " . ( empty( $products ) ? '[PRODUCT NAMES]' : implode( ', ', array_filter( $products ) ) );
				break;

			default: // Incident_early_warning.
				$description = isset( $args['description'] ) ? mb_substr( wp_strip_all_tags( (string) $args['description'] ), 0, 3000 ) : '';
				if ( '' === trim( $description ) ) {
					return new WP_Error( 'erdo_craguard_ai_draft', __( 'Describe the vulnerability or incident first.', 'erdo-cra-compliance' ) );
				}
				$kind = isset( $args['kind'] ) && 'incident' === $args['kind'] ? 'severe incident having an impact on the security of the product' : 'actively exploited vulnerability';
				$task = 'Task: draft the early-warning notification a manufacturer must submit within 24 hours under CRA Art. 14 through ENISA\'s Single Reporting Platform, for an ' . $kind . '. Use clear headings for: product concerned and versions, what is known so far, whether it is suspected to be caused by unlawful or malicious acts (incidents only), Member States where the product is made available (if known), measures taken so far, and measures users can take. Then list what the 72-hour notification and the final report will have to add. ' . $placeholders;
				$user = self::site_context() . "\n\nProduct: " . ( isset( $args['product'] ) ? sanitize_text_field( (string) $args['product'] ) : '[PRODUCT]' ) . "\nMember States: " . ( isset( $args['member_states'] ) ? sanitize_text_field( (string) $args['member_states'] ) : '[MEMBER STATES]' ) . "\nWhat the owner knows:\n" . $description;
		}

		return array(
			'system'     => self::system( $task . ' Start with the heading of the document. This is a draft the owner will review; do not add a disclaimer, the plugin shows one.' ),
			'user'       => $user,
			'max_tokens' => 6000,
		);
	}

	/**
	 * "Label [category]" lines for services detected on the sampled pages.
	 *
	 * @return string[]
	 */
	private static function detected_services() {
		$lines = array();
		foreach ( Erdo_CRAGuard_Service_Catalog::detect_on_pages( Erdo_CRAGuard_Page_Sampler::get_scanned() ) as $service ) {
			$lines[] = '- ' . $service['label'] . ' [' . $service['category'] . ']';
		}
		return $lines;
	}

	/**
	 * Display name of a "plugin:slug" / "theme:slug" product.
	 *
	 * @param string $product Product id.
	 * @return string
	 */
	private static function product_name( $product ) {
		list( $type, $slug ) = array_pad( explode( ':', (string) $product, 2 ), 2, '' );
		$list                = 'theme' === $type ? Erdo_CRAGuard_Environment::get_installed_themes() : Erdo_CRAGuard_Environment::get_installed_plugins();
		foreach ( $list as $item ) {
			if ( $item['slug'] === $slug ) {
				return $item['name'];
			}
		}
		return $slug;
	}
}
