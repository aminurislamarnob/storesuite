# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

StoreSuite is a WordPress/WooCommerce plugin that provides a frontend store management dashboard. Shop managers and store owners can manage products, orders, coupons, categories, tags, and brands without accessing the WordPress admin panel. Requires WooCommerce as a dependency. Declares WooCommerce HPOS (High-Performance Order Storage) compatibility.

## Development Commands

```bash
# Install dependencies
composer update
npm install

# JavaScript/React development
npm start              # Watch mode (hot reload)
npm run build          # Production build (wp-scripts)

# PHP code quality
composer phpcs         # Run PHP CodeSniffer
composer phpcbf        # Auto-fix PHP code
composer phpcs:report  # Generate PHPCS report file

# JS/CSS linting
npm run lint:js        # Lint JavaScript
npm run lint:css       # Lint CSS/SCSS
npm run format         # Auto-format with Prettier

# Release build (creates distributable ZIP)
bash bin/build.sh
```

## Testing

```bash
composer test                    # PHPUnit (needs WP_CORE_DIR, WC_DIR and WP_DB_* env — see tests/php/bootstrap.php)
cd tests/pw && npm test          # Playwright e2e + REST API suites (see tests/pw/README.md for site setup)
```

- **PHPUnit** (`tests/php/`): integration tests against a real WP + WooCommerce database. Base classes `StoreSuiteTestCase` / `StoreSuiteAjaxTestCase` provide user fixtures, entity factories (`self::factory()->product->create()`), a `do_ajax()` dispatch helper and `capture_redirect()` for redirect-and-exit paths. Test classes are PSR-4 (`PluginizeLab\StoreSuite\Test\`), discovered by `suffix="Test.php"`.
- **Playwright** (`tests/pw/`): self-contained npm project — browser e2e specs (co-located page objects per feature folder, storage-state auth for admin/shop manager/customer and one Employee Manager account per ready-made staff role, `access/staffRoles.spec.ts`) plus HTTP-level REST contract specs in `tests/api` using application passwords. `bin/e2e-provision.sh` seeds any wp-cli-reachable site.
- **CI**: PHPCS + PHPUnit run on every pull request; PHPUnit also runs on pushes to `develop` and `feat/dark-light-mode`. The e2e suite runs nightly in dual lanes (latest WP/WC gates; pinned versions advisory) plus `workflow_dispatch`.

## Architecture

### Plugin Bootstrap

`storesuite.php` is the entry point. It loads Composer autoload, then calls `pluginizelab_storesuite()` which initializes the singleton `StoreSuite` class. Initialization order:

1. `plugins_loaded` — dependency check (WooCommerce must be active), then `includes()` + `init_hooks()`, constructs `Module\Manager`, and fires `storesuite_loaded`
2. `rest_api_init` — registers REST routes via `SettingsController->register_routes()`
3. `init` (priority 4) — `init_classes()` creates all service instances in `$container`
4. `before_woocommerce_init` — declares HPOS compatibility

### PHP Structure (`includes/`)

- **Namespace:** `PluginizeLab\StoreSuite` with PSR-4 autoloading from `includes/`
- **Main orchestrator:** `StoreSuite.php` — singleton accessed globally via `pluginizelab_storesuite()`. Uses a `$container` array with `__get()` magic method for service access (e.g., `pluginizelab_storesuite()->scripts`)
- **Domain modules:** `Product/`, `Order/`, `Coupon/`, `ProductCategory/`, `ProductTag/`, `ProductBrand/`, `Account/` — each follows a Controller + Manager pattern:
  - **Controllers** register `wp_ajax_storesuite_*` hooks, handle form submission, load templates via `storesuite_get_template_part()`
  - **Managers** contain business logic (CRUD operations using WooCommerce APIs)
  - Some modules also have a Hooks class (e.g., `ProductHooks`, `OrderHooks`) for WordPress/WooCommerce action integrations
  - **Product taxonomy lifecycle actions** — the controllers fire these after a successful operation. Create and update pass the term result array (`term_id`, `term_taxonomy_id`). Delete passes the term ID.
    - Categories use `storesuite_product_category_created`, `storesuite_product_category_updated`, and `storesuite_product_category_deleted`.
    - Tags use `storesuite_product_tag_created`, `storesuite_product_tag_updated`, and `storesuite_product_tag_deleted`.
    - Brands use `storesuite_product_brand_created`, `storesuite_product_brand_updated`, and `storesuite_product_brand_deleted`.
  - **Term form validation** — before creating or updating a term the category, tag and brand controllers call `storesuite_abort_if_invalid_term()` (`includes/functions.php`), which runs `apply_filters( 'storesuite_term_pre_save_validation', WP_Error|null $error, string $taxonomy, string $context, int $term_id )` after the nonce, capability and required-field checks. Return a `WP_Error` (one message per failing field) to abort; the response's `error` joins the messages and `errors` lists them. `$context` is `'add'` (term ID `0`) or `'edit'`.
- **Permissions** (`includes/Permission/`; staff accounts come from the Employee Manager module): a permission is area + action, stored as cap `storesuite_{area}_{action}` (`storesuite_permission_cap()`); `storesuite_access_dashboard` is the base. Check with `storesuite_current_user_can( $area, $action, $id )`; `manage_woocommerce` (store owners) passes everything.
  - Each handler checks its exact permission **before** its nonce: AJAX with `storesuite_ajax_require()` / `storesuite_ajax_forbidden()` (JSON error with `data.code` `storesuite_forbidden`), form posts with `storesuite_form_require()` / `storesuite_form_forbidden()` (403 "Permission denied"). Templates render only the controls the user holds; a list where the user holds no bulk action has no bulk menu and no row checkboxes. A page the user may not open renders `templates/global/no-permission.php` in place of its own template; it draws the dashboard frame (sidebar, header) itself.
  - `Permission\PermissionList` lists every dashboard request and what it needs (requirement kinds and `@order`-style fixtures are documented in the class; modules add entries through `storesuite_permission_list`). `tests/Permission/PermissionCoverageTest.php` sends each entry as staff with and without what it needs, as store owners and as suspended staff, and goes red on any `wp_ajax_storesuite_*` action, StoreSuite-hooked WooCommerce AJAX action, `template_redirect` form handler, `storesuite/v1` route method or dashboard endpoint missing from the list: add the entry together with the handler.
  - `PermissionsEnforcer` (Employee Manager) gives staff only the WooCommerce caps of the permissions they hold, during the AJAX actions in `ajax_capability_map()` (filter `storesuite_ajax_capability_map`) and on dashboard pages, plus `upload_files` on media requests for create/edit on products, categories, tags or brands. Staff never get `manage_woocommerce`; suspended staff get nothing.
  - Orders (`Order\OrderPermissions`): changing a new `auto-draft` order needs Orders add, a saved order Orders edit, for StoreSuite's handlers and the WooCommerce order AJAX requests it guards (`ORDER_REQUESTS`); refunds need Orders refund. The term lists' shared actions take their area from `ListActions::AREAS`. The attribute-term requests take the taxonomy from the request and accept attribute taxonomies only.
  - PDF invoices (`Integration/PdfInvoicesIntegration`): staff who may view an order download its documents through each plugin's own check — `wpo_wcpdf_check_privs` (the document request only; WPO's `wpo_wcpdf_current_user_is_allowed` also grants editing document numbers) and `wf_pklist_alter_admin_print_role_access`, extended only while WebToffee handles a print request on `init` with its nonce, since the same list guards its settings.
  - Analytics view opens WooCommerce's `reports` REST object only; the Analytics app hides searches over other records using `storeSuiteAnalyticsConfig.searchTypes` (filter `storesuite_analytics_staff_search_types`).
  - React apps receive the user's actions in an area as `can` (`Registry::current_user_actions( $area )`).
  - The Team activity log (`ActivityLogger`) records StoreSuite's own `storesuite_*` lifecycle actions (product, order, employee, role) plus `woocommerce_order_status_changed`, `woocommerce_order_refunded` and employee sign-ins (`wp_login`), and nothing while its setting is off; a new loggable change fires a `storesuite_*` action and gets a handler and a label in `action_labels()`.
- **REST API:** `REST/SettingsController.php` — namespace `storesuite/v1`, base `settings`, handles admin settings CRUD. Permission checks require the `manage_options` capability (admin-only; shop managers are denied). `GET settings/sections` returns the module settings registry; a `module_values` key on `POST settings` (owner slug → values) saves module values through `Module\SettingsRegistry` (below) in the same request
- **Core services:**
  - `Assets.php` — registers and enqueues scripts/styles; strips theme and disallowed plugin assets on dashboard pages (extensible via `storesuite_allowed_plugin_slugs` and `storesuite_allowed_asset_handles` filters)
  - `Rewrites.php` — registers custom rewrite endpoints for each dashboard sub-page; endpoint slugs are configurable via `get_option('storesuite_myshop_*_endpoint')` with sensible defaults
  - `Main.php` — login redirects, admin access blocking for shop_manager/customer roles, admin bar hiding, CSS variable injection
  - Dashboard home KPI widgets use the React app in `src/dashboard/` and the `storesuite_dashboard_analytics_reports_list` JS filter
  - `Cache.php` — static wrapper around transients/object cache with `storesuite_` prefix and `storesuite` group
  - `Integration/YoastSeoIntegration.php` — when Yoast SEO is active (`WPSEO_VERSION`), renders the tabbed "SEO (Yoast)" card (`templates/products/product-seo-yoast.php`, script `assets/frontend/product-seo.js`) on the product form via the generic `storesuite_product_form_after_main_cards` action, and saves its own whitelisted `storesuite_yoast_*` fields to `_yoast_wpseo_*` meta on `storesuite_new_product_added` / `storesuite_product_updated`. A hidden `storesuite_yoast_seo` marker guards against saves that did not come from the card (Quick Edit shares that save path). Advanced fields follow Yoast's rules (`can_edit_advanced()`, filter `storesuite_yoast_can_edit_advanced`; the breadcrumbs title only while Yoast's `breadcrumbs-enable` is on or the theme supports `yoast-seo-breadcrumbs`); clearing the focus keyphrase also drops Yoast's keyphrase score (`linkdex`), here and on the term card; social fields follow Yoast's `opengraph` / `twitter` toggles. Yoast touch points are protected methods so tests run without Yoast
    - Primary term (SEO tab): one select (`storesuite_yoast_primary_<taxonomy>`) per taxonomy Yoast offers a primary term for — the product's hierarchical taxonomies filtered by Yoast's `wpseo_primary_term_taxonomies`, limited to the form's term fields (categories and brands by default). Saved with `WPSEO_Primary_Term::set_primary_term()` (None stores `''`, as Yoast's editor does); `validate()` on `storesuite_product_pre_save_validation` refuses a term not selected on the form, and a term the saved product lacks is stored as None. A taxonomy not posted is left alone. The Rank Math card shares the form-field map and checks (`Integration/ProductTermFields` trait) and the select sync (`bindPrimaryTerms()` in `seo-preview.js`)
  - `Integration/YoastSeoTermIntegration.php` — renders the Yoast card on category, tag and brand add/edit forms through `storesuite_term_form_after_fields( string $taxonomy, ?WP_Term $term )`. Add forms pass `null`. The save handler checks the card marker, the form nonce, the taxonomy, Yoast's settings and the user's capabilities. It updates Yoast's `wpseo_taxonomy_meta` option via `WPSEO_Taxonomy_Meta::set_values()` on core `created_term` / `edit_term` at priority 10, before Yoast's term indexable watcher rebuilds at `PHP_INT_MAX`. The archive can then use the new SEO values on the next request. PHPUnit can override the protected activation check, Yoast option lookup and term value read/write methods to run without Yoast.
  - `Integration/SeoProvider.php` — picks the dashboard SEO editor: the sole active plugin (Yoast `WPSEO_VERSION`; Rank Math `RANK_MATH_VERSION` + `Helper::is_plugin_ready()`, since Rank Math stays dormant with an invalid registration), nothing when neither is active, and Yoast when both are active unless the admin-only `storesuite_seo_provider` setting (REST enum `yoast|rank_math`, select on the General settings tab fed by `storeSuiteAdmin.seoProviders` from `SeoProvider::get_choices()`, empty unless both are active) says `rank_math`. Both Yoast integrations and the Rank Math integration ask it in their protected `is_*_active()`; switching never touches either plugin's stored values
  - `Integration/RankMathSeoBase.php` + `Integration/RankMathSeoIntegration.php` (container key `storesuite_rank_math_seo_integration`) — the "SEO (Rank Math)" card on the product form (`storesuite_product_form_after_main_cards`), saved on `storesuite_new_product_added` / `storesuite_product_updated` straight to Rank Math's native `rank_math_*` post meta (empty value deletes the meta so templates apply again; fields not posted are preserved). The base holds every Rank Math touch point as a protected method (`is_rank_math_active`, `get_rank_math_setting( 'titles.…' )`, `current_user_has_rank_math_capability( 'onpage_general' )`, `is_advanced_mode`, `resolve_variable`) so PHPUnit runs without Rank Math, plus the permission-filtered field registry (`get_fields()`: key => `type` + `tab`; a field the user may not edit is not listed and never saved), `get_tabs()` (tabs with an editable field, order general/social/advanced) and `sanitize_field_value()` per type. The card is `templates/common/seo-rank-math.php`; each tab renders `templates/common/rank-math/panel-{tab}.php`. The card and save follow Rank Math's product panel toggle (`titles.pt_product_add_meta_box` + `rank_math/metabox/add_seo_metabox`), `edit_post` and Rank Math's own `rank_math_onpage_*` capabilities (shop managers have none by default). The preview (`assets/frontend/product-seo-rank-math.js`, localized `StoreSuite_ProductRankMathSeo`) reuses `seo-preview.js` with `variableDelimiter: '%'` and `titleMeasure: 'chars'`; Rank Math's templates come from `titles.pt_product_title|description`, and on the edit form variables the form cannot supply (e.g. `%wc_price%`) are resolved server-side. Social, Advanced and pillar/primary term extend these classes (#253–#255)
    - Product-only General controls (`RankMathSeoIntegration::get_general_fields()`, rendered by `templates/products/rank-math-general.php` through the panel's optional `general_after_template` arg): Pillar Content (`rank_math_pillar_content`, `on` or deleted; a hidden `off` input precedes the checkbox) and, when `titles.pt_product_primary_taxonomy` names `product_cat`, `product_tag` or `product_brand` (and `rank_math/admin/disable_primary_term` is not true), the primary term (`rank_math_primary_<taxonomy>`). The select offers only the terms selected in the form's term field (`data-primary-term-source`; the script rebuilds it on change and falls back to "None" when the chosen term is removed). On save, `validate()` on `storesuite_product_pre_save_validation` refuses a primary term not among the posted terms, and after saving a primary term the product does not have in that taxonomy is deleted. Both follow `onpage_general`
  - `Integration/RankMathSeoTermIntegration.php` (container key `storesuite_rank_math_seo_term_integration`) — the same framed card (id `storesuite-rank-math-term-seo`, fields `storesuite_rank_math_term_*`) on the category, tag and brand add/edit forms via `storesuite_term_form_after_fields`, saved to native `rank_math_*` term meta on core `created_term` / `edit_term` (priority 10), so values typed on the add form land on the first save. Like the Yoast term save it re-checks the marker, the form nonce, the term area's add (add form) or edit (edit form) permission (`TermSeoForm::current_user_can_save_term()`) and the taxonomy: whitelisted, public and Rank Math's per-taxonomy `titles.tax_{taxonomy}_add_meta_box` (a missing setting counts as off, as in Rank Math). Preview templates are `titles.tax_{taxonomy}_title|description` with Rank Math's admin defaults `%term% %sep% %sitename%` / `%term_description%`; script `assets/frontend/term-seo-rank-math.js` (localized `StoreSuite_TermRankMathSeo`). The term-form helpers both term integrations share live in the `Integration/TermSeoForm` trait, built on one map of the dashboard's term forms (`get_term_forms()`: taxonomy => nonce slug, add/edit endpoints, label, live field selectors, image field) that the supported taxonomies, `verify_term_form_nonce()`, `get_form_field_selectors()`, `get_term_label()`, `get_form_taxonomy()` and `get_editing_term()` read; the archive URL base is there too
  - Rank Math **Social tab** (product + term; `get_social_fields()` in `RankMathSeoBase`, template `templates/common/rank-math/panel-social.php`): Facebook and X title/description/image overrides plus the X "use Facebook data" switch (field type `switch` with a `default`, distinct from the product `toggle`; `rank_math_twitter_use_facebook`: ticked deletes the meta, Rank Math's absent-means-on default; unticked stores `off`; a hidden `off` input precedes the checkbox so an unticked box still posts). Shown and saved only with `rank_math_onpage_social` (social is not a Rank Math module). Image fields (`type` `image` + `id_key`) post only the attachment ID (`<prefix><network>_image_id`, plus `<prefix><network>_image_marker` `keep`/`remove`); `save_image_field()` writes both `rank_math_<network>_image_id` (what Rank Math outputs) and the URL looked up server-side, ignores non-image IDs and keeps a URL-only image unless `remove`. Live Facebook/X previews are rendered by `seo-preview.js` (`renderSocial()`, active when the card has `.storesuite-seo-social-preview` and `config.social` is set) with Rank Math's fallbacks: override → SEO title/description → page text; image override → adapter `getFallbackImage( network )` (product image on both networks; on `product_cat` the category image for Facebook only, from `config.termImageField`, since Rank Math's WooCommerce module adds it to the Facebook tags only) → `config.social.defaultImage` (`titles.open_graph_image_id`/`open_graph_image`); the product and term images are shown at a share-card size through the engine's `getShareImage()` (the forms' URL fields hold 150px thumbnails): `config.social.shareImages` (attachment ID → `large` URL of the stored image, from `get_object_image_id()`), else the media library's sizes for a newly picked one; X reuses the Facebook title, description and chosen image while the switch is on, but keeps its own fallback image. Each network's image help text comes from the `social_image_help` card arg. Term forms call `wp_enqueue_media()` for the pickers. E2E: `tests/pw/tests/e2e/{products/productSocialRankMath,taxonomies/termSocialRankMath}.spec.ts`
  - Rank Math **Advanced tab** (#254, product and term cards, `templates/common/rank-math/panel-advanced.php`, args under `advanced_panel` from `RankMathSeoBase::get_advanced_card_args( $scope, … )` with `$scope` `pt_product` / `tax_{taxonomy}`): `robots`, `advanced_robots`, `canonical_url` and — only while `are_breadcrumbs_enabled()` — `breadcrumb_title`, all listed by `get_advanced_fields()` only when `can_edit_advanced()` (`rank_math_onpage_advanced` + Advanced Mode), so a restricted save never writes them even if posted. Each robots group posts `[mode]`: `default` deletes the meta (Rank Math then inherits the object type's robots — `titles.{scope}_robots` when `{scope}_custom_robots` is on, else `robots_global`; same for advanced robots over Rank Math's `-1/-1/large`), `custom` stores an explicit list (`['index'|'noindex', …]`, never empty) or map (`max-snippet` / `max-video-preview` ≥ -1, `max-image-preview` large/standard/none; ticking none clears, as in Rank Math). The Default option names the inherited robots; on a term form it says `noindex` while Rank Math's `titles.noindex_empty_taxonomies` is on and the term is new or empty (no products, no child term with products), as Rank Math then prints `noindex` over the taxonomy's robots when its custom robots are on, else `noindex` alone (`Taxonomy::robots()`; the global robots no longer apply). A canonical URL that is not an absolute http(s) address refuses the whole save with a validation error (`get_posted_field_errors()`, through `storesuite_product_pre_save_validation` on products and `storesuite_term_pre_save_validation` on terms), as Rank Math's own editor refuses it; the save path also keeps the stored value as a fallback. `assets/frontend/seo-rank-math-advanced.js` toggles the custom fieldsets
  - `Product/ProductAI.php` — AI product copy generation through the WP core AI Client. Fields come from a registry (`get_fields()`, extended by the `storesuite_ai_text_fields` filter; each definition declares label, output sanitizing, instruction and its setting, on/off setting, prompt intro, context need, insert `target`, rows, optional `length`, optional `prompt_lines` callable, optional settings `group`). `storesuite_ai_text_generator` supplies a callable that replaces the core client and makes text AI count as available — the seam PHPUnit and the e2e fake (`tests/pw/bin/storesuite-e2e-fake-ai.php`) use. `get_settings_groups()` feeds integration blocks on the AI settings page; `SettingsController` derives AI settings keys from the registry. `assets/frontend/product-ai.js` inserts by the button's `data-target` and posts any `[data-ai-context]` field with each request
  - `DashboardMenu.php` — builds the sidebar navigation via `storesuite_dashboard_navigation` hook; menu items are permission-gated
- **ACF integration:** `Integration/Acf/` — `AcfIntegration` (container key `storesuite_acf_integration`; constructor bails unless ACF is active and the `storesuite_acf_product_fields` setting is not `no`; makes no ACF API calls before render/save because ACF boots on `init` 5, after StoreSuite's `init` 4), `FieldRenderer` (one theme-overridable template per field type under `templates/products/acf/`, base wrapper `field-wrapper.php`, group card `group.php`), `FieldSanitizer` (per-type branches; `null` means "do not write") and `DateFormats` (form ↔ ACF storage formats). Inputs are named `storesuite_acf[<field_key>]`; only fields resolved by ACF's location rules for the product are ever saved. Frontend behaviour (range/colour sync, datepicker, generic `[data-storesuite-media-picker]` media picker, conditional logic from `data-conditions`) lives in `assets/frontend/product-acf.js`. Extension points on the product form:
  - `do_action( 'storesuite_product_form_after_others', int $product_id, bool $is_edit_mode )` — fires in the main column after the "Others" card; `$product_id` is `0` on the add form.
  - `apply_filters( 'storesuite_product_pre_save_validation', WP_Error|null $error, array $data, string $context )` — runs after nonce/capability checks and sanitisation, before anything is written; return a `WP_Error` (one message per failing field) to abort with the messages listed in the form's error dialog. `$context` is `'add'` or `'edit'`.
  - `apply_filters( 'storesuite_sanitize_acf_fields', array $sanitized, array $raw, int $product_id )` — how the controller hands posted `storesuite_acf` values to the integration; nothing is accepted unless a callback returns it.
- **Shipment tracking integration:** `Integration/ShipmentTrackingIntegration.php` (container key `storesuite_tracking_integration`) surfaces the free Advanced Shipment Tracking (AST) plugin on orders; the constructor bails unless free AST is active (it stays off under AST Pro) and there is no StoreSuite setting. Access is gated on AST's own capability (`AST_FREE_PLUGIN_ACCESS`, `manage_woocommerce` by default). AJAX actions `storesuite_add_order_tracking` / `storesuite_delete_order_tracking` (nonce field `security`, nonce action = the AJAX action) validate input and write through AST's `add_tracking_item()` / `delete_tracking_item()`, so AST's emails, order notes and status changes still fire; AST's admin AJAX endpoints are not used. Templates live under `templates/orders/tracking/` (`card.php`, `items.php`, `list-cell.php`, `modal.php`), behaviour in `assets/frontend/order-tracking.js` (localized as `StoreSuiteOrderTracking`). AST's custom statuses are mapped to badge styles through `storesuite_get_order_status_class`. The card renders on the order details page and, through `storesuite_after_order_form_submit` (fires after the Create / Update Order button), on the add / edit order form; on the form a status change syncs the `#order_status` field instead of reloading, and an auto-draft (new) order never has its status changed. Carrier management and AST settings stay in wp-admin. Extension points on the orders list:
  - `apply_filters( 'storesuite_order_list_columns', array $columns )` — extra columns (`key => label`) rendered before the Actions column.
  - `do_action( 'storesuite_order_list_column_{$key}', WC_Order $order )` — renders the cell of an extra column.
- **Settings storage:** All plugin settings stored in a single `storesuite_settings` option (serialized array), accessed via `storesuite_get_option_by_key($key)` in `includes/functions.php`
- **Abstract base:** `Abstracts/MyStoreSuiteShortcode.php` for shortcode-based pages
- **Global functions:** `includes/functions.php` — template loading (`storesuite_get_template_part()`), endpoint detection (`storesuite_is_endpoint_url()`), navigation URLs, page checks, logging via `storesuite_log()`, access control redirects

**Module system (`modules/` + `includes/Module/`):** self-contained, independently activatable features. Modules extend `Abstracts/Module.php` (abstract `get_slug`/`get_name`/`boot`; lifecycle `activate`/`deactivate`). `Module/Manager.php` (`$container['modules']`) lazily discovers `modules/*/module.php` (each must `return` a `Module` instance; filter `storesuite_register_modules` to add more), tracks active slugs in the `storesuite_active_modules` option, and on `storesuite_loaded` boots active modules (firing `storesuite_module_{slug}_loaded`, then `storesuite_modules_loaded`). `docs/sample-module/staff-manager/` is the reference example (kept outside `modules/` so it is not a live, discoverable module; copy it into `modules/` to activate). Layout: `module.php` bootstrap (plugin-style header comment) returns `new ...\Module(__FILE__)`; concrete class under `includes/` in namespace `PluginizeLab\StoreSuite\Modules\<Name>`. **Adding a new module: follow `docs/how-to-add-module.md` — covers DB table, settings, sidebar menu, top-level admin tab, module-owned REST controller, and React screen with full templates.**

**Inventory Manager module (`modules/inventory-manager/`, #302):** endpoint `inventory` (React app; stock list and movement log), permission area `inventory` with actions view, edit and export.
  - The stock list (`StockRepository`) holds published products and variations that carry stock or a stock status, with or without stock management: stock-managed simple-type products, unmanaged simple-type products, and variations that manage their own stock or have none. A variable parent is listed only when it manages stock, and then only the variations with their own stock are listed beside it. Grouped, external, draft and private products are never listed. Each item carries `managed`; unmanaged items return `''` for `stock_qty`, `low_stock` and `low_stock_amount`.
  - "Low" has one meaning everywhere: the product's own low-stock amount, else WooCommerce's store-wide `woocommerce_notify_low_stock_amount` (`wc_get_low_stock_amount()`). The module has no threshold setting of its own. The low-only filter and the banner total count managed items only.
  - `GET /inventory` and `GET /inventory/export` share `search`, `stock_status` (the stored status), `low_only`, `orderby` (`name`|`stock`) and `order` (`asc`|`desc`), default name ascending. Items without a quantity sort last. The screen keeps these in the address as `search_by`, `stock_status`, `low_only`, `sort`, `dir` and `pg`.
  - `POST /inventory/{id}/stock` takes any of `RestController::ITEM_FIELDS` and returns the fresh item. Managed items take `qty`, `low_stock_amount` (empty clears it) and `backorders` (`no`|`notify`|`yes`); unmanaged items take `stock_status` only. A field that does not apply refuses the whole request with a 400 (`storesuite_stock_not_managed` / `storesuite_stock_managed`), and no route switches stock management on.
  - `POST /inventory/bulk` changes managed items only and returns `updated` and `skipped`.
  - All writes need Inventory edit.
  - `GET /inventory/export` (Inventory export) streams every matching item as CSV, read in batches (filter `storesuite_inventory_export_batch_size`). Its columns are ID, Product, SKU, Type, Stock managed, Status, Stock, Low threshold and Backorders, with text cells escaped against formulas as in the Customer CRM export.
  - Movement log (`StockLog`, behind the "Record stock movement log" setting and its retention purge): `GET /inventory/log` filters by `product` and `type`, and each row carries `change_type_label` from `StockLog::type_labels()`.
    - Types: `manual`, `bulk`, `adjustment` (caught from WooCommerce's stock hooks, with the quantity before the change), `order_reduce`, `order_restore`, and `status`. A `status` row is a stock-status change made through the item route; it has empty quantities and `old -> new` in `note`.
    - The log view keeps `type` and `product_id` in the address; each stock row's "View history" link opens it.
  - Bell: core `includes/Notification/` records `low_stock` and `out_of_stock` notices from WooCommerce's `woocommerce_low_stock` / `woocommerce_no_stock` events. Those fire only for stock-managed items, on order stock changes. These notices are recorded whether or not the module is active, behind the `storesuite_notification_stock` setting.
    - Each product gets one notice per state; the `_storesuite_stock_notice` product meta tracks it and is reset when stock rises above the threshold.
    - The link opens the stock list searched to the product while the module is active, else the product's dashboard edit page.

**Module settings in the admin Settings screen (`Module/SettingsRegistry.php`, #279):** runnable modules with `has_settings()` and a schema get a section at `#/settings/{slug}` (sidebar metadata from `Module::get_settings_section()`: `label`, `title`, `description`, `icon`, `priority`), listed after the built-in sections. A schema field with `'section' => 'general'|'pagination'|'ai'|'notifications'` renders in that built-in section instead (Customer CRM's `per_page` is under Pagination). Values stay in each module's storage (`get_settings()` / `update_settings()`), never `storesuite_settings`. Integrations that are not modules use the `storesuite_settings_sections` (an `option` key makes the section own an option) and `storesuite_settings_fields` filters. `GET /modules` adds each module's `settings_route`; the Modules screen shows a Settings button only on active, unblocked modules. Field types: `toggle`, `select`, `number`, `text`, `textarea`. `docs/storesuite-pro/` (Store Note) is the companion-plugin reference: settings declared in PHP, no admin script.

### Two Separate Frontend Stacks

1. **Admin Settings Page (React):** Entry point `src/admin.js` includes module list and settings routes and builds to `assets/build/admin/script.js`. Uses `@wordpress/components`, `@wordpress/api-fetch`, `@heroicons/react` for icons, React Router DOM (hash routing). Top navigation (`Layout.js`): **Settings**, tabs from active modules' `admin_tabs`, **Modules**, **Changelog**. Routes:
   - `/settings` → `SettingsLayout` — 220px sidebar (`<nav aria-label="StoreSuite settings">`) + content up to 800px at ≥782px; below that a "Settings section" select replaces the sidebar. Sections:
     - `/settings/general` → `GeneralSettings` — dashboard page selector, sidebar branding, admin access toggle
     - `/settings/appearance` → `ColorsSettings` — predefined palettes and custom color pickers
     - `/settings/pagination` → `PaginationSettings` — items-per-page controls
     - `/settings/ai` → `AISettings`, `/settings/notifications` → `NotificationsSettings`
     - `/settings/:slug` → `ModuleSettingsSection` — module and integration sections from `GET settings/sections`; explains an inactive module or an unknown slug
   - `/modules` → `ModulesSettings` (toggles; toggling a schema-only module updates Settings in place via the `storesuite:modules-changed` event, only modules with `admin_tabs` reload), `/changelog`
   - `/` and `/settings` redirect to `/settings/general`; the old `/appearance-settings`, `/pagination-settings`, `/ai-settings`, `/notifications-settings` and `/modules/{slug}` addresses redirect to their `/settings/*` routes. The wp-admin bar links use `#/settings/general` and `#/settings/appearance`.
   - `SettingsContext` holds core `settings`, the settings `registry`, the `modules` list and `saveSettings()`; built-in sections render injected module fields with `<SchemaFields fields={ injected } />` from `useInjectedFields()` and save them with `injected.save( coreValues )`. The sidebar, routes and old-address redirects of the built-in sections all come from `src/Components/coreSections.js`.

   Styled with `@wordpress/components` built-in styles and plain CSS (`LayoutStyles.css`). Webpack config in `webpack.config.js` extends `@wordpress/scripts`.

   **Header:** `SettingsHeader` renders the top bar with title, subtitle, and an `actions` slot. The header currently shows a **Documentation** (secondary) and **Support Me** (primary, links to `https://buymeacoffee.com/aiarnob`) button.

   **Nav:** top tabs in `Layout.js` and the Settings sidebar in `SettingsLayout.js` are `NavLink`s with heroicons; module section icons come from `sectionIcons.js` (icon keys such as `users`, `inventory`, `document`; unknown keys get the puzzle icon).

   **Icons:** All heroicons are re-exported from `src/Components/icons.js` (24/outline). Add new icons there before importing elsewhere.

2. **Frontend Dashboard (jQuery + vanilla JS):** Located in `assets/frontend/`. Scripts include `script.js` (main), `form-handler.js` (CRUD forms with SweetAlert2), `order.js` (order management with selectWoo), `product.js` (product forms). Templates rendered server-side via PHP. Localized data passed via `wp_localize_script()` under `storeSuiteFormHandler`, `StoreSuite_Order`, `StoreSuite_Product` globals.

### Template System (`templates/`)

WooCommerce-style template overrides: checks theme's `my-storesuite/` directory first, falls back to plugin templates. Template loading via `storesuite_get_template_part()` in `includes/functions.php`. Path overridable via `storesuite_set_template_path` filter.

### URL Routing (Frontend Dashboard)

The dashboard page (created on activation with `[storesuite_dashboard]` shortcode) uses WordPress rewrite endpoints. Each sub-page (products, orders, categories, tags, brands, coupons, edit-account-details) is a rewrite endpoint. Pagination uses custom rewrite rules (e.g., `storesuite-dashboard/products/page/2`). The `Rewrites` class resolves conflicts with WooCommerce My Account `orders` query var.

### Key Constants

- `STORESUITE_FILE`, `STORESUITE_PLUGIN_FILE` — main plugin file path
- `STORESUITE_DIR`, `STORESUITE_INC_DIR`, `STORESUITE_TEMPLATE_DIR` — directory paths
- `STORESUITE_PLUGIN_URL`, `STORESUITE_PLUGIN_ASSET` — URL paths for assets
- `STORESUITE_PLUGIN_VERSION` — current version string
- `STORESUITE_LOAD_STYLE`, `STORESUITE_LOAD_SCRIPTS` — can be set to `false` to disable default asset loading

## Coding Standards

- WordPress Coding Standards enforced via PHPCS (`phpcs.xml`)
- PHP 7.4+ minimum, text domain: `storesuite`. The floor is enforced three ways: `PHPCompatibilityWP` in `phpcs.xml` at `testVersion 7.4-`, `config.platform.php` pinned to `7.4.33` in `composer.json` (so `composer update` never locks 8.x-only packages), and a PHP 7.4 leg in the PHPUnit CI matrix. Raising it means bumping `Requires PHP` in both `readme.txt` and the `storesuite.php` header together with all three.
- All functions/hooks/options prefixed with `storesuite_`
- `wc_clean` registered as a custom sanitizing function in PHPCS config
- Yoda conditions disabled, strict comparisons enforced as errors
- File naming convention rule disabled (allows PSR-4 class filenames)
- WordPress `wp-scripts` handles JS/CSS linting

## CI/CD

GitHub Actions (`.github/workflows/deploy.yml`) triggers on git tag push: installs with `--no-dev`, builds assets, creates ZIP via rsync + `.distignore`, uploads as GitHub release artifact, and deploys to WordPress.org via SVN.

## Agent skills

### Issue tracker

Issues are tracked in GitHub Issues on `aminurislamarnob/storesuite` via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

Default vocabulary: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: `CONTEXT.md` + `docs/adr/` at the repo root (created lazily by `/domain-modeling`). See `docs/agents/domain.md`.
