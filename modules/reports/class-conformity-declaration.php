<?php
/**
 * EU Declaration of Conformity template generator.
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Conformity_Declaration
 *
 * Produces a ready-to-complete EU DoC template for CRA, GDPR, and NIS2.
 * Output is plain text intended for human review and signature.
 */
class Erdo_CRAGuard_Conformity_Declaration {

	/**
	 * Generate the declaration template.
	 *
	 * @return string Plain-text declaration template.
	 */
	public function generate() {
		global $wp_version;

		$site_name     = get_bloginfo( 'name' );
		$site_url      = get_site_url();
		$contact_email = sanitize_email( get_option( 'admin_email' ) );
		$date          = wp_date( 'F j, Y' );
		$year          = (int) wp_date( 'Y' );

		return "EU DECLARATION OF CONFORMITY\n"
			. "(Template — review with legal counsel before signing)\n"
			. "\n"
			. "═══════════════════════════════════════════════════════════════\n"
			. "\n"
			. "PRODUCT INFORMATION\n"
			. "\n"
			. "  Product name:         " . $site_name . "\n"
			. "  Product type:         WordPress-based digital product / service\n"
			. "  Website:              " . $site_url . "\n"
			. "  WordPress version:    " . $wp_version . "\n"
			. "  PHP version:          " . PHP_VERSION . "\n"
			. "  Date of declaration:  " . $date . "\n"
			. "\n"
			. "MANUFACTURER / RESPONSIBLE PARTY\n"
			. "\n"
			. "  Name:           [Your Full Name or Organisation Name]\n"
			. "  Address:        [Street Address, City, Postal Code, Country]\n"
			. "  Email:          " . $contact_email . "\n"
			. "  Website:        " . $site_url . "\n"
			. "\n"
			. "═══════════════════════════════════════════════════════════════\n"
			. "\n"
			. "DECLARATION\n"
			. "\n"
			. "We, the undersigned, declare that the product described above conforms\n"
			. "to the following EU legislation and technical standards:\n"
			. "\n"
			. "1. EU CYBER RESILIENCE ACT (CRA) — Regulation (EU) 2024/2847\n"
			. "\n"
			. "   Applicable articles:\n"
			. "   • Article 10 — Essential cybersecurity requirements (Annex I)\n"
			. "   • Article 11 — Obligations on manufacturers (reporting)\n"
			. "   • Article 14 — Vulnerability handling obligations (VDP policy)\n"
			. "\n"
			. "   Conformity status:  [ ] Fully conformant\n"
			. "                       [ ] Partially conformant — see notes below\n"
			. "                       [ ] Non-conformant — remediation in progress\n"
			. "\n"
			. "2. GENERAL DATA PROTECTION REGULATION (GDPR) — Regulation (EU) 2016/679\n"
			. "\n"
			. "   Applicable articles:\n"
			. "   • Article 25 — Data protection by design and by default\n"
			. "   • Article 32 — Security of processing\n"
			. "   • Article 30 — Records of processing activities\n"
			. "\n"
			. "   Conformity status:  [ ] Fully conformant\n"
			. "                       [ ] Partially conformant — see notes below\n"
			. "                       [ ] Non-conformant — remediation in progress\n"
			. "\n"
			. "3. NIS2 DIRECTIVE — Directive (EU) 2022/2555\n"
			. "\n"
			. "   Applicable articles:\n"
			. "   • Article 21 — Cybersecurity risk management measures\n"
			. "   • Article 23 — Reporting obligations for significant incidents\n"
			. "\n"
			. "   Conformity status:  [ ] Fully conformant\n"
			. "                       [ ] Partially conformant — see notes below\n"
			. "                       [ ] Not applicable (entity not in NIS2 scope)\n"
			. "\n"
			. "═══════════════════════════════════════════════════════════════\n"
			. "\n"
			. "TECHNICAL MEASURES IN PLACE\n"
			. "\n"
			. "  [ ] Vulnerability Disclosure Policy (VDP) published\n"
			. "  [ ] Software Bill of Materials (SBOM) available on request\n"
			. "  [ ] security.txt deployed at /.well-known/security.txt\n"
			. "  [ ] Regular automated security scanning implemented\n"
			. "  [ ] Secure software development lifecycle (SSDLC) documented\n"
			. "  [ ] Dependency update process and monitoring established\n"
			. "  [ ] Incident response plan documented and tested\n"
			. "  [ ] Data processing records maintained (GDPR Art. 30)\n"
			. "  [ ] Third-party processor agreements (DPAs) signed where required\n"
			. "\n"
			. "CONFORMITY ASSESSMENT PROCEDURE\n"
			. "\n"
			. "  This declaration is based on internal control (Module A) under\n"
			. "  Decision 768/2008/EC and CRA Annex VIII.\n"
			. "\n"
			. "  NOTE: If this product is classified as \"important\" (CRA Annex III)\n"
			. "  or \"critical\" (CRA Annex IV), a third-party Notified Body assessment\n"
			. "  is required before affixing the CE mark.\n"
			. "\n"
			. "KNOWN NON-CONFORMANCES AND REMEDIATION PLAN\n"
			. "\n"
			. "  1. [Issue description]                   Target resolution: [Date]\n"
			. "  2. [Issue description]                   Target resolution: [Date]\n"
			. "  (Delete this section if fully conformant)\n"
			. "\n"
			. "═══════════════════════════════════════════════════════════════\n"
			. "\n"
			. "SIGNATURES\n"
			. "\n"
			. "  Signatory 1\n"
			. "  Name:       _______________________________\n"
			. "  Title:      _______________________________\n"
			. "  Signature:  _______________________________\n"
			. "  Date:       " . $date . "\n"
			. "\n"
			. "  Signatory 2 (if required)\n"
			. "  Name:       _______________________________\n"
			. "  Title:      _______________________________\n"
			. "  Signature:  _______________________________\n"
			. "  Date:       " . $date . "\n"
			. "\n"
			. "─────────────────────────────────────────────────────────────────────\n"
			. "Template generated by Erdo CRA Compliance on " . $date . "\n"
			. "Review with qualified legal counsel before signing and submitting.\n"
			. "For legal compliance advice consult a qualified EU law practitioner.\n"
			. '© ' . $year . ' ' . $site_name . ' · ' . $site_url . "\n";
	}
}
