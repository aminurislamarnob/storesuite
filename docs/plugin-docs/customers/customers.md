# Managing Customers (CRM) in StoreSuite

Knowing who buys from your store — and how often — makes support, repeat sales, and fulfillment much easier. The **Customer CRM** module gives you a single directory for both registered accounts and guest shoppers, complete with lifetime spend, order history, reusable tags, and private team notes.

To get there, click **Customers** in the left sidebar.

---

## Turning Customer CRM On

Customer CRM is an optional module and starts switched off on a fresh install. To enable it, go to **WooCommerce → StoreSuite → Modules** in the WordPress admin and flip the **Customer CRM** toggle to **Active**. The **Customers** item appears in your dashboard sidebar straight away.

> **Tip:** Turning Customer CRM off later only hides the workspace. Your customer notes and tags stay preserved if you turn it back on.

---

## The Customers Directory

![The Customers directory in StoreSuite](screenshots/screenshot-68.png)

Every customer who matches your settings appears here, sorted by **Last active** by default.

| Column | What it tells you |
|--------|-------------------|
| **Name** | The customer's display name. Click it to open their full profile. |
| **Email** | Their account or billing email address |
| **Type** | **Registered** (has a store account) or **Guest** (checked out without creating an account) |
| **Orders** | Total number of orders placed by this customer |
| **Total spent** | Lifetime amount spent across their orders |
| **Average order value** | Their average spend per order |
| **Last active** | Date of their most recent order or account activity |

### Finding and filtering customers

- **Search by name or email** narrows the list as you type.
- **All customer types** filters to **Registered** customers only or **Guest** customers only.
- **All tags** shows only customers carrying a specific tag.

### Exporting to CSV

Click **Export CSV** in the toolbar to download a spreadsheet of the customers matching your current search and filters. Spreadsheet formulas are safely escaped, so the file opens cleanly in Excel and Google Sheets.

---

## Adding a New Customer

![The Add customer dialog](screenshots/screenshot-69.png)

Click **Add customer** in the top-right corner of the directory to create a new registered customer account without leaving the dashboard:

- **First name** and **Last name** — the customer's name.
- **Account email** *(required)* — must be a valid email address that isn't already registered.
- **Send account invitation** — tick this box to email the customer a link so they can set their own password.

Click **Create customer** to save, or **Cancel** (or press **Escape**) to close without creating an account.

---

## Customer Profile

![A customer profile with spend metrics, order history, notes, and tags](screenshots/screenshot-70.png)

Click any customer's name in the directory to open their profile. At the top you'll see four summary cards — **Total spent**, **Order count**, **Average order value**, and **Last order** — followed by their full details:

- **Order history** — every order placed by this customer, including **Order** number (click to open the order), **Status**, **Order Total**, and **Date**.
- **Billing address** and **Shipping address** — their latest saved addresses.
- **Edit customer** — update the customer's name, phone, billing email, and addresses. Store owners can also update a registered customer's login email; staff accounts see the login email as read-only. On a multisite network, only network administrators can change a login email.

### Internal notes

Use **Internal notes** to record private context your team should know — like delivery preferences or support follow-ups. Type a note in the **Private note** box and click **Add note**. Each note saves with the author's name and timestamp. Click **Delete note** to remove a note permanently.

### Manual tags and one-click reuse

Use **Manual tags** to segment buyers (for example, **VIP** or **Wholesale**):

- Type a tag name in **New tag** and click **Add tag** (or press **Enter**).
- Existing tags in your store appear under **Existing tags** below the input. As you type, the suggestions filter to match — click a suggestion or press **Enter** to reuse an existing tag without creating duplicates.
- Click the **×** on any tag pill to remove it from the customer.

---

## Customer CRM Settings

![Customer Settings in WooCommerce → StoreSuite → Settings → Customers](screenshots/screenshot-71.png)

Go to **WooCommerce → StoreSuite → Settings → Customers** to control how the directory behaves:

- **Default sort** — choose how the list is ordered when you open it: **Last active** (default), **Total spent**, or **Order count**.
- **Show guest customers** — on by default. Turn this off if you want the Customers directory to list registered accounts only and hide guest checkouts.

To change how many customers load per page (default **25**), go to **Settings → Pagination** and adjust **Customers Per Page**. Click **Save Changes** to apply.

---

## Who Can Do What

In **Team → Roles**, use the **Customers** permission card when creating or editing a custom role:

| Permission | What it lets a team member do |
|------------|-------------------------------|
| **View** | Open the Customers directory, view profiles, and access customer reports in Analytics (when they also hold Analytics View) |
| **Add** | Add new customer accounts via **Add customer** |
| **Edit** | Edit customer details (except login email), add/remove tags, and add/delete internal notes |
| **Export** | Download filtered customer lists via **Export CSV** |

Ready-made role defaults: **Shop Manager** has **View, Add, Edit, Export**; **Read Only** has **View**; **Order Fulfiller** and **Product Editor** have none. Store owners can always do everything.

---

## A Few Friendly Tips

- **Reuse tags to keep segments clean.** Picking from **Existing tags** avoids ending up with separate `vip`, `VIP`, and `V.I.P.` filters.
- **Hide guests on membership stores.** If every buyer has an account, turning off **Show guest customers** keeps your directory tidy.
