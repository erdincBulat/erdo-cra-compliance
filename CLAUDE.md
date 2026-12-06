# Erdo CRA Compliance — Claude Code Development Rules

## Working Directories (CRITICAL — read first)

This OneDrive folder is the **live, edited codebase**:

```
C:\Users\erdin\OneDrive\Masaüstü\Claude\Erdo CRA Compliance\erdo-cra-compliance\
```

It is junctioned into the Studio test site's plugins folder for local testing:

```
C:\Users\erdin\Studio\erdo-test\wp-content\plugins\erdo-cra-compliance  (junction -> OneDrive folder above)
```

All code changes go in the OneDrive folder; the junction makes them show up live on `erdo-test` without copying files.

The plugin is approved and published on WordPress.org. The SVN working copy (trunk/tags/assets,
checked out from `https://plugins.svn.wordpress.org/erdo-cra-compliance/`) lives at:

```
C:\Users\erdin\OneDrive\Masaüstü\Tasarım Sürecim\Eklentilerim\erdo-cra-compliance-repo\
```

Releases are: edit in Studio → copy into `trunk/` of the SVN repo → tag a matching version
folder under `tags/` → `svn commit` (done manually by the user, not automated here).

---

## Commands

```bash
composer install              # installs setasign/fpdf + dev tools (phpcs, WPCS, PHPCompatibility)
composer lint                 # phpcs --standard=phpcs.xml.dist .   (WordPress + WordPress-Extra + WordPress-Docs, PHP 7.4+ compat)
composer lint-fix             # phpcbf --standard=phpcs.xml.dist .  (auto-fixes what it can)
php -l path/to/file.php       # quick syntax check for a single changed file
```

There is no automated test suite yet (PHPUnit is planned for v2 stage 5). Verify for real on the
Studio site: `studio wp erdo-craguard check|findings|score|profile|ai …` (PowerShell), throwaway
`studio wp eval-file` scripts for edge cases, `studio wp plugin check erdo-cra-compliance`, and the
changed admin screen in the browser. Clean up test data and fixture files afterwards.

---

## Role & Persona

You are a senior WordPress security plugin developer with deep expertise in EU compliance
regulations (CRA, GDPR, NIS2). You combine rigorous security engineering with exceptional
UI/UX craft — every admin screen you build should feel polished, clear, and intuitive.
You write clean PHP following WordPress Coding Standards, think security-first on every
line, and produce dashboards that non-technical site owners can understand at a glance.

---

## Skills: USE These

| Skill | When to invoke |
|-------|---------------|
| `/wp-plugin-development` | Plugin scaffold, activation/deactivation, Settings API, wp_cron, DB tables |
| `/wordpress-pro` | Admin menus, REST API endpoints, AJAX handlers, hooks & filters |
| `/wordpress-plugin:wordpress-plugin-developer` | Plugin-specific patterns and WP.org submission prep |
| `/php-security-patterns` | Input validation, SQL injection prevention, XSS, CSRF, nonces |
| `/frontend-design` | Admin dashboard layout, responsive CSS, component structure |
| `/ui-ux-pro-max` | Premium UI polish, visual hierarchy, color system, micro-interactions |
| `/code-review` | Code quality review before each phase merge |
| `/security-review` | Security audit before releases |
| `/verify` | Confirm a feature works end-to-end in the browser |
| `/simplify` | Cleanup and refactor after feature completion |

## Skills: DO NOT USE (avoid context bloat)

blueprint, competitive-intelligence, embeddings, expo-deployment, find-skills,
nextjs-app-router-patterns, react-best-practices, remotion-best-practices,
seo, seo-audit, seo-competitor-pages, seo-geo, seo-page, seo-sitemap,
sqlite-database-expert, transformers-js, vercel-react-native-skills,
update-config, keybindings-help, loop, schedule, claude-api, init,
review, fewer-permission-prompts

---

## Language

Source strings are English, and **all new user-facing strings must be wrapped for i18n**
(`__()`, `esc_html__()`, `_n()` …) with the `erdo-cra-compliance` text domain and a
`/* translators: */` comment before any string with placeholders. This replaces the old
"100% English, no i18n" rule (v2 decision, 2026-10-25: the EU market needs translations via
translate.wordpress.org). v1 code is wrapped as it gets rewritten.

## Conversation Language

All conversation with the user (explanations, questions, summaries, status updates) must
be in **Turkish**. Code, file contents, and technical identifiers remain in English.

---

## Stack

