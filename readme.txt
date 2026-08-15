=== Erdo CRA Compliance ===
Contributors: erdincbulat
Tags: cra, gdpr, nis2, compliance, security
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

EU Cyber Resilience Act, GDPR, and NIS2 compliance dashboard for WordPress. Scan plugins, generate SBOM, VDP, and PDF compliance reports.

== Description ==

**Erdo CRA Compliance** helps WordPress site owners and plugin developers prepare for EU regulatory deadlines — the CRA Vulnerability Disclosure Policy obligation (September 11, 2026) and full CRA compliance (December 11, 2027).

= What it does =

* **Plugin Risk Scanner** — Scans all active plugins against CRA readiness criteria: last updated, WordPress version lag, PHP requirements, support health, and closed/removed plugin detection.
* **GDPR Scanner** — Detects third-party scripts, external resource connections, and data-handling risk signals on your site.
* **NIS2 Scanner** — Checks site-level security posture against NIS2 Article 21 requirements: HTTPS, MFA, backups, WAF, activity logging, and auto-updates.
* **Compliance Dashboard** — Visual score ring, per-framework risk counts, and actionable guidance in one screen.
* **PDF Compliance Report** — Download a formatted PDF report covering all scan results, executive summary, and prioritised recommendations.
* **VDP Generator** — Generate a ready-to-publish Vulnerability Disclosure Policy document pre-filled with your site details.
* **SBOM Generator** — Create a CycloneDX 1.4 JSON Software Bill of Materials covering WordPress core, active plugins, and active theme.
* **security.txt** — Automatically serve an RFC 9116-compliant `/.well-known/security.txt` on your site.
* **Conformity Declaration Template** — A structured self-assessment checklist covering CRA Articles 10/11/14, GDPR Articles 25/32/30, and NIS2 Articles 21/23.

= CRA Deadlines =

* **September 11, 2026** — Vulnerability Disclosure Policy (VDP) obligation begins. This plugin generates and serves your VDP automatically.
* **December 11, 2027** — Full CRA compliance + CE marking required. Penalties up to 15M EUR or 2.5% of global turnover.

= External Services =

This plugin makes HTTP requests to the **WordPress.org Plugins API** (`api.wordpress.org/plugins/info/`) to retrieve metadata for installed plugins (last updated, tested WordPress version, PHP requirements, active installs). This request is made only during a manual or scheduled scan. No user data is sent — only plugin slugs are included in the request. See the [WordPress.org privacy policy](https://wordpress.org/about/privacy/).

Responses are cached for 12 hours per plugin using WordPress transients to minimise API requests.

= Privacy =

This plugin does not collect, store, or transmit any personal data to external services beyond the WordPress.org API requests described above.

== Installation ==

1. Upload the `erdo-cra-compliance` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **CRA Compliance** in the WordPress admin sidebar.
4. Click **Run Scan** to perform your first compliance scan.

== Frequently Asked Questions ==

= Does this plugin guarantee EU compliance? =

No. This plugin provides automated analysis and document templates to help you assess and document your compliance posture. All assessments and generated documents should be reviewed by a qualified legal or compliance professional before regulatory use.

= What is the EU Cyber Resilience Act? =

The CRA is an EU regulation requiring manufacturers of "products with digital elements" (including software) to meet cybersecurity requirements throughout the product lifecycle — including vulnerability disclosure, security updates, and SBOM documentation.

= Does the plugin work with multisite? =

The plugin is designed for single-site installations. Multisite support is not included in this version.

= What does the compliance score mean? =

The score (0–100) is calculated as: 100 minus 10 points per HIGH risk finding and 5 points per MEDIUM risk finding, floored at 0. It is an indicative benchmark, not a regulatory certification.

= Why is a plugin showing HIGH risk? =

Common reasons: not updated for over 2 years, tested on a WordPress version 2+ major releases behind current, requires an end-of-life PHP version, or has been removed from WordPress.org.

= How are third-party scripts detected for GDPR? =

The plugin captures enqueued script sources on frontend page loads and stores them temporarily. This allows the GDPR scanner to identify external domains even when running in the admin context.

== Screenshots ==

1. Main compliance dashboard with score ring and per-framework risk cards.
2. Scan results table with filter tabs for CRA, GDPR, and NIS2 findings.
3. Developer Tools — VDP, SBOM, security.txt, and Conformity Declaration generators.
4. PDF compliance report download.

== Changelog ==

= 1.0.0 =
* Initial release.
* CRA plugin scanner with risk scoring (last updated, WP lag, PHP requirements, support health, closed plugin detection).
* GDPR third-party script scanner with frontend capture via wp_footer hook.
* NIS2 Article 21 scanner (HTTPS, MFA, backup, WAF, activity log, auto-updates).
* Compliance dashboard with animated SVG score ring.
* PDF report generation (FPDF, 5-section report).
* VDP policy generator.
* CycloneDX 1.4 SBOM generator.
* RFC 9116 security.txt (auto-served at /.well-known/security.txt).
* Conformity Declaration template.
* REST API endpoint: GET /wp-json/erdo-craguard/v1/sbom.
* Daily and weekly wp_cron scan schedules.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade steps required.
