# Managing Your Team & Permissions in StoreSuite

Handing off daily store work shouldn't mean handing out full WordPress administrator access. The **Employee Manager** module lets you invite staff into StoreSuite's frontend dashboard, assign ready-made or custom roles with action-level permissions, lock employees out of `wp-admin`, and audit what your team does in one **Activity log**.

To get there, click **Team** in the left sidebar. It opens into **Employees**, with **Roles** and **Activity log** right underneath.

---

## Turning Employee Manager On

Employee Manager is an optional module and starts switched off on a fresh install. To enable it, go to **WooCommerce → StoreSuite → Modules** in the WordPress admin and flip the **Employee Manager** toggle to **Active**.

Activating the module automatically creates the four ready-made staff roles and a dedicated **Team Login** page for your staff.

> **Tip:** If you ever turn Employee Manager off, StoreSuite asks for confirmation first and immediately blocks dashboard access for all staff accounts. Turning it back on restores every account, role, and suspension status untouched.

---

## The Employees Directory

![The Team Employees directory](screenshots/screenshot-76.png)

All staff accounts appear here with their role, status, and recent sign-in time.

| Column | What it tells you |
|--------|-------------------|
| **Name** | The employee's display name |
| **Email** | Their account email address |
| **Role** | Their assigned StoreSuite role |
| **Status** | **Active** (can sign in) or **Suspended** (blocked from signing in and from API/application-password access) |
| **Last login** | When they last signed in, or **—** if they haven't logged in yet |
| **Actions** | Open the `⋯` menu to **View activity**, **Edit**, **Resend invite**, **Suspend** / **Reactivate**, or **Remove** |

Use **Search by name or email** to find a team member quickly.

### Inviting a new employee

![The Add employee dialog](screenshots/screenshot-77.png)

Click **Add employee** in the top-right corner and fill in:

- **First name** and **Last name** — the employee's name.
- **Email** *(required)* — where their password setup invitation is sent.
- **Role** *(required)* — choose one of the four ready-made roles or any custom role you've created.

Click **Add employee** to create the account and email a secure password setup link. If the link expires or gets lost, open the employee's `⋯` menu and click **Resend invite**.

### Suspending or removing an employee

- **Suspend** immediately signs the employee out, blocks password and application-password sign-in, and revokes existing application passwords. You can restore their access anytime with **Reactivate**.
- **Remove** takes the employee off your team.

Staff members who have **Team** management permissions can only edit, suspend, re-invite, or remove employees whose role holds permissions equal to or narrower than their own — nobody can escalate their own access or edit someone with broader rights.

### Team Login page

Activating Employee Manager creates a **Team Login** page on your site where staff sign in to the dashboard. Failed login attempts are rate-limited to protect accounts against guessing.

---

## Roles & Granular Permissions

![The Team Roles list showing predefined and custom roles](screenshots/screenshot-78.png)

Click **Roles** in the sidebar to see every staff role, a summary of its permissions, and how many employees hold it.

### Ready-made (Predefined) roles

StoreSuite includes four locked predefined roles designed for common store jobs:

| Role | What they can do |
|------|------------------|
| **Shop Manager** | Full day-to-day store management across products (including export), orders (including refunds and export), coupons, taxonomies, customers, inventory, reviews, analytics, edit history, and team/roles |
| **Order Fulfiller** | View and edit orders (including generating invoices and packing slips) |
| **Product Editor** | Manage products (including export and image uploads), categories, tags, brands, attributes, inventory stock, and reply to product reviews |
| **Read Only** | View-only access across products, orders, coupons, taxonomies, customers, inventory, reviews, analytics, and edit history — no editing, creating, deleting, or generating new invoices |

Predefined roles are locked so their baseline stays predictable. When StoreSuite gains a new permission, it adds it to the roles it fits by itself. Custom roles never change on their own, so tick new permissions there yourself. Need something tailored? Create a custom role instead.

### Creating a custom role

![The custom role permissions editor](screenshots/screenshot-79.png)

