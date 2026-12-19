# Managing Inventory in StoreSuite

Keeping stock counts accurate shouldn't mean opening twenty product pages one by one. The **Inventory Manager** module brings your catalog's stock into one fast workspace — complete with inline edits, bulk stock updates, low-stock alerts, CSV export, and a full **Movement log**.

To get there, click **Inventory** in the left sidebar. It opens into **Stock list**, with **Movement log** just below.

---

## Turning Inventory Manager On

Inventory Manager is an optional module and starts switched off on a fresh install. To turn it on, go to **WooCommerce → StoreSuite → Modules** in the WordPress admin and flip the **Inventory Manager** toggle to **Active**. The **Inventory** menu appears in your dashboard sidebar right away.

> **Tip:** Low-stock and out-of-stock bell notifications still work in StoreSuite even when Inventory Manager is off. With the module active, clicking those notifications jumps straight to the product in your Inventory workspace.

---

## The Stock List

![The Inventory Stock list with low-stock alert banner and toolbar](screenshots/screenshot-72.png)

Every eligible product and variation appears here — both stock-managed items and items with stock management turned off.

| Column | What it tells you |
|--------|-------------------|
| **Product** | Product or variation name, plus a clock icon that opens that item's stock history in the **Movement log** |
| **SKU** | The product or variation SKU |
| **Status** | Current stock status (**In stock**, **Out of stock**, or **On backorder**). For unmanaged items, this is an editable dropdown. |
| **Stock** | Current stock quantity for stock-managed items (editable inline). Shows **—** for unmanaged items. |
| **Low threshold** | Per-product low-stock threshold (editable inline). When empty, WooCommerce's store-wide threshold applies. |
| **Backorders** | Backorder rule (**Do not allow**, **Allow, but notify customer**, or **Allow**) for stock-managed items |
| **Actions** | Click **Save** to commit inline changes for that row |

Click the **Product** or **Stock** column headings to sort the list. Unmanaged items always sort after managed items when sorting by stock quantity.

### Updating stock inline

Edit **Stock**, **Low threshold**, or **Backorders** on any managed row — or change the **Status** dropdown on an unmanaged row — and click **Save**. Your change saves straight to WooCommerce in place without reloading the page, updates the low-stock banner count immediately, and records a row in the **Movement log**.

### Doing bulk stock updates

Tick the checkboxes next to the rows you want (or use the select-all checkbox in the header). In the toolbar:

1. Pick an action from **Bulk actions**: **Set stock to**, **Increase by**, or **Decrease by**.
2. Enter the quantity in the number field beside it.
3. Click **Apply** and confirm the dialog.

StoreSuite updates all selected stock-managed rows and reports how many were updated (and skips any unmanaged rows without accidentally turning stock management on).

---

## Filtering, Low-Stock Alerts, and Export

![Filtering the Stock list to low-stock products](screenshots/screenshot-73.png)

When products sit at or below their low-stock threshold, a yellow banner appears at the top of the screen showing the count. Click **View low stock** to filter straight to them.

The toolbar gives you fast controls on one row:

- **Search product or SKU** — find items by product name or SKU.
- **All stock statuses** — filter to **In stock**, **Out of stock**, or **On backorder**.
- **Low stock** — toggle on to show only low-stock items.
- **Export** — download the current filtered list as a formula-safe CSV spreadsheet.

Your search, filters, sorting, and page number stay in the address bar, so reloading or sharing a link brings back the exact same view.

---

## The Stock Movement Log

![The Inventory Movement log showing stock changes over time](screenshots/screenshot-74.png)

Click **Movement log** in the sidebar — or click the clock icon next to any product on the **Stock list** — to see every recorded stock change.

| Column | What it tells you |
|--------|-------------------|
| **When** | Date and time the stock changed |
| **Product** | Product or variation name |
| **Change** | Quantity before and after (for example, `8 → 12`), or the old and new stock status |
| **Type** | How the change happened — **Manual edit**, **Bulk update**, **Order placed**, **Order restored**, **Status change**, or **Changed elsewhere** |
| **Reference** | Related order number when the change came from an order |
| **By** | The team member or **System** that made the change |

Use the **All types** dropdown to filter by change type.

---

## Inventory Settings

![Inventory Settings in WooCommerce → StoreSuite → Settings → Inventory](screenshots/screenshot-75.png)

Go to **WooCommerce → StoreSuite → Settings → Inventory** to configure email alerts and movement logging:

- **Immediate low-stock alert email** — sends an email the moment a product drops to or below its low-stock threshold or runs out of stock. Use **Configure this email in WooCommerce →** to change recipients or templates.
- **Daily stock digest email** — sends one daily summary listing every product that went low or out of stock since the previous digest. Both email toggles stay in sync with **WooCommerce → Settings → Emails**.
- **Record stock movement log** — on by default. Turn it off to stop recording new rows in the **Movement log** (existing entries stay readable).
- **Stock log retention (days)** — automatically purges older movement entries daily. Defaults to **180** days; set to **0** to keep entries forever.

Store-wide low-stock thresholds continue to live under **WooCommerce → Settings → Products → Inventory**. Click **Save Changes** when you're done.

---

## Who Can Do What

In **Team → Roles**, use the **Inventory** permission card when creating or editing a custom role:

| Permission | What it lets a team member do |
|------------|-------------------------------|
| **View** | Open the **Stock list** and **Movement log**, search, and filter |
| **Edit** | Make inline stock/status updates and run **Bulk actions** |
| **Export** | Download the filtered stock list using **Export** |

Ready-made role defaults: **Shop Manager** has **View, Edit, Export**; **Product Editor** has **View, Edit**; **Read Only** has **View**; **Order Fulfiller** has none. Store owners can always do everything.

---

## A Few Friendly Tips

- **Make Low stock your morning check.** Flip the **Low stock** switch (or click **View low stock** in the banner) and restock items inline in seconds.
- **Use the clock icon when counts look off.** Clicking the history icon beside a product filters the **Movement log** to that single item so you can see exactly which order or edit changed it.
