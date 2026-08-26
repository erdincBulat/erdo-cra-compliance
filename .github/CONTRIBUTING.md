# Contributing to Erdo CRA Compliance

Thanks for taking the time to contribute! This repository mirrors the plugin distributed on [WordPress.org](https://wordpress.org/plugins/erdo-cra-compliance/).

## Reporting bugs

Open an [issue](https://github.com/erdincBulat/erdo-cra-compliance/issues/new/choose) with:

- WordPress version, PHP version, and the plugin version (`Version:` header in `erdo-cra-compliance.php`)
- Steps to reproduce
- What you expected vs. what happened
- Any relevant errors from the browser console or `debug.log`

## Suggesting features

Open a feature request issue describing the problem you're trying to solve (not just the solution) — it helps evaluate whether it fits the plugin's scope.

## Submitting a pull request

1. Fork the repo and create a branch from `master`
2. Keep the change focused — one bug fix or one feature per PR
3. Match the existing code style (see below) and the patterns already used in the file you're editing
4. Update `readme.txt` (WordPress.org changelog) if the change is user-facing
5. Open the PR against `master` with a clear description of what changed and why

## Code conventions

- **PHP**: follow [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/) (`composer lint` / `composer lint-fix`). New classes go in `includes/`, `admin/`, or `modules/{scanner,patchstack,reports,ai}/` as `Erdo_CRAGuard_Foo_Bar` → `class-foo-bar.php` (autoloaded by naming convention, see `erdo_craguard_autoload()` in the main plugin file).
- **Security**: any new endpoint must follow the patterns already in use — `check_admin_referer()`/`check_ajax_referer()` + capability checks, `$wpdb->prepare()` for all raw queries, and `sanitize_text_field( wp_unslash( ... ) )` (or a more specific sanitizer) on all superglobal access.
- **External requests**: any new outbound HTTP call must be documented in the README's "External services" section and in the WordPress.org `readme.txt`, and must be opt-in if it sends anything beyond plugin/theme slugs.
- **Scanners**: new CRA/GDPR/NIS2 checks live in `modules/scanner/` and should return a LOW/MEDIUM/HIGH rating with a specific, actionable reason — not just a pass/fail flag.

## Security issues

Please do not open a public issue for a security vulnerability. See [SECURITY.md](../SECURITY.md) for the reporting process and response timeline.
