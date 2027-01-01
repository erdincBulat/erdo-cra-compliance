=== Erdo EU Compliance – CRA, GDPR, NIS2, Accessibility (EAA) & AI Act Scanner for WordPress ===
Contributors: erdincbulat
Tags: gdpr, accessibility, nis2, eu compliance, cyber resilience act
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which EU rules apply to your site, what is missing and how to fix it: security, GDPR, accessibility, consumer law, AI Act, NIS2, CRA.

== Description ==

Answer a few questions, press **Scan now**, and see which EU rules apply to your site, where you stand, and the three things to fix first. Every finding says what was found, why it matters with the legal article, and how to fix it.

The scan reads your site the way a visitor sees it. It changes nothing and adds nothing to your public pages.

= What it checks =

* **Security** – known vulnerabilities in all plugins and themes (no API key needed), outdated or abandoned plugins, PHP support, two-factor login, security headers, exposed files such as `debug.log` or `.env`, XML-RPC, user name leaks.
* **GDPR and cookies** – trackers, embeds and fonts that load before consent, cookies set before consent, privacy policy, forms without a privacy notice, overdue data requests.
* **Accessibility (European Accessibility Act)** – basic automated checks: page language, titles, alt texts, link and field names, headings, zoom, accessibility statement. It does not replace a manual audit.
* **Consumer law for shops** – the online withdrawal function (since 19 June 2026), the EU legal guarantee notice (since 27 September 2026), manufacturer details on product pages (GPSR), legal pages, prices with VAT.
* **AI Act** – disclosure of chatbots and AI-generated content (Article 50).
* **NIS2** – for medium-sized and large organisations in the listed sectors.
* **Cyber Resilience Act (CRA)** – for makers of plugins, themes and apps: vulnerable dependencies in your own products, security.txt, disclosure policy, reporting duties, support period.

Rules that do not apply to you are shown as such, with the reason. What could not be checked is listed as "could not be checked" and never counted as passed.

= What you get =

* An overview with your next three steps, a score per set of rules, and the EU dates that concern you.
* A findings list with filters, search, CSV export and dismissal with a recorded reason.
* A PDF report with your own name, logo and colour, for clients or management.
* Templates: software bill of materials (CycloneDX), security.txt, vulnerability disclosure policy, EU declaration of conformity (CRA Annex V).
* An incident tracker with the 24-hour, 72-hour and final report deadlines of the CRA and NIS2.
* E-mail when a scan finds something new that is critical or high.
* WP-CLI (`wp erdo-craguard scan`), REST API and the WordPress Abilities API for AI agents.

= Optional AI assistant =

Off by default. With your own account at a provider you choose, it explains findings, answers questions about your results and drafts missing texts. You see exactly what will be sent before it is sent. E-mail addresses, IP addresses, phone numbers, user names and your domain are removed first. Page content is never sent.

= Not legal advice =

This plugin is a work aid. It does not give legal advice, does not certify anything and cannot guarantee compliance.

= External services =

