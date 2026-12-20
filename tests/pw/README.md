# StoreSuite Playwright end-to-end tests

The browser suite covers dashboard access, orders, coupons, categories, the
account form, the Inventory Stock list and Movement log, and wp-admin
settings. HTTP-level REST contract tests live in `tests/api`. The provisioner
activates Inventory Manager, Customer CRM, Employee Manager, Product Reviews
and Edit History for their browser specs.

## Layout

```
tests/pw/
├── playwright.config.ts      One config; projects form the pipeline auth_setup → e2e_tests
├── bin/e2e-provision.sh      wp-cli provisioning: users, permalinks, seed products/coupon/reviews
├── utils/
│   ├── test.ts               Import { test, expect } from here, never from @playwright/test
│   ├── authStates.ts         Storage-state paths for admin / shop manager / customer
│   └── testData.ts           Test users and the seeded data the specs rely on
├── tests/e2e/
│   ├── _auth.setup.ts        Logs each role in once, saves storage states
│   └── <feature>/            Co-located <feature>.spec.ts + optional <feature>Page.ts
└── tests/api/                REST contract specs (application-password auth,
                              //COVERAGE_TAG comments name the routes covered)
```

The `api_tests` project and e2e specs that create disposable fixtures need
the application passwords the provisioning script prints. Copy
`ADMIN_APP_PASSWORD` and `MANAGER_APP_PASSWORD` into `.env`. Specs that need
their own data seed it through the WooCommerce REST API via `utils/apiUtils.ts`.

## Running against wp-env (Docker)

```bash
cd tests/pw
npm install
npx wp-env start                                  # uses .wp-env.json
WP_CLI="npx wp-env run cli wp" bash bin/e2e-provision.sh
cp .env.example .env                              # BASE_URL=http://localhost:9999
npm test
```

## Running against any WordPress site

Point wp-cli at a site that has the WooCommerce and StoreSuite plugin
directories installed, then:

```bash
bash tests/pw/bin/e2e-provision.sh                # seeds users + data
cd tests/pw && cp .env.example .env               # set BASE_URL
npm install && npm test
```

In sandboxed environments without browser downloads, set `PW_CHROMIUM_PATH`
in `.env` to an existing Chromium binary.

## Component reference

`component-reference.config.ts` starts the local PHP loopback server for
`docs/component-reference/` and runs `tests/component-reference/` against
fixture data without a provisioned store account:

```bash
cd tests/pw
npx playwright test --config=component-reference.config.ts
```

See `docs/component-reference/README.md` for manual verification steps and
`STORESUITE_COMPONENT_REFERENCE_WP_PATH` configuration.

## Conventions

- **Page objects are co-located** with their spec (`products/productsPage.ts`),
  selectors prefer roles and stable `storesuite-*` classes — no XPath.
- **Storage states**: specs opt into a role with
  `test.use( { storageState: MANAGER_STATE } )`; nothing logs in per test.
- **`NO_SETUP=true`** skips the auth pipeline for fast local iteration when
  `playwright/.auth/*.json` already exist.
- **Seed data is shared** across specs and described in `utils/testData.ts`;
  specs must not delete it. Data a spec creates (e.g. coupons) uses
  run-unique names. A spec that changes seed data puts it back first: the
  reviews spec returns the seeded pending review to pending before it
  approves it, and deletes its own reply afterwards.
- The suite runs with one worker until specs own their data.

## Optional: Yoast SEO specs

`tests/e2e/products/productSeo.spec.ts` covers the Yoast SEO card on the
product form. The card only exists while Yoast SEO is active, so those tests
skip themselves on a site without it. To run them, provision with:

```bash
E2E_WITH_YOAST=true bash tests/pw/bin/e2e-provision.sh
```

which installs and activates Yoast SEO from WordPress.org. The nightly CI
lanes set this flag.

## Optional: Rank Math SEO specs

