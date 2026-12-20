## Developer Guidelines

### For dev. environment

Run the following command for development environment.

```
composer update
npm install
npm run build
```

### For production environment
Run the following command for production environment to ignore the dev dependencies.

```
composer install --no-dev --optimize-autoloader
npm install
npm run build
```

### Modules

Optional features live in `modules/`, one folder each, and are switched on in **WooCommerce → StoreSuite → Modules**. Five ship with the plugin: Customer CRM (`customers`), Edit History (`edit-history`), Employee Manager (`employee-manager`), Inventory Manager (`inventory-manager`) and Product Reviews (`product-reviews`). `npm run build` builds their scripts too, except for Edit History, which has plain JavaScript and CSS in `modules/edit-history/assets/`.

To add one, follow [`docs/how-to-add-module.md`](docs/how-to-add-module.md); [`docs/sample-module/`](docs/sample-module/) is a working example to copy.

### Build Release
Run the build script:
```
bash bin/build.sh
```
It builds the scripts, copies every file that `.distignore` does not exclude (modules included), installs the Composer packages without the dev ones and writes `build/storesuite.zip`.

### Releasing a version

1. Set the new version in `storesuite.php` (`Version:` header), `includes/StoreSuite.php` (`$version`) and `package.json` / `package-lock.json` (`npm version X.Y.Z --no-git-tag-version`).
2. In `readme.txt`, set `Stable tag`, raise `Tested up to` when a newer WordPress has been tested, and add a `= X.Y.Z =` section at the top of the changelog. The admin **Changelog** tab shows that section; it renders `**bold**` and `` `code` `` only.
3. Build the ZIP with `bin/build.sh` and check it.
4. Push a tag such as `vX.Y.Z`. Any pushed tag runs `.github/workflows/deploy.yml`, which builds the ZIP, attaches it to a GitHub release and deploys it to WordPress.org.

A new version number also makes existing sites refresh their rewrite rules on update, so new dashboard pages work without a visit to **Settings → Permalinks**.

### Testing

Full details for both suites (boot sequence, fixtures, how to add tests, troubleshooting) live in [`tests/README.md`](tests/README.md).

#### PHP integration tests (PHPUnit + wp-phpunit)

Runs the `tests/` suite inside a throwaway WordPress install with WooCommerce and StoreSuite loaded, backed by a real local MySQL database.

```
composer test
```

Requirements:
- A local MySQL server with an empty `storesuite_tests` database (the suite installs WordPress into it and truncates it between runs — never point it at a real database).
- Connection settings come from `tests/wp-tests-config.php` and can be overridden with env vars: `WP_TESTS_DB_HOST`, `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` (CI uses the `WP_DB_HOST`, `WP_DB_NAME`, `WP_DB_USER`, `WP_DB_PASS` aliases). Locally these go in the gitignored `phpunit.xml` (copy `phpunit.xml.dist` and add a `<php>` block).
- WordPress is loaded from `WP_TESTS_ABSPATH` or `WP_CORE_DIR`, by default the install this plugin sits in. WooCommerce is loaded from `WC_DIR`, by default the sibling `woocommerce` plugin folder.
- Optional: `ACF_DIR` and `AST_DIR` point at Advanced Custom Fields and Advanced Shipment Tracking. Their integration tests skip without them.
- Keep `wp-phpunit/wp-phpunit` matched to your WordPress core version (`composer update wp-phpunit/wp-phpunit`).

#### JS unit tests (Jest)

Covers the React admin settings app and the dashboard/analytics JS logic in `src/` — runs in jsdom with no database or local site required.

```
npm run test:unit
```

#### Browser E2E tests (Playwright)

The browser suite lives in `tests/pw/`, a separate npm project. It drives Chromium through the frontend dashboard, the modules and the wp-admin settings app, and its `tests/api` specs check the REST routes. It runs on a real site, not a throwaway one: point wp-cli at a site with WooCommerce and this plugin installed, then:

```
bash tests/pw/bin/e2e-provision.sh   # creates test users, seeds data, switches the modules on
cd tests/pw
cp .env.example .env                 # set BASE_URL and the application passwords the script printed
npm install
npx playwright install chromium      # first time only
npm test
```

[`tests/pw/README.md`](tests/pw/README.md) covers the layout, running on wp-env, and the component reference tests. GitHub Actions runs the suite every night on the latest and on pinned WordPress and WooCommerce versions.

The root `npm run test:e2e` runs the older smoke suite in `tests/e2e/` against the local Herd site (`E2E_BASE_URL`, default `https://westore-headless.test`).

### Plugin Check (WordPress.org readiness)

A Claude Code agent at `.claude/agents/plugin-check.md` runs the official [Plugin Check](https://wordpress.org/plugins/plugin-check/) plugin against this checkout and triages the output into real problems, already-justified findings and dev-only noise (files that `.distignore` strips from the release ZIP).

From a Claude Code session opened in this directory:

```
run plugin-check
```

or `@plugin-check` followed by what you want (e.g. `security checks only`, `release build`). The agent:

- installs and activates `plugin-check` from WordPress.org if it is not already active on the site,
- derives the WordPress root from the checkout location, so it works wherever the site lives,
- can build the release ZIP first (`bin/build.sh`) and check exactly what ships,
- ends with a **Ready / Not ready for WordPress.org** verdict and never edits plugin files.

To run the check by hand instead: `wp plugin check storesuite` from any directory inside the WordPress install (`wp plugin list-checks` lists the available checks).
