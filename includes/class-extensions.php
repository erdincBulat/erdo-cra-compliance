<?php
/**
 * Extension points for add-ons (including a future Pro add-on).
 *
 * @package Erdo_CRAGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Erdo_CRAGuard_Extensions
 *
 * The free plugin stays fully functional on its own (WordPress.org rule:
 * no locked or trial features). Add-ons extend it through hooks only:
 *
 *   Filters
 *     erdo_craguard_has_feature             (bool, string $feature) — see has_feature()
 *     erdo_craguard_check_classes           add compliance checks
 *     erdo_craguard_frameworks              add frameworks
 *     erdo_craguard_regulatory_milestones   add dates to the calendar
 *     erdo_craguard_third_party_services    extend the GDPR service catalogue
 *     erdo_craguard_vuln_sources            add or reorder vulnerability databases
 *     erdo_craguard_exposed_file_probes     add sensitive paths to probe
 *     erdo_craguard_framework_applicability change which frameworks apply and why
 *     erdo_craguard_ai_catalog              extend the AI plugin catalogue
 *     erdo_craguard_ai_provider             use another AI provider class
 *     erdo_craguard_ai_timeout              timeout of AI requests in seconds
 *     erdo_craguard_ai_redact_names         names removed from AI requests
 *     erdo_craguard_attestation_definitions add self-declared measures
 *     erdo_craguard_sampled_pages           change the pages content checks look at
 *     erdo_craguard_necessary_cookie_prefixes  cookies treated as strictly necessary
 *     erdo_craguard_loopback_timeout        timeout of the site's requests to itself
 *     erdo_craguard_notification_findings   change or suppress notification emails
 *     erdo_craguard_sanitize_settings       keep add-on settings on save
 *     erdo_craguard_admin_page_hooks        load admin assets on add-on pages
 *   Actions
 *     erdo_craguard_admin_menu              add submenu pages
 *     erdo_craguard_settings_sections       add settings sections/fields
 *     erdo_craguard_checks_completed        after every engine run (any subset)
 *     erdo_craguard_scan_completed          once per finished full scan
 *     erdo_craguard_ai_generated            after an AI feature produced a result
 */
class Erdo_CRAGuard_Extensions {

	/**
	 * Whether an add-on provides a feature, e.g. 'white_label_reports' or
	 * 'multisite_dashboard'. The free plugin provides none of these itself;
	 * it only asks, so add-ons can switch their own UI on.
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public static function has_feature( $feature ) {
		/**
		 * Filter whether an optional feature is available.
		 *
		 * @param bool   $available Default false.
		 * @param string $feature   Feature key.
		 */
		return (bool) apply_filters( 'erdo_craguard_has_feature', false, (string) $feature );
	}
}
