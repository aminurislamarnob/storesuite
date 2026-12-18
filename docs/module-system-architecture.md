# Module System — Architecture & Implementation Notes

> Companion to `docs/how-to-add-module.md` (which is task-oriented).
> This document is reviewer-oriented: it walks every file the module
> system touches, explains the design decision behind it, and flags
> non-obvious behaviour. Treat it as a handover dossier — if you're
> the next developer maintaining or extending the module system, read
> this first.
>
> Source: PR [#143](https://github.com/aminurislamarnob/storesuite/pull/143).
> All file references exclude `docs/sample-module/staff-manager/` — that
> directory is kept as a worked example, not as code under review. (It was
> formerly `modules/staff-manager/`; it now lives outside `modules/` so the
> discovery glob no longer treats it as a live module.)

---

## Mental model

A StoreSuite **module** is a self-contained feature. StoreSuite discovers
bundled modules under `modules/*/module.php` and receives extension modules
through the `storesuite_collect_modules` action.

| State | Meaning |
|---|---|
| Saved selection | The site's `storesuite_active_modules` option stores the slugs the administrator selected, including slugs from temporarily absent providers. |
| Active | The slug is saved and currently registered. The Modules screen uses this state for its toggle. |
| Runnable | The module is active and all plugins declared by `get_requires()` are active. StoreSuite boots these modules and enqueues their admin assets. |

A selected module with a missing requirement stays active in the Modules
screen and displays the missing plugin. Its runtime resumes on a subsequent
request once its requirements are met.

The system is intentionally additive: adding or removing a module never
requires editing the core orchestrator, the REST controller, the React
entry, or webpack config. A single core abstract class + a single core
manager + a single REST controller + a single React filter handle
everything.

---

## File-by-file walkthrough

### `includes/Abstracts/Module.php` (NEW)

**Purpose.** The contract every module implements. Defines the lifecycle
(`activate`, `deactivate`, `boot`), the metadata accessors (`get_slug`,
`get_name`, `get_description`, `get_version`), and the optional hooks
modules can override to expose configurable settings, contribute top-nav
tabs, or enqueue their own React bundles.

**Key methods.**

| Method | Required? | When called |
|---|---|---|
| `get_slug()` | ✅ | Whenever the registry needs to key/look up the module. |
| `get_name()` | ✅ | Modules screen card title. |
| `get_requires()` | optional | Used by the Manager to check required plugins by plugin basename, such as `woocommerce/woocommerce.php`. |
| `boot()` | ✅ | On `storesuite_loaded` for runnable modules. |
| `boot_always()` | optional | On `storesuite_loaded` for every discovered module, active or not, before `boot()`. Only for hooks that must stay in force while the module is off (Employee Manager keeps suspended staff signed out). |
| `grants_staff_access()` | optional | `Manager::grants_staff_access()`, behind `storesuite_staff_access_is_enabled()`. Return `true` if staff may use the dashboard while the module is active. |
| `get_deactivation_warning()` | optional | `ModulesController::prepare_module()` sends it as `deactivation_warning`; the Modules screen asks for confirmation with it before deactivating. Empty means no confirmation. |
| `activate()` / `deactivate()` | optional | After the Manager saves a changed selection. Use for schema setup, option seeding, or runtime cleanup. |
| `has_settings()`, `get_settings_schema()`, `get_settings()`, `update_settings()` | optional | `SettingsRegistry` reads them for runnable modules to build the Settings screen (`GET /settings/sections`) and to save `module_values` (`POST /settings`). The legacy `/modules/{slug}/settings` routes use them too. |
| `get_settings_section()` | optional | `SettingsRegistry` reads it for the sidebar entry of the module's own Settings section: `label`, `title`, `description`, `icon`, `priority`. |
| `get_admin_tabs()` | optional | When `ModulesController::prepare_module()` builds a response for a module whose plugin requirements are met. The controller sanitizes the result. Only for a custom React screen; settings do not need one. |
| `enqueue_admin_assets()` | optional override | `Assets::enqueue_admin_scripts` invokes it for runnable modules on the StoreSuite settings page. |

**Design notes.**

- The constructor takes `$file` (the bootstrap's `__FILE__`) because the
  base class can't compute its own path — the abstract lives under
  `includes/Abstracts/` while modules live under `modules/`. The
  bootstrap must pass `__FILE__` so `get_path()` / `get_url()` resolve
  to the module directory, not the abstract's.
- All optional methods have sensible no-op defaults so modules opt
  in to features. A module with only `get_slug`/`get_name`/`boot` is
  fully valid and will show up on the Modules screen with a working
  toggle.
- The default `enqueue_admin_assets()` looks for `assets/build/admin.js`
  relative to the module bootstrap file. The same loader works for bundled
  and extension modules. A matching `admin.asset.php` supplies the script
  version and dependencies. StoreSuite always adds `storesuite-admin-page`
  and `wp-hooks`.
- Bundled modules can still use the older `assets/build/script.js` entry.
  Inventory Manager overrides the admin loader so its legacy entry loads
  only on the frontend dashboard.

**Gotchas.**

- The default `update_settings()` includes `unset( $data )` to silence
  PHPCS's unused-parameter warning. Subclasses override the method
  entirely, so the param IS used in practice — don't be tempted to
  remove it from the signature.
- `update_settings()` is typed `array $data` — REST already coerces
  the incoming JSON to an array before calling, so this is safe.

---

### `includes/Module/Manager.php` (NEW)

**Purpose.** The Manager owns discovery, saved selections, runtime eligibility,
and activation and deactivation side effects.

**Key entry points.**

| Method | Used by |
|---|---|
| `discover()` | Triggered by the first `get_all()` call and cached for the request (reusing cloned prototypes across multiple `Manager` instances in one process). The normal boot path triggers it during `storesuite_loaded`. |
| `get_all()` | `ModulesController::get_items()` for the listing endpoint. |
| `get_active()`, `get_active_slugs()`, `is_active( $slug )` | Read saved selections for currently registered modules. |
| `get_missing_requirements( $slug )` | Lists inactive plugin dependencies for activation checks, runtime eligibility, and the Modules screen. |
| `get_runnable()` | Shared runtime query for `Manager::boot_active()` and `Assets::enqueue_active_module_assets()`. |
| `boot_active()` | Runs `boot_always()` on every discovered module, then `boot()` on runnable ones (on `storesuite_loaded`). |
| `grants_staff_access()` | Whether an active module lets staff into the dashboard (`storesuite_staff_access_is_enabled()`). |
| `activate( $slug )` / `deactivate( $slug )` | `ModulesController::activate_item()` / `deactivate_item()`. |
| `deactivate_all()` | Runs non-destructive `deactivate()` on every discovered module (called by `StoreSuite::deactivate()` and default `uninstall.php` to clear schedules while keeping data). |
| `uninstall_all()` | Runs destructive `uninstall()` on every discovered module during opt-in `uninstall.php`. |

**Design notes.**

- **Lifecycle wiring.** The constructor hooks `storesuite_loaded` to
  call `boot_active()`. The Manager itself is instantiated inside
  `StoreSuite::init_plugin()` **before** the `storesuite_loaded` action
  fires (see `includes/StoreSuite.php`) — that ordering is critical;
  if the Manager were constructed later, its hook would miss the
  action entirely.
- **Selection writes.** Both toggles start from the complete saved list
  and change only the requested slug. After a successful write, the
  Manager runs the module lifecycle method, flags rewrite rules for a
  flush, and fires `storesuite_module_activated` or
  `storesuite_module_deactivated`. A failed write returns `false` and
  skips these side effects.
- **Idempotency.** A repeated activation succeeds without another write
  or lifecycle call when the module's requirements are met. A repeated
  deactivation of a registered module also succeeds without side effects.
  Deactivation remains available when a selected module is blocked.
- **External module sources.** After discovering bundled modules,
  the Manager fires `storesuite_collect_modules` and passes a callable.
  Add-ons call it during the action with a module instance. Bundled
  modules have priority, and the first valid contribution for an
  available slug wins in WordPress callback order. The existing
  `storesuite_register_modules` filter runs afterwards and can add
  modules for unclaimed slugs.

**Extension lifecycle example.** The [StoreSuite Pro companion example](storesuite-pro/README.md)
shows registration, a working admin module, and independent uninstall.
If an extension plugin is disabled, its
modules disappear from the registry and the Modules screen. Toggling a
bundled module during that time preserves the extension's saved slugs.
When the extension registers the same slugs again, StoreSuite boots its
selected modules if their requirements are met. Returning to the registry
runs the normal boot path without replaying the activation hook.

The Manager tests cover both toggle directions, the return of an absent
provider, and failed selection writes in
[`tests/Module/ManagerTest.php`](../tests/Module/ManagerTest.php).

---

### `includes/REST/ModulesController.php` (NEW)

**Purpose.** Exposes the module registry over REST so the React admin
can read state, activate/deactivate, and read/write per-module settings.

**Routes.**

| Verb | Path | Handler | Returns |
|---|---|---|---|
| GET | `/storesuite/v1/modules` | `get_items()` | Registered modules with `{slug, name, description, version, active, missing_requirements, has_settings, settings_route, admin_tabs, deactivation_warning}`. |
| POST | `/storesuite/v1/modules/{slug}/activate` | `activate_item()` | Updated module entry. 404 for an unknown slug. 400 for missing requirements or a failed selection write. |
| POST | `/storesuite/v1/modules/{slug}/deactivate` | `deactivate_item()` | Updated module entry. 404 for an unknown slug. 400 for a failed selection write. |
| GET | `/storesuite/v1/modules/{slug}/settings` | `get_settings()` | `{schema, values}`. 400 if module exists but `has_settings()` returns false. Legacy: the admin app now uses `/settings/sections`. |
| POST | `/storesuite/v1/modules/{slug}/settings` | `update_settings()` | Updated `{schema, values}`. Body shape: `{ values: { ... } }`. Legacy: the admin app now posts `module_values` to `/settings`. |

The `active` field represents the administrator's selection.
`missing_requirements` lists inactive plugin basenames. The controller
returns an empty `admin_tabs` array when requirements are missing.
`settings_route` is where the module's settings live in the admin app
(`SettingsRegistry::get_module_settings_route()`): `/settings/{slug}` when it
has fields without a built-in `section`, else the first built-in section its
fields join (e.g. `/settings/pagination`), and `null` when it has no settings
or its required plugins are missing. An
activation request blocked by a dependency returns
`storesuite_module_requirements_unmet` with the basenames in `data.missing`.

**Security model.**

- All routes gated by `current_user_can( 'manage_options' )` — same
  gate as the existing `SettingsController`. Cookie auth + REST nonce
  handled automatically by `apiFetch`.
- Slug regex `[A-Za-z0-9_\-]+` prevents path traversal at the route
  layer.
- Manager validates against `isset( $modules[ $slug ] )` before any
  side effect, returning 404 for unknown slugs.

**Critical helper: `sanitize_admin_tabs()`.**

Third-party modules can return arbitrary shapes from `get_admin_tabs()`.
`sanitize_admin_tabs()` whitelists each entry before the React app sees
it:

- Each entry must be an array with non-empty string `to` and `label`.
- `to` must start with a single `/` (React Router relative path);
  paths starting with `//` are rejected to prevent protocol-relative
  off-site escapes.
- `to` must not contain `<`, `>`, `"`, `'` (defense in depth).
- Only `to` and `label` keys survive — extras are stripped.

This is the boundary that protects the SPA from malformed module input.
**Do not bypass it** by passing `$module->get_admin_tabs()` directly to
the response anywhere else; route everything through
`prepare_module()`.

**Settings flow.**

The legacy settings routes resolve a registered module by slug and check
`has_settings()`. They stay for existing REST clients; the admin app reads
and saves module settings through `SettingsRegistry` (next section).

`update_settings()` accepts `$request->get_json_params()['values']` and
delegates to `Module::update_settings()`. The module owns its sanitizer
(see `Settings::sanitize_field()` in any concrete module). The
controller doesn't know or care about field shapes — that's a deliberate
separation: schema lives in the module, validation lives in the module,
the controller just shuttles data.

**Gotchas.**

- The `args` block on the activate/deactivate routes only declares the
  type of `slug` — it doesn't enforce a pattern; the URL regex does.
- `get_settings()` and `update_settings()` are on the controller AND on
  the Module abstract. Don't confuse them — the abstract methods are
  what subclasses override.

---

### `includes/Module/SettingsRegistry.php` (NEW, #279)

**Purpose.** Decides what the admin Settings screen (`#/settings/*`) shows
besides the built-in settings, and routes saves back to whoever stores each
value. `SettingsController` uses it for two things:

| Verb | Path | What the registry does |
|---|---|---|
| GET | `/storesuite/v1/settings/sections` | `get_payload()`: `{ module_sections, injected_fields, module_values }`. `manage_options` only. |
| POST | `/storesuite/v1/settings` | With a `module_values` body key (owner slug → values), `save()` hands each slice to its owner; the response adds the refreshed `module_values`. Core keys save to `storesuite_settings` as before, in the same request. |

**Placement.** Only runnable modules with `has_settings()` and a non-empty
schema take part. Each schema field goes to:

- the module's **own section** (`#/settings/{slug}`), sidebar entry from
  `get_settings_section()` with defaults (label = module name, title =
  "{name} Settings", description = module description, icon `puzzle`,
  priority 50); or
- a **built-in section** when the field declares
  `'section' => 'general' | 'pagination' | 'ai' | 'notifications'`
  (`INJECTABLE_SECTIONS`). Customer CRM's `per_page` uses
  `'section' => 'pagination'`, so it saves with the core page sizes. Appearance
  takes no injected fields; an unknown `section` value keeps the field in the
  module's own section.

A module whose fields are all injected gets no section of its own.
Sections sort by `priority`, then label, and always follow the built-in
sections in the sidebar.

**Storage stays with the owner.** Every field entry names its owner. A module
owner reads with `get_settings()` and writes with `update_settings( $slice )`,
which sanitizes and returns the stored values. Nothing is flattened into
`storesuite_settings`. Values for an unknown, inactive or blocked owner are
ignored. Deactivating a module only hides its settings; the stored values stay.

**Extension hooks** (for integrations that are not modules):

- `storesuite_settings_sections` — list of section definitions
  (`slug`, `label`, `title`, `description`, `icon`, `priority`, `option`).
  An integration has no module to store its values, so a section with an
  `option` key owns the values of fields whose `module_slug` is that slug; the
  registry stores them in that option, sanitized by field type
  (`SettingsRegistry::sanitize_value()`: toggles to bool, numbers clamped to
  `min`/`max`, selects limited to their options, text and textarea through
  `sanitize_text_field()` / `sanitize_textarea_field()`).
- `storesuite_settings_fields` — map of section slug (built-in or peer) to
  `array( 'module_slug' => owner, 'key' => setting key, 'field' => schema )`
  entries. Use it to inject a field into a built-in section or another
  section.

```php
add_filter( 'storesuite_settings_sections', function ( $sections ) {
	$sections[] = array(
		'slug'   => 'shipping-labels',
		'label'  => __( 'Shipping labels', 'my-plugin' ),
		'icon'   => 'document',
		'option' => 'my_plugin_shipping_labels',
	);
	return $sections;
} );

add_filter( 'storesuite_settings_fields', function ( $fields ) {
	$fields['shipping-labels'][] = array(
		'module_slug' => 'shipping-labels',
		'key'         => 'label_size',
		'field'       => array( 'type' => 'number', 'label' => __( 'Label size', 'my-plugin' ), 'default' => 4, 'min' => 1, 'max' => 10 ),
	);
	return $fields;
} );
```

**Boundary checks.** Section slugs must match `^[a-z0-9][a-z0-9_-]*$`, must
not shadow a built-in section and must be unique. A field must name a known
section and owner, its `type` must be in `FIELD_TYPES` (`toggle`, `select`,
`number`, `text`, `textarea`; anything else renders as `text`), a `link` URL
goes through `esc_url_raw()`, and a duplicate owner + key is dropped. Sections
left without fields are dropped.

**Gotcha.** PHP encodes an empty map as `[]`. The payload keeps arrays (PHP
tests read them with array access); `SettingsContext.js` reads either shape as
an object.

---

### `includes/Assets.php` (MODIFIED)

**What changed.** Added two things to the existing
`enqueue_admin_scripts()` method:

1. At the end of the `'woocommerce_page_storesuite' === $page->id`
   block, a call to `$this->enqueue_active_module_assets()`.
2. The helper `enqueue_active_module_assets()` walks
   `$container->modules->get_runnable()` and invokes
   `enqueue_admin_assets()` on each module.

**Why this shape.** Modules don't enqueue themselves on every request —
that would be wasteful and would also require every module to repeat
the "is this the storesuite settings page?" check. Centralising the
gate here means modules' default `enqueue_admin_assets()`
implementation just enqueues unconditionally; the gate happens once,
in core.

**Gotcha (real one — bit us during PR review).** The helper has the
guard:

```php
if ( ! isset( $container->modules ) ) {
    return;
}
```

PHP **does not** consult `__get()` for `isset()` — it consults
`__isset()`. Before commit `2396dd4` added `__isset()` to
`StoreSuite.php`, this guard always returned `false`, silently
skipping every module's bundle enqueue. The visible symptom was
"`/staff-manager` routes to a blank fallback because no React route
is registered." The fix is upstream in `StoreSuite.php` — keep that
in mind if you ever add similar `isset()` guards on container
services elsewhere.

---

### `includes/StoreSuite.php` (MODIFIED)

**What changed.** Three additions to the singleton:

1. **`__isset()` magic method.** Companion to the existing `__get()`.
   Required for the `isset( $container->modules )` guard in
   `Assets::enqueue_active_module_assets()` (and any future similar
   guards) to work. Without it, `isset()` on a magic container property
   always returns false.

2. **Module Manager instantiation inside `init_plugin()`,
   before `do_action( 'storesuite_loaded' )`.** The Manager hooks
   `storesuite_loaded` to call `boot_active()`. It must be constructed
   before the action fires, otherwise its hook never runs.

3. **`storesuite_modules_controller` registered in `register_rest_route()`
   and `init_classes()`.** Standard wiring for a new REST controller.

**Design notes.**

- The Manager is special-cased: it's instantiated in `init_plugin()`
  rather than in `init_classes()` (which runs later, on `init` priority
  4). That's because `storesuite_loaded` fires from `init_plugin()`
  itself, and the Manager must exist before that.
- Module boot runs on `plugins_loaded` through `storesuite_loaded`.
  Modules can register hooks here and defer calls that need classes
  created by StoreSuite on `init` priority 4. Extension plugins can
  subscribe to the collection action from their main plugin file and
  wait until that action to load their module classes.
- All other modules' controllers and services follow the existing
  pattern of being constructed in `init_classes()`.

**Gotcha.** The order inside `init_plugin()` is precise:

```php
$this->includes();
$this->init_hooks();
$this->container['modules'] = new Module\Manager();   // <- must be here
do_action( 'storesuite_loaded' );
```

Don't move the Manager construction into `init_classes()` thinking
it's "cleaner" — it'll break module booting.

---

### `src/admin.js` (MODIFIED)

**Purpose.** Mounts the React admin app. After the refactor, this file
owns the runtime route registry.

**Key pieces.**

- **Routes.** `#/` and `#/settings` redirect to `#/settings/general`.
  `#/settings` renders `SettingsLayout` with the built-in sections
  (`general`, `appearance`, `pagination`, `ai`, `notifications`) and
  `#/settings/:slug` (`ModuleSettingsSection`) for module and integration
  sections. `#/modules` and `#/changelog` render without the Settings sidebar.
  Old addresses redirect with `replace`: `#/appearance-settings`,
  `#/pagination-settings`, `#/ai-settings`, `#/notifications-settings` →
  `#/settings/*`, and `#/modules/{slug}` → the module's `settings_route`.
- `collectModuleRoutes()` — calls
  `applyFilters( 'storesuite_admin_routes', [] )` and validates each
  entry has a string `path` and a function `element`. Bad entries are
  silently dropped (matches what the PHP boundary does for
  `admin_tabs`).
- `NotFound` component — rendered as a catch-all `<Route path="*">`
  inside Layout. Shows the unmatched path, a link back to Modules,
  and a hint about running `npm run build`. Replaces what used to
  be a hard-to-debug blank page.
- The App mounts via `domReady`-style `DOMContentLoaded` listener.
  Module bundles, enqueued as deps of the core script (loaded after
  it but before DCL), have already called `addFilter` by the time
  the App reads `applyFilters` at mount.

**Why `@wordpress/hooks` instead of a bespoke registry.**

An earlier iteration used `window.StoreSuite.registerScreens()`. The
`wp.hooks` filter pattern is what Dokan Pro uses (see
`dokan-dashboard-routes`) and what `@wordpress/plugins`,
`@wordpress/data`, etc. use everywhere in the WP ecosystem. Benefits:

- Any script (bundled or inline) can hook in without learning a
  StoreSuite-specific API.
- `wp-hooks` is now a declared dependency in every module's
  `script.asset.php` (auto-generated by `@wordpress/scripts`) and
  externalized to `window.wp.hooks` — no duplication across bundles.
- Third-party developers already know the API.

**Gotchas.**

- `collectModuleRoutes()` runs in the App component body, so it
  re-evaluates on every render. That's fine: `applyFilters` is cheap
  and the route list doesn't change between renders in practice.
  Don't `useMemo` it — the simplicity is worth more than the
  micro-optimization.
- If a module bundle isn't loaded (PHP didn't enqueue, file missing,
  etc.), its `addFilter` never runs, `applyFilters` returns `[]`,
  and the URL falls through to `NotFound`. The fallback's copy
  explicitly mentions `npm run build` because that's the most
  common cause during development.

---

### `src/Components/Layout.js` (MODIFIED)

**What it renders.** The top navigation (`<nav aria-label="StoreSuite">`):
**Settings** (`/settings`, active on every Settings section), then tabs from
active modules' `admin_tabs`, then **Modules** and **Changelog**. Settings
sections are not top-level tabs; they live in the Settings sidebar
(`SettingsLayout.js`).

**Where the data comes from.** Layout reads `modules` and `isLoading` from
`SettingsContext`, which fetches `/storesuite/v1/modules` together with
`/settings/sections` and refetches both on the `storesuite:modules-changed`
window event. Tab visibility updates without a full reload. The REST response
suppresses tab entries for blocked modules.

**Gotcha.** `MODULES_CHANGED_EVENT` is defined in `SettingsContext.js`.
Import the constant from there; don't duplicate the string.

---

### `src/Components/ModulesSettings.js` (NEW)

**Purpose.** The "Modules" tab. Renders the discovered modules as a
responsive card grid with name, version badge, description, and an
activation toggle. The toggle reflects the saved selection.

**Key behaviours.**

- Per-card busy state (`busySlug`) so flipping one toggle doesn't
  block others.
- The toggle shows missing plugin requirements. A blocked inactive
  module cannot be activated from the screen. A blocked active module
  can still be deactivated.
- On successful toggle:
  1. Updates the local `modules` state with the response.
  2. Dispatches `storesuite:modules-changed`, so `SettingsContext`
     refetches the modules list and the settings registry: the Settings
     sidebar, injected fields and top-nav tabs update in place.
  3. Only when the module returns `admin_tabs` (a custom React screen),
     schedules a `window.location.reload()` after 600ms: PHP enqueues
     module bundles on page load, so a newly active module's screen isn't
     reachable until the next page load. Schema-only modules never reload.
     The 600ms delay lets the snackbar render before the reload.
- Snackbar on success (green check icon) or error (red exclamation
  icon).

**Layout decisions.** Cards use `grid-template-columns: repeat(auto-fill,
minmax(320px, 1fr))` so the grid reflows from one column to four-plus
based on viewport width. Active cards get a subtle green border accent
via the `.is-active` class.

Each active, unblocked module with a `settings_route` gets a **Settings**
shortcut (`href="#{settings_route}"`, accessible name "{Module} settings").
Inactive and blocked modules show no shortcut; their Settings address
explains how to turn them on instead.

---

### Settings screen components (#279)

**`src/context/SettingsContext.js`.** One provider for the whole app:
core `settings` (from `GET /settings`), the `registry`
(`GET /settings/sections`), the `modules` list (`GET /modules`), `isLoading`,
`isSaving`, `saveSettings( data, message )` (resolves to `true`/`false`; a
`module_values` key in the response updates `registry.module_values`, never
`settings`). The registry and modules list reload on the
`storesuite:modules-changed` window event.

**`src/Components/coreSections.js`.** The built-in sections in sidebar order
(`slug`, `label`, `icon`, `Screen`, and `legacyPath` for the old
`#/{name}-settings` address). The sidebar, the `#/settings/{slug}` routes in
`admin.js` and the old-address redirects are all built from it.

**`src/Components/SettingsLayout.js`.** Two columns at 782px and wider:
a 220px sidebar (`<nav aria-label="StoreSuite settings">`, built-in sections
then `registry.module_sections`, each with its icon) and content up to
800px. Below 782px the sidebar is hidden and a "Settings section"
`SelectControl` switches sections. The content column is a CSS container so
forms (colors, pagination grid) stack by their own width.

**`src/Components/ModuleSettingsSection.js`** (`#/settings/:slug`). Renders
a registry section with the same header card + body card frame as the
built-in sections, saving with `saveSettings( { module_values } )`. When the
slug is a known module that is not runnable it explains how to turn it on
(or which plugins it needs) and links to `#/modules`; a runnable module whose
fields are all injected redirects to its `settings_route`; anything else shows
"Settings section not found".

**`src/Components/SchemaField.js` + `src/hooks/useModuleFields.js`.** The
schema renderer shared by module sections and injected fields:

| Schema `type` | React control |
|---|---|
| `toggle` | `ToggleControl` |
| `select` | `SelectControl` (options from `field.options`) |
| `number` | `TextControl` with `type="number"`, `min`, `max`, `placeholder` |
| `textarea` | `TextareaControl` |
| `text` (default) | `TextControl` |

A field `link` (`{ url, label }`) renders under the control. Toggle values
and defaults reach the app as booleans: `SettingsRegistry` decides which
stored values mean "off". The registry only sends the schema keys the app
reads (`SettingsRegistry::FIELD_KEYS`).
`useModuleFields( entries )` keeps unsaved edits; its `save( data )` saves
`data` and the entries' values (`module_values`) in one request.
`useInjectedFields( section )` gives a built-in section (General, Pagination,
AI, Notifications) the fields injected into it: render them with
`<SchemaFields fields={ injected } />` and submit with
`injected.save( coreValues )`. The AI section keeps injected fields
editable while no AI provider is connected.

**`src/Components/sectionIcons.js`.** Maps registry icon keys (`puzzle`,
`users`, `inventory`, `archive`, `document`) to heroicons; unknown keys get
the puzzle icon. Add a key there when a section needs a new icon.

---

### `src/Components/icons.js` (MODIFIED)

**What changed.** Re-exports the heroicons the admin app uses, including
`PuzzlePieceIcon` (Modules tab, module cards, default section icon) and the
icons behind `sectionIcons.js`.

**Why this file exists at all.** Centralising icon imports gives one
place to audit which icons we ship and lets tree-shaking work
consistently. Don't import heroicons directly in component files
unless you're inside a module bundle (where this file isn't
reachable).

