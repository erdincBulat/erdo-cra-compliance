# Changelog — Erdo CRA Compliance

All notable changes are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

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
