# StoreSuite Pro

This directory is a standalone WordPress companion plugin. StoreSuite owns
the module registry, activation state, and shared admin screen. Pro
contributes modules and owns their implementation, assets, and data.

## Start here

- For installation, packaging, and the module layout, read [README.md](README.md).
- For changes to the shared registry, startup order, REST contract, or asset
  loader, read the [StoreSuite module architecture](../module-system-architecture.md)
  when working in the StoreSuite repository. When the sample is installed
  separately, inspect the corresponding files in the active StoreSuite plugin.
- Use [Store Note](modules/storesuite-pro-store-note/module.php) as the example
  for a module with an admin tab and stored settings.

## Registration and lifecycle

- Keep the dependency headers in `storesuite-pro.php` and preserve PHP 7.4
  compatibility. Check for the StoreSuite registration and asset-loading
  features before loading classes that extend the StoreSuite base module.
  A version check alone can miss differences between builds.
- Give each module a stable `storesuite-pro-*` slug matching its directory
  name. Return its module instance from `modules/<slug>/module.php`, passing
  that file's `__FILE__` to the base constructor. The companion discovers
  module entry files during `storesuite_collect_modules`.
- Use `boot()` to register runtime hooks. StoreSuite calls it before its
  `init` priority 4 setup. Defer work that needs those StoreSuite classes
  until a later hook.
- Keep settings and module selections across deactivation. Put permanent
  data removal in the module's `uninstall.php` and keep that file runnable
  with StoreSuite disabled. The companion's root uninstall runs cleanup
  per site and removes only selections matching its own module directories.

## Admin integration

- Match `get_admin_tabs()` paths to routes registered through
  `storesuite_admin_routes`. Keep each module's admin script in
  `assets/build/admin.js` relative to its bootstrap and declare its
  WordPress script dependencies and version in `admin.asset.php`.
- Reuse the shared settings routes and Configure form for schema-driven
  settings. They require `manage_options`. Validate and sanitize writes
  in the module and return the persisted values. Render stored text as
  text and use the `storesuite-pro` translation domain.
- For a new REST route, set an explicit permission callback and test with a
  user who lacks the capability. For WooCommerce product or order writes,
  use WooCommerce CRUD and preserve HPOS compatibility.

## Verify changes

- Syntax-check changed PHP and JavaScript with `php -l` and `node --check`.
  Keep the sample installable from its folder or ZIP with the shipped assets.
- On a disposable WordPress site, enable the module from StoreSuite, open
  its tab, and verify any settings round trip. For lifecycle changes, verify
  that reactivation restores the saved selection and data. For uninstall
  changes, verify that the companion removes its own data and selections
  while preserving other modules' selections. Exercise cleanup on two sites
  when changing the multisite loop.