Click **Add custom role** to build a role with exact per-area, per-action permissions (for example, a **Review Moderator** or an **Analytics Only** analyst):

1. Enter a **Role name**.
2. Tick the exact actions you want under each area card — **View**, **Add**, **Moderate**, **Edit**, **Reply**, **Delete**, **Refund**, or **Export** (depending on the area). Ticking any write action automatically includes **View** for that area.
3. Click **Add role** to save.

Custom roles can be edited or deleted anytime from their `⋯` menu.

### How permissions behave across the dashboard

Permissions are enforced both in the interface and on the server:

- **Navigation & controls:** Team members only see sidebar links, toolbar buttons, bulk menus, and row actions for areas they're allowed to use.
- **Analytics:** **Analytics → View** unlocks aggregate sales, revenue, product, variation, category, tax, and stock reports. **Customers**, **Orders**, **Downloads**, and **Coupons** reports additionally require the matching area's **View** permission. On the Analytics Overview, restricted charts are hidden and their summary tiles stay unlinked — no error cards or 403s.
- **Order export:** **Orders → Export** lets someone download orders as a CSV file with your customers' names, addresses, emails, and phone numbers. **Orders → View** alone doesn't include it, and of the ready-made roles only **Shop Manager** has it.
- **Edit history:** **History → View** opens the [History page](../edit-history/edit-history.md). It shows product edits only to people who can view products, and order edits only to people who can view orders. Undoing takes **Products → Edit** or **Orders → Edit**.
- **Media uploads:** Staff with create or edit permission on products, categories, tags, or brands can upload new images right inside the dashboard media modal, even while locked out of `wp-admin`.
- **CSV imports & orders:** Staff CSV imports skip creating new categories, tags, brands, attributes, or shipping classes unless the role holds permission to create them, and list any skipped values in the import report. Staff without **Orders → Edit** can download existing PDF invoices and packing slips, but cannot generate new invoice numbers.

---

## Activity Log

![The Team Activity log showing recorded store and team actions](screenshots/screenshot-80.png)

Click **Activity log** in the sidebar to review what your team has changed in the dashboard.

| Column | What it tells you |
|--------|-------------------|
| **When** | Date and time of the action |
| **Employee** | Who performed the action |
| **Action** | Category badge (for example, **Product updated**, **Order status changed**, **Orders exported**, **Change undone**, **Review approved**, **Signed in**) |
| **Details** | Human-readable summary naming the product, order, review, employee, or role |

A value changed right in the Products list is logged as **Product updated**, and a duplicated product as **Product added**. Bulk edits of products aren't in this log. With the **Edit History** module on you'll find those, with their old and new values, on the [History page](../edit-history/edit-history.md).

Filter the log using **All employees** and **All actions**. Both filters stay in the address bar so you can bookmark or share a filtered view.

---

## Team Settings

![Team Settings in WooCommerce → StoreSuite → Settings → Team](screenshots/screenshot-81.png)

Go to **WooCommerce → StoreSuite → Settings → Team** to configure security and logging:

- **Enable activity log** — on by default. Records product, order, review, team, and role changes plus employee sign-ins. Turning it off stops recording new entries.
- **Activity log retention (days)** — automatically purges older entries daily. Defaults to **90** days; set to **0** to keep entries forever.
- **Maximum employees** — set a hard cap on staff accounts. Defaults to **0** (unlimited).
- **Welcome email subject** — customize the subject line for new-employee invitation emails (default: **Your team account is ready**).
- **Lock employees out of wp-admin** — on by default. Redirects staff accounts away from the WordPress admin area straight to the StoreSuite frontend dashboard.

Click **Save Changes** to apply.

---

## A Few Friendly Tips

- **Start narrow with custom roles.** Give a new hire the minimum permissions they need, then tick extra actions later as their responsibilities grow.
- **Use Suspend for temporary leave.** Suspending locks an account immediately without removing their history or role setup.
- **Leave wp-admin lockout on.** Staff can still upload product images and print order documents through StoreSuite without ever needing WordPress admin access.
