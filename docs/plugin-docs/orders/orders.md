# Managing Orders in StoreSuite

Orders are the heart of your store — every sale lands here. From the **Orders** section you can see what's come in, find a specific order, update its status as you fulfill it, and even create orders by hand for phone or in-person sales.

To get there, click **Orders** in the left sidebar. It opens into **All Orders**, with **Add New Order** just below it.

---

## The Orders List

![Orders list](screenshots/screenshot-19.png)

Every order appears here, newest first.

| Column | What it tells you |
|--------|-------------------|
| **Order** | The order number (like *#895*) |
| **Status** | A colored badge — On Hold, Processing, Completed, and so on |
| **Order Total** | The amount the customer paid |
| **Total Items** | How many items are in the order |
| **Customer** | Who placed it (or *Guest*) |
| **Billing Phone** | The customer's phone, if provided |
| **Date** | When the order was placed |

At the bottom you'll see the total count (for example, *"Showing 1 to 11 of 50"*) and page controls.

The buttons above the list are **Add Order**, **Export**, **Saved filters**, **Columns**, and **Filter**. On most screens all but the first show only an icon to save space. Hover over one to see its name.

### Searching and acting on an order

- Type into the **Search Order** box and click **Search**. The dropdown next to it chooses where to look: **Order ID**, **Customer Email**, **Customers**, **Products**, or **All** of them. Any filters you've set stay in place.
- The **⋯** menu at the end of each row lets you open or act on that order.

### Choosing which columns you see

Click **Columns** and untick the ones you don't need. StoreSuite remembers your choice for this list, on every device you sign in on, and your teammates keep their own view. **Order** always stays. Columns added by other features, such as **Shipment Tracking**, are in the menu too.

### Updating several orders at once

![The result of a bulk status change on the Orders list](screenshots/screenshot-86.png)

Tick the orders you want, pick an action from **Bulk actions**, and click **Apply**:

- **Change status to processing**, **on-hold**, **completed**, or **cancelled**
- **Move to Trash**
- **Export** — download the ticked orders (see [Exporting Orders](#exporting-orders))

When it's done, a message above the list tells you how many orders were updated. Orders that already had that status are counted as skipped. Your search and filters stay as they were, so you can carry on with the next batch.

Changing a status in bulk is the same as changing it on each order, so WooCommerce sends any emails that go with it.

> **Tip:** Picked the wrong status? With the **Edit History** module on, the message has an **Undo** button that puts the old statuses back. That's a status change too, so WooCommerce sends any emails for the old status again. See [Edit History](../edit-history/edit-history.md).

---

## Filtering Orders

![Filter Orders](screenshots/screenshot-20.png)

Click **Filter** at the top right and a panel slides in with more precise controls:

- **Order Status** — show only orders in a specific state.
- **Registered Customer** — narrow to a single customer's orders.
- **Sales Channel** — filter by where the order came from: **Admin**, **Checkout**, or **Point of Sale**.
- **Shipping Method** — for example, only the local pickups.
- **Coupon Used** — orders placed with one coupon. Type its full code.
- **Payment Method** — every payment method your store knows, including ones you've since switched off.
- **Created from** / **Created to** — orders placed in a period. Fill in both, or leave one open.

Click **Apply Filters** to narrow the list, or **Reset** to clear everything. Your filters stay on while you search and move through the pages. They're part of the page's address, so you can bookmark a filtered list.

### Saving filters you use often

Filter or search the list, click **Saved filters**, type a **Name**, and click **Save current filters**. From then on that view is one click away in the same menu. Saved filters are private to your account, and you can keep up to 20 for this list. The **✕** next to a name deletes it.

> **Tip:** Filtering by **Processing** status is the fastest way to see exactly what still needs to be packed and shipped. Save it as *To pack* and it's the first thing you open each morning.

---

## Exporting Orders

![The order export window](screenshots/screenshot-87.png)

Need your orders in a spreadsheet, for your accountant or a courier? Click **Export** above the list and choose what goes in the file:

| Field | What to choose |
|-------|----------------|
| **Which columns should be exported?** | Pick the columns you need, or leave it empty for all of them: order details, billing and shipping address, payment and shipping method, items, coupons, totals, and more |
| **Which order statuses should be exported?** | Pick one or more, or leave it empty for every status |
| **Created from** / **Created to** | Limit the file to orders placed in a period |

Click **Generate CSV** and keep the page open while the progress bar fills. The file downloads by itself when it's ready.

To export particular orders instead, tick them in the list and choose **Bulk actions → Export**. The window then says how many orders you picked. The statuses and dates don't apply to them, and only the columns are yours to choose. **clear your selection** takes you back to exporting all orders.

A few things to know:

- Each order is one row, newest first. Its products are listed together in the **Items** column, for example *Blue Mug [MUG-1] × 2*.
- The search and filters on the list don't change the export. Use the fields in the window for that.
- Refunds don't get a row of their own.
- The file holds the orders that matched when you clicked **Generate CSV**, even if some change while it is being made. Orders placed after that are not in it.
- A file you never download is deleted from your site within a few hours.

> **Good to know:** The file holds your customers' names, addresses, emails, and phone numbers, so store and share it with care. Team members need the **Orders → Export** permission. Among the ready-made roles, only **Shop Manager** has it.

---

## Creating an Order by Hand

![Add New Order](screenshots/screenshot-21.png)

Taking an order over the phone or logging an in-person sale? Click **+ Add Order** (or **Add New Order** in the sidebar).

**On the left, add the products:**

![Adding a product to an order](screenshots/screenshot-22.png)

Use the **Search for a product…** box, pick the product, set its **Quantity**, and click **Add To Order**. Each item you add shows up in a small table where you can adjust the quantity or remove it with the **✕** in the Action column.

**On the right, set the details** in the **General** panel:

- **Customer** — choose a registered customer or leave it as **Guest**.
- **Date Created** — the order's date and time.
- **Status** — where the order starts (for example, *Pending payment*).
- **Order Actions** — extra actions like emailing the customer.

Add anything worth remembering under **Order notes**, then click **Create Order** to save it.

---

## Editing an Order

![Edit Order](screenshots/screenshot-23.png)

Open an existing order (from its **⋯** menu or by clicking it) and you get the full picture on one screen.

**The items table** lists every product in the order with its **Cost**, **Price**, **Qty**, **Total**, and **Tax**, plus the shipping method. Small icons on each row let you edit or remove a line. Below it, a running summary shows the **Items Subtotal**, **Shipping**, **Tax**, **Order Total**, and **Cost Total**.

**The General panel** on the right is where you manage the order's life:

- Change the **Status** as you work it — from *On hold* to *Processing* to *Completed*.
- Reassign the **Customer** or adjust the date.
- Use **Order Actions** for follow-ups like resending an email.

**Order notes** keep a running history — StoreSuite adds notes automatically (for example, *"Order status changed from Pending payment to On hold"*), and you can add your own with **Add Note**. Notes are dated so you always have a timeline.

When you've made your changes, click **Update Order** to save.

> **Tip:** Use order notes as your paper trail. A quick note like "Customer asked to delay shipping until Monday" saves you (and your team) from guessing later.

---

## Invoices and Packing Slips

If you use a PDF invoice plugin, its documents show up right here in StoreSuite — no trip to the WordPress admin to print a packing slip.

StoreSuite works with either of these (see the plugin's readme for the current list):

- **PDF Invoices & Packing Slips for WooCommerce** — adds Invoice and Packing Slip
- **WebToffee PDF Invoices, Packing Slips, Delivery Notes & Shipping Labels** — adds Invoice, Packing Slip, Delivery Note, Shipping Label, and Dispatch Label

Install and set up whichever you prefer in the usual way, and make sure the documents you want are enabled in *that* plugin's settings. StoreSuite picks them up automatically — there's nothing to configure on the StoreSuite side, and if you have both active, you'll see both sets.

You'll find the documents in three places:

- **In the orders list** — open any order's **⋯** menu and the document actions sit below **View** and **Edit**.
- **On the order details page** — a **Documents** card gathers them all in one place, above Order notes.
- **On the Edit Order form** — the same **Documents** card sits below the **Update Order** button. It isn't shown on **Add New Order**, since an order that hasn't been created yet has nothing to print.

Each action carries a small icon telling you what it does: a **printer** opens your browser's print dialog straight away, and a **download arrow** saves the PDF to your computer. Printing happens right on the page — you stay on the order, no new tab, no losing your place.

> **Tip:** Fulfilling a batch? Work down the orders list and print each packing slip straight from the **⋯** menu without ever opening the orders themselves.

---

## Shipment Tracking

If your store uses the free **[Advanced Shipment Tracking for WooCommerce](https://wordpress.org/plugins/woo-advanced-shipment-tracking/)** plugin, tracking numbers can be added and removed right from the dashboard. There is nothing to switch on: the tracking tools appear as soon as that plugin is active.

### On an order

![Shipment Tracking card on an order](screenshots/screenshot-52.png)

Open an order and look for the **Shipment Tracking** card in the right-hand column. It lists every shipment on the order with the carrier and the tracking number, and underneath the date it shipped, who added it and from where. Click the tracking number to open the carrier's tracking page in a new tab.

To record a shipment, click **Add Tracking Info** and fill in the form:

![Add Tracking form](screenshots/screenshot-53.png)

| Field | What to enter |
|-------|---------------|
| **Tracking number** | The number from your shipping label |
| **Carrier** | The company delivering the parcel. Only carriers enabled in the plugin's settings are listed |
| **Date shipped** | Set to today; click the field to pick another day from the calendar if the parcel left earlier |
| **Mark order as** | Switched on by default, so saving also moves the order to **Completed** (shown as **Shipped** if your store has renamed that status). Switch it off to add tracking without changing the status |

Click **Add Tracking** to save. The customer receives the shipment email with their tracking details, exactly as if you had added it in the WordPress admin, and a note is added to the order.

An order can hold more than one tracking number, so parcels that ship separately can each be recorded. To remove one entered by mistake, click **Delete** under it and confirm.

### While adding or editing an order

![Shipment Tracking card on the edit order form](screenshots/screenshot-55.png)

The same **Shipment Tracking** card sits in the right-hand column of the **Edit Order** and **Add New Order** forms, so you can record a shipment without leaving the form.

- On **Edit Order**, saving tracking with **Mark order as** switched on also changes the form's **Status** field to match, and nothing else you were editing is lost. Click **Update Order** when you finish your other changes.
- On **Add New Order**, the order doesn't exist yet, so the form's **Status** field decides its status and the **Mark order as** switch isn't shown. The tracking you add is kept when you click **Create Order**.

### From the orders list

![Shipment Tracking column in the orders list](screenshots/screenshot-54.png)

The orders list gains a **Shipment Tracking** column, which you can hide under **Columns**. Each shipment gets its own small block showing the carrier, the tracking number as a link to the carrier's tracking page, the date it shipped, and who added it and from where. When an order has more than one shipment, the first is shown and the rest fold away behind a **Show more shipments** link; click it to open them and **Show less** to fold them back. To add tracking without opening the order, open the **⋯** menu at the end of the row and choose **Add Tracking**; the same form appears.

> **Good to know:** Carriers, tracking emails and extra order statuses such as *Partially Shipped* are set up by an administrator under **WooCommerce → Shipment Tracking** in the WordPress admin. If the carrier you need is missing from the list, ask an administrator to enable it there. The Pro edition of the plugin is not supported in the dashboard yet.

---

## A Few Friendly Tips

- **Work by status.** Filter to Processing, fulfill those, mark them Completed — a clean, repeatable routine.
- **Guest is fine.** For a quick phone order you don't have to create a customer account; leave it as Guest and enter what you need.
- **Let the notes do the remembering.** Every status change is logged automatically, so you can always see what happened and when.
