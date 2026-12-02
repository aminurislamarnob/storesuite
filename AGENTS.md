# StoreSuite

StoreSuite is a WooCommerce plugin for managing a store from a frontend WordPress dashboard. Keep work compatible with PHP 7.4, WooCommerce HPOS, and the WordPress and WooCommerce minimums in `storesuite.php` and `readme.txt`.

## Where to work

- `storesuite.php` boots the plugin. `includes/StoreSuite.php` initializes its services on `init` at priority 4. PHP classes under `includes/` use the `PluginizeLab\StoreSuite` namespace.
- Follow the existing Controller and Manager pattern for dashboard operations. Controllers handle authorization, request validation, and rendering. Managers use WooCommerce CRUD for products and orders. Protect AJAX writes with a nonce and capability checks. The admin settings REST route in `includes/REST/SettingsController.php` requires `manage_options`.
- Dashboard forms use PHP templates, jQuery, and vanilla JS in `templates/` and `assets/frontend/`. Load template parts with `storesuite_get_template_part()` so themes can override them under `my-storesuite/`. The React entry points are `src/admin.js`, `src/dashboard/index.js`, and `src/analytics/index.js`. Edit their sources and rebuild with `npm run build`.
- Use the `storesuite` text domain, `storesuite_` prefixes for public hooks and options, and context-appropriate escaping. `phpcs.xml` defines the WordPress standards and PHP compatibility rules. When changing the PHP floor, update the plugin headers, Composer platform, PHPCS compatibility range, and PHPUnit CI matrix together.
- Consult `CLAUDE.md` for integration context, including ACF initialization order, shipment tracking, and Yoast AI settings. Confirm hook names, routes, and behavior against the current branch.

## Checks

- Install checked-in dependencies with `composer install` and `npm ci`.
- Run PHPCS on changed PHP files with `vendor/bin/phpcs path/to/file.php`. For frontend changes, use the build and the relevant lint scripts in `package.json`.
- `composer test` uses a disposable WordPress and WooCommerce database. See `tests/php/bootstrap.php`, `tests/php/wp-tests-config.php`, and `.github/workflows/phpunit.yml` for environment variables and optional plugin fixtures. Use the existing test base classes and WooCommerce factories.
- For browser and REST tests, follow `tests/pw/README.md`. Provision and run data-writing specs against a disposable site. Preserve role-specific coverage for shop manager, administrator, and customer flows. Use the fake AI provider for automated generation tests.
- WordPress.org releases are built by `.github/workflows/deploy.yml` on tag push. Check `.distignore` for the actual release contents when adding development files.

## Workflows

Use the matching repository skill under `.agents/skills/` for dashboard design, navigation, Analytics, feature documentation, Plugin Check, or an explicit OpenSpec workflow. Read the skill directly when it is absent from the session catalog.

- GitHub issues and specs use [the issue tracker workflow](docs/agents/issue-tracker.md). Use [the triage vocabulary](docs/agents/triage-labels.md) when triaging and [the domain convention](docs/agents/domain.md) when recording decisions.
- Use `rg` for exact symbols and references. For discovery by intent or similar code, `.claude/agents/semble-search.md` documents optional Semble commands. Use repository search when Semble is unavailable.
