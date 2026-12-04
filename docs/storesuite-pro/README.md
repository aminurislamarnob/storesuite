# StoreSuite Pro companion example

This folder is a complete WordPress plugin. **Store Note** lets an administrator
keep a short handoff note in its own section of StoreSuite's Settings screen.
It demonstrates how Pro can ship separately while sharing StoreSuite's Modules
and Settings screens, with settings declared in PHP and no browser script.

## Install

1. Activate WooCommerce and the StoreSuite build from this branch on a test
   site. The example needs the StoreSuite module collection action and the
   unified Settings screen (`#/settings/*`). It checks for both features
   because older builds can have the same plugin version.
2. Copy this entire folder to `wp-content/plugins/storesuite-pro/` and activate
   **StoreSuite Pro** in WordPress. For an uploadable ZIP, run
   `zip -r /tmp/storesuite-pro.zip storesuite-pro` from the repository's
   `docs/` directory, then upload it through **Plugins → Add New → Upload
   Plugin**.
3. Open **WooCommerce → StoreSuite → Modules** and enable **Store Note**.
   Choose **Settings** on its card (or **Settings → Store Note** in the
   sidebar, `#/settings/storesuite-pro-store-note`), write a note, and save.

There is no build step: StoreSuite renders the section from the module's PHP
schema. Installing the example requires WordPress 6.9+, PHP 7.4+, and
WooCommerce 10.4.3+.

## How the plugins fit together

| Owner | Responsibility |
|---|---|
| StoreSuite | Collects bundled and Pro modules, saves selections, boots enabled modules, and renders their settings on its Settings screen. The settings routes require `manage_options`. |
| StoreSuite Pro | Checks compatibility and contributes the modules it ships. Each module keeps its PHP, any browser script, and cleanup code in its own directory. |
| Store Note | Declares its sidebar entry (`get_settings_section()`) and one `textarea` field (`get_settings_schema()`). It sanitizes the note and stores it in its own WordPress option. |

StoreSuite fires `storesuite_collect_modules` before module startup.
[`storesuite-pro.php`](storesuite-pro.php) listens for that action and loads
each Pro `module.php`. The module passes the bootstrap path to StoreSuite
so the shared loader can find an `assets/build/admin.js` in the Pro plugin
when a module ships one; Store Note does not need one.

Disabling Store Note removes its Settings section without a page reload and
preserves its text. Deactivating the
Pro plugin keeps its settings and module selections, so enabled modules can
return when Pro is reactivated. Deleting Pro through WordPress removes notes
and selections owned by this package. On multisite, cleanup runs for every
site in the installation.

## Add a Pro module

1. Create a directory under `modules/` with a unique
   `storesuite-pro-` prefix. Use the directory name as the stable module slug.
2. Add a `module.php` that returns a StoreSuite module instance and passes
   its own `__FILE__` to the constructor. StoreSuite Pro discovers it
   automatically.
3. For editable settings, return `true` from `has_settings()`, a schema from
   `get_settings_schema()` and the sidebar entry from
   `get_settings_section()`, and sanitize writes in `update_settings()`. The
   section appears at `#/settings/<slug>`; a field with
   `'section' => 'general' | 'pagination' | 'ai' | 'notifications'` appears
   in that built-in section instead. Link to `#/settings/<slug>`, never to
   `#/modules/<slug>`.
4. Only for a screen a schema cannot express, return the tab path from
   `get_admin_tabs()` and register the matching route in
   `assets/build/admin.js`. List its WordPress script dependencies and version
   in `admin.asset.php`. Don't repeat settings on that screen.
5. Put permanent data cleanup in the module's `uninstall.php`. Keep the
   cleanup executable with StoreSuite disabled. Reserve module deactivation
   for stopping runtime work so a temporary toggle preserves settings.

A commercial release can check its own license or entitlement before
contributing modules. The example registers every module shipped with the
companion.