---

### `src/Components/LayoutStyles.css` (MODIFIED)

**What was added.** Four blocks at the bottom of the file:

1. **Modules grid** (`.storesuite-modules-grid`,
   `.storesuite-module-card*`). Responsive grid + card chrome + active
   state accent.
2. **Per-card footer** (`.storesuite-module-card__footer`,
   `.storesuite-module-card__actions`). Toggle + Settings shortcut, pinned
   to the bottom edge of the card so footers line up across a row. Outline
   heroicons inside WordPress buttons get `fill: none`.
3. **Settings layout** (`.storesuite-settings-layout`,
   `.storesuite-settings-nav`, `.storesuite-settings-switcher`,
   `.storesuite-settings-content`). The 220px + 800px grid, the sidebar
   links (`aria-current="page"` highlighted), the mobile switcher below
   782px, and container queries for the content column.

The CSS follows the existing file's flat-section convention — no
preprocessor, no nesting, plain selectors prefixed `.storesuite-`.

---

### `webpack.config.js` (MODIFIED)

**What changed.** Three additions:

1. **Module entry auto-discovery.** Globs `modules/*/src/index.js` and
   adds an entry per match. The entry **key** uses `../../` (e.g.,
   `'../../modules/inventory-manager/assets/build/script'`) so the output,
   normally written under `assets/build/`, escapes that directory and
   lands inside the module's own `modules/<slug>/assets/build/script.js`.
   This trick is borrowed from Dokan Pro's `webpack-entries.js` and
   keeps modules portable — distributing a module folder includes its
   own build artifacts.

