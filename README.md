<p align="center">
  <img src="https://ps.w.org/erdo-cra-compliance/assets/banner-1544x500.png" alt="Erdo EU Compliance" width="100%">
</p>

<h1 align="center">Erdo EU Compliance</h1>

<p align="center">
  See which EU rules apply to your WordPress site, what is missing and how to fix it: security, GDPR, accessibility (EAA), consumer law, AI Act, NIS2 and CRA.
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/erdo-cra-compliance/"><img src="https://img.shields.io/wordpress/plugin/v/erdo-cra-compliance.svg" alt="WordPress Plugin Version"></a>
  <a href="https://wordpress.org/plugins/erdo-cra-compliance/"><img src="https://img.shields.io/wordpress/plugin/dt/erdo-cra-compliance.svg" alt="WordPress Plugin Downloads"></a>
  <a href="https://wordpress.org/plugins/erdo-cra-compliance/"><img src="https://img.shields.io/wordpress/plugin/rating/erdo-cra-compliance.svg" alt="WordPress Plugin Rating"></a>
  <img src="https://img.shields.io/wordpress/v/erdo-cra-compliance.svg" alt="Tested up to WordPress version">
  <img src="https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg" alt="Requires PHP 7.4+">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPLv2%2B-blue.svg" alt="License: GPLv2+"></a>
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/erdo-cra-compliance/">WordPress.org Listing</a> ·
  <a href="https://wordpress.org/plugins/erdo-cra-compliance/#developers">Changelog</a> ·
  <a href="#installation">Installation</a> ·
  <a href="https://github.com/erdincBulat/erdo-cra-compliance/issues">Report a Bug</a>
</p>

---

Answer a few questions, press **Scan now**, and see which EU rules apply to your site, where you stand, and the three things to fix first. Every finding says what was found, why it matters with the legal article, and how to fix it. The scan changes nothing and adds nothing to your public pages.

## Features

- **Applicability first** – setup questions decide which of seven rule sets apply; the others are shown as "does not apply", with the reason.
- **37 checks** – known vulnerabilities without an API key, security headers, exposed files, two-factor login, trackers and cookies before consent, accessibility basics, withdrawal function, EU guarantee notice, product safety details, AI disclosure, and the duties of software makers under the CRA.
- **Honest results** – what could not be checked is listed as such and never counted as passed. Every point of the score is explained.
- **Findings** – filters, details, CSV export, dismissal with a recorded reason, e-mail for new critical and high findings.
- **Documents** – white-label PDF report, CycloneDX SBOM, security.txt, disclosure policy, EU declaration of conformity (CRA Annex V).
- **Incident deadlines** – 24 hours, 72 hours and final report under CRA Art. 14 and NIS2 Art. 23.
- **Optional AI assistant** – off by default, with your own provider, a preview of what is sent, and personal data removed.
- **For developers** – WP-CLI, REST API, WordPress Abilities API, filters to add checks (`includes/class-extensions.php`).

It is a work aid, not legal advice.

## Installation

1. Upload the `erdo-cra-compliance` folder to `/wp-content/plugins/`, or install directly from **Plugins → Add New** by searching "Erdo EU Compliance"
2. Activate the plugin through the **Plugins** screen
3. Open **EU Compliance → Setup** and answer the questions
4. Go to **Overview** and press **Scan now**

Full FAQ and changelog are on the [WordPress.org plugin page](https://wordpress.org/plugins/erdo-cra-compliance/).

## Try it instantly (no install)

[![Try it in WordPress Playground](https://img.shields.io/badge/WordPress%20Playground-Try%20it%20live-3858e9.svg)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/erdincBulat/erdo-cra-compliance/master/.wordpress-org/blueprint.json)

Runs entirely in your browser, no server or account needed.

## Development

```bash
composer install
composer lint      # phpcs
composer lint-fix  # phpcbf
php tests/install-wp.php  # once: throwaway WordPress for the tests
composer test
```

## External services

WordPress.org and WPVulnerability during scans (plugin and theme slugs only), and, only if you set them up, Patchstack, OSV.dev and an AI provider of your choice. What is sent, when and under which terms is listed in [readme.txt](readme.txt) under "External services".

## Contributing

Issues and pull requests are welcome — see [CONTRIBUTING.md](.github/CONTRIBUTING.md). This repository mirrors the plugin shipped on WordPress.org; releases are cut from the `Stable tag` in `readme.txt`.

## Security

If you find a security issue, please open an issue or contact the author directly rather than disclosing it publicly — see [SECURITY.md](SECURITY.md).

## Disclaimer

This plugin provides automated analysis and document templates to help assess and document compliance posture. It does not guarantee regulatory compliance and is not legal advice. All assessments and generated documents should be reviewed by a qualified legal or compliance professional before regulatory use.

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
