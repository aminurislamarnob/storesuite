---
name: storesuite-plugin-check
description: Run and interpret WordPress Plugin Check for StoreSuite when asked about WordPress.org release readiness, plugin guidelines, or Plugin Check failures.
---

# StoreSuite Plugin Check

- Identify the plugin checkout and its intended WordPress installation. Verify that WP-CLI resolves the same StoreSuite checkout and that the Plugin Check command is installed. Use an isolated local installation if setup changes are needed.
- Run `wp plugin check <slug> --format=json` from the verified WordPress installation. Use `wp help plugin check` for options supported by the installed version. Preserve the command's exit status and diagnostics.
- For a release audit, check a copy packaged with the rules from `.github/workflows/deploy.yml` and `.distignore`. An excluded directory in the checkout scanner is only an approximation of the release.
- Inspect the flagged code. Distinguish findings on files that ship, documented exceptions, and checkout-only noise. Verify exclusions against `.distignore` and read justification in `phpcs.xml` or inline comments. The [existing triage examples](../../../.claude/agents/plugin-check.md#triage-rules) cover `wc_clean()`, scoped enqueues and guarded WordPress AI Client calls.
- Report check scope, severity, file and line, and a concrete correction for each actionable finding. Apply fixes when requested.