2. **`@storesuite/components` alias.** Resolves to `src/Components/`.
   Module bundles can import from this stable path today (currently
   bundled and tree-shaken per module) and the same imports will
   keep working if/when the alias is later flipped to a webpack
   external. No module source changes required at that point.

3. **No change to externals.** The existing `@woocommerce/*` mappings
   are untouched. `@wordpress/scripts` already externalizes
   `@wordpress/*` to `window.wp.*` so module bundles don't duplicate
   them.

**Why glob discovery vs. manual entries.** Dokan Pro maintains a
hand-curated `webpack-entries.js` listing every module bundle. That's
viable when modules ship from a separate Pro repo (lite-vs-pro split),
but for a single-product plugin like StoreSuite, glob discovery means
adding a module never requires editing webpack config. The trade-off
is that adding a module requires restarting `npm run start` so the
config re-reads.

**Gotchas (real ones, from PR iteration).**

- The first attempt used `'../modules/<slug>/...'` (single `../`) and
  the output landed at `assets/modules/<slug>/assets/build/script.js`
  — only one level up. Two levels is needed to escape `assets/build/`.
- `npm run start` (`webpack --watch`) does **not** reload
  `webpack.config.js`. If you change paths or add a new module while
  the dev server is running, restart it.

---

### `docs/how-to-add-module.md` (NEW)

