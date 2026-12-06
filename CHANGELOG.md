# Changelog — Erdo CRA Compliance

All notable changes are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [Unreleased] — 2.0.0 "Erdo EU Compliance" (in development on the `v2` branch)

Repositioned from a CRA-only panel to an EU compliance auditor. Ships as one
release; stages 1–4 of 5 are done (see `plan-v2.md`). The v1 admin screens
still run on the v1 scanners until the v2 interface (stage 5) replaces them.

### Added
- Check engine: one class per check (`modules/checks/`), registry with an
  `erdo_craguard_check_classes` filter, findings table with open / resolved /
  dismissed tracking, "not checked" instead of false passes, transparent
  per-framework scores that list every deduction
- Setup wizard (Setup screen, `wp erdo-craguard profile`) that decides which
  rules apply: security, GDPR, EAA, consumer law, AI Act, NIS2, CRA
- Security: keyless WPVulnerability lookups (Patchstack first if a key is
  set), WordPress core / plugin / theme updates, PHP support, hardening,
  admin accounts, and checks over HTTP — security headers, HTTPS redirect,
  exposed files (`.env`, `.git`, config backups, `debug.log`, listings),
  XML-RPC, user enumeration
- GDPR: services loaded before consent (also with a consent tool active),
  cookies before consent, privacy policy link and service disclosure,
  overdue data subject requests, forms without a privacy notice
- Accessibility (EAA, basic automated checks): language, title, zoom,
  autoplay, alt text, link/button/field names, headings, accessibility
  statement, overlay widgets
- Consumer law: withdrawal function (Directive 2023/2673), legal pages,
  stale EU ODR links, VAT-inclusive prices
- AI Act Art. 50, NIS2 and CRA measures as self-declarations; CRA
  `security.txt` check and OSV.dev scan of dependencies shipped in your own
  plugins/themes
- Optional AI assistant with your own provider (WordPress AI Client,
  Anthropic, OpenAI, OpenAI-compatible, Gemini): explain findings, Q&A,
  document drafts, executive summary, translation — off by default, with
  consent, redaction of personal data, preview, daily limit and cache
- Background scan queue, e-mail notifications for new critical/high
  findings, extension hooks for add-ons, WP-CLI `check`, `findings`,
  `dismiss`, `score`, `profile`, `ai`, REST `erdo-craguard/v1/ai/*`
- Translatable strings (text domain `erdo-cra-compliance`)

### Fixed
- Patchstack integration used a non-existent endpoint and header and treated
  failures as "no vulnerabilities"
- Closed WordPress.org plugins were never detected (the API answers 404 with
  a body)
- The auto-update check reported "enabled" when nothing auto-updated
- Wrong plugin slugs meant several security, 2FA, backup and activity-log
  plugins were never recognised; 2FA now checks that administrators enrolled
- CRA dates and duties were partly wrong ("VDP mandatory from September
  2026", "monthly updates", final report "14 days after discovery"); all
  dates now come from one calendar verified against EUR-Lex
- The e-mail notification setting never sent anything
- Uninstall left several options and transients behind

### Security
- API keys are encrypted with libsodium (previously base64); existing keys
  are migrated automatically

### Changed
- The v1 "active frameworks" setting no longer decides what is checked; the
  setup wizard does. CRA duties are presented as software-maker duties, not
  website-owner duties.

---

## [1.0.1] — 2026-08-27

### Fixed
- PDF report downloads could fail with a "Security check failed" error: the
  download token from `wp_generate_password()` could contain uppercase
  letters, but `handle_serve_pdf()` ran it through `sanitize_key()` (which
  lowercases) before verifying the nonce, so the two rarely matched. The
  token is now lowercased at generation time.

### Added
- Compliance score trend chart on the dashboard — each scan now records a
  score snapshot (`Erdo_CRAGuard_Score_History`), plotted as a line chart
  once at least two scans have run
- WP-CLI support: `wp erdo-craguard scan [--frameworks=cra,gdpr,nis2]` and
  `wp erdo-craguard status`
- WordPress Abilities API integration (WP 6.9+, no-op on older core):
  `erdo-cra-compliance/get-compliance-status`, `erdo-cra-compliance/run-scan`,
  and `erdo-cra-compliance/get-sbom`, so AI agents and MCP adapters can read
  compliance status, trigger a scan, and fetch the SBOM through a
  standardised, permission-checked interface

### Changed
- Scan orchestration (CRA/GDPR/NIS2 scanner invocation) consolidated into
  `Erdo_CRAGuard_Scan_Runner`, shared by the AJAX handler, wp_cron, and the
  new WP-CLI command instead of being duplicated in each
- Tested up to WordPress 7.1

---

## [1.0.0] — 2026-06-14

### Added
- Initial release, published on WordPress.org
- CRA plugin scanner with risk scoring (last updated, WP version lag, PHP requirements, support resolution rate, closed/removed plugin detection)
- GDPR third-party script scanner with frontend capture via `wp_footer` hook
- NIS2 Article 21 scanner (HTTPS, MFA, backups, WAF, activity log, auto-updates)
- Compliance dashboard with animated SVG score ring and color-coded risk badges
- PDF compliance report generation (FPDF, 5-section report)
- VDP policy generator
- CycloneDX 1.5 SBOM generator
- RFC 9116 `security.txt` (auto-served at `/.well-known/security.txt`)
- Conformity Declaration template
- Patchstack Threat Intelligence API integration (optional, opt-in)
- REST API: `/wp-json/erdo-craguard/v1/` (`scan-results`, `sbom`, `status`)
- Daily and weekly `wp_cron` scan schedules