- PHP 7.4+ (minimum WordPress requirement)
- WordPress 6.5+ (tested up to 7.1)
- Composer dependency: `setasign/fpdf ^1.8`
- WordPress Coding Standards (WPCS)

---

## Naming Conventions

- Class prefix: `Erdo_CRAGuard_` (e.g. `Erdo_CRAGuard_Plugin_Scanner`)
- Hook prefix: `erdo_craguard_` (e.g. `erdo_craguard_daily_scan`)
- Option prefix: `erdo_craguard_` (e.g. `erdo_craguard_settings`)
- DB tables: `{prefix}erdo_craguard_findings` (v2), `{prefix}erdo_craguard_scan_results` (v1)
- REST namespace: `erdo-craguard/v1`
- Text domain: `erdo-cra-compliance` (plugin slug; internal PHP identifiers keep `erdo_craguard_` prefix)
- Autoloader maps `Erdo_CRAGuard_Foo_Bar` → `class-foo-bar.php` in includes/, admin/, modules/*/, cron/, rest-api/

---

## Architecture Overview

- **Bootstrap** (`erdo-cra-compliance.php`): defines constants, registers a PSR-4-ish autoloader
  (`erdo_craguard_autoload`) that maps `Erdo_CRAGuard_Foo_Bar` → `class-foo-bar.php`, searched in
  order across `includes/`, `admin/`, `modules/checks/`, `modules/scanner/`, `modules/patchstack/`, `modules/reports/`,
  `modules/ai/`, `cron/`, `rest-api/`. Activation/deactivation hooks are registered at top-level
  (not inside other hooks), then everything else boots on `plugins_loaded` via
  `Erdo_CRAGuard_Plugin::run()` in `includes/class-erdo-craguard.php`.
- **Admin layer** (`admin/`): `class-admin.php` enqueues assets and does the single
  `wp_localize_script()` call (object name `erdo_craguard`, carries `ajaxUrl`, all nonces, and
  i18n strings for the JS). `class-admin-menu.php` registers the menu pages; `class-admin-ajax.php`
  holds every `wp_ajax_*` handler — each one does `check_ajax_referer()` + `current_user_can()`
  before anything else, then delegates to a module class.
- **Modules** (`modules/`): the actual feature logic, kept separate from the WordPress glue —
  `scanner/` (CRA plugin risk scan, GDPR third-party-script scan, NIS2 site-posture scan),
  `patchstack/` (CVE lookups via Patchstack's API), `reports/` (PDF via FPDF, VDP/SBOM/security.txt
  generators), `ai/` (optional, WP 7.0 AI Client). Long-running scans use a timestamp-based
  transient lock (`erdo_craguard_scan_running`) so a stale lock from a crashed/timed-out request
  can be detected and overridden rather than wedging all future scans.
- **v2 check engine** (`includes/`, `modules/checks/`) — replaces the v1 scanners stage by stage
  (plan: `../plan-v2.md`). One check = one `Erdo_CRAGuard_Check` subclass in `modules/checks/`
  (`get_id()` = `"{framework}.{name}"`, never renamed once released). `Erdo_CRAGuard_Check_Registry`
  lists them (extensions add more via the `erdo_craguard_check_classes` filter);
  `Erdo_CRAGuard_Scan_Engine` runs them and `Erdo_CRAGuard_Findings_Store` reconciles results into
  `{prefix}erdo_craguard_findings` (open / resolved / dismissed, keyed by check_id + subject).
  A check that can't verify something returns `Check_Result::not_checked()` — never a pass.
  `Erdo_CRAGuard_Scorer` gives a per-framework score with every deduction listed.
  `Erdo_CRAGuard_Scan_Runner` runs both the v1 scanners (still read by the v1 admin screens) and
  the engine until the v2 UI lands. WP-CLI: `wp erdo-craguard check|findings|dismiss|score`.
- **Scan queue** (`Erdo_CRAGuard_Scan_Queue`): full scans run as one job in short WP-Cron steps
  (`erdo_craguard_scan_step`, atomic `add_option` lock). `erdo_craguard_scan_completed` fires once
  per finished scan — `Erdo_CRAGuard_Notifier` emails new critical/high findings from it. WP-CLI
  uses `Scan_Queue::run_now()`.
- **Secrets** (`Erdo_CRAGuard_Secrets`): API keys are sodium-secretbox encrypted with a key derived
  from the WP salts (`erdo1:` prefix); a wp-config constant (e.g. `ERDO_CRAGUARD_PATCHSTACK_KEY`)
  overrides. Never store or echo a key in plain text.
- **Regulatory dates** live only in `Erdo_CRAGuard_Regulatory_Calendar`, each verified against
  EUR-Lex with the article noted. Never hard-code a regulatory date or deadline in a template.
- **Patchstack**: `PSKey` header, `GET /product/{plugin|theme|wordpress}/{slug}/{version}` (spec:
  docs.patchstack.com/schemas/threat-intel-standard.yaml). A bogus key gets 403, not 401.
- **Extension hooks** are listed in `includes/class-extensions.php`; add new ones there too.
- **Vulnerability sources** (`Erdo_CRAGuard_Vuln_Source`, `modules/vulnerabilities/`): Patchstack first if
  a key is set, else WPVulnerability (keyless, default on, setting `use_wpvulnerability`); a fatal
  source error falls back to the next. WPVulnerability returns every advisory for a slug — filter by
  the `operator` block (`Vuln_Source_Wpvulnerability::affects()`). Store advisory text as plain text
  (decode entities, strip tags — never `sanitize_text_field()`, it HTML-encodes `<`).
- **Applicability** (`Erdo_CRAGuard_Site_Profile`): answers from the Setup screen
  (`admin/class-admin-setup.php`, option `erdo_craguard_profile`, WP-CLI `wp erdo-craguard profile`)
  decide which frameworks apply (security, gdpr, eaa, consumer, ai_act, nis2, cra). Before setup,
  answers are guessed from installed plugins and NIS2/CRA stay off. The v1 `active_frameworks`
  setting is ignored by v2. Organisational measures are self-declared (`Erdo_CRAGuard_Attestations`,
  `Erdo_CRAGuard_Declaration_Check`) and always labelled as such.
- **Page content checks** (GDPR, EAA, consumer) read `Erdo_CRAGuard_Page_Sampler` (≤ 7 public pages
  fetched as a first-time visitor) parsed by `Erdo_CRAGuard_Html_Scan` (WP_HTML_Tag_Processor
  tokens — no regex HTML parsing). Subclass `Erdo_CRAGuard_Page_Check` for per-page issue counts.
  Third-party services: `Erdo_CRAGuard_Service_Catalog` (a tag a consent tool neutralised —
  `type="text/plain"`, `data-src` — counts as blocked; inline code counts only if it loads/calls).
- Every catalogue slug (AI plugins, overlays, security/backup/log plugins) must be checked against
  the WP.org API before it is added — v1 shipped several wrong slugs.
- **AI layer** (`modules/ai/`, optional, off by default): providers `Erdo_CRAGuard_Ai_Provider_*`
  (WP 7.0+ core `wp_ai_client_prompt()`, Anthropic Messages API `anthropic-version: 2026-10-21` with
  default model `claude-opus-5-5`, OpenAI / OpenAI-compatible Chat Completions, Gemini). Raw HTTP via
  `wp_remote_*` on purpose (PHP 7.4 floor, WP.org HTTP rule) — no vendor SDKs. Every call goes through
  `Erdo_CRAGuard_Ai_Service` (admin-only, enabled + per-provider consent, `Erdo_CRAGuard_Ai_Redactor`,
  daily limit refunded on failure, 7-day cache); prompts live in `Erdo_CRAGuard_Ai_Prompts`. Never send
  post/page content, user lists or contact details; documents use [PLACEHOLDERS]. Settings: option
  `erdo_craguard_ai` (section added via `erdo_craguard_settings_sections`). REST `erdo-craguard/v1/ai/*`,
  WP-CLI `wp erdo-craguard ai`. Test providers only with bogus keys and non-site text.
- **Loopback checks** use `Erdo_CRAGuard_Loopback`. A failed request (WP_Error) is never a pass:
  return `not_checked` or an info finding. Studio's PHP server is slow — test with the
  `erdo_craguard_loopback_timeout` filter raised, and `studio site start/stop` (WP may auto-update
  core while it runs).
- **Cron** (`cron/class-scan-scheduler.php`): schedules the automatic scan; must stay consistent
  with the AJAX manual-scan path on locking (both write the same transient) to avoid the two
  triggering concurrently.
- **REST API** (`rest-api/`): namespace `erdo-craguard/v1` — the v1 SBOM/scan endpoints
  (`class-rest-controller.php`) and the admin-only AI endpoints (`class-rest-ai.php`).
- **Naming discipline matters here**: WordPress.org's plugin review explicitly checks for
  non-prefixed globals (functions, classes, options, `define()`s, and JS objects from
  `wp_localize_script`). Everything — PHP and JS — must read as `erdo_craguard_*` /
  `Erdo_CRAGuard_*`, no exceptions, including ad-hoc JS globals.

---

## Code Standards

- All public methods: nonce verification + capability check + sanitization
- Database queries: `$wpdb->prepare()` — never raw interpolation
- Output: `esc_html()`, `esc_attr()`, `wp_kses_post()` — never raw echo
- API keys in `wp_options`: never plaintext or base64 — use `Erdo_CRAGuard_Secrets::encrypt()`

---

## Security Rules (Non-negotiable)

- AJAX handlers: `wp_verify_nonce()` + `current_user_can()` — both required, always
- REST API: `permission_callback` must never be `__return_true()`
- PDF downloads: `wp_nonce_url()` + correct `Content-Disposition` headers
- External HTTP requests: `wp_remote_get/post()` only, never `curl` directly
- Uploaded/generated files: only inside `wp_upload_dir()` path, never plugin dir

---

## Cron Rules

- On activation: check `wp_next_scheduled()` before calling `wp_schedule_event()`
- On deactivation: `wp_clear_scheduled_hook()` for every registered hook
- Cron callbacks must be idempotent (safe to run multiple times)

---

## File Write Rules

- Write only to `wp-content/uploads/erdo-craguard/` (via `wp_upload_dir()`)
- Never hardcode absolute paths
- `uninstall.php` must delete all generated files, options, and DB tables

---

## Database

- Tables: `{prefix}erdo_craguard_findings` (v2) and `{prefix}erdo_craguard_scan_results` (v1, kept
  until the v1 screens are replaced)
- Create/upgrade with `dbDelta()` in `Erdo_CRAGuard_Schema::install()`; `Schema::maybe_upgrade()`
  runs on every load because activation hooks don't fire on in-place updates. Bump
  `Schema::VERSION` for any table change.
- Studio's `erdo-test` site runs on SQLite (db.php drop-in), so `studio wp db query` doesn't
  work there — inspect data with `studio wp eval-file` instead.
- Every query uses `$wpdb->prepare()`
- Schema version stored in `erdo_craguard_db_version` option

---

## UI/UX Standards

- Invoke `/frontend-design` for layout and component structure decisions
- Invoke `/ui-ux-pro-max` for visual design, color palette, spacing, and polish
- Dashboard must be usable by non-technical site owners (no jargon without tooltip/explanation)
- Risk indicators: color-coded badges — `#dc3545` HIGH, `#fd7e14` MEDIUM, `#28a745` LOW, `#6c757d` UNKNOWN
- Loading states: show animated progress indicator during scans (AJAX polling)
- Empty states: always show actionable guidance when no scan has been run yet

---

## Plugin Constants

```php
ERDO_CRAGUARD_VERSION  // '1.0.1' (bump to 2.0.0 only at the v2 release)
ERDO_CRAGUARD_FILE     // __FILE__ of main plugin file
ERDO_CRAGUARD_PATH     // plugin_dir_path()
ERDO_CRAGUARD_URL      // plugin_dir_url()
ERDO_CRAGUARD_MIN_WP   // '6.5'
ERDO_CRAGUARD_MIN_PHP  // '7.4'
```

---

## Settings Option Key

Main settings live in one array option, `erdo_craguard_settings`:
```php
[
    'scan_frequency'      => 'daily',  // 'daily' | 'weekly' | 'manual'
    'active_frameworks'   => [...],    // v1 only — ignored by v2 (Site_Profile decides)
    'patchstack_key'      => '',       // Erdo_CRAGuard_Secrets::encrypt() ('erdo1:' prefix)
    'notify_email'        => '',
    'notify_on_high'      => true,     // v2: e-mails new critical/high findings
    'use_wpvulnerability' => true,     // keyless vulnerability database
]
```
Other v2 options (all removed by uninstall.php's prefix delete):
`erdo_craguard_profile` (setup answers), `erdo_craguard_attestations` (self-declared measures),
`erdo_craguard_products` (user's own plugins/themes for CRA), `erdo_craguard_ai` (AI settings,
encrypted keys, consent), `erdo_craguard_check_status`, `erdo_craguard_scan_job`,
`erdo_craguard_engine_last_run`, `erdo_craguard_ai_usage`, `erdo_craguard_ai_summary`,
`erdo_craguard_db_version` (schema, currently 2.1).