**Purpose.** Build-by-numbers guide for adding a new module. Optimized
for AI agents and humans who already understand the architecture and
need a checklist with templates.

**Relationship to this document.** That doc is *task-oriented* (here's
how to do X). This doc is *reviewer-oriented* (here's why X is shaped
this way). Both are needed — keep them in sync when the underlying
code changes.

---

### `CLAUDE.md` (MODIFIED)

**What changed.** The Module system paragraph now ends with a pointer
to `docs/how-to-add-module.md` so future AI agents discover it from the
project's canonical entry point. No architectural change.

---

### `composer.lock` (MODIFIED)

Dependency refresh from a remote commit (`c11ee85`). Not architecturally
meaningful. Mentioned here only for completeness.

---

## Cross-cutting design themes

### 1. Module sovereignty

Each module owns its slice end-to-end: its PHP class, its DB schema, its
REST routes (optional), its React source, its CSS. Core never imports
from `modules/<slug>/`; the only edge that crosses into a module is the
abstract class extension and the optional `enqueue_admin_assets()`
default behaviour. Conversely, modules don't import from core `src/` —
they go through `@storesuite/components` or directly from
`@wordpress/*`.

### 2. Sensible boundary defaults

Every cross-trust boundary has a sanitizer:

- **REST input → PHP.** `Settings::sanitize_field()` enforces declared
  types per field. Unknown keys are dropped silently.
