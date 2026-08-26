## What does this PR do?

<!-- Describe the change and why it's needed -->

## Related issue

<!-- Closes #123, if applicable -->

## Checklist

- [ ] Follows the security patterns used elsewhere in the codebase (nonce/capability checks, `$wpdb->prepare()`, sanitization on superglobals)
- [ ] New classes follow the `Erdo_CRAGuard_Foo_Bar` → `class-foo-bar.php` autoload convention
- [ ] Any new outbound HTTP request is documented in README.md and readme.txt, and opt-in if it sends more than a plugin/theme slug
- [ ] `readme.txt` changelog updated, if this is a user-facing change
- [ ] Tested manually against a real WordPress install
