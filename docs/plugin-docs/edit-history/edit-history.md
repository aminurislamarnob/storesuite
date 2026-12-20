# Undoing Changes with Edit History in StoreSuite

Editing right in a list is fast, and so is making a mistake there. A sale price on the wrong ten products, or a batch of orders marked completed too early, is done in seconds. The **Edit History** module writes down the old and the new value of every change made that way and lets you take it back.

To get there, click **History** in the left sidebar.

---

## Turning Edit History On

Edit History is an optional module and starts switched off. Go to **WooCommerce → StoreSuite → Modules** in the WordPress admin and flip the **Edit History** toggle to **Active**.

It records from that moment on. Changes made before, or while the module is off, aren't listed and can't be undone.

---

## The History Page

![The History page with one edit opened](screenshots/screenshot-88.png)

Each row is one edit, newest first. A bulk edit of fifty products is one row, not fifty.

| Column | What it tells you |
|--------|-------------------|
| **What changed** | The product or order, with a label for the kind of edit: **Inline Edit**, **Bulk Edit**, **Bulk Status Change**, or **Undo**. Click the line below it, such as *6 changes: Sale price, Featured*, to see each old value (crossed out) next to the new one |
| **Who** | The team member who made the change |
| **When** | The date and time |
| **Actions** | The **Undo** button, if the edit can still be undone and you're allowed to |

Inside an opened edit, click a product or order to go to it. A very large edit shows its first 50 changes; click **Show all changes** for the rest.

### What is listed

- **Inline edits** — a status, SKU, stock, or price changed right in the [Products list](../products/products.md).
- **Bulk edits** — **Bulk actions → Edit** on the Products list.
- **Bulk status changes** — **Bulk actions → Change status to …** on the [Orders list](../orders/orders.md).
- **Undos** of any of these.

### What is not listed

Edit History is not a record of everything that happens in your store. It leaves out:

- Changes made on a product's or an order's own page, and with **Quick edit**.
- Changes made in the WordPress admin.
- CSV imports.
- Products and orders moved to the trash or deleted.
- Stock that changes because of an order, and edits on the **Inventory** page. Those are in the [Movement log](../inventory/inventory.md).
- Coupons, categories, tags, brands, and customers.
- Fields that another plugin adds to the bulk edit window. They're saved, but not recorded, so undo doesn't touch them.

> **Tip:** Looking for who did what across the whole dashboard? That's the [Activity log](../team/team.md) under **Team**. It covers more kinds of actions, but it doesn't keep the old values.

---

## Undoing an Edit

There are three ways to undo, depending on how soon you notice.

### Right after the edit

![The Undo button that appears after an inline edit](screenshots/screenshot-89.png)

- After an **inline edit**, a small message appears in the corner with an **Undo** button. It stays for about eight seconds.
- After a **bulk edit** of products, **Undo** sits next to **OK** in the window that reports the result.
- After a **bulk status change** of orders, **Undo** is in the message above the list.

### Later, from the History page

![The question before an order status change is undone](screenshots/screenshot-90.png)

Find the edit and click **Undo**. StoreSuite asks you to confirm first, then tells you how many changes were reverted and how many were skipped.

![An undone edit and the undo itself in the list](screenshots/screenshot-91.png)

The edit is then marked **Undone**, and the undo gets a row of its own. Changed your mind? Click **Undo** on that row and the edit is back.

### What undo skips

Undo never overwrites newer work. A change is skipped when:

- **The value was changed again since.** Say you set a stock of 20 and two were sold. The stock is now 18, so undo leaves it alone.
- **A sale date belongs to another sale.** The start and end dates of a sale only come back together with its sale price. If that product has a different sale price by now, the new sale keeps its own dates.
- **The product or order is in the trash or deleted.**
- **The old value can't be used anymore** — another product took the SKU, the shipping class no longer exists, or the old sale price would be higher than today's regular price.

Everything else in the same edit is still put back. If all of it was skipped, the edit isn't marked **Undone** and you can try again later.

### Before you undo an order status change

Undoing puts each order back to its old status as a normal status change, and that has consequences:

- **Any emails for that status are sent again**, the same ones WooCommerce sends when you make that status change by hand. If you cancelled a batch by mistake and undo it, for instance, those customers get the email for a processing order once more. Some changes send none, such as *Completed* back to *Processing*.
- **Stock follows the status again.** Cancelling puts items back in stock, so undoing that takes them out again.
- **Refund records stay.** Marking an order as refunded makes WooCommerce add a refund record. Undo puts the status back, but the record stays on the order, and no money moves either way. Check the order and remove the record yourself if it shouldn't be there.

Each order also gets the note *"Status restored from edit history."*

---

## On a Product's Page

![The Edit History card on the edit product form](screenshots/screenshot-92.png)

Open a product for editing and scroll to the **Edit History** box at the bottom. It lists the product's last 50 recorded changes, with who made them and when. To undo one, click **View full history**.

---

## Who Can See and Undo Edits

Store owners can do everything. For your team, the [role](../team/team.md) decides:

| To | A team member needs |
|----|---------------------|
| Open the **History** page | **History → View** |
| See product edits there | **Products → View** as well |
| See order edits there | **Orders → View** as well |
| Undo a product edit | **Products → Edit** |
| Undo an order status change | **Orders → Edit**, plus **Orders → Refund** if an order would go back to *Refunded* |

Someone without **History → View** can still undo their own edit right after making it.

Among the ready-made roles, **Shop Manager** can see the history and undo, and **Read Only** can see it. **Order Fulfiller** and **Product Editor** don't have the History page, but they can undo their own edits right after making them.

When the [Activity log](../team/team.md) is on, each undo shows up there as **Change undone**.

---

## Settings

![Edit History settings](screenshots/screenshot-93.png)

Go to **WooCommerce → StoreSuite → Settings → Edit History**:

- **Keep Entries For (Days)** — how long an edit stays in the history, from 1 to 3650 days. Defaults to **90**. Older edits are removed once a day, and after that they can't be undone.

Click **Save Changes** to apply.

Turning the module off keeps everything it recorded, so your history is back when you turn it on again.

---

## A Few Friendly Tips

- **Undo first, then fix.** After a bulk edit gone wrong, undo it and start over. It's quicker than correcting products one by one.
- **Undo orders with care.** For one wrong order, changing its status by hand may be better than a possible round of emails to a whole batch.
- **Keep it longer before a big season.** Raise the number of days ahead of your sales period so you can still look back when it's over.