- **Module PHP → REST output.** `ModulesController::sanitize_admin_tabs()`
  whitelists `{to, label}` and rejects anything else.
- **PHP REST → React.** `collectModuleRoutes()` in `src/admin.js`
  validates each filter entry has a string `path` and function
  `element`. Bad entries are silently dropped.

Adding a new boundary? Add a new sanitizer.

### 3. WP-native extensibility primitives

We use `@wordpress/hooks` (not a bespoke `window.*` registry) for routes
because that's what every other WP-ecosystem plugin uses. We use the
existing `storesuite_dashboard_menus` filter for sidebar items because
that's what's already in place. We use option storage with
`storesuite_<slug>_*` keys (not custom tables for settings) because that's
the WP convention. None of this is novel — it's deliberately boring.

### 4. Build artifacts colocate with the module

The StoreSuite build emits bundled module assets into
`modules/<slug>/assets/build/`. An extension plugin builds and ships
its own files alongside each module's bootstrap. It can use the shared
admin loader by shipping `assets/build/admin.js` and its metadata.

This requires the `../../` entry-key trick in `webpack.config.js`. If
you're new and the path looks weird, that's why.

### 5. Settings toggle live; custom screens reload (deliberate)

Settings declared in PHP (`get_settings_schema()` +
`get_settings_section()`) need no browser code, so toggling such a module
updates the Settings sidebar and injected fields in place.

