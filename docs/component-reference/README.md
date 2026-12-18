# StoreSuite Component Reference

`docs/component-reference/` serves a local contributor page that renders StoreSuite's shared dashboard template parts, CSS tokens, and frontend scripts against in-memory fixture data. No logged-in store account is required and no database writes are made.

## Open locally

From the plugin root (either inside `wp-content/plugins/storesuite` or a git worktree created from it):

```bash
php -S 127.0.0.1:8777 -t docs/component-reference docs/component-reference/router.php
```

Then open <http://127.0.0.1:8777>.

If your checkout is outside a WordPress directory tree, point `STORESUITE_COMPONENT_REFERENCE_WP_PATH` at a local WordPress install where StoreSuite and WooCommerce are active:

```bash
STORESUITE_COMPONENT_REFERENCE_WP_PATH=/path/to/wordpress \
  php -S 127.0.0.1:8777 -t docs/component-reference docs/component-reference/router.php
```

`router.php` loads `storesuite_get_template_part()` from WordPress while forcing every template part and `/assets/frontend/*` file to resolve from the current checkout. It renders as the site's first administrator, because shared templates show only the controls the current user holds.

## Verify through visible controls

1. **Theme and narrow viewports**
   - Click **Toggle dark mode** in the top bar to switch `data-theme` between `light` and `dark`.
   - Resize the browser across `1536 × 900` and `1440 × 900` (desktop), `1024 × 768` and `834 × 900` (tablet), and `390 × 844` and `320 × 720` (phone). Confirm **Add category** and **Add order** sit in the list toolbar above `1024 px` and move beside their section headings at `1024 px` and narrower, **Filter** becomes icon-only while keeping its accessible label, and list rows stack into labeled cards at `767 px` and narrower without horizontal overflow.
2. **Categories toolbar, list states, and row actions**
   - Tab into **Search categories** in both light and dark modes to check the focus border and ring.
   - Open **Filter** (`Filter categories`), confirm focus lands on **Close**, and press `Escape` to restore focus to **Filter** or submit/reset a category filter.
   - Confirm **Apply** is disabled until at least one visible row (**Select item** or **Select all**) and **Delete** are selected. Click **Apply** to exercise the SweetAlert2 bulk-delete flow against the local fixture transport.
   - Change **Next list response** between **Sample categories**, **Empty collection**, and **Fail once**, then click **Run search** (or press `Enter` in **Search categories**) to verify:
     - **Loading**: `Loading categories…` with `aria-busy="true"` on the results region.
     - **Empty collection**: `No categories yet.` (`templates/not-found.php`).
     - **No matches**: `No matching categories.` when a search or filter matches zero items.
     - **Error + Retry**: `Could not load categories.` with **Retry** repeating the failed search/filter without clearing the input.
   - Focus **Actions for Drinkware**, press `Enter` or `Space` to open, `Tab` and `Shift+Tab` through **Edit**, **Quick edit**, and **Preview**, and `Escape` to close and return focus. Click **Quick edit** to open `templates/shared/list-quick-edit-modal.php` and update the sample row, or **Edit** to load the row into the long form.
3. **Orders `Search By` toolbar and icon/disabled row actions**
   - Enter text in **Search orders** (for example `alice@example.com`), switch **Search By** between **Customer Email** and **Order ID**, and click **Search** to verify criterion-scoped filtering and `No matching orders.`.
   - Open **Actions for order #1042** and **Actions for order #1043** to check icon-prefixed links (**View**, **Edit**, **Print invoice**) and the disabled **Refund issued** button (skipped by `Tab`).
   - Check an order row, pick **Change status to completed**, and click **Apply** to update its status badge and reset the bulk controls.
4. **Long-form sticky actions and short-form bottom actions**
   - Edit **Category name** or **Description** in **Long form with sticky actions** to reveal the floating **Unsaved changes** bar (`templates/shared/dirty-form-actions.php`). Click **Discard** to restore baseline values.
   - Clear **Category name** and click **Save** (in the sticky bar or at the bottom) to verify focus moves to **Category name** with an inline error message associated alongside its helper text.
   - Choose **Fail once** in **Next save response** and click **Save** to see **Save** and **Discard** disable during submission and retain unsaved edits when a save fails.
   - Submit **Short form with actions at the bottom** empty to verify inline validation on **Internal note**, then enter a note and use **Save note** and **Clear** while confirming the sticky bar stays hidden.

## Automated Playwright check

```bash
cd tests/pw
npx playwright test --config=component-reference.config.ts
```

In environments without Playwright's downloaded browser bundle, point `PW_CHROMIUM_PATH` at a local Chrome or Chromium binary.
