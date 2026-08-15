# Erdo CRA Compliance

EU Cyber Resilience Act (CRA), GDPR, and NIS2 compliance dashboard for WordPress. Scans installed plugins and themes, scores site-level risk, and generates the documentation required for upcoming EU regulatory deadlines.

## What it does

- **Plugin Risk Scanner** — checks active plugins against CRA readiness criteria: last updated, WordPress version lag, PHP requirements, support health, and closed/removed plugin detection.
- **GDPR Scanner** — detects third-party scripts, external resource connections, and data-handling risk signals.
- **NIS2 Scanner** — checks site-level security posture against NIS2 Article 21 requirements: HTTPS, MFA, backups, WAF, activity logging, and auto-updates.
- **Compliance Dashboard** — score ring, per-framework risk counts, and actionable guidance.
- **PDF Compliance Report** — formatted report with executive summary and recommendations.
- **VDP Generator** — ready-to-publish Vulnerability Disclosure Policy pre-filled with site details.
- **SBOM Generator** — CycloneDX 1.4 JSON Software Bill of Materials for WordPress core, active plugins, and active theme.
- **security.txt** — serves an RFC 9116-compliant `/.well-known/security.txt`.
- **Conformity Declaration Template** — self-assessment checklist covering CRA Articles 10/11/14, GDPR Articles 25/32/30, and NIS2 Articles 21/23.

## CRA deadlines

- **September 11, 2026** — Vulnerability Disclosure Policy (VDP) obligation begins.
- **December 11, 2027** — Full CRA compliance and CE marking required. Penalties up to €15M or 2.5% of global turnover.

## Requirements

- WordPress 6.5+
- PHP 7.4+

## Installation

1. Upload the `erdo-cra-compliance` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **CRA Compliance** in the WordPress admin sidebar.
4. Click **Run Scan** to perform your first compliance scan.

## Development

```bash
composer install
composer lint      # phpcs
composer lint-fix  # phpcbf
```

## External services

The plugin queries the **WordPress.org Plugins API** (`api.wordpress.org/plugins/info/`) during scans to retrieve plugin metadata (last updated, tested WP version, PHP requirements). Only plugin slugs are sent — no user data. Responses are cached for 12 hours via WordPress transients. See [WordPress.org's privacy policy](https://wordpress.org/about/privacy/).

## Disclaimer

This plugin provides automated analysis and document templates to help assess and document compliance posture. It does not guarantee regulatory compliance. All assessments and generated documents should be reviewed by a qualified legal or compliance professional before regulatory use.

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