`ModulesSettings.js` reloads the page only after toggling a module that
returns `admin_tabs`. The reload is **not** about cache —
it's about loading the module bundle, which PHP can only enqueue on
the next page render. Without the reload, the user would click the
newly-visible "Staff" tab and route to a blank `NotFound` page because
the module's `addFilter` hasn't run. Prefer declarative settings; reach for
`get_admin_tabs()` only for screens a schema cannot express.

The reload is debounced by 600ms so the success snackbar renders
first. This is a small UX wrinkle we accepted in exchange for true
module isolation — see the "What you actually pay" section of the
performance writeup in PR discussion if curious.

---

## When you're modifying this code

### Adding a new abstract method to `Module.php`

1. Default to a no-op so existing modules don't break.
2. If the new method is called from the REST controller, surface it in
   `prepare_module()` so the React app sees it.
3. If it's called from PHP elsewhere (e.g., a frontend enqueue),
   add the call site to `Assets.php` or wherever appropriate, gated
   by the relevant page check.
4. Update `docs/how-to-add-module.md` §6 (extension points cheat sheet).
5. Update this document's "File-by-file" entry for `Module.php`.

### Adding a new REST route on `ModulesController`

1. Register the route in `register_routes()` with a
   `permission_callback`.
2. Add the handler method.
3. Reuse `resolve_settings_module()` style helpers if you need
   slug-validation boilerplate.