**WordPress.org** – During a scan, the slugs of installed plugins are sent to `api.wordpress.org` to see whether they are still maintained. Cached for 12 hours. [Privacy policy](https://wordpress.org/about/privacy/)

**WPVulnerability** – During a scan, the slugs of installed plugins and themes and your WordPress version are sent to `www.wpvulnerability.net` to look up known vulnerabilities. No site address, no personal data. Cached for 12 hours. On by default; switch it off in the settings. [About](https://www.wpvulnerability.com/) · [Privacy policy](https://www.wpvulnerability.com/privacy/)

**Patchstack (optional)** – Only if you enter your own API key. The key and the slugs and versions of installed plugins and themes are sent to `patchstack.com` during a scan. [Terms](https://patchstack.com/terms-and-conditions/) · [Privacy policy](https://patchstack.com/privacy-policy/)

**OSV.dev (software makers only)** – Only if you say that you distribute software and select your own plugins or themes in the setup. The names and versions of the open-source packages bundled in them are sent to `api.osv.dev`, a service of Google. [About](https://google.github.io/osv.dev/) · [Terms](https://policies.google.com/terms) · [Privacy policy](https://policies.google.com/privacy)

**AI providers (optional)** – Only if you switch on the AI assistant, choose a provider, confirm what is sent, and press Send. Sent are the text of the finding or your question, your setup answers, scores, finding titles and the names of detected services, after personal data has been removed.

* The provider set up in WordPress under Settings → Connectors (WordPress 7.0 and later): see that provider's terms.
* Anthropic, `api.anthropic.com`: [Terms](https://www.anthropic.com/legal/commercial-terms) · [Privacy policy](https://www.anthropic.com/legal/privacy)
* OpenAI, `api.openai.com`: [Terms](https://openai.com/policies/services-agreement/) · [Privacy policy](https://openai.com/policies/row-privacy-policy/)
* Google Gemini, `generativelanguage.googleapis.com`: [Terms](https://ai.google.dev/gemini-api/terms) · [Privacy policy](https://policies.google.com/privacy)
* Any OpenAI-compatible address you enter yourself: see that service's terms.

Your site also requests a few of its own public pages and addresses during a scan. Lists of tracking services in the plugin are only used to recognise them on your pages; the plugin never contacts them.

== Installation ==

1. Install and activate the plugin.
2. Open **EU Compliance → Setup** and answer the questions. It takes about a minute.
3. Go to **Overview** and press **Scan now**.

== Frequently Asked Questions ==

= Does the Cyber Resilience Act apply to my website? =

Usually not. The CRA binds makers of software and connected products. If you sell or distribute plugins, themes or apps, it does; say so in the setup and the CRA checks are switched on.

= Does this plugin make my site compliant? =

No plugin can. It shows what an automated scan can see, explains it and helps you work through it. Questions of interpretation belong to a lawyer.

= Does it replace my cookie banner or security plugin? =

No. It checks whether they are there and do their job, for example whether trackers really wait for consent.

= How is the score calculated? =

Each set of rules starts at 100. An open finding takes off 40 points if critical, 20 if high, 10 if medium and 4 if low, with limits for medium and low findings. **Findings → All checks and score** lists every deduction.

= I need a withdrawal button for WooCommerce. Does the plugin add one? =

It checks whether visitors can find one. WooCommerce 11.1 and later has a withdrawal form of its own that is switched off by default; the finding tells you which step is missing.

= Does it slow down my site? =

No. It loads nothing on your public pages. Scans run in the background in short steps.

= A finding is wrong or does not concern me. What now? =

Open it and dismiss it with a reason. It stays dismissed in later scans, and the reason stays on record. If it becomes more serious later, it is opened again.

= Does it work on multisite? =

It works per site. There is no network-wide view.

== Screenshots ==

1. Overview: what to fix first, your rules and your dates.
2. Findings with filters.
3. A finding: what was found, how to fix it, why it matters.
4. Every check and how the score comes about.
5. Documents: PDF report and templates.
6. Incident deadlines.

== Changelog ==

= 2.0.0 =
* New: setup questions decide which EU rules apply to your site.
* New: checks for accessibility (EAA), consumer law, AI Act and software makers (CRA); far more security and GDPR checks.
* New: vulnerability lookup without an API key, for all plugins and themes.
* New: overview, findings list with details and dismissal, CSV export, incident deadlines.
* New: PDF report with your own name, logo and colour.
* New: optional AI assistant with your own provider, off by default.
* Changed: scans run in the background in short steps and also finish without WP-Cron.
* Changed: new score; the old one is not comparable and its history was removed.
* Fixed: failed vulnerability lookups were shown as "no vulnerabilities".
* Fixed: e-mail notifications were never sent.
* Fixed: abilities for AI agents were never registered.
* Fixed: wrong CRA dates and articles in the dashboard and templates.
* Fixed: the API key is now stored encrypted.
* Fixed: PDF reports that version 1 left in the public uploads folder are deleted.
* Removed: a database write on public page views.

= 1.0.1 =
* Fixed: PDF report downloads could fail with a "Security check failed" error due to a case-sensitivity mismatch in the download token.
* Added: Compliance score trend chart on the dashboard, plotted once at least two scans have run.
* Added: WP-CLI support — `wp erdo-craguard scan` and `wp erdo-craguard status`.
* Added: WordPress Abilities API integration (WP 6.9+) exposing compliance status, scan trigger, and SBOM retrieval to AI agents/MCP adapters.
* Changed: Tested up to WordPress 7.1.

= 1.0.0 =
* Initial release.
* CRA plugin scanner with risk scoring (last updated, WP lag, PHP requirements, support health, closed plugin detection).
* GDPR third-party script scanner with frontend capture via wp_footer hook.
* NIS2 Article 21 scanner (HTTPS, MFA, backup, WAF, activity log, auto-updates).
* Compliance dashboard with animated SVG score ring.
* PDF report generation (FPDF, 5-section report).
* VDP policy generator.
* CycloneDX 1.5 SBOM generator.
* RFC 9116 security.txt (auto-served at /.well-known/security.txt).
* Conformity Declaration template.
* REST API endpoint: GET /wp-json/erdo-craguard/v1/sbom.
* Daily and weekly wp_cron scan schedules.

== Upgrade Notice ==

= 2.0.0 =
Large update: more rules, clearer results and important corrections. Your settings are kept. Please answer the new setup questions, then scan again.
