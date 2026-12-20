# Opt-In Modules in StoreSuite

Every store works a little differently. StoreSuite ships extra workspaces — **Customer CRM**, **Edit History**, **Employee Manager**, **Inventory Manager**, and **Product Reviews** — as **opt-in modules**. They start switched off on a fresh install, so your dashboard stays focused on the tools your team actually uses.

To manage them, go to **WooCommerce → StoreSuite** in the WordPress admin and open the **Modules** tab at the top.

---

## The Modules Screen

![The Modules grid in WooCommerce → StoreSuite](screenshots/screenshot-65.png)

Each module appears as a card with its name, version, a short summary of what it adds, its current status (**Active** or **Inactive**), and an on/off toggle.

### Bundled modules

| Module | What it adds to your dashboard |
|--------|--------------------------------|
| **Customer CRM** | A **Customers** directory for registered and guest buyers, full customer profiles, order history, reusable tags, private notes, and CSV export ([Customer CRM guide](../customers/customers.md)) |
| **Edit History** | A **History** page with the old and new value of every inline and bulk edit of products and every bulk status change of orders, and an **Undo** button for each ([Edit History guide](../edit-history/edit-history.md)) |
| **Employee Manager** | A **Team** workspace for staff accounts, predefined and custom roles, granular permissions, a frontend **Team Login** page, and an activity log ([Team & Permissions guide](../team/team.md)) |
| **Inventory Manager** | An **Inventory** workspace with a central **Stock list** (managed and unmanaged products), inline and bulk stock edits, low-stock alerts, CSV export, and a **Movement log** ([Inventory Manager guide](../inventory/inventory.md)) |
| **Product Reviews** | A **Reviews** workspace with a store rating summary, live pending badge, slide-over moderation panel, official store replies, and **Ratings by product** ([Product Reviews guide](../reviews/reviews.md)) |

---

## Turning a Module On or Off

Flip the toggle on any module card to turn it on or off. A confirmation message appears at the bottom of the screen, and the change takes effect right away:

- **Turning a module on** sets up anything it needs (such as its workspace, navigation item, and settings section) and shows a **Settings** button directly on the card.
- **Turning a module off** removes its dashboard menu item and stops its background tasks, while **keeping your stored data intact**. Turn it back on later and everything is right where you left it.

When you turn **Employee Manager** off, StoreSuite asks you to confirm first, because deactivating it immediately blocks dashboard access for staff accounts until you turn it back on. Staff accounts, roles, and suspension status are all preserved while it's off.

> **Tip:** Only administrators can view or toggle modules. Shop managers and staff roles cannot change which modules are active.

---

## Opening a Module's Settings

Once a module is **Active**, click the **Settings** button on its card to jump straight to its configuration under **Settings**:

- **Customer CRM** opens **Settings → Customers** (and adds **Customers Per Page** under **Settings → Pagination**).
- **Edit History** opens **Settings → Edit History**.
- **Inventory Manager** opens **Settings → Inventory**.
- **Employee Manager** opens **Settings → Team**.
- **Product Reviews** opens **Settings → Pagination** where **Reviews Per Page** lives.

If a module requires another plugin that isn't active on your store, its card lists the missing requirement and disables the toggle until that plugin is enabled.

---

## Uninstalling StoreSuite and Module Data

By default, deleting StoreSuite from the WordPress Plugins screen leaves your store and module data untouched so you never lose records by accident.

If you want a complete cleanup when removing the plugin, go to **WooCommerce → StoreSuite → Settings → General**, turn on **Delete all data on uninstall**, and click **Save Changes** before deleting StoreSuite. See [StoreSuite Settings](../settings/settings.md) for details.