`tests/e2e/products/productSeoRankMath.spec.ts` and
`tests/e2e/taxonomies/termSeoRankMath.spec.ts` cover the Rank Math SEO card
on the product and the category, tag and brand forms, their round trip with
Rank Math's own wp-admin editor and the restricted shop manager and customer
cases; `tests/e2e/products/productSeoRankMathPillarPrimary.spec.ts` covers
Pillar Content and the primary category (which also needs Rank Math's
primary taxonomy for products to be Product categories, its default). The
card only exists while
Rank Math is the dashboard SEO editor, so the tests skip themselves
otherwise. Provision a site without Yoast SEO (with both active, Yoast stays
the editor until an administrator picks Rank Math in the StoreSuite
settings) with:

```bash
E2E_WITH_RANK_MATH=true bash tests/pw/bin/e2e-provision.sh
```

which installs Rank Math SEO and skips its registration, without which Rank
Math stays dormant. It also switches on Rank Math's SEO controls for the
three product taxonomies (off on a fresh install), saves its default
archive title and description templates for them, sets Product categories
as the primary taxonomy for products, switches Rank Math's breadcrumbs on and
seeds the "E2E Image" media-library image the social image tests pick (they
upload one themselves when it is missing). Rank Math grants its on-page
capabilities to administrators only, so the editing tests run as the
administrator. The nightly CI lanes do not set this flag.

`tests/e2e/products/productSocialRankMath.spec.ts` and
`tests/e2e/taxonomies/termSocialRankMath.spec.ts` cover the Social tab
(Facebook and X overrides, the live previews and their per-network image
fallbacks) and forged submissions by the restricted shop manager.
`tests/e2e/admin-settings/seoProviderSettings.spec.ts` covers the "Dashboard
SEO editor" setting, which only shows while Yoast SEO and Rank Math SEO are
both active (provision with both flags); it skips otherwise.
`tests/e2e/taxonomies/rankMathSettingsGates.spec.ts` switches Rank Math's
"Add SEO Controls" off for tags and Rank Math to Easy Mode through Rank
Math's own settings REST routes, checks that the card (or its Advanced tab)
goes away, and restores both settings.

`tests/e2e/products/productSeoRankMathAdvanced.spec.ts` and
`tests/e2e/taxonomies/termSeoRankMathAdvanced.spec.ts` cover the card's
Advanced tab (robots, advanced robots, canonical URL, breadcrumb title):
explicit values and "Default" on the public page and in Rank Math's
wp-admin editor, a canonical URL that is not a full web address being
refused, and forged submissions by the restricted shop manager. The tab
needs Rank Math's Advanced Mode, which the flag also switches on; the
breadcrumb tests skip unless Rank Math breadcrumbs are enabled, which the
flag also does (`wp option patch update rank-math-options-general breadcrumbs on`
on a site provisioned before).

## Optional: PDF invoice specs

`tests/e2e/orders/pdfInvoices.spec.ts` signs in as Read Only staff (Orders
view only) and opens every document on an order's Documents card, once per
supported plugin: PDF Invoices & Packing Slips and WebToffee PDF Invoices.
Each test skips while its plugin is inactive. To run them, provision with:

```bash
E2E_WITH_PDF_INVOICES=true bash tests/pw/bin/e2e-provision.sh
```

which installs and activates both plugins from WordPress.org. The nightly CI
lanes set this flag.

## Optional: AI Generate specs

The AI Generate tests on the SEO card and the AI product search spec need a
text generator. Provision with
`E2E_WITH_FAKE_AI=true` to install a deterministic test-only generator as a
must-use plugin (`bin/storesuite-e2e-fake-ai.php`); the tests then run
without any AI provider or API key. Without it they skip themselves — and
they also skip when a real provider is connected instead, so the suite never
spends credits. The fake plugin marks the page; the specs do not send a
generation request to discover it. Both flags together:

```bash
E2E_WITH_YOAST=true E2E_WITH_FAKE_AI=true bash tests/pw/bin/e2e-provision.sh
```

The nightly CI lanes set both.