4. If the response surfaces module-provided data, route it through
   `prepare_module()` or a similar whitelisting helper — do not
   serialize raw module output.

### Adding a new field type to settings forms

1. Add it to `SettingsRegistry::FIELD_TYPES` and
   `SettingsRegistry::sanitize_value()` (the bundled modules and
   option-backed sections all sanitize through it).
2. Add a `case` in `renderControl()` in `src/Components/SchemaField.js`.
3. If it needs a schema key the app does not read yet, add the key to
   `SettingsRegistry::FIELD_KEYS`.
4. Document the new type in `docs/how-to-add-module.md` §3.4 and in the
   `get_settings_schema()` docblock in `includes/Abstracts/Module.php`.

### Adding a new built-in Settings section

1. Add an entry to `src/Components/coreSections.js` (slug, label, icon,
   screen component); the sidebar and route follow from it.
2. Add its slug to `SettingsRegistry::CORE_SECTIONS` so no module section
   can take it, and to `INJECTABLE_SECTIONS` if modules may add fields to it
   (render them with `<SchemaFields fields={ injected } />` from
   `useInjectedFields()`, save with `injected.save( coreValues )`).

### Adding a new built-in admin route

1. Add `<Route>` declaration in `src/admin.js` inside the Layout's
   children, **before** the module routes map. (Modules' filter-driven
   routes should not be able to shadow built-in routes.)
2. Add a `BUILT_IN_TABS` entry in `Layout.js` if it needs a top-nav
   tab. Decide whether module-injected tabs should sit before or after
   the new tab and update `modulesIndex` logic accordingly.
3. Add an icon to `src/Components/icons.js` (24/outline variant from
   heroicons).

---

## Open improvements (intentionally deferred)

Documented here so they don't get lost:

1. **Cleanup for retired bundled modules.** StoreSuite's root
   `uninstall.php` preserves data by default (running `deactivate_all()` to
   clear scheduled jobs) and runs `uninstall()` for modules it discovers in its
   bundled directory when **Delete all data on uninstall** is enabled. Extension
   plugins own their uninstall routines. Data from a module removed from the
   bundled directory would need a separate cleanup path.
2. **Cross-module Redux store registration.** Dokan Pro registers a
   `@wordpress/data` store per module (e.g., `dokan/vendor-staff`).
   Premature for StoreSuite today; revisit when modules need to share
   state.
3. **Version and module dependencies.** `Module::get_requires()`
   handles active WordPress plugins by basename. Minimum plugin
   versions and dependencies on other StoreSuite modules are future
   extensions.
4. **Component-extraction alias as a runtime external.** Today,
   `@storesuite/components` bundles core components into every module
   that uses them. The alias is set up so that flipping to an
   external (via `@wordpress/dependency-extraction-webpack-plugin` or
   a hand-written external mapping) is a one-line change — no module
   source updates required.

---

## Reading order for new maintainers

If you've never touched this code, read in this order:

1. `docs/how-to-add-module.md` — get a concrete example fixed in your
   head.
2. `includes/Abstracts/Module.php` — the contract.
3. `includes/Module/Manager.php` — how the contract is honored.
4. `includes/REST/ModulesController.php` — how it's surfaced to the UI.
5. `includes/Module/SettingsRegistry.php` — how module settings reach the
   Settings screen.
6. `src/admin.js` + `src/context/SettingsContext.js` +
   `src/Components/SettingsLayout.js` + `src/Components/ModuleSettingsSection.js`
   + `src/Components/ModulesSettings.js` — the UI itself.
7. `webpack.config.js` — the magic that makes module bundles ship.
8. This document — to understand *why* anything looks the way it does.
